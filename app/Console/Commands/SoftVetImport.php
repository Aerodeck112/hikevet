<?php

namespace App\Console\Commands;

use App\Services\Import\SoftVetImporter;
use App\Support\Audit;
use Illuminate\Console\Command;

/** Muta datele din exporturile CSV SoftVet. Implicit doar proba (nu scrie nimic); cu --commit scrie. */
class SoftVetImport extends Command
{
    protected $signature = 'hikevet:softvet-import {dir : Folderul cu fisierele export_*.csv} {--commit : Scrie efectiv in baza de date} {--doctor=* : Potrivire medic: UID=team_member_id}';

    protected $description = 'Importă proprietari, animale, consultații și programări din exporturile SoftVet';

    public function handle(): int
    {
        $map = [];
        foreach ((array) $this->option('doctor') as $pair) {
            [$code, $id] = array_pad(explode('=', $pair, 2), 2, null);
            $map[trim($code)] = $id !== null && $id !== '' ? (int) $id : null;
        }
        $importer = new SoftVetImporter($this->argument('dir'), $map);
        $report = $importer->run(! $this->option('commit'));
        if ($this->option('commit')) {
            Audit::log('import.softvet', null, 'Import SoftVet (linie de comandă)');
        }

        $this->info($report['dry_run'] ? 'PROBĂ: nu s-a scris nimic.' : 'Import scris în baza de date.');
        foreach ($report['counts'] as $file => $counts) {
            $this->line(str_pad($file, 14).' '.collect($counts)->map(fn ($v, $k) => "$k: $v")->implode(' · '));
        }
        $this->line(count($report['warnings']).' avertismente'.(count($report['warnings']) ? ':' : '.'));
        foreach (array_slice($report['warnings'], 0, 40) as $w) {
            $this->line('  - '.$w);
        }

        return self::SUCCESS;
    }
}
