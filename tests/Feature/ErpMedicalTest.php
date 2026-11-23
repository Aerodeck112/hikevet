<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\FlowStatus;
use App\Enums\Role;
use App\Filament\Pages\ReceptionFlowPage;
use App\Filament\Resources\Consultations\Pages\CreateConsultation;
use App\Filament\Resources\Consultations\Pages\EditConsultation;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\Pet;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\Import\SoftVetImporter;
use App\Services\Medical\MedicalRecords;
use App\Services\Medical\ReceptionFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** ERP, modulul 1: fisa pacientului, consultatii, flux receptie, import SoftVet. Toate datele sunt fictive. */
class ErpMedicalTest extends TestCase
{
    use RefreshDatabase;

    private TeamMember $doctor;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->travelTo('2026-11-23 09:00:00');
        $this->doctor = TeamMember::create(['slug' => 'dr-fictiv', 'name' => 'Dr. Ana Fictiv']);
        $this->dir = sys_get_temp_dir().'/hv-softvet-'.Str::random(8);
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function csv(string $kind, array $header, array $rows): void
    {
        $h = fopen($this->dir."/export_{$kind}_00000000-0000-0000-0000-000000000000.csv", 'w');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $header, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($h, $row, ',', '"', '');
        }
        fclose($h);
    }

    /** Un export SoftVet in miniatura, cu aceleasi coloane ca cel real si cu valori „murdare” tipice. */
    private function fixtures(): void
    {
        $this->csv('proprietari', ['uidp', 'nume', 'telefon', 'email', 'adresa', 'oras'], [
            ['own-1', 'Ion Exemplu', '0700 000 001', 'ion@example.test', '', 'Targu Mures'],
            ['own-2', 'Maria Proba', '0700000002', '', 'Str. Fictivă 1', ''],
            ['own-3', 'Dublura Email', '0700000003', 'ION@example.test', '', ''],
            ['own-4', 'Email Stricat', '0700000004', 'nu-e-email', '', ''],
        ]);
        $animalHeader = ['id_animal', 'uida', 'uidp', 'nume_animal', 'rasa', 'specie', 'sex', 'culoare', 'sange', 'varsta', 'nastere', 'greutate',
            'vaccinare', 'lunavaccinare', 'rabic', 'data_rabic', 'sterilizat', 'data_sterilizat', 'alergii', 'boli_cronice', 'microcip', 'microcip_mama',
            'nr_carnet', 'pasaport', 'diete', 'agresiv', 'eutanasiat', 'decedat'];
        $this->csv('animale', $animalHeader, [
            ['10001', 'pet-1', 'own-1', 'Rex', 'Metis', 'canide', 'm', 'Maro', 'NECUNOSCUT', '', '2022-03-01', '19.30', '1', '10', '1', '', '1', '2023-05-02', '', '', '642000000000001', '', 'B 1', '', '0', '1', '0', '0'],
            ['10002', 'pet-2', 'own-2', 'Mița', 'Europeana', 'felide', 'f', '', 'Necunoscut', '2 ani', '1970-01-01', '0', '0', '0', '0', '', '0', '', 'penicilină', '', '', '', '', '', '0', '0', '0', '0'],
            ['10003', 'pet-3', 'own-2', 'Viitor', 'Metis', 'canide', '', '', 'NECUNOSCUT', '', '3036-06-03', '4', '0', '0', '0', '', '0', '', '', '', '', '', '', '', '0', '0', '0', '1'],
        ]);
        $this->csv('consultatii_full', ['id_consultatie', 'uid', 'uidp', 'uida', 'doctor', 'detalii_vizita', 'detalii_istoric', 'detalii_plan', 'detalii_recomandari',
            'detalii_temperatura', 'detalii_piele', 'detalii_mucoase', 'detalii_limfonoduli', 'detalii_puls', 'detalii_respiratie', 'detalii_greutate', 'detalii_scc',
            'detalii_examen', 'detalii_consultatie', 'detalii_diagnostic', 'detalii_diagnostic_certitudine', 'detalii_anestezie', 'detalii_tratament',
            'detalii_rezultat', 'detalii_nume_vaccin', 'detalii_serie_vaccin', 'detalii_pasaport', 'detalii_comentarii', 'data'], [
            ['500', 'c-1', 'own-1', 'pet-1', '|doc-a|', 'Vaccin anual', '', '', "Revine peste un an.\nPlimbări scurte.", '38.6', 'normală', 'roz', '', '', '', '19.0', '5.0',
                'Fără modificări', '', '', '', '', 'Vaccin polivalent', 'In tratament', '', '', '', '', '2026-06-30 13:23:00'],
            ['501', 'c-2', 'own-1', 'pet-1', '|doc-a|', 'Control', '', '', '', '99.9', '', '', '', '', '', '19.6', '0.0', '', '', 'Otită', '', '', '', 'In tratament', '', '', '', '', '2026-10-16 18:30:00'],
            ['502', 'c-3', 'own-9', 'pet-9', '|doc-b|', 'Animal șters', '', '', '', '0', '', '', '', '', '', '0', '0', '', '', '', '', '', '', 'In tratament', '', '', '', '', '2026-10-01 10:00:00'],
        ]);
        $this->csv('programari', ['id_programare', 'uid', 'uidp', 'uida', 'data_programare', 'motiv', 'detalii', 'suma', 'stare', 'status_flux', 'id_doctor',
            'data_anulare', 'motiv_anulare', 'data_creare'], [
            ['1', 'ap-1', 'own-1', 'pet-1', '2026-06-30 13:00:00', '0', 'Vaccin', '', 'consultatie', 'finalizat', '|doc-a|', '', '', '2026-06-20 10:00:00'],
            ['2', 'ap-2', 'own-2', 'pet-2', '2026-11-25 10:00:00', '8', 'Control', '', 'noua', 'programat', '|doc-a|', '', '', '2026-11-20 10:00:00'],
            ['3', 'ap-3', 'own-2', 'pet-2', '2026-11-02 10:00:00', '0', '', '', 'anulata', 'anulat', '|doc-a|', '2026-11-01 09:00:00', 'neprezentat', '2026-10-20 10:00:00'],
            ['4', 'ap-4', 'own-1', 'pet-1', '2926-09-28 10:00:00', '0', '', '', 'noua', 'programat', '|doc-a|', '', '', '2026-11-20 10:00:00'],
        ]);
    }

    public function test_softvet_dry_run_writes_nothing_and_commit_is_repeatable(): void
    {
        Mail::fake();
        $this->fixtures();

        $preview = (new SoftVetImporter($this->dir))->run(true);
        $this->assertSame(4, $preview['counts']['proprietari']['create']);
        $this->assertSame(0, Pet::count());
        $this->assertSame(0, User::whereNotNull('softvet_uid')->count());

        $report = (new SoftVetImporter($this->dir, ['doc-a' => $this->doctor->id]))->run(false);
        $this->assertSame(['create' => 4, 'link' => 0, 'update' => 0, 'fără email' => 3], $report['counts']['proprietari']);
        $this->assertSame(3, $report['counts']['animale']['create']);
        $this->assertSame(2, $report['counts']['consultatii']['create']);
        $this->assertSame(1, $report['counts']['consultatii']['fără pacient']);
        $this->assertSame(3, $report['counts']['programari']['create']);

        // Al doilea proprietar cu acelasi email ramane fara email; emailul invalid nu se pastreaza.
        $this->assertNull(User::where('softvet_uid', 'own-3')->value('email'));
        $this->assertNull(User::where('softvet_uid', 'own-4')->value('email'));
        $this->assertTrue(User::where('softvet_uid', 'own-1')->first()->hasRole(Role::Client->value));

        $rex = Pet::where('softvet_uid', 'pet-1')->first();
        $this->assertSame(10001, $rex->record_number);
        $this->assertSame(['dog', 'male', 'da', true, true, '19.60'], [$rex->species, $rex->sex, $rex->sterilized, $rex->aggressive, $rex->rabies_vaccinated, $rex->weight_kg]);
        $mita = Pet::where('softvet_uid', 'pet-2')->first();
        $this->assertNull($mita->date_of_birth); // 1970-01-01 = necompletat in SoftVet
        $this->assertNull($mita->blood_type);
        $this->assertStringContainsString('2 ani', $mita->internal_notes);
        $this->assertNull(Pet::where('softvet_uid', 'pet-3')->value('date_of_birth')); // anul 3036
        $this->assertTrue((bool) Pet::where('softvet_uid', 'pet-3')->value('is_deceased'));

        $first = Consultation::where('softvet_id', 500)->first();
        $this->assertSame($this->doctor->id, $first->team_member_id);
        $this->assertSame('closed', $first->status);
        $this->assertSame("Revine peste un an.\nPlimbări scurte.", $first->recommendations);
        $this->assertSame('5.0', $first->body_condition);
        $second = Consultation::where('softvet_id', 501)->first();
        $this->assertNull($second->temperature); // 99.9 nu e o temperatura
        $this->assertNull($second->body_condition);

        $future = Appointment::where('softvet_uid', 'ap-2')->first();
        $this->assertSame(AppointmentStatus::Confirmed, $future->status);
        $this->assertSame($mita->id, $future->pet_id);
        $this->assertSame(2, $future->slots()->count()); // ocupa intervalul medicului
        $this->assertSame(AppointmentStatus::NoShow, Appointment::where('softvet_uid', 'ap-3')->value('status'));
        $this->assertSame(FlowStatus::Done, Appointment::where('softvet_uid', 'ap-1')->first()->flow_status);
        $this->assertNull(Appointment::where('softvet_uid', 'ap-4')->first()); // anul 2926
        $this->assertNotEmpty(array_filter($report['warnings'], fn ($w) => str_contains($w, 'temperatură imposibilă')));
        foreach ($report['warnings'] as $w) {
            $this->assertStringNotContainsString('Exemplu', $w); // fara date personale in raport
        }

        $again = (new SoftVetImporter($this->dir, ['doc-a' => $this->doctor->id]))->run(false);
        $this->assertSame(0, $again['counts']['proprietari']['create']);
        $this->assertSame(3, $again['counts']['animale']['update']);
        $this->assertSame(2, $again['counts']['consultatii']['update']);
        $this->assertSame([4, 3, 2, 3], [User::whereNotNull('softvet_uid')->count(), Pet::count(), Consultation::count(), Appointment::count()]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_import_links_existing_subscription_clients_without_overwriting(): void
    {
        $this->fixtures();
        $client = User::factory()->create(['email' => 'ion@example.test', 'phone' => '+40 700 000 001', 'name' => 'Ion E.']);
        $client->assignRole(Role::Client->value);
        $pet = $client->pets()->create(['name' => 'Rex', 'species' => 'dog', 'weight_kg' => 18, 'tier_label' => '10-20 kg']);

        $report = (new SoftVetImporter($this->dir))->run(false);

        $this->assertSame(1, $report['counts']['proprietari']['link']);
        $this->assertSame('own-1', $client->refresh()->softvet_uid);
        $this->assertSame('Ion E.', $client->name);
        $this->assertSame('pet-1', $pet->refresh()->softvet_uid);
        $this->assertSame('10-20 kg', $pet->tier_label);
        $this->assertSame('642000000000001', $pet->microchip); // completat, pentru ca lipsea
        $this->assertSame(1, $client->pets()->count());
    }

    public function test_consultation_lifecycle_moves_the_reception_flow_and_is_audited(): void
    {
        $doctorUser = $this->staff(Role::Doctor);
        $owner = $this->client();
        $pet = $owner->pets()->create(['name' => 'Bobiță', 'species' => 'dog']);
        $appointment = Appointment::forceCreate(['code' => 'HV-TEST0001', 'team_member_id' => $this->doctor->id, 'user_id' => $owner->id,
            'starts_at' => now()->setTime(10, 0), 'ends_at' => now()->setTime(10, 30), 'status' => AppointmentStatus::Confirmed,
            'client_name' => $owner->name, 'client_phone' => '0700000009', 'pet_name' => 'Bobiță', 'notes' => 'Tușește de două zile',
            'manage_token' => Str::random(48)]);

        $flow = app(ReceptionFlow::class);
        $flow->move($appointment, FlowStatus::Waiting, $doctorUser);
        $this->assertSame(FlowStatus::Waiting, $appointment->refresh()->flow_status);

        $this->actingAs($doctorUser);
        Livewire::test(CreateConsultation::class)->set('appointmentId', $appointment->id)
            ->fillForm(['pet_id' => $pet->id, 'team_member_id' => $this->doctor->id, 'occurred_at' => now(), 'reason' => 'Tuse', 'weight_kg' => 21.5, 'temperature' => 39.1])
            ->call('create')->assertHasNoFormErrors();

        $consultation = Consultation::firstOrFail();
        $this->assertSame(FlowStatus::InRoom, $appointment->refresh()->flow_status);
        $this->assertSame($pet->id, $appointment->pet_id);
        $this->assertSame('21.50', $pet->refresh()->weight_kg);

        Livewire::test(EditConsultation::class, ['record' => $consultation->id])
            ->fillForm(['diagnosis' => 'Traheobronșită', 'treatment' => 'Antitusiv 5 zile'])->call('save')->assertHasNoFormErrors();
        $log = AuditLog::where('action', 'consultation.updated')->firstOrFail();
        $this->assertArrayHasKey('diagnosis', $log->after);

        Livewire::test(EditConsultation::class, ['record' => $consultation->id])->callAction('close');
        $this->assertTrue($consultation->refresh()->isClosed());
        $this->assertSame(FlowStatus::ToCollect, $appointment->refresh()->flow_status);

        // Inchisa = doar citire, pana la redeschidere cu motiv.
        $this->get('/admin/consultatii/'.$consultation->id.'/edit')->assertForbidden();
        app(MedicalRecords::class)->reopen($consultation, 'Completare tratament', $doctorUser);
        $this->get('/admin/consultatii/'.$consultation->id.'/edit')->assertOk();
        $this->assertSame(3, $appointment->flowEvents()->count()); // asteptare, cabinet, de incasat
        $this->assertSame(1, AuditLog::where('action', 'consultation.reopened')->count());
    }

    public function test_patient_file_print_and_permissions(): void
    {
        $owner = $this->client();
        $pet = $owner->pets()->create(['name' => 'Pufoasa', 'species' => 'cat', 'allergies' => 'penicilină', 'record_number' => 4242]);
        $c = app(MedicalRecords::class)->open($pet, ['reason' => 'Nu mănâncă', 'diagnosis' => 'Gingivită', 'weight_kg' => 4.2, 'internal_notes' => 'Proprietar grăbit']);

        $reception = $this->staff(Role::Reception);
        $this->actingAs($reception)->get('/admin/pacienti')->assertOk()->assertSee('Pufoasa')->assertSee('#4242');
        $this->actingAs($reception)->get('/admin/pacienti/'.$pet->id)->assertOk()->assertSee('Alergii: penicilină')->assertSee('Gingivită');
        $this->actingAs($reception)->get('/admin/consultatii/create')->assertForbidden(); // doar medicii scriu consultatii
        $this->actingAs($reception)->get(route('admin.medical.print', $c))->assertOk()->assertSee('Gingivită')->assertDontSee('Proprietar grăbit');
        $this->actingAs($this->staff(Role::Editor))->get('/admin/pacienti')->assertForbidden();
        $this->actingAs($this->staff(Role::Editor))->get(route('admin.medical.print', $c))->assertForbidden();
        $this->actingAs($this->staff(Role::Doctor))->get('/admin/consultatii/create?pet='.$pet->id)->assertOk();
    }

    public function test_reception_flow_board_and_cancel_reset(): void
    {
        $reception = $this->staff(Role::Reception);
        $make = fn (string $time, string $name) => Appointment::forceCreate(['code' => 'HV-'.Str::upper(Str::random(8)), 'team_member_id' => $this->doctor->id,
            'starts_at' => now()->setTimeFromTimeString($time), 'ends_at' => now()->setTimeFromTimeString($time)->addMinutes(30), 'status' => AppointmentStatus::Confirmed,
            'client_name' => $name, 'client_phone' => '0700000010', 'pet_name' => 'Animal '.$name, 'manage_token' => Str::random(48)]);
        $a = $make('10:00', 'Unu');
        $b = $make('11:00', 'Doi');

        $this->actingAs($reception)->get('/admin/flux-receptie')->assertOk()->assertSee('Animal Unu')->assertSee('Animal Doi');
        Livewire::actingAs($reception)->test(ReceptionFlowPage::class)->call('move', $a->id, 'asteptare')->call('move', $b->id, 'anulat');

        $this->assertSame(FlowStatus::Waiting, $a->refresh()->flow_status);
        $this->assertSame(AppointmentStatus::Cancelled, $b->refresh()->status);
        $board = app(ReceptionFlow::class)->board(now());
        $this->assertCount(1, $board['asteptare']);
        $this->assertCount(1, $board['anulat']);

        Livewire::actingAs($reception)->test(ReceptionFlowPage::class)->call('resetFlow', $b->id);
        $this->assertSame(AppointmentStatus::Confirmed, $b->refresh()->status);
        $this->assertSame(FlowStatus::Scheduled, $b->flow_status);
        $this->actingAs($this->staff(Role::Editor))->get('/admin/flux-receptie')->assertForbidden();
    }
}
