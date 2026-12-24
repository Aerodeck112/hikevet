<?php

use App\Support\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Migrations\Migration;

/**
 * Programul de sarbatori 2026–2027 trimis de clinica, trecut automat la actualizare (fara completare in admin):
 * joi 24.12: 10:00–16:00; 25–27.12: inchis; 28–30.12: program normal; 31.12–3.01: inchis; 4–5.01: program normal;
 * 6–7.01: 13:00–19:00; din 8.01: program normal. Porneste si pop-up-ul cu imaginea programului.
 * Se adauga doar ce lipseste (nu se sterge nimic din Setari) si numai daca actualizarea se instaleaza pana pe 7.01.2027.
 */
return new class extends Migration
{
    public const SPECIAL = ['2026-12-24 10:00-16:00', '2027-01-06..2027-01-07 13:00-19:00'];

    public const CLOSED = ['2026-12-25..2026-12-27', '2026-12-31..2027-01-03'];

    public const IMAGE = 'media/2026/12/hikevet-program-sarbatori-2026.webp';

    public function up(): void
    {
        // Testele pornesc de la setarile implicite; aplicarea e verificata separat (HolidayNoticeTest).
        if (app()->runningUnitTests()) {
            return;
        }
        $this->apply(CarbonImmutable::now());
    }

    public function apply(CarbonInterface $now): bool
    {
        if ($now->format('Y-m-d') > '2027-01-07') {
            return false;
        }
        $merge = function (string $key, array $entries) {
            $current = array_values(array_filter((array) Settings::get($key, [])));
            $missing = array_values(array_diff($entries, $current));
            if ($missing) {
                Settings::set($key, array_merge($current, $missing));
            }
        };
        $merge('clinic.special_hours', self::SPECIAL);
        $merge('clinic.closed_dates', self::CLOSED);

        if (trim((string) Settings::get('notice.from', '')) === '' || trim((string) Settings::get('notice.until', '')) === '') {
            Settings::set('notice.from', '2026-12-24');
            Settings::set('notice.until', '2027-01-07');
        }
        if (trim((string) Settings::get('notice.image', '')) === '') {
            Settings::set('notice.image', self::IMAGE);
        }
        Settings::set('notice.enabled', true);

        return true;
    }

    public function down(): void {}
};
