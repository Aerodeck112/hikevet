<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Flow\FinancialStatus;
use App\Enums\Flow\RoomStatus;
use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Flow\VisitStatus;
use App\Enums\FlowStatus;
use App\Enums\Role;
use App\Filament\Pages\ClinicFlowPage;
use App\Filament\Pages\ClinicFlowSettingsPage;
use App\Filament\Resources\ClinicTasks\Pages\ListClinicTasks;
use App\Filament\Resources\Rooms\RoomResource;
use App\Filament\Resources\TaskTemplates\TaskTemplateResource;
use App\Models\Appointment;
use App\Models\ClinicTask;
use App\Models\Room;
use App\Models\StaffAlert;
use App\Models\StaffDevice;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\Visit;
use App\Services\Flow\Alerts\AlertEngine;
use App\Services\Flow\FlowException;
use App\Services\Flow\StaffAccess;
use App\Services\Flow\TaskBoard;
use App\Services\Flow\VisitFlow;
use App\Services\Medical\ReceptionFlow;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** HiKeVet Flow, etapa 1: testele obligatorii din specificatie. Toate numele si datele sunt fictive. */
class ClinicFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $reception;

    private User $lorena;

    private User $tamas;

    private TeamMember $member;

    private Room $cabinet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->travelTo('2026-12-28 14:30:00');
        $this->doctor = $this->staff(Role::Doctor);
        $this->reception = $this->staff(Role::Reception);
        $this->lorena = $this->staff(Role::Assistant);
        $this->tamas = $this->staff(Role::Assistant);
        $this->member = TeamMember::create(['slug' => 'dr-test', 'name' => 'Dr. Test Fictiv', 'user_id' => $this->doctor->id]);
        $this->cabinet = Room::create(['name' => 'Cabinet A', 'kind' => 'cabinet']);
    }

    private function flow(): VisitFlow
    {
        return app(VisitFlow::class);
    }

    private function board(): TaskBoard
    {
        return app(TaskBoard::class);
    }

    private function appointment(string $pet = 'Bruno'): Appointment
    {
        return Appointment::forceCreate(['code' => 'HV-'.Str::upper(Str::random(8)), 'team_member_id' => $this->member->id, 'starts_at' => now(),
            'ends_at' => now()->addMinutes(30), 'status' => AppointmentStatus::Confirmed, 'client_name' => 'Proprietar Fictiv', 'client_phone' => '0700000000',
            'pet_name' => $pet, 'manage_token' => Str::random(48)]);
    }

    public function test_full_circuit_keeps_one_visit_without_duplicates(): void
    {
        $appointment = $this->appointment();
        $visit = $this->flow()->arrive($appointment, $this->reception);
        $this->assertSame($visit->id, $this->flow()->arrive($appointment, $this->reception)->id, 'Al doilea click nu creează altă vizită.');
        $this->assertSame(FlowStatus::Waiting, $appointment->refresh()->flow_status);

        $this->flow()->call($visit, $this->cabinet, $this->member, $this->doctor);
        $this->assertSame(RoomStatus::Occupied, $this->cabinet->refresh()->status);
        $this->flow()->setStatus($visit->refresh(), VisitStatus::Investigations, $this->doctor);

        $task = $this->board()->create(['visit_id' => $visit->id, 'title' => 'Hemoleucogramă', 'eligible_role' => 'medical', 'requires_validation' => true,
            'checklist' => [['label' => 'Probă etichetată', 'required' => true]]], $this->doctor);
        $this->board()->claim($task, $this->lorena);
        $this->board()->start($task->refresh(), $this->lorena);
        $this->travel(4)->minutes();
        $this->board()->complete($task->refresh(), $this->lorena, ['proba_etichetata' => '1']);
        $this->assertSame('validare', $visit->refresh()->stage());
        $this->board()->validate($task->refresh(), $this->doctor);

        $this->flow()->closeClinical($visit->refresh(), $this->doctor);
        $this->assertSame(FinancialStatus::ToCollect, $visit->refresh()->financial_status);
        $this->assertSame(RoomStatus::Cleaning, $this->cabinet->refresh()->status, 'Cabinetul trece în curățare după ieșirea pacientului.');
        $this->assertTrue(StaffAlert::where('user_id', $this->reception->id)->where('kind', 'to_collect')->exists());
        $this->assertSame(FlowStatus::ToCollect, $appointment->refresh()->flow_status);

        $this->flow()->close($visit->refresh(), $this->reception, 'incasat');
        $this->assertSame(FinancialStatus::Paid, $visit->refresh()->financial_status);
        $this->assertSame(FlowStatus::Done, $appointment->refresh()->flow_status);
        $this->assertSame(AppointmentStatus::Completed, $appointment->status);
        $this->assertSame(1, Visit::count());
        $this->assertSame(1, ClinicTask::where('kind', 'medical')->count());
        $this->assertSame(['arrived', 'location', 'status', 'status', 'status', 'finance', 'location', 'finance', 'closed'], $visit->events()->pluck('kind')->all());
    }

    public function test_urgent_task_repeats_escalates_and_only_one_person_can_claim(): void
    {
        $visit = $this->flow()->walkIn(['pet_name' => 'Max', 'priority' => 'urgenta', 'team_member_id' => $this->member->id], $this->reception);
        $task = ClinicTask::where('visit_id', $visit->id)->firstOrFail();
        $this->assertSame(TaskPriority::Urgent, $task->priority);
        $medical = [$this->doctor->id, $this->lorena->id, $this->tamas->id];
        $this->assertEqualsCanonicalizing($medical, StaffAlert::where('clinic_task_id', $task->id)->where('round', 1)->pluck('user_id')->all());
        $this->assertFalse(StaffAlert::where('clinic_task_id', $task->id)->where('user_id', $this->reception->id)->exists(), 'Urgența sună la personalul medical.');

        StaffAlert::query()->update(['seen_at' => now()]); // vazut nu inseamna preluat
        $this->travel(30)->seconds();
        app(AlertEngine::class)->tick();
        $this->assertSame(3, StaffAlert::where('clinic_task_id', $task->id)->where('round', 2)->count(), 'La 30 s alerta se repetă.');
        $this->assertNull($task->refresh()->escalated_at);
        $this->travel(30)->seconds();
        app(AlertEngine::class)->tick();
        $this->assertNotNull($task->refresh()->escalated_at, 'La 1 minut medicul este alertat.');
        $this->assertTrue(StaffAlert::where('clinic_task_id', $task->id)->where('kind', 'escalation')->where('user_id', $this->doctor->id)->exists());

        $this->travel(10)->seconds();
        $this->board()->claim($task, $this->lorena);
        try {
            $this->board()->claim(ClinicTask::find($task->id), $this->tamas);
            $this->fail('A doua preluare trebuia respinsă.');
        } catch (FlowException $e) {
            $this->assertStringContainsString($this->lorena->name, $e->getMessage());
        }
        $this->assertSame($this->lorena->id, $task->refresh()->assignee_id);
        $this->assertTrue($task->events()->where('kind', 'claim_rejected')->where('user_id', $this->tamas->id)->exists());

        $before = StaffAlert::count();
        $this->travel(40)->seconds();
        app(AlertEngine::class)->tick();
        $this->assertSame($before, StaffAlert::count(), 'După preluare repetările de preluare se opresc.');

        // Neînceputa la timp: alerta se reia catre responsabil si medic.
        $this->travel(2)->minutes();
        app(AlertEngine::class)->tick();
        $overdue = StaffAlert::where('clinic_task_id', $task->id)->where('kind', 'overdue')->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing([$this->lorena->id, $this->doctor->id], $overdue);
        $this->assertSame('incepere', $task->refresh()->overdue_alerted);
    }

    public function test_mandatory_tasks_block_clinical_close_unless_justified_override(): void
    {
        $visit = $this->flow()->arrive($this->appointment(), $this->reception);
        $this->flow()->call($visit, null, null, $this->doctor);
        $this->board()->create(['visit_id' => $visit->id, 'title' => 'Biochimie'], $this->doctor);
        $this->board()->create(['visit_id' => $visit->id, 'title' => 'Sună furnizorul', 'kind' => 'administrativ'], $this->doctor);
        try {
            $this->flow()->closeClinical($visit->refresh(), $this->doctor);
            $this->fail('Trebuia blocată.');
        } catch (FlowException $e) {
            $this->assertSame(['Biochimie – De preluat'], $e->details, 'Sarcina administrativă nu blochează.');
        }
        $this->flow()->closeClinical($visit->refresh(), $this->doctor, 'Proprietarul revine mâine pentru recoltare');
        $this->assertSame('Proprietarul revine mâine pentru recoltare', $visit->refresh()->clinical_override);
        $this->assertTrue($visit->events()->where('kind', 'override')->where('user_id', $this->doctor->id)->exists());
    }

    public function test_return_for_correction_keeps_every_version_and_transfer_is_traced(): void
    {
        $visit = $this->flow()->arrive($this->appointment(), $this->reception);
        $task = $this->board()->create(['visit_id' => $visit->id, 'title' => 'Monitorizare parametri', 'requires_validation' => true,
            'checklist' => [['label' => 'Temperatură', 'type' => 'number', 'unit' => '°C', 'required' => true]]], $this->doctor);
        $this->board()->claim($task, $this->lorena);
        try {
            $this->board()->complete($task->refresh(), $this->lorena, []);
            $this->fail('Temperatura e obligatorie.');
        } catch (FlowException $e) {
            $this->assertSame(['Temperatură'], $e->details);
        }
        $this->board()->complete($task->refresh(), $this->lorena, ['temperatura' => '39,9']);
        $this->board()->returnForCorrection($task->refresh(), $this->doctor, 'Măsurați din nou, valoare neobișnuită');
        $this->assertSame(TaskStatus::Returned, $task->refresh()->status);
        $this->assertTrue(StaffAlert::where('user_id', $this->lorena->id)->where('kind', 'returned')->exists());
        $this->board()->complete($task->refresh(), $this->lorena, ['temperatura' => '38.4']);
        $this->assertSame(2, $task->refresh()->version);
        $versions = $task->events()->where('kind', 'done')->get()->map(fn ($e) => [$e->data['version'], $e->data['results']['temperatura']])->all();
        $this->assertSame([[1, '39,9'], [2, '38.4']], $versions);

        $other = $this->board()->create(['visit_id' => $visit->id, 'title' => 'Pregătire radiologie'], $this->doctor);
        $this->board()->claim($other, $this->lorena);
        $this->board()->transfer($other->refresh(), $this->lorena, $this->tamas, 'Plec la urgență');
        $this->assertSame($this->tamas->id, $other->refresh()->assignee_id);
        $event = $other->events()->where('kind', 'transferred')->first();
        $this->assertSame(['Plec la urgență', $this->lorena->name, $this->tamas->name], [$event->note, $event->data['from'], $event->data['to']]);
        try {
            $this->board()->transfer($other->refresh(), $this->tamas, null, '');
            $this->fail('Transferul fără motiv trebuia respins.');
        } catch (FlowException) {
        }
    }

    public function test_finance_exceptions_need_a_reason_and_never_mark_paid(): void
    {
        $visit = $this->flow()->arrive($this->appointment(), $this->reception);
        $this->board()->create(['visit_id' => $visit->id, 'title' => 'Ecografie'], $this->doctor);
        try {
            $this->flow()->close($visit, $this->reception, 'incasat');
            $this->fail('Nu se încasează înainte de încheierea medicală.');
        } catch (FlowException) {
        }
        try {
            $this->flow()->close($visit, $this->reception, 'plecat');
            $this->fail('Excepția cere motiv.');
        } catch (FlowException) {
        }
        $this->flow()->close($visit, $this->reception, 'plecat', 'A plecat înainte de ecografie');
        $visit->refresh();
        $this->assertSame([FinancialStatus::Exception, 'plecat'], [$visit->financial_status, $visit->finance_exception]);
        $this->assertSame(TaskStatus::Cancelled, ClinicTask::first()->status);
    }

    public function test_cleaning_recurring_tasks_and_legacy_reception_board(): void
    {
        $visit = $this->flow()->arrive($this->appointment(), $this->reception);
        $this->flow()->call($visit, $this->cabinet, null, $this->doctor);
        $ati = Room::create(['name' => 'ATI', 'kind' => 'ati']);
        $this->flow()->moveTo($visit->refresh(), $ati, $this->doctor, 'Internare');
        $this->assertSame(RoomStatus::Cleaning, $this->cabinet->refresh()->status);
        $cleaning = ClinicTask::where('kind', 'curatare')->firstOrFail();
        $this->board()->claim($cleaning, $this->tamas);
        $this->board()->complete($cleaning->refresh(), $this->tamas);
        $this->assertSame(RoomStatus::Free, $this->cabinet->refresh()->status, 'După confirmarea curățeniei cabinetul e disponibil.');

        $monitor = $this->board()->create(['visit_id' => $visit->id, 'title' => 'Monitorizare ATI', 'repeat_every_minutes' => 60], $this->doctor);
        $this->board()->claim($monitor, $this->lorena);
        $this->board()->complete($monitor->refresh(), $this->lorena);
        $next = ClinicTask::where('series_id', $monitor->id)->where('id', '>', $monitor->id)->firstOrFail();
        $this->assertSame(TaskPriority::Scheduled, $next->priority);
        $this->assertSame('15:30', $next->scheduled_at->format('H:i'));
        $this->assertFalse(StaffAlert::where('clinic_task_id', $next->id)->exists(), 'Sarcina programată nu sună înainte de termen.');
        $this->travelTo('2026-12-28 15:30:05');
        app(AlertEngine::class)->tick();
        $this->assertTrue(StaffAlert::where('clinic_task_id', $next->id)->exists(), 'La termen începe să sune.');

        // Panoul vechi „Flux recepție”: sosirea creeaza vizita; fara sarcini medicale, „Finalizat” inchide ca inainte.
        $legacy = $this->appointment('Toto');
        app(ReceptionFlow::class)->move($legacy, FlowStatus::Waiting, $this->reception);
        $this->assertNotNull($legacy->visit()->first());
        app(ReceptionFlow::class)->move($legacy->refresh(), FlowStatus::Done, $this->reception);
        $this->assertSame(FinancialStatus::Paid, $legacy->visit()->first()->financial_status);
        $this->assertSame(FlowStatus::Done, $legacy->refresh()->flow_status);
    }

    public function test_staff_phone_needs_pairing_pin_and_follows_rights(): void
    {
        $this->get('/flux')->assertOk()->assertSee('Activează telefonul');
        $this->getJson('/flux/stare')->assertStatus(401);
        $code = app(StaffAccess::class)->pairingCode($this->doctor);
        $this->post('/flux/activare', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/flux/activare', ['code' => $code, 'name' => 'Telefon 1'])->assertRedirect(url('/flux'));
        $device = StaffDevice::firstOrFail();
        $token = Str::random(64);
        $device->forceFill(['token_hash' => hash('sha256', $token)])->save();
        $h = [StaffAccess::HEADER => $token];

        $access = app(StaffAccess::class);
        $this->assertNotNull(StaffAccess::pinError('1234'));
        $this->assertNotNull(StaffAccess::pinError('7777'));
        $access->setPin($this->lorena, '4826');
        $access->setPin($this->tamas, '5931');

        $locked = $this->getJson('/flux/stare', $h)->assertOk()->json();
        $this->assertTrue($locked['locked']);
        $this->assertEqualsCanonicalizing([$this->lorena->id, $this->tamas->id], array_column($locked['roster'], 'id'));
        $this->postJson('/flux/sarcini', ['title' => 'x'], $h)->assertStatus(423);

        // Urgenta apare si pe ecranul blocat, fara date despre pacient.
        $this->flow()->walkIn(['pet_name' => 'Pacient Secret', 'client_name' => 'Proprietar Secret', 'priority' => 'urgenta'], $this->reception);
        $lockedJson = $this->getJson('/flux/stare', $h)->assertOk();
        $this->assertCount(1, $lockedJson->json('urgent'));
        $this->assertStringNotContainsString('Secret', $lockedJson->getContent());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/flux/pin', ['user_id' => $this->tamas->id, 'pin' => '0000'], $h)->assertStatus(422);
        }
        $this->postJson('/flux/pin', ['user_id' => $this->tamas->id, 'pin' => '5931'], $h)->assertStatus(422);
        $this->assertNotNull($this->tamas->refresh()->pin_locked_until, 'După 5 încercări greșite contul se blochează.');

        $state = $this->postJson('/flux/pin', ['user_id' => $this->lorena->id, 'pin' => '4826'], $h)->assertOk()->json();
        $this->assertFalse($state['locked']);
        $this->assertSame($this->lorena->id, $state['me']['id']);
        $this->assertFalse($state['me']['can']['validate'], 'Asistentul nu validează.');
        $urgent = collect($state['open'])->firstWhere('priority', 'urgenta');
        $this->assertTrue($urgent['can']['claim']);
        $this->postJson('/flux/sarcini/'.$urgent['id'].'/preia', [], $h)->assertOk();
        $this->assertSame($this->lorena->id, ClinicTask::find($urgent['id'])->assignee_id);
        $this->postJson('/flux/vizite/'.ClinicTask::find($urgent['id'])->visit_id.'/incheie', [], $h)->assertStatus(422);

        // PIN-ul nu functioneaza fara telefon activat; telefonul se blocheaza singur dupa inactivitate.
        $this->postJson('/flux/pin', ['user_id' => $this->lorena->id, 'pin' => '4826'])->assertStatus(401);
        $this->travel($access->autoLockSeconds() + 5)->seconds();
        $this->assertTrue($this->getJson('/flux/stare', $h)->json('locked'));
    }

    public function test_admin_flow_pages_render_for_staff(): void
    {
        $visit = $this->flow()->arrive($this->appointment(), $this->reception);
        $this->board()->create(['visit_id' => $visit->id, 'title' => 'Radiografie torace'], $this->doctor);
        $admin = $this->staff(Role::Admin);
        Livewire::actingAs($this->reception)->test(ClinicFlowPage::class)->assertOk()->assertSee('Bruno')->assertSee('Radiografie torace')
            ->call('roomStatus', $this->cabinet->id, 'rezervat')
            ->callAction(TestAction::make('callVisit')->arguments(['visit' => $visit->id]), data: ['room_id' => $this->cabinet->id])
            ->assertHasNoActionErrors();
        $this->assertSame(VisitStatus::Consultation, $visit->refresh()->status);
        $this->assertSame($this->cabinet->id, $visit->room_id);
        $this->assertSame(RoomStatus::Occupied, $this->cabinet->refresh()->status, 'Chemarea în cabinet ocupă încăperea rezervată.');
        Livewire::actingAs($this->doctor)->test(ListClinicTasks::class)->assertOk()->assertSee('Radiografie torace');
        Livewire::actingAs($admin)->test(ClinicFlowSettingsPage::class)->assertOk()->call('pair')->assertSet('pairingCode', fn ($c) => strlen((string) $c) === 6);
        $this->actingAs($this->lorena)->get(ClinicFlowSettingsPage::getUrl())->assertForbidden();
        $this->actingAs($admin)->get(RoomResource::getUrl())->assertOk();
        $this->actingAs($admin)->get(TaskTemplateResource::getUrl())->assertOk();
    }
}
