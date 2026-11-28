<?php

namespace App\Services\Cron;

use App\Models\ScheduledTaskRun;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Supravegherea cron-ului: la fiecare rulare noteaza ce PHP a folosit serverul si lista sarcinilor;
 * fiecare sarcina e trecuta in jurnal (scheduled_task_runs). Pagina „Sistem → Cron” citeste de aici
 * si propune comanda exacta pentru cPanel, cu calea si versiunea PHP ale acestui server.
 */
class CronMonitor
{
    public const KEY = 'hikevet.cron_info';

    /** @var array<int, int> obiectul sarcinii => randul din jurnal */
    private array $open = [];

    /** Apelat din cron, in fiecare minut (vezi routes/console.php). */
    public function heartbeat(Schedule $schedule): void
    {
        $now = now();
        Cache::forever('hikevet.last_cron_run', $now->toIso8601String());
        $previous = Cache::get(self::KEY, []);
        $ticks = array_slice(array_merge($previous['ticks'] ?? [], [$now->toIso8601String()]), -90);

        Cache::forever(self::KEY, [
            'at' => $now->toIso8601String(),
            'php_version' => PHP_VERSION,
            'php_binary' => PHP_BINARY,
            'user' => function_exists('get_current_user') ? get_current_user() : null,
            'base_path' => base_path(),
            'ticks' => $ticks,
            'tasks' => collect($schedule->events())->map(fn (Event $e) => [
                'name' => $this->name($e),
                'expression' => $e->expression,
                'next' => $this->next($e->expression, $e->timezone),
            ])->values()->all(),
        ]);
    }

    public function starting(ScheduledTaskStarting $event): void
    {
        try {
            $this->open[spl_object_id($event->task)] = ScheduledTaskRun::query()->insertGetId(['task' => $this->name($event->task), 'started_at' => now()]);
        } catch (Throwable) {
            // Jurnalul nu are voie sa opreasca o sarcina (de ex. inainte de migrare).
        }
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        $code = $event->task->exitCode;
        $this->close($event->task, $code === null || $code === 0, $code, null, $event->runtime);
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        $this->close($event->task, false, $event->task->exitCode, Str::limit($event->exception->getMessage(), 480));
    }

    private function close(Event $task, bool $ok, ?int $exitCode, ?string $error, ?float $runtime = null): void
    {
        $key = spl_object_id($task);
        $id = $this->open[$key] ?? null;
        if (! $id) {
            return;
        }
        try {
            $run = ScheduledTaskRun::query()->find($id);
            if (! $run) {
                return;
            }
            // Dupa o eroare, Laravel anunta si „terminat”: eroarea ramane.
            if ($run->ok === false) {
                return;
            }
            $run->update(['finished_at' => now(), 'ok' => $ok, 'exit_code' => $exitCode, 'error' => $error,
                'duration_ms' => $runtime !== null ? (int) round($runtime * 1000) : (int) $run->started_at->diffInMilliseconds(now(), true)]);
        } catch (Throwable) {
        }
    }

    /** Numele sarcinii, fara calea catre PHP si artisan. */
    public function name(Event $event): string
    {
        if ($event->description) {
            return Str::limit($event->description, 118);
        }
        $command = preg_replace("#^.*?['\"]?artisan['\"]?\s+#", '', (string) $event->command);

        return Str::limit(trim((string) $command) ?: 'sarcină', 118);
    }

