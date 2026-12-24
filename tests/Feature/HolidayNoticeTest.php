<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\ClinicSettings;
use App\Support\ClinicHours;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\SiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Programul special pe zile si pop-up-ul cu programul de sarbatori, construit din Setari clinica. */
class HolidayNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->seed(SiteContentSeeder::class);
        $this->travelTo('2026-12-23 09:00:00'); // miercuri
        // Program saptamanal de exemplu pentru teste; zilele de sarbatori sunt cele trimise de clinica pentru 2026–2027.
        Settings::set('clinic.hours', ['Mo-Fr 09:00-19:00', 'Sa 09:00-14:00']);
        Settings::set('clinic.closed_on_holidays', true);
        Settings::set('clinic.closed_dates', ['2026-12-25..2026-12-27', '2026-12-31..2027-01-03']);
        Settings::set('clinic.special_hours', ['2026-12-24 10:00-16:00', '2027-01-06..2027-01-07 13:00-19:00']);
        Settings::set('notice.enabled', true);
        Settings::set('notice.from', '2026-12-24');
        Settings::set('notice.until', '2027-01-07');
    }

    private function rows(): array
    {
        return array_map(fn ($r) => trim($r['days'].' | '.$r['dates'].' | '.$r['label']), ClinicHours::notice()['rows']);
    }

    public function test_notice_groups_days_like_the_clinic_schedule(): void
    {
        $this->assertSame([
            'Joi | 24 decembrie | 10:00 – 16:00',
            'Vineri – Duminică | 25 – 27 decembrie | Închis',
            'Luni – Miercuri | 28 – 30 decembrie | Program normal',
            'Joi – Duminică | 31 decembrie – 3 ianuarie | Închis',
            'Luni – Marți | 4 – 5 ianuarie | Program normal',
            'Miercuri – Joi | 6 – 7 ianuarie | 13:00 – 19:00',
            'Din vineri | 8 ianuarie | Program normal',
        ], $this->rows());
        $this->assertSame('decembrie 2026 – ianuarie 2027', ClinicHours::notice()['period']);
        $this->assertSame('Programul de sărbători', ClinicHours::notice()['title']);
    }

    public function test_special_hours_win_over_legal_holidays_in_booking(): void
    {
        $boboteaza = CarbonImmutable::parse('2027-01-06');
        $this->assertNull(ClinicHours::closedReason($boboteaza), 'Programul special deschide clinica in ziua libera legala.');
        $this->assertSame([['13:00', '19:00']], ClinicHours::windows($boboteaza));
        $periods = ClinicHours::periods($boboteaza);
        $this->assertSame(['13:00', '15:00'], [$periods['pranz'][1], $periods['pranz'][2]]);
        $this->assertArrayNotHasKey('dimineata', $periods);

        $this->assertSame('Sărbătoare legală', ClinicHours::closedReason(CarbonImmutable::parse('2027-01-24')));
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-27')));

        $this->travelTo('2026-12-24 08:00:00');
        $this->assertSame('Azi (joi): 10:00–16:00', ClinicHours::todayLabel());
        $periods = ClinicHours::periods(CarbonImmutable::today());
        $this->assertSame(['dimineata', 'pranz', 'dupa-amiaza'], array_keys($periods));
        $this->assertSame(['10:00', '12:00'], [$periods['dimineata'][1], $periods['dimineata'][2]]);
        $this->assertSame(['15:00', '16:00'], [$periods['dupa-amiaza'][1], $periods['dupa-amiaza'][2]]);
    }

    public function test_popup_on_the_site_trims_past_days_and_disappears_after_the_last_day(): void
    {
        $this->get('/')->assertOk()->assertSee('x-data="hvNotice(', false)->assertSee('Programul de sărbători')
            ->assertSee('31 decembrie – 3 ianuarie')->assertSee('Programul normal: Luni – Vineri 09:00 – 19:00', false);
        $this->get('/hikevet-contact/')->assertOk()->assertSee('id="program-sarbatori"', false);

        $this->travelTo('2026-12-29 10:00:00');
        $rows = $this->rows();
        $this->assertSame('Marți – Miercuri | 29 – 30 decembrie | Program normal', $rows[0]);
        $this->assertTrue(ClinicHours::notice()['rows'][0]['today']);

        $this->travelTo('2027-01-08 08:00:00');
        $this->assertNull(ClinicHours::notice());
        $this->get('/')->assertOk()->assertDontSee('hvNotice(', false);

        Settings::set('notice.enabled', false);
        $this->travelTo('2026-12-23 09:00:00');
        $this->get('/')->assertDontSee('hvNotice(', false);
    }

    public function test_closed_and_special_days_apply_even_without_weekly_hours(): void
    {
        Settings::set('clinic.hours', []);
        $this->assertSame('Închis', ClinicHours::closedReason(CarbonImmutable::parse('2026-12-25')));
        $this->assertSame([], ClinicHours::periods(CarbonImmutable::parse('2026-12-25')));
        $this->assertCount(4, ClinicHours::periods(CarbonImmutable::parse('2026-12-28')), 'Fara program saptamanal, zilele obisnuite raman ca inainte.');
        $this->assertSame(['15:00', '16:00'], array_slice(ClinicHours::periods(CarbonImmutable::parse('2026-12-24'))['dupa-amiaza'], 1));
        $this->assertNull(ClinicHours::todayLabel(), 'Miercuri 23 e zi obisnuita: fara program, nu se afiseaza nimic.');
        $this->travelTo('2026-12-24 08:00:00');
        $this->assertSame('Azi (joi): 10:00–16:00', ClinicHours::todayLabel());
        $this->travelTo('2026-12-26 08:00:00');
        $this->assertSame('Azi: închis', ClinicHours::todayLabel());
    }

    public function test_popup_is_translated(): void
    {
        $this->get('/en/')->assertOk()->assertSee('Holiday opening hours')->assertSee('Got it')->assertSee('Regular hours');
    }

    public function test_update_applies_the_clinic_holiday_schedule_with_the_image(): void
    {
        foreach (['clinic.special_hours', 'clinic.closed_dates'] as $key) {
            Settings::set($key, []);
        }
        Settings::set('clinic.closed_dates', ['2027-02-01']); // ce a trecut clinica ramane
        foreach (['notice.enabled' => false, 'notice.from' => '', 'notice.until' => '', 'notice.image' => ''] as $key => $value) {
            Settings::set($key, $value);
        }
        $migration = require database_path('migrations/2026_12_24_000001_holiday_schedule_2026.php');

        $this->assertFalse($migration->apply(CarbonImmutable::parse('2027-01-08')), 'Instalata dupa sarbatori, nu mai schimba nimic.');
        $this->assertNull(ClinicHours::notice());

        $this->assertTrue($migration->apply(CarbonImmutable::parse('2026-12-24 09:00')));
        $this->assertTrue($migration->apply(CarbonImmutable::parse('2026-12-24 09:00')), 'A doua rulare nu dubleaza nimic.');
        $this->assertSame(['2027-02-01', '2026-12-25..2026-12-27', '2026-12-31..2027-01-03'], Settings::get('clinic.closed_dates'));
        $this->assertSame(['2026-12-24 10:00-16:00', '2027-01-06..2027-01-07 13:00-19:00'], Settings::get('clinic.special_hours'));
        $this->assertSame('Joi | 24 decembrie | 10:00 – 16:00', $this->rows()[0]);
        $this->assertSame('Din vineri | 8 ianuarie | Program normal', $this->rows()[6]);
        $this->assertFileExists(public_path('media/2026/12/hikevet-program-sarbatori-2026.webp'));

        $home = $this->get('/')->assertOk()->assertSee('hikevet-program-sarbatori-2026.webp', false)->assertSee('hv-notice-box--image', false);
        $home->assertSee('25 – 27 decembrie'); // lista ramane pentru cititoarele de ecran
        $this->get('/hikevet-contact/')->assertOk()->assertSee('class="hours-box-img"', false);
        $this->get('/programare/')->assertOk();
        $this->assertSame([['13:00', '19:00']], ClinicHours::windows(CarbonImmutable::parse('2027-01-07')));
        $this->assertNull(ClinicHours::closedReason(CarbonImmutable::parse('2027-01-07')));
    }

    public function test_admin_saves_special_hours_and_notice(): void
    {
        Settings::set('clinic.special_hours', []);
        Settings::set('notice.enabled', false);
        $this->actingAs($this->staff(Role::SuperAdmin));
        $this->get(ClinicSettings::getUrl())->assertOk()->assertSee('Program special')->assertSee('Pop-up cu programul de sărbători');

        Livewire::test(ClinicSettings::class)
            ->set('data.special_hours', ['2026-12-24 10:00-16:00', '2027-01-06..2027-01-07 13:00-19:00'])
            ->set('data.notice_enabled', true)
            ->set('data.notice_from', '2026-12-24')
            ->set('data.notice_until', '2027-01-07')
            ->call('save')->assertHasNoErrors();

        $this->assertSame('2027-01-07', Settings::get('notice.until'));
        $this->assertSame('Joi | 24 decembrie | 10:00 – 16:00', $this->rows()[0]);

        Livewire::test(ClinicSettings::class)->set('data.special_hours', ['24 dec 10-16'])->call('save')->assertHasErrors();
        Livewire::test(ClinicSettings::class)->set('data.notice_until', '2026-12-01')->call('save')->assertHasErrors();
    }
}
