<?php

namespace Tests\Feature;

use App\Enums\BalanceType;
use App\Models\Contract;
use App\Models\Treatment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Subscriptions\SubscriptionActivation;
use App\Services\Wallet\WalletLedger;
use App\Services\Wallet\WalletRuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Soldurile scrise dupa regula veche (X + X servicii + X/2 produse) sau dupa 0.7.1 (2X) ajung la regula din 30.11.2026. */
class WalletRuleSyncTest extends TestCase
{
    use RefreshDatabase;

    private WalletLedger $ledger;

    private User $client;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->ledger = app(WalletLedger::class);
        $this->doctor = $this->staff();
        $this->postJson('/abonamente/contract', $this->contractData())->assertOk();
        $this->client = User::query()->where('email', 'popescu.test@example.com')->sole();
        app(SubscriptionActivation::class)->validatePayment(Contract::query()->sole(), 1, $this->doctor);
    }

    /** O depunere scrisa exact ca dupa regula veche (sau ca la importul din WordPress). */
    private function oldDeposit(float $amount): void
    {
        $this->ledger->record($this->client, 'wallet_deposit_principal', BalanceType::WalletPrincipal, $amount, 0, 'Depunere client', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus_services', BalanceType::WalletServiceBonus, $amount, 0, 'Bonus 100% servicii', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus_products', BalanceType::WalletProductBonus, $amount / 2, 0, 'Bonus 50% produse', 'wallet_credit');
    }

    private function oldPurchase(string $category, float $principal, float $bonus): Treatment
    {
        $t = Treatment::create(['user_id' => $this->client->id, 'name' => $category === 'product' ? 'Hrană' : 'Consultație', 'price_standard' => $principal + $bonus,
            'points_used' => 0, 'payment_category' => $category, 'principal_used' => $principal, 'bonus_used' => $bonus,
            'bonus_balance_type' => $category === 'product' ? BalanceType::WalletProductBonus->value : BalanceType::WalletServiceBonus->value,
            'bonus_blocked' => false, 'actor_id' => $this->doctor->id]);
        $this->ledger->record($this->client, 'wallet_purchase_principal', BalanceType::WalletPrincipal, -$principal, 0, $t->name, 'wallet_purchase', $t->id);
        $this->ledger->record($this->client, $category === 'product' ? 'wallet_product_bonus_spend' : 'wallet_service_bonus_spend',
            $category === 'product' ? BalanceType::WalletProductBonus : BalanceType::WalletServiceBonus, -$bonus, 0, $t->name, 'wallet_purchase', $t->id);

        return $t;
    }

    public function test_old_rule_balances_become_bonus_for_services_and_a_third_of_the_money_for_products(): void
    {
        $this->oldDeposit(300);
        $this->oldPurchase('service', 60, 60);
        $this->oldPurchase('product', 60, 30);
        $before = $this->ledger->balances($this->client);
        $this->assertSame([180.0, 240.0], [$before['principal'], $before['bonus']]);

        $this->assertSame(1, (new WalletRuleSync)->run()['clients']);

        // Bonus servicii 300 - 60 = 240 (neschimbat); bonusul vechi de produse dispare; la produse: 100 - 60 = 40 din sold.
        $b = $this->ledger->balances($this->client);
        $this->assertSame([180.0, 240.0, 40.0, 40.0], [$b['principal'], $b['bonus'], $b['product_limit'], $b['product_bonus']]);
        $this->assertStringContainsString('regula nouă', WalletTransaction::query()->where('type', WalletRuleSync::TYPE)->first()->note);

        // A doua rulare nu mai schimba nimic.
        $this->assertSame(0, (new WalletRuleSync)->run()['clients']);
    }

    public function test_balances_written_by_version_0_7_1_are_corrected(): void
    {
        // Ce a scris 0.7.1: bonus dublu si limita din bonus.
        $this->ledger->record($this->client, 'wallet_deposit_principal', BalanceType::WalletPrincipal, 300, 0, 'Depunere client', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus', BalanceType::WalletServiceBonus, 600, 0, 'Bonus 200%', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus_product_limit', BalanceType::WalletProductBonus, 200, 0, 'Limită', 'wallet_credit');

        (new WalletRuleSync)->run();
        $b = $this->ledger->balances($this->client);
        $this->assertSame([300.0, 300.0, 100.0], [$b['principal'], $b['bonus'], $b['product_limit']]);
    }

    public function test_new_deposits_and_manual_adjustments_are_kept(): void
    {
        $this->oldDeposit(300);
        (new WalletRuleSync)->run();
        $this->ledger->deposit($this->client, 150, $this->doctor);
        $this->ledger->manualAdjust($this->client, BalanceType::WalletServiceBonus, 25, 'Ionescu Maria', $this->doctor, 'cadou');
        $this->ledger->manualAdjust($this->client, BalanceType::WalletProductBonus, 10, 'Ionescu Maria', $this->doctor, 'corecție');

        $this->assertSame(0, (new WalletRuleSync)->run()['clients']);
        $b = $this->ledger->balances($this->client);
        $this->assertSame([450.0, 475.0, 160.0], [$b['principal'], $b['bonus'], $b['product_limit']]);
    }
}
