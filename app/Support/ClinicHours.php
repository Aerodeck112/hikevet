<?php

namespace App\Support;

use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Programul clinicii, asa cum e scris in Setari clinica (format schema.org: „Mo-Fr 09:00-19:00”, „Sa 09:00-14:00”),
 * plus zilele inchise: zilele libere legale (daca e bifat) si zilele trecute de clinica (concedii, sarbatori),
 * plus programul special pe zile („2026-12-24 10:00-16:00”), care are prioritate fata de toate celelalte.
 *
 * Cand programul nu e completat, nu presupunem nimic: formularul de programare ramane ca inainte (orice zi, toate intervalele).
 */
class ClinicHours
{
    private const DAYS = ['Mo' => 1, 'Tu' => 2, 'We' => 3, 'Th' => 4, 'Fr' => 5, 'Sa' => 6, 'Su' => 7];

    private const NAMES = [1 => 'Luni', 2 => 'Marți', 3 => 'Miercuri', 4 => 'Joi', 5 => 'Vineri', 6 => 'Sâmbătă', 7 => 'Duminică'];

    /** Un interval mai scurt de atat nu mai e oferit clientilor (de exemplu „Seara” cand clinica inchide la 18:15). */
    private const MIN_PERIOD_MINUTES = 30;

    /** @return array<int, list<array{0: string, 1: string}>> ziua saptamanii (1 = luni) => ferestre [de la, pana la] */
    public static function weekly(): array
    {
        $out = [];
        foreach (array_filter((array) Settings::get('clinic.hours', [])) as $line) {
            if (! preg_match('/^\s*([A-Za-z,\-\s]+?)\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\s*$/', (string) $line, $m)) {
                continue;
            }
            [$from, $to] = [self::pad($m[2]), self::pad($m[3])];
            if ($from >= $to) {
                continue;
            }
            foreach (self::expandDays($m[1]) as $day) {
                $out[$day][] = [$from, $to];
            }
        }
        foreach ($out as &$windows) {
            usort($windows, fn ($a, $b) => strcmp($a[0], $b[0]));
        }
        ksort($out);

        return $out;
    }

    public static function configured(): bool
    {
        return self::weekly() !== [];
    }

    /** De ce e inchis in ziua data: „Sărbătoare legală”, „Închis” sau null daca e deschis (ori programul nu e completat). */
    public static function closedReason(CarbonInterface $day): ?string
    {
        $date = $day->format('Y-m-d');
        if (isset(self::specialHours()[$date])) {
            return null;
        }
        // Zilele trecute explicit de clinica sunt inchise si cand programul saptamanal nu e completat.
        if (self::closedDates()[$date] ?? false) {
            return __('Închis');
        }
        if (! self::configured()) {
            return null;
        }
        if (Settings::get('clinic.closed_on_holidays') && isset(self::legalHolidays((int) $day->format('Y'))[$date])) {
            return __('Sărbătoare legală');
        }

        return empty(self::weekly()[(int) $day->format('N')]) ? __('Închis') : null;
    }

    /** @return list<array{0: string, 1: string}> */
    public static function windows(CarbonInterface $day): array
    {
        if ($special = self::specialHours()[$day->format('Y-m-d')] ?? null) {
            return $special;
        }

        return self::closedReason($day) === null ? (self::weekly()[(int) $day->format('N')] ?? []) : [];
    }

