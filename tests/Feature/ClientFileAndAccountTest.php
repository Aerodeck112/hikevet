<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\User;
use App\Models\WalletTopupRequest;
use App\Services\Subscriptions\SubscriptionActivation;
use App\Services\Wallet\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Fisa clientului din admin (abonamente si Wallet), ghidul personalului si contul clientului de pe site. */
class ClientFileAndAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->postJson('/abonamente/contract', $this->contractData())->assertOk();
        $this->client = User::query()->where('email', 'popescu.test@example.com')->sole();
    }

    public function test_awaiting_contract_card_confirms_payment_with_the_contract_preselected(): void
    {
        $reception = $this->staff(Role::Reception);
        $contract = $this->client->contracts()->sole();

        $this->actingAs($reception)->get('/admin/clients/'.$this->client->id)->assertOk()
            ->assertSee('Așteaptă plata la clinică')->assertSee('Confirmă plata')->assertSee('Fără abonament activ')
            ->assertSee('Cum lucrez cu abonamentele și Wallet-ul?');

        Livewire::actingAs($reception)->test(ViewClient::class, ['record' => $this->client->id])
            ->mountAction('validatePayment', ['contract' => $contract->id])
            ->assertActionDataSet(['contract_id' => $contract->id])
            ->setActionData(['months' => 1])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('active', $contract->refresh()->status->value);
        $this->assertGreaterThan(0, app(WalletLedger::class)->points($this->client));
    }

    public function test_cards_open_services_and_wallet_actions_prefilled(): void
    {
        $doctor = $this->staff(Role::Doctor);
        $contract = $this->client->contracts()->sole();
        app(SubscriptionActivation::class)->validatePayment($contract, 1, $doctor);
        $request = WalletTopupRequest::create(['user_id' => $this->client->id, 'amount' => 150]);

        $page = $this->actingAs($doctor)->get('/admin/clients/'.$this->client->id)->assertOk()
            ->assertSee('Abonament activ')->assertSee('puncte disponibile')->assertSee('Am încasat, alimentează')
            ->assertSee('Serviciu pentru '.$contract->pet_name)->getContent();
        $this->assertMatchesRegularExpression('/mountAction\(&quot;treatment&quot;, \{.{0,30}pet.{0,30}'.$contract->pet_id.'/', $page);

        Livewire::actingAs($doctor)->test(ViewClient::class, ['record' => $this->client->id])
            ->mountAction('treatment', ['pet' => $contract->pet_id])
            ->assertActionDataSet(['pet_id' => $contract->pet_id]);

        Livewire::actingAs($doctor)->test(ViewClient::class, ['record' => $this->client->id])
            ->mountAction('deposit', ['request' => $request->id])
            ->assertActionDataSet(['request_id' => $request->id, 'amount' => 150.0])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('confirmed', $request->refresh()->status);
        $this->assertSame(150.0, app(WalletLedger::class)->balances($this->client)['principal']);
    }

    public function test_staff_guide_is_available_to_clinic_staff_only(): void
    {
        $this->actingAs($this->staff(Role::Reception))->get('/admin/ghid-abonamente-wallet')->assertOk()
            ->assertSee('Trei lucruri de ținut minte')->assertSee('120 × 6 = 720 de puncte')->assertSee('Cine ce poate face');
        $this->actingAs($this->staff(Role::Editor))->get('/admin/ghid-abonamente-wallet')->assertForbidden();
    }

    public function test_client_account_shows_tabs_todo_balances_and_pet_booking_link(): void
    {
        $html = $this->actingAs($this->client)->get('/panou-cont')->assertOk()
            ->assertSee('Animalele mele')->assertSee('Abonamente')->assertSee('Istoric')->assertSee('Profil')
            ->assertSee('De făcut')->assertSee('așteaptă plata')->assertSee('Puncte de abonament')
            ->getContent();
        $pet = $this->client->pets()->sole();
        $this->assertStringContainsString('/programare?animal='.urlencode($pet->name), $html);

        // Formularul de programare primeste animalul din cont.
        $this->get('/programare?animal='.urlencode($pet->name).'&specie='.urlencode('Câine'))->assertOk()
            ->assertSee('\u0022pet\u0022:\u0022'.$pet->name.'\u0022', false);

        app(SubscriptionActivation::class)->validatePayment($this->client->contracts()->sole(), 1, $this->staff());
        $this->actingAs($this->client)->get('/panou-cont')->assertOk()->assertSee('Abonament activ')->assertSee('Ai folosit 0 din');
    }

    public function test_account_is_translated(): void
    {
        $this->actingAs($this->client)->get('/en/panou-cont')->assertOk()->assertSee('My pets')->assertSee('Subscription points')->assertSee('To do');
        $this->actingAs($this->client)->get('/hu/panou-cont')->assertOk()->assertSee('Előfizetési pontok')->assertSee('Teendők');
    }
}
