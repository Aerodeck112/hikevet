<?php

use App\Models\AssistantLog;
use App\Models\ScheduledTaskRun;
use App\Models\StaffAlert;
use App\Services\Campaign\CityExports;
use App\Services\Cron\CronMonitor;
use App\Services\Flow\Alerts\AlertEngine;
use App\Services\Payments\StripeCheckout;
use App\Support\Vitim;
use Illuminate\Support\Facades\Schedule;

// Un singur cron in cPanel, in fiecare minut: php artisan schedule:run (vezi INSTALL_CPANEL.md).
Schedule::command('hikevet:daily')->dailyAt('07:30')->withoutOverlapping()->description('Verificarea zilnică a abonamentelor');
Schedule::command('hikevet:backup --label=zilnic --verify')->dailyAt('02:15')->withoutOverlapping()->description('Backup zilnic');
Schedule::command('auth:clear-resets')->daily()->description('Ștergerea linkurilor de parolă expirate');
Schedule::command('hikevet:campaign-emails')->hourly()->withoutOverlapping()->description('Emailurile campaniei de sterilizare (oprită)');
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping()->description('Trimiterea emailurilor din coadă');
// Mutarea datelor din WordPress, pornita din admin (Sistem → Migrare date); un pas poate dura mai multe minute.
Schedule::command('hikevet:wordpress-migration')->everyMinute()->withoutOverlapping(180)->description('Mutarea datelor din WordPress (pornită din admin)');
// Semnul ca cron-ul merge: ora, PHP-ul folosit de server si lista sarcinilor (Sistem → Cron).
Schedule::call(fn () => app(CronMonitor::class)->heartbeat(app(Illuminate\Console\Scheduling\Schedule::class)))->everyMinute()->name('Semnal cron');
// Exporturile pentru Primarie trec prin storage/app/private/tmp; ce ramane dupa un export intrerupt se sterge.
Schedule::call(function () {
    foreach (glob(storage_path('app/private/tmp/hv-*')) ?: [] as $path) {
        if (filemtime($path) < time() - 6 * 3600) {
            is_dir($path) ? CityExports::removeDir($path) : @unlink($path);
        }
    }
})->hourly()->name('Curățarea fișierelor temporare');
// Platile online ramase „in curs” (clientul a inchis pagina, notificarea Stripe nu a ajuns) se verifica la Stripe.
Schedule::call(fn () => app(StripeCheckout::class)->reconcilePending())->everyFifteenMinutes()->name('Verificarea plăților online rămase în curs')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [AssistantLog::class, ScheduledTaskRun::class, StaffAlert::class]])->dailyAt('03:10')->description('Curățarea jurnalelor vechi');

// Flux clinic: repetarea alertelor pana la preluare si escaladarea la medic (cron-ul ruleaza schedule:run in fiecare minut).
Schedule::call(fn () => app(AlertEngine::class)->tick())->everyTenSeconds()->name('Alerte flux clinic');

// Panoul VITIM AI: semnalul orar (versiuni, spațiu liber). Fără date despre clienți sau pacienți; fără cod nu trimite nimic.
Schedule::call(fn () => Vitim::heartbeat())->hourly()->name('vitim-semnal')->withoutOverlapping(5);
