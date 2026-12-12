<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\ClinicSettings;
use App\Models\Appointment;
use App\Models\Page;
use App\Support\ClinicHours;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\SiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Formularul de programare respecta programul clinicii; informatiile de incredere apar doar cand le completeaza clinica. */
class ClinicHoursBookingTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['client_name' => 'Client Program', 'client_phone' => '0700000010', 'pet_name' => 'Rex', 'pet_species' => 'Câine', 'consent' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->seed(SiteContentSeeder::class);
        $this->travelTo('2026-12-14 07:00:00'); // luni
        // Program de exemplu pentru teste, nu programul real al clinicii.
        Settings::set('clinic.hours', ['Mo-Fr 09:00-19:00', 'Sa 09:00-14:00']);
    }

    public function test_hours_are_parsed_grouped_and_clipped_per_day(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6], array_keys(ClinicHours::weekly()));
        $this->assertSame([
            ['days' => 'Luni – Vineri', 'time' => '09:00 – 19:00'],
            ['days' => 'Sâmbătă', 'time' => '09:00 – 14:00'],
            ['days' => 'Duminică', 'time' => 'închis'],
        ], ClinicHours::lines());

        $saturday = CarbonImmutable::parse('2026-12-19');
        $this->assertSame(['dimineata' => ['Dimineața', '09:00', '12:00'], 'pranz' => ['La prânz', '12:00', '14:00']], ClinicHours::periods($saturday));
        $weekday = ClinicHours::periods(CarbonImmutable::parse('2026-12-15'));
        $this->assertSame(['18:00', '19:00'], [$weekday['seara'][1], $weekday['seara'][2]], 'Seara se termina la ora de inchidere.');
        $this->assertSame([], ClinicHours::periods(CarbonImmutable::parse('2026-12-20')), 'Duminica e inchis.');
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-20')));
        $this->assertSame('Azi (luni): 09:00–19:00', ClinicHours::todayLabel());
    }

    public function test_without_hours_nothing_is_assumed(): void
    {
        Settings::set('clinic.hours', []);
        $sunday = CarbonImmutable::parse('2026-12-20');
        $this->assertNull(ClinicHours::closedReason($sunday));
        $this->assertCount(4, ClinicHours::periods($sunday));
        $this->assertNull(ClinicHours::todayLabel());
        $this->assertSame([], ClinicHours::lines());
    }

    public function test_romanian_legal_holidays_include_orthodox_easter_and_new_january_days(): void
    {
        $this->assertSame('2026-04-12', ClinicHours::orthodoxEaster(2026)->toDateString());
        $this->assertSame('2027-05-02', ClinicHours::orthodoxEaster(2027)->toDateString());
        $h = ClinicHours::legalHolidays(2027);
        foreach (['2027-01-06', '2027-01-07', '2027-04-30', '2027-05-03', '2027-06-20', '2027-06-21', '2027-12-25'] as $date) {
            $this->assertArrayHasKey($date, $h, $date);
        }

        $christmas = CarbonImmutable::parse('2026-12-25'); // vineri
        $this->assertNull(ClinicHours::closedReason($christmas), 'Implicit clinica decide singura daca e deschisa de sarbatori.');
        Settings::set('clinic.closed_on_holidays', true);
        $this->assertSame('Sărbătoare legală', ClinicHours::closedReason($christmas));

        Settings::set('clinic.closed_dates', ['2026-12-28..2026-12-30', '2026-12-31', 'gresit']);
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-29')));
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-31')));
        $this->assertNull(ClinicHours::closedReason(CarbonImmutable::parse('2027-01-04')));
    }

    public function test_booking_refuses_closed_days_and_periods_outside_the_hours_and_email_is_optional(): void
    {
        $this->post('/programare', $this->form + ['date' => '2026-12-20', 'preferred_period' => 'dimineata'])->assertSessionHasErrors('date');
        $this->post('/programare', $this->form + ['date' => '2026-12-19', 'preferred_period' => 'seara'])->assertSessionHasErrors('preferred_period');
        $this->post('/programare', $this->form + ['date' => '2026-12-19', 'preferred_period' => 'dupa-amiaza'])->assertSessionHasErrors('preferred_period');
        $this->assertSame(0, Appointment::count());

        // Sambata la pranz: cererea pastreaza intervalul taiat dupa program (12:00–14:00), fara email.
        $this->post('/programare', $this->form + ['date' => '2026-12-19', 'preferred_period' => 'pranz'])->assertRedirect()->assertSessionHasNoErrors();
        $request = Appointment::query()->sole();
        $this->assertNull($request->client_email);
        $this->assertSame(['12:00', '14:00'], [$request->starts_at->format('H:i'), $request->ends_at->format('H:i')]);
        $this->assertDatabaseHas('email_logs', ['context' => 'appointment_clinic']);
        $this->assertDatabaseMissing('email_logs', ['context' => 'appointment_created']);

        $this->get(route('booking.show', $request->manage_token))->assertOk()
            ->assertSee('La prânz (12:00–14:00)')->assertSee('Păstrează linkul acestei pagini')->assertSee('la telefon');
    }

    public function test_video_consultation_is_a_booking_option(): void
    {
        $this->get('/programare/?serviciu=video')->assertOk()->assertSee('<option value="video">Consult video (Video Vet)</option>', false)->assertViewHas('video', true);
        $this->post('/programare', $this->form + ['service_id' => 'video', 'date' => '2026-12-15', 'preferred_period' => 'dimineata', 'notes' => 'Tușește'])->assertRedirect();
        $request = Appointment::query()->sole();
        $this->assertNull($request->service_id);
        $this->assertSame('Consult video (Video Vet). Tușește', $request->notes);
    }

    public function test_booking_page_marks_closed_days_for_the_form(): void
    {
        $page = $this->get('/programare/')->assertOk();
        $page->assertViewHas('calendar', fn ($c) => $c['2026-12-20'] === ['closed' => 'Închis', 'periods' => []]
            && $c['2026-12-19'] === ['closed' => null, 'periods' => ['dimineata' => ['09:00', '12:00'], 'pranz' => ['12:00', '14:00']]]
            && count($c) === 61);
        $page->assertSee('calendar: JSON.parse(', false);
    }

    public function test_facts_band_shows_only_what_the_clinic_filled_in(): void
    {
        $this->get('/')->assertOk()->assertSee('Azi (luni): 09:00–19:00')->assertDontSee('clinic-facts-star')->assertDontSee('Parcare gratuită');

        Settings::set('clinic.google_rating', '4.8');
        Settings::set('clinic.parking', 'Parcare gratuită');
        Settings::set('booking.callback_promise', 'Te sunăm în cel mult 2 ore lucrătoare');
        $this->get('/')->assertOk()->assertSee('4,8 pe Google')->assertSee('Parcare gratuită')->assertSee('Te sunăm în cel mult 2 ore lucrătoare');
        $this->get('/programare/')->assertOk()->assertSee('Te sunăm în cel mult 2 ore lucrătoare.')->assertSee('Email (opțional)');
        $this->get('/hikevet-contact/')->assertOk()->assertSee('id="program"', false)->assertSee('09:00 – 14:00');
    }

    public function test_footer_hides_unfinished_pages_and_home_title_names_the_city(): void
    {
        $home = $this->get('/')->assertOk();
        $home->assertDontSee('/tur-3d/', false)->assertSee('class="h1-city"', false)->assertSee('Luni – Vineri: 09:00 – 19:00');

        Page::query()->where('slug', 'tur-3d')->update(['status' => 'published', 'blocks' => json_encode(['embed_url' => 'https://example.com/tur'])]);
        $this->get('/')->assertSee('/tur-3d/', false);

        $this->get('/')->assertDontSee('/politica-de-confidentialitate/">', false);
        Page::query()->where('slug', 'politica-de-confidentialitate')->update(['status' => 'published']);
        $this->get('/')->assertSee('/politica-de-confidentialitate/">Politica de confidențialitate', false);
    }

    public function test_hiko_treats_lead_to_a_booking_link(): void
    {
        $this->get('/')->assertOk()->assertSee('data-treat-cta', false)->assertSee('/programare/?de-la=hiko', false);
    }

    public function test_admin_saves_closed_days_and_trust_facts(): void
    {
        $this->actingAs($this->staff(Role::SuperAdmin));
        $this->get(ClinicSettings::getUrl())->assertOk()->assertSee('Închis în zilele libere legale')->assertSee('Lângă butoanele de programare');

        Livewire::test(ClinicSettings::class)
            ->set('data.closed_on_holidays', true)
            ->set('data.closed_dates', ['2026-12-24..2026-12-27'])
            ->set('data.parking', ' Parcare gratuită ')
            ->set('data.google_rating', '4,8')
            ->set('data.callback_promise', 'Te sunăm în cel mult 2 ore lucrătoare')
            ->call('save')->assertHasNoErrors();

        $this->assertTrue(Settings::get('clinic.closed_on_holidays'));
        $this->assertSame('Parcare gratuită', Settings::get('clinic.parking'));
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-24')));

        Livewire::test(ClinicSettings::class)->set('data.closed_dates', ['24 decembrie'])->call('save')->assertHasErrors();
    }
}
