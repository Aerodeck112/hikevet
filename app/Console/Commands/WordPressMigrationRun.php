<?php

namespace App\Console\Commands;

use App\Services\Import\WordPressMigration;
use Illuminate\Console\Command;

/** Executa pasul de migrare cerut din admin (Sistem → Migrare date). Rulat de cron in fiecare minut. */
class WordPressMigrationRun extends Command
{
    protected $signature = 'hikevet:wordpress-migration';

    protected $description = 'Rulează pasul cerut din admin pentru mutarea datelor din WordPress (descărcare, probă, import, ștergere).';

    public function handle(WordPressMigration $migration): int
    {
        $step = $migration->runPending(fn (string $line) => $this->line($line));
        if ($step) {
            $this->info(WordPressMigration::STEPS[$step].': '.$migration->state()['status']);
        }

        return self::SUCCESS;
    }
}
