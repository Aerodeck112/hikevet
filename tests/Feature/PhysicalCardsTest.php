<?php

namespace Tests\Feature;

use App\Enums\GiftCardStatus;
use App\Enums\Role;
use App\Enums\SubscriptionCardStatus;
use App\Filament\Resources\GiftCards\Pages\ListGiftCards;
use App\Filament\Resources\GiftCards\Pages\ViewGiftCard;
use App\Filament\Resources\SubscriptionCards\Pages\ListSubscriptionCards;
use App\Filament\Resources\SubscriptionCards\Pages\ViewSubscriptionCard;
use App\Models\AuditLog;
use App\Models\GiftCard;
use App\Models\SubscriptionCard;
use App\Models\User;
use App\Services\Cards\CardDesk;
use App\Support\CardSerial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Cardurile cadou si cardurile de abonament tiparite, cu operatiunile de la receptie. */
class PhysicalCardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
    }

    private function gift(int $n): GiftCard
    {
        return GiftCard::query()->where('serial', CardSerial::make(CardSerial::GIFT_PREFIX, $n))->sole();
    }

    private function subscription(int $n): SubscriptionCard
    {
        return SubscriptionCard::query()->where('serial', CardSerial::make(CardSerial::SUBSCRIPTION_PREFIX, $n))->sole();
    }

    public function test_the_printed_serials_exist_as_available_cards(): void
    {
        $this->assertSame(20, GiftCard::query()->where('status', 'disponibil')->count());
        $this->assertSame(20, SubscriptionCard::query()->where('status', 'disponibil')->count());
        $this->assertSame('HKV-C-000020', GiftCard::query()->max('serial'));
        $this->assertSame('HKV-A-000001', SubscriptionCard::query()->min('serial'));
    }

    public function test_scanner_input_is_matched_with_or_without_dashes(): void
    {
        foreach (['HKV-C-000007', 'hkv-c-000007', 'HKVC000007', ' HKV-C-000007 '] as $input) {
            $this->assertSame('HKV-C-000007', CardSerial::whereExact(GiftCard::query(), $input)->value('serial'), $input);
        }
        $this->assertNull(CardSerial::whereExact(GiftCard::query(), 'HKV-A-000007')->value('serial'));
    }

    public function test_reception_activates_a_gift_card_and_pays_with_it_until_it_is_spent(): void
    {
        $reception = $this->staff(Role::Reception);
        $client = $this->client();
        $this->actingAs($reception);

        Livewire::test(ViewGiftCard::class, ['record' => $this->gift(3)->id])
            ->assertActionHidden('cancel')
            ->callAction('activate', ['value' => 150, 'user_id' => $client->id, 'note' => 'Cumpărat la recepție'])->assertHasNoActionErrors();
        $card = $this->gift(3);
        $this->assertSame(GiftCardStatus::Active, $card->status);
        $this->assertSame('150.00', $card->balance);
        $this->assertSame($client->id, $card->user_id);

        Livewire::test(ViewGiftCard::class, ['record' => $card->id])->callAction('redeem', ['amount' => 100, 'note' => 'Consultație'])->assertHasNoActionErrors();
        $this->assertSame('50.00', $card->refresh()->balance);

        // Peste sold: formularul nu accepta, iar serviciul refuza si el.
        Livewire::test(ViewGiftCard::class, ['record' => $card->id])->callAction('redeem', ['amount' => 60])->assertHasActionErrors(['amount']);
        $this->expectsDomainError(fn () => app(CardDesk::class)->redeemGift($card, 60, null, $reception));

        Livewire::test(ViewGiftCard::class, ['record' => $card->id])->callAction('redeem', ['amount' => 50])->assertHasNoActionErrors();
        $card->refresh();
        $this->assertSame(GiftCardStatus::Spent, $card->status);
        $this->assertSame('0.00', $card->balance);
        $this->assertSame(['folosire', 'folosire', 'activare'], $card->movements()->pluck('type')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'gift_card.redeemed', 'client_id' => $client->id]);

        $this->get('/admin/gift-cards/'.$card->id)->assertOk()->assertSee('HKV-C-000003')->assertSee('Folosit integral')->assertSee('Consultație');
        $this->expectsDomainError(fn () => app(CardDesk::class)->activateGift($card, 10, null, null, $reception));
    }

    public function test_doctor_can_cancel_a_gift_card_and_the_balance_is_cleared(): void
    {
        $doctor = $this->staff(Role::Doctor);
        $card = app(CardDesk::class)->activateGift($this->gift(5), 200, null, null, $doctor);
        $this->actingAs($doctor);

        Livewire::test(ViewGiftCard::class, ['record' => $card->id])->callAction('cancel', ['reason' => 'Card pierdut'])->assertHasNoActionErrors();
        $card->refresh();
        $this->assertSame(GiftCardStatus::Cancelled, $card->status);
        $this->assertSame('0.00', $card->balance);
        $this->assertSame('-200.00', $card->movements()->first()->amount);
        $this->expectsDomainError(fn () => app(CardDesk::class)->redeemGift($card, 1, null, $doctor));
    }

    public function test_subscription_card_is_given_for_one_contract_only(): void
    {
        $this->postJson('/abonamente/contract', $this->contractData())->assertOk();
        $contract = User::query()->where('email', 'popescu.test@example.com')->sole()->contracts()->sole();
        $reception = $this->staff(Role::Reception);
        $this->actingAs($reception);

        Livewire::test(ViewSubscriptionCard::class, ['record' => $this->subscription(1)->id])
            ->callAction('assign', ['contract_id' => $contract->id])->assertHasNoActionErrors();
        $card = $this->subscription(1);
        $this->assertSame(SubscriptionCardStatus::Assigned, $card->status);
        $this->assertSame($contract->id, $card->contract_id);
        $this->assertSame('HKV-A-000001', $contract->card->serial);

        $this->expectsDomainError(fn () => app(CardDesk::class)->assignSubscription($this->subscription(2), $contract, $reception));

        $this->get('/admin/subscription-cards/'.$card->id)->assertOk()->assertSee($contract->number)->assertSee('Rex')->assertSee('Popescu Test');
        $this->get('/admin/contracts')->assertOk()->assertSee('card HKV-A-000001');

        // Card pierdut: se anuleaza, iar clientul primeste altul pentru acelasi contract.
        Livewire::test(ViewSubscriptionCard::class, ['record' => $card->id])->callAction('cancel', ['reason' => 'Pierdut'])->assertHasNoActionErrors();
        app(CardDesk::class)->assignSubscription($this->subscription(2), $contract->refresh(), $reception);
        $this->assertSame('HKV-A-000002', $contract->refresh()->card->serial);
        $this->assertSame(3, AuditLog::query()->where('action', 'like', 'subscription_card.%')->count());
    }

    public function test_scan_opens_the_card_and_unknown_serials_are_reported(): void
    {
        $this->actingAs($this->staff(Role::Reception));

        Livewire::test(ListGiftCards::class)->callAction('scan', ['serial' => 'HKV-C-000012'])
            ->assertRedirect('/admin/gift-cards/'.$this->gift(12)->id);
        Livewire::test(ListSubscriptionCards::class)->callAction('scan', ['serial' => 'HKV-A-000099'])
            ->assertNoRedirect()->assertNotified('Nu există niciun card cu seria HKV-A-000099.');
        Livewire::test(ListGiftCards::class)->assertActionHidden('addSerials');
    }

    public function test_admin_adds_serials_after_new_cards_are_printed(): void
    {
        $this->actingAs($this->staff(Role::Admin));

        Livewire::test(ListGiftCards::class)->callAction('addSerials', ['count' => 5])->assertHasNoActionErrors();
        $this->assertSame(25, GiftCard::query()->count());
        $this->assertSame('HKV-C-000025', GiftCard::query()->max('serial'));
        $this->assertSame(20, SubscriptionCard::query()->count());
    }

    public function test_card_screens_follow_roles(): void
    {
        $this->actingAs($this->staff(Role::Reception))->get('/admin/gift-cards')->assertOk()->assertSee('HKV-C-000001');
        $this->actingAs($this->staff(Role::Reception))->get('/admin/subscription-cards')->assertOk()->assertSee('HKV-A-000001');
        $this->actingAs($this->staff(Role::Editor))->get('/admin/gift-cards')->assertForbidden();
        $this->actingAs($this->staff(Role::Editor))->get('/admin/subscription-cards')->assertForbidden();
    }

    private function expectsDomainError(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Operațiunea trebuia refuzată.');
        } catch (\DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