    /**
     * Intervalele din formularul de programare pentru ziua data, taiate dupa program
     * (sambata 09:00–14:00: „Dimineața” 09:00–12:00 si „La prânz” 12:00–14:00).
     *
     * @return array<string, array{0: string, 1: string, 2: string}> cheie => [eticheta, de la, pana la]
     */
    public static function periods(CarbonInterface $day): array
    {
        if (! self::configured() && ! isset(self::specialHours()[$day->format('Y-m-d')])) {
            return self::closedReason($day) === null ? BookingService::PERIODS : [];
        }
        $out = [];
        foreach (BookingService::PERIODS as $key => [$label, $from, $to]) {
            foreach (self::windows($day) as [$open, $close]) {
                $start = max($from, $open);
                $end = min($to, $close);
                if (self::minutes($end) - self::minutes($start) >= self::MIN_PERIOD_MINUTES) {
                    $out[$key] = [$label, $start, $end];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Zilele de azi incolo, pentru formularul de programare.
     *
     * @return array<string, array{closed: ?string, periods: array<string, array{0: string, 1: string}>}>
     */
    public static function calendar(int $days): array
    {
        $out = [];
        $day = CarbonImmutable::today();
        for ($i = 0; $i <= $days; $i++, $day = $day->addDay()) {
            $out[$day->format('Y-m-d')] = [
                'closed' => self::closedReason($day),
                'periods' => array_map(fn ($p) => [$p[1], $p[2]], self::periods($day)),
            ];
        }

        return $out;
    }

    /**
     * Programul pentru afisare: „Luni – Vineri: 09:00 – 19:00”, zilele cu acelasi program fiind grupate.
     *
     * @return list<array{days: string, time: string}>
     */
    public static function lines(): array
    {
        $weekly = self::weekly();
        if ($weekly === []) {
            return [];
        }
        $groups = [];
        foreach (range(1, 7) as $day) {
            $time = isset($weekly[$day]) ? implode(', ', array_map(fn ($w) => $w[0].' – '.$w[1], $weekly[$day])) : null;
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last]['time'] === $time) {
                $groups[$last]['to'] = $day;
            } else {
                $groups[] = ['from' => $day, 'to' => $day, 'time' => $time];
            }
        }

        return array_map(fn ($g) => [
            'days' => __(self::NAMES[$g['from']]).($g['to'] !== $g['from'] ? ' – '.__(self::NAMES[$g['to']]) : ''),
            'time' => $g['time'] ?? __('închis'),
        ], $groups);
    }

    /** „Azi (sâmbătă): 09:00–14:00” / „Azi: închis”; null daca programul nu e completat. */
    public static function todayLabel(): ?string
    {
        $today = CarbonImmutable::today();
        $reason = self::closedReason($today);
        if (! self::configured() && $reason === null && ! isset(self::specialHours()[$today->format('Y-m-d')])) {
            return null;
        }
        if ($reason !== null) {
            return $reason === __('Sărbătoare legală') ? __('Azi: închis (sărbătoare legală)') : __('Azi: închis');
        }

        $day = __(self::NAMES[(int) $today->format('N')]);

        return __('Azi (:day): :hours', ['day' => app()->getLocale() === 'en' ? $day : mb_strtolower($day),
            'hours' => implode(', ', array_map(fn ($w) => $w[0].'–'.$w[1], self::windows($today)))]);
    }

    /**
     * Zilele libere legale din Romania (Codul muncii, art. 139), cu Pastele si Rusaliile ortodoxe.
     *
     * @return array<string, string> data => denumire
     */
    public static function legalHolidays(int $year): array
    {
        $easter = self::orthodoxEaster($year);
        $list = [
            "$year-01-01" => 'Anul Nou', "$year-01-02" => 'Anul Nou', "$year-01-06" => 'Boboteaza', "$year-01-07" => 'Sfântul Ioan',
            "$year-01-24" => 'Ziua Unirii Principatelor Române',
            $easter->subDays(2)->format('Y-m-d') => 'Vinerea Mare', $easter->format('Y-m-d') => 'Paștele', $easter->addDay()->format('Y-m-d') => 'Paștele',
            "$year-05-01" => 'Ziua Muncii', "$year-06-01" => 'Ziua Copilului',
            $easter->addDays(49)->format('Y-m-d') => 'Rusaliile', $easter->addDays(50)->format('Y-m-d') => 'Rusaliile',
            "$year-08-15" => 'Adormirea Maicii Domnului', "$year-11-30" => 'Sfântul Andrei', "$year-12-01" => 'Ziua Națională',
            "$year-12-25" => 'Crăciunul', "$year-12-26" => 'Crăciunul',
        ];
        ksort($list);

        return $list;
    }

    /** Pastele ortodox (algoritmul Meeus pentru calendarul iulian, plus 13 zile; valabil 1900–2099). */
    public static function orthodoxEaster(int $year): CarbonImmutable
    {
        $d = (19 * ($year % 19) + 15) % 30;
        $e = (2 * ($year % 4) + 4 * ($year % 7) - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->addDays(13);
    }

    /** @return array<string, true> zilele trecute de clinica in Setari: „2026-12-25” sau perioade „2026-12-24..2027-01-07” */
    public static function closedDates(): array
    {
        $out = [];
        foreach (array_filter((array) Settings::get('clinic.closed_dates', [])) as $entry) {
            foreach (self::dateRange((string) $entry) as $date) {
                $out[$date] = true;
            }
        }

        return $out;
    }

    /**
     * Programul special pe zile din Setari: „2026-12-24 10:00-16:00” sau „2027-01-06..2027-01-07 13:00-19:00”
     * (mai multe intervale in aceeasi zi = mai multe randuri). Inlocuieste programul saptamanal, zilele inchise si zilele libere legale.
     *
     * @return array<string, list<array{0: string, 1: string}>> data => ferestre [de la, pana la]
     */
    public static function specialHours(): array
    {
        $out = [];
        foreach (array_filter((array) Settings::get('clinic.special_hours', [])) as $entry) {
            if (! preg_match('/^\s*(\S+)\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\s*$/', (string) $entry, $m)) {
                continue;
            }
            [$open, $close] = [self::pad($m[2]), self::pad($m[3])];
            if ($open >= $close) {
                continue;
            }
            foreach (self::dateRange($m[1]) as $date) {
                $out[$date][] = [$open, $close];
            }
        }
        foreach ($out as &$windows) {
            usort($windows, fn ($a, $b) => strcmp($a[0], $b[0]));
        }

        return $out;
    }

    /**
     * Pop-up-ul cu programul de sarbatori de pe site, construit din programul special, zilele inchise si zilele libere legale
     * dintre „de la” si „pana la” din Setari. Zilele consecutive cu acelasi program sunt grupate; zilele trecute nu se mai arata.
     * Dupa ultima zi, pop-up-ul dispare singur.
     *
     * @return null|array{title: string, period: string, key: string, image: ?string, usual: list<array{days: string, time: string}>,
     *     rows: list<array{days: string, dates: string, status: string, label: string, today: bool}>}
     */
    public static function notice(): ?array
    {
        if (! Settings::get('notice.enabled')) {
            return null;
        }
        $from = self::parseDate((string) Settings::get('notice.from'));
        $until = self::parseDate((string) Settings::get('notice.until'));
        $today = CarbonImmutable::today();
        if (! $from || ! $until || $until->lt($from) || $from->diffInDays($until) > 62 || $today->gt($until)) {
            return null;
        }

        $special = self::specialHours();
        $closed = self::closedDates();
        $holidays = Settings::get('clinic.closed_on_holidays')
            ? self::legalHolidays((int) $from->format('Y')) + self::legalHolidays((int) $until->format('Y')) : [];
        $groups = [];
        for ($d = $from->max($today); $d->lte($until); $d = $d->addDay()) {
            $date = $d->format('Y-m-d');
            $time = isset($special[$date]) ? implode(', ', array_map(fn ($w) => $w[0].' – '.$w[1], $special[$date])) : null;
            $status = $time !== null ? 'special' : (isset($closed[$date]) || isset($holidays[$date]) ? 'closed' : 'normal');
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last]['status'] === $status && $groups[$last]['time'] === $time) {
                $groups[$last]['to'] = $d;
            } else {
                $groups[] = ['status' => $status, 'time' => $time, 'from' => $d, 'to' => $d];
            }
        }

        $rows = array_map(fn ($g) => [
            'days' => self::dayNames($g['from'], $g['to']),
            'dates' => self::dateLabel($g['from'], $g['to']),
            'status' => $g['status'],
            'label' => match ($g['status']) { 'special' => $g['time'], 'closed' => __('Închis'), default => __('Program normal') },
            'today' => $today->betweenIncluded($g['from'], $g['to']),
        ], $groups);
        $next = $until->addDay();
        $rows[] = ['days' => __('Din :day', ['day' => self::lowerDay($next)]), 'dates' => self::dateLabel($next, $next),
            'status' => 'normal', 'label' => __('Program normal'), 'today' => false];

        $title = trim((string) Settings::get('notice.title')) ?: __('Programul de sărbători');
        $period = self::month($from).($from->format('Y-m') !== $until->format('Y-m') ? ' – '.self::month($until) : '');

        $image = ltrim(trim((string) Settings::get('notice.image')), '/');
        $image = $image !== '' && ! str_contains($image, '..') && is_file(public_path($image)) ? $image : null;

        return ['title' => $title, 'period' => $period, 'rows' => $rows, 'usual' => self::lines(), 'image' => $image ? asset($image) : null,
            'key' => substr(md5(json_encode([$title, $from->format('Y-m-d'), $until->format('Y-m-d'), $special, array_keys($closed), $image])), 0, 12)];
    }

    /** @return list<string> zilele dintr-o data „2026-12-25” sau o perioada „2026-12-24..2027-01-07” (cel mult un an) */
    private static function dateRange(string $entry): array
    {
        $parts = array_map('trim', explode('..', $entry));
        $from = self::parseDate($parts[0]);
        $to = isset($parts[1]) ? self::parseDate($parts[1]) : $from;
        if (! $from || ! $to || $to->lt($from) || $from->diffInDays($to) > 366) {
            return [];
        }
        $out = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $out[] = $d->format('Y-m-d');
        }

        return $out;
    }

