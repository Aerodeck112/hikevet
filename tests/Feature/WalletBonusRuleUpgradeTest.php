<?php

namespace Tests\Feature;

use App\Enums\BalanceType;
use App\Models\Contract;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Subscriptions\SubscriptionActivation;
use App\Services\Wallet\BonusRuleUpgrade;
use App\Services\Wallet\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Depunerile facute cu regula veche (X + X servicii + X/2 produse) ajung la regula noua (2X bonus, cel mult o treime la produse). */
class WalletBonusRuleUpgradeTest extends TestCase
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

    /** O depunere si doua plati, scrise exact ca dupa regula veche (sau ca la importul din WordPress). */
    private function oldDeposit(float $amount): void
    {
        $this->ledger->record($this->client, 'wallet_deposit_principal', BalanceType::WalletPrincipal, $amount, 0, 'Depunere client', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus_services', BalanceType::WalletServiceBonus, $amount, 0, 'Bonus 100% servicii', 'wallet_credit');
        $this->ledger->record($this->client, 'wallet_bonus_products', BalanceType::WalletProductBonus, $amount / 2, 0, 'Bonus 50% produse', 'wallet_credit');
    }

    public function test_old_deposits_are_brought_to_double_bonus_and_spending_is_kept(): void
    {
        $this->oldDeposit(300);
        // Serviciu de 120 (60 bonus servicii) si produs de 90 (30 bonus produse), dupa regula veche.
        $this->ledger->record($this->client, 'wallet_purchase_principal', BalanceType::WalletPrincipal, -60, 0, 'Serviciu', 'wallet_purchase');
        $this->ledger->record($this->client, 'wallet_service_bonus_spend', BalanceType::WalletServiceBonus, -60, 0, 'Serviciu', 'wallet_purchase');
        $this->ledger->record($this->client, 'wallet_purchase_principal', BalanceType::WalletPrincipal, -60, 0, 'Produs', 'wallet_purchase');
        $this->ledger->record($this->client, 'wallet_product_bonus_spend', BalanceType::WalletProductBonus, -30, 0, 'Produs', 'wallet_purchase');

        $before = $this->ledger->balances($this->client);
        $this->assertSame([180.0, 240.0, 120.0], [$before['principal'], $before['bonus'], $before['product_limit']]);

        $result = (new BonusRuleUpgrade)->run();
        $this->assertSame(1, $result['clients']);

        // Ca si cum ar fi depus cu regula noua: 600 bonus - 60 - 30 = 510; limita produse 200 - 30 = 170. Soldul principal nu se schimba.
        $b = $this->ledger->balances($this->client);
        $this->assertSame([180.0, 510.0, 170.0], [$b['principal'], $b['bonus'], $b['product_bonus']]);
        $this->assertStringContainsString('dublul sumei depuse', WalletTransaction::query()->where('type', BonusRuleUpgrade::TYPE)->first()->note);

        // A doua rulare nu mai adauga nimic.
        $this->assertSame(0, (new BonusRuleUpgrade)->run()['clients']);
        $this->assertSame(510.0, $this->ledger->balances($this->client)['bonus']);
    }

    public function test_later_old_style_rows_and_new_deposits_are_counted_once(): void
    {
        $this->oldDeposit(300);
        (new BonusRuleUpgrade)->run();

        // O depunere noua merge direct dupa regula noua si nu e luata in calcul din nou.
        $this->ledger->deposit($this->client, 150, $this->doctor);
        // Un rand vechi aparut ulterior (de exemplu la un import repetat din WordPress) se converteste o singura data.
        $this->oldDeposit(60);
        $this->assertSame(1, (new BonusRuleUpgrade)->run()['clients']);
        (new BonusRuleUpgrade)->run();

        $b = $this->ledger->balances($this->client);
        $this->assertSame([510.0, 1020.0, 340.0], [$b['principal'], $b['bonus'], $b['product_bonus']]);
    }

    public function test_old_product_purchase_can_still_be_deleted_after_the_upgrade(): void
    {
        $this->oldDeposit(300);
        $old = \App\Models\Treatment::create(['user_id' => $this->client->id, 'name' => 'Hrană', 'price_standard' => 90, 'points_used' => 0,
            'payment_category' => 'product', 'principal_used' => 60, 'bonus_used' => 30, 'bonus_balance_type' => BalanceType::WalletProductBonus->value,
            'bonus_blocked' => false, 'actor_id' => $this->doctor->id]);
        $this->ledger->record($this->client, 'wallet_purchase_principal', BalanceType::WalletPrincipal, -60, 0, 'Produs', 'wallet_purchase', $old->id);
        $this->ledger->record($this->client, 'wallet_product_bonus_spend', BalanceType::WalletProductBonus, -30, 0, 'Produs', 'wallet_purchase', $old->id);
        (new BonusRuleUpgrade)->run();

        $this->ledger->deleteTreatment($old, 'introdus greșit', $this->doctor);
        $b = $this->ledger->balances($this->client);
        $this->assertSame([300.0, 600.0, 200.0], [$b['principal'], $b['bonus'], $b['product_bonus']]);
    }
}