    private function next(string $expression, $timezone): ?string
    {
        try {
            return CarbonImmutable::instance((new CronExpression($expression))->getNextRunDate(now(), 0, false, $timezone ?: config('app.timezone')))->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    // ---------------------------------------------------------------- pentru pagina din admin

    public function info(): array
    {
        $info = Cache::get(self::KEY, []);
        $info['at'] ??= Cache::get('hikevet.last_cron_run');

        return $info;
    }

    /** ok: a rulat in ultimele 3 minute; late: in ultima ora; stopped: mai demult; never: niciodata. */
    public function status(): string
    {
        $at = $this->info()['at'] ?? null;
        if (! $at) {
            return 'never';
        }
        $minutes = Carbon::parse($at)->diffInMinutes(now(), true);

        return match (true) {
            $minutes < 3 => 'ok',
            $minutes < 60 => 'late',
            default => 'stopped',
        };
    }

    /** In cate din ultimele 60 de minute a rulat cron-ul (ideal: 60). */
    public function coverage(): ?int
    {
        $ticks = $this->info()['ticks'] ?? [];
        if (! $ticks) {
            return null;
        }
        $since = now()->subHour();

        return collect($ticks)->filter(fn ($t) => Carbon::parse($t)->gt($since))->map(fn ($t) => Carbon::parse($t)->format('YmdHi'))->unique()->count();
    }

    /**
     * Executabilul PHP pentru linia de comanda. Daca cron-ul a rulat deja cu versiunea site-ului, cel folosit de el;
     * altfel cel potrivit versiunii site-ului din locurile obisnuite pe cPanel (EasyApache, CloudLinux).
     */
    public function phpBinary(): string
    {
        $info = $this->info();
        if (! empty($info['php_binary']) && $this->sameMinor($info['php_version'] ?? '')) {
            return $info['php_binary'];
        }

        return $this->candidates()[0]['path'] ?? '/usr/local/bin/php';
    }

    /** @return list<array{path: string, version: ?string, matches: bool}> */
    public function candidates(): array
    {
        $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
        $paths = [
            "/opt/cpanel/ea-php{$v}/root/usr/bin/php",
            "/opt/alt/php{$v}/usr/bin/php",
            $this->cliFromFpm(PHP_BINARY),
            PHP_BINDIR.'/php',
            '/usr/local/bin/php',
            '/usr/bin/php',
        ];
        $site = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $out = [];
        foreach (array_values(array_unique(array_filter($paths))) as $i => $path) {
            if (! $this->exists($path)) {
                continue;
            }
            $version = preg_match('#(?:ea-php|alt/php)(\d)(\d)#', $path, $m) ? $m[1].'.'.$m[2] : null;
            $out[] = ['path' => $path, 'version' => $version, 'matches' => $version === $site, 'order' => $i];
        }
        // Intai cele care sigur au versiunea site-ului, apoi restul in ordinea de mai sus.
        usort($out, fn ($a, $b) => [$b['matches'], -$a['order']] <=> [$a['matches'], -$b['order']]);

        return array_map(fn ($c) => array_diff_key($c, ['order' => 1]), $out);
    }

    /** Pe cPanel site-ul ruleaza prin PHP-FPM (…/sbin/php-fpm); varianta pentru linia de comanda e …/bin/php. */
    public function cliFromFpm(string $binary): ?string
    {
        if (str_contains($binary, 'php-fpm')) {
            return preg_replace('#/sbin/php-fpm[0-9.]*$#', '/bin/php', $binary);
        }

        return preg_match('#/php[0-9.]*$#', $binary) ? $binary : null;
    }

    private function exists(string $path): bool
    {
        try {
            return @is_file($path);
        } catch (Throwable) {
            return false; // open_basedir
        }
    }

    private function sameMinor(string $version): bool
    {
        return str_starts_with($version, PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.');
    }

    /** Comanda exacta pentru cPanel → Cron Jobs (in fiecare minut). */
    public function command(bool $withLog = false): string
    {
        $base = base_path();

        return 'cd '.$base.' && '.$this->phpBinary().' artisan schedule:run >> '
            .($withLog ? $base.'/storage/logs/cron.log' : '/dev/null').' 2>&1';
    }

    /** Ultimele randuri din storage/logs/cron.log, daca cron-ul scrie acolo. */
    public function logTail(int $lines = 40): array
    {
        $file = storage_path('logs/cron.log');
        if (! is_file($file)) {
            return [];
        }
        $handle = fopen($file, 'r');
        fseek($handle, max(0, filesize($file) - 20000));
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return array_slice(array_values(array_filter(array_map('rtrim', explode("\n", $content)))), -$lines);
    }

    /** Sarcinile programate, cu ultima rulare si erorile din ultimele 7 zile. */
    public function tasks(): array
    {
        $tasks = $this->info()['tasks'] ?? [];
        $lastIds = ScheduledTaskRun::query()->selectRaw('task, max(id) as last_id')->groupBy('task')->pluck('last_id', 'task');
        $runs = ScheduledTaskRun::query()->whereIn('id', $lastIds->values())->get()->keyBy('task');
        $failures = ScheduledTaskRun::query()->where('ok', false)->where('started_at', '>', now()->subDays(7))
            ->selectRaw('task, count(*) as n')->groupBy('task')->pluck('n', 'task');

        return collect($tasks)->map(fn ($t) => $t + ['last' => $runs[$t['name']] ?? null, 'failures' => (int) ($failures[$t['name']] ?? 0)])->all();
    }

    public static function frequency(string $expression): string
    {
        return match (true) {
            $expression === '* * * * *' => 'în fiecare minut',
            $expression === '0 * * * *' => 'din oră în oră',
            (bool) preg_match('#^\*/(\d+) \* \* \* \*$#', $expression, $m) => 'la fiecare '.$m[1].' minute',
            (bool) preg_match('#^(\d+) (\d+) \* \* \*$#', $expression, $m) => 'zilnic la '.sprintf('%02d:%02d', $m[2], $m[1]),
            default => $expression,
        };
    }
}
