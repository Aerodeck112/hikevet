<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ScheduledTaskRun;
use App\Services\Cron\CronMonitor;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class CronHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        Cache::forget(CronMonitor::KEY);
        Cache::forget('hikevet.last_cron_run');
    }

    private function monitor(): CronMonitor
    {
        return app(CronMonitor::class);
    }

    public function test_page_shows_the_exact_command_for_this_server_before_the_first_run(): void
    {
        $this->assertSame('never', $this->monitor()->status());
        $command = $this->monitor()->command();
        $this->assertStringStartsWith('cd '.base_path().' && ', $command);
        $this->assertStringEndsWith(' artisan schedule:run >> /dev/null 2>&1', $command);
        $this->assertStringContainsString(base_path().'/storage/logs/cron.log', $this->monitor()->command(true));

        $this->actingAs($this->staff(Role::Admin))->get('/admin/cron')->assertOk()
            ->assertSee('Cron-ul nu a rulat niciodată')->assertSee('schedule:run', false)->assertSee('Once Per Minute', false);
        $this->actingAs($this->staff(Role::Reception))->get('/admin/cron')->assertForbidden();
    }

    public function test_cli_binary_is_derived_from_php_fpm(): void
    {
        $this->assertSame('/opt/cpanel/ea-php83/root/usr/bin/php', $this->monitor()->cliFromFpm('/opt/cpanel/ea-php83/root/usr/sbin/php-fpm'));
        $this->assertSame('/usr/bin/php8.3', $this->monitor()->cliFromFpm('/usr/bin/php8.3'));
        $this->assertNull($this->monitor()->cliFromFpm('/usr/lib/cgi-bin/php-cgi'));
    }

    public function test_heartbeat_records_php_tasks_and_every_run(): void
    {
        $schedule = new Schedule;
        $daily = $schedule->command('hikevet:daily')->dailyAt('07:30')->description('Verificarea zilnică a abonamentelor');
        $queue = $schedule->command('queue:work --stop-when-empty')->everyMinute();

        $this->travelTo('2026-11-28 10:00:00');
        $this->monitor()->heartbeat($schedule);
        $this->travelTo('2026-11-28 10:01:00');
        $this->monitor()->heartbeat($schedule);

        $info = $this->monitor()->info();
        $this->assertSame('ok', $this->monitor()->status());
        $this->assertSame(PHP_VERSION, $info['php_version']);
        $this->assertSame(2, $this->monitor()->coverage());
        $this->assertSame(['Verificarea zilnică a abonamentelor', 'queue:work --stop-when-empty'], array_column($info['tasks'], 'name'));
        $this->assertSame('zilnic la 07:30', CronMonitor::frequency($info['tasks'][0]['expression']));
        // Odata ce a rulat cu versiunea site-ului, comanda propusa foloseste exact PHP-ul cron-ului.
        $this->assertStringContainsString(PHP_BINARY.' artisan schedule:run', $this->monitor()->command());

        event(new ScheduledTaskStarting($daily));
        event(new ScheduledTaskFinished($daily, 1.25));
        event(new ScheduledTaskStarting($queue));
        $queue->exitCode = 1;
        event(new ScheduledTaskFailed($queue, new RuntimeException('Conexiunea SMTP a eșuat')));
        event(new ScheduledTaskFinished($queue, 0.2));

        $ok = ScheduledTaskRun::query()->where('task', 'Verificarea zilnică a abonamentelor')->sole();
        $this->assertTrue($ok->ok);
        $this->assertSame(1250, $ok->duration_ms);
        $bad = ScheduledTaskRun::query()->where('task', 'queue:work --stop-when-empty')->sole();
        $this->assertFalse($bad->ok);
        $this->assertSame('Conexiunea SMTP a eșuat', $bad->error);

        $this->actingAs($this->staff(Role::Admin))->get('/admin/cron')->assertOk()
            ->assertSee('Cron-ul merge')->assertSee('Verificarea zilnică a abonamentelor')->assertSee('Conexiunea SMTP a eșuat')->assertSee('la fel ca site-ul');

        $this->travelTo('2026-11-28 12:00:00');
        $this->assertSame('stopped', $this->monitor()->status());
    }
}
