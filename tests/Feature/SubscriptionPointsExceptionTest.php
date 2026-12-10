<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Treatment;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionActivation;
use App\Services\Wallet\WalletLedger;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Produse si exceptii scazute din punctele de abonament (de exemplu, o deparazitare ramasa), cu data serviciului. */
class SubscriptionPointsExceptionTest extends TestCase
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
        $this->doctor = $this->staff(Role::Doctor);
        $this->postJson('/abonamente/contract', $this->contractData())->assertOk();
        $this->client = User::query()->where('email', 'popescu.test@example.com')->sole();
        app(SubscriptionActivation::class)->validatePayment(Contract::query()->sole(), 1, $this->doctor);
    }

    public function test_a_deworming_is_still_refused_as_an_included_service_but_accepted_as_an_exception_with_a_reason_and_date(): void
    {
        $pet = $this->client->pets()->sole();
        $before = $this->ledger->points($this->client);

        try {
            $this->ledger->consumeSubscriptionService($this->client, 'Deparazitare internă', 40, $this->doctor, $pet);
            $this->fail('Ca serviciu inclus, deparazitarea trebuie refuzată.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Produs sau excepție', $e->getMessage());
        }

        Carbon::setTestNow('2026-12-10 10:00');
        $t = $this->ledger->consumeSubscriptionService($this->client, 'Deparazitare internă', 40, $this->doctor, $pet, 0, '',
            Carbon::parse('2026-11-18'), 'Rămasă din noiembrie, clientul a cerut s-o scădem din puncte');

        $this->assertSame($before - 40, $this->ledger->points($this->client));
        $this->assertSame('2026-11-18', $t->performed_on->toDateString());
        $this->assertSame('2026-12-10', $t->created_at->toDateString(), 'Momentul înregistrării rămâne cel real.');
        $this->assertSame('Rămasă din noiembrie, clientul a cerut s-o scădem din puncte', $t->exception_reason);
        $tx = $this->client->walletTransactions()->latest('id')->first();
        $this->assertStringContainsString('Efectuat la 18.11.2026', $tx->note);
        $this->assertStringContainsString('Produs sau excepție aprobată de '.$this->doctor->name, $tx->note);
        $this->assertTrue(AuditLog::query()->where('action', 'treatment.exception')->exists());

        // Stergerea (cu restituire) merge la fel ca la orice serviciu din abonament.
        $this->ledger->deleteTreatment($t, 'Trecută din greșeală', $this->doctor);
        $this->assertSame($before, $this->ledger->points($this->client));
    }

    public function test_exceptions_need_permission_enough_points_and_a_date_that_is_not_in_the_future(): void
    {
        $pet = $this->client->pets()->sole();
        $reception = $this->staff(Role::Reception);
        $points = $this->ledger->points($this->client);

        $cases = [
            fn () => $this->ledger->consumeSubscriptionService($this->client, 'Pipetă antiparazitară', 30, $reception, $pet, 0, '', null, 'Motiv'),
            fn () => $this->ledger->consumeSubscriptionService($this->client, 'Pipetă antiparazitară', $points + 1, $this->doctor, $pet, 0, '', null, 'Motiv'),
            fn () => $this->ledger->consumeSubscriptionService($this->client, 'Consultație', 10, $this->doctor, $pet, 0, '', now()->addDay()),
        ];
        foreach ($cases as $i => $case) {
            try {
                $case();
                $this->fail("Cazul $i trebuia refuzat.");
            } catch (DomainException) {
                $this->assertSame($points, $this->ledger->points($this->client));
            }
        }
        $this->assertSame(0, Treatment::query()->count());
    }

    public function test_doctor_records_a_product_with_its_own_points_from_the_client_file(): void
    {
        $pet = $this->client->pets()->sole();
        $before = $this->ledger->points($this->client);

        Livewire::actingAs($this->doctor)->test(ViewClient::class, ['record' => $this->client->id])
            ->mountAction('treatment', ['pet' => $pet->id])
            ->setActionData(['kind' => 'extra', 'name' => 'Deparazitare externă (pipetă)', 'points' => 25, 'performed_on' => '2026-11-20',
                'exception_reason' => 'Rămasă din noiembrie'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $t = Treatment::query()->sole();
        $this->assertSame(25, (int) $t->points_used);
        $this->assertSame('2026-11-20', $t->performed_on->toDateString());
        $this->assertSame($before - 25, $this->ledger->points($this->client));

        $this->actingAs($this->doctor)->get('/admin/clients/'.$this->client->id)->assertOk()
            ->assertSee('Efectuat la 20.11.2026')->assertSee('produs sau excepție')->assertSee('Motiv: Rămasă din noiembrie');
        $this->actingAs($this->client)->get('/panou-cont')->assertOk()->assertSee('20.11.2026');

        // Fara motiv, exceptia nu se salveaza.
        Livewire::actingAs($this->doctor)->test(ViewClient::class, ['record' => $this->client->id])
            ->mountAction('treatment', ['pet' => $pet->id])
            ->setActionData(['kind' => 'extra', 'name' => 'Pipetă', 'points' => 5, 'performed_on' => '2026-11-20', 'exception_reason' => ''])
            ->callMountedAction()
            ->assertHasActionErrors(['exception_reason' => 'required']);

    }
}