    private static function parseDate(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** „Joi” sau „Vineri – Duminică”; nimic pentru perioade de o saptamana sau mai lungi. */
    private static function dayNames(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->diffInDays($to) >= 6) {
            return '';
        }
        $first = __(self::NAMES[(int) $from->format('N')]);

        return $from->equalTo($to) ? $first : $first.' – '.__(self::NAMES[(int) $to->format('N')]);
    }

    /** „24 decembrie”, „25 – 27 decembrie”, „31 decembrie – 3 ianuarie”. */
    private static function dateLabel(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $locale = app()->getLocale();
        $day = fn (CarbonImmutable $d) => $d->locale($locale)->translatedFormat('j F');
        if ($from->equalTo($to)) {
            return $day($from);
        }

        return $from->format('Y-m') === $to->format('Y-m') ? $from->format('j').' – '.$day($to) : $day($from).' – '.$day($to);
    }

    private static function month(CarbonImmutable $d): string
    {
        return $d->locale(app()->getLocale())->translatedFormat('F Y');
    }

    private static function lowerDay(CarbonImmutable $d): string
    {
        $day = __(self::NAMES[(int) $d->format('N')]);

        return app()->getLocale() === 'en' ? $day : mb_strtolower($day);
    }

    /** @return list<int> */
    private static function expandDays(string $spec): array
    {
        $days = [];
        foreach (preg_split('/\s*,\s*/', trim($spec)) as $token) {
            $range = array_map('trim', explode('-', $token));
            $from = self::DAYS[ucfirst(strtolower($range[0]))] ?? null;
            $to = isset($range[1]) ? (self::DAYS[ucfirst(strtolower($range[1]))] ?? null) : $from;
            if ($from === null || $to === null) {
                continue;
            }
            // „Sa-Mo” trece peste duminica.
            for ($d = $from, $n = 0; $n < 7; $d = $d % 7 + 1, $n++) {
                $days[] = $d;
                if ($d === $to) {
                    break;
                }
            }
        }

        return array_values(array_unique($days));
    }

    private static function pad(string $time): string
    {
        return str_pad($time, 5, '0', STR_PAD_LEFT);
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
