<?php

namespace App\Services\Import;

use App\Services\Legacy\LegacyArchive;
use App\Services\Wallet\WalletRuleSync;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Mutarea datelor din WordPress-ul vechi fara terminal: modulul „HiKeVet – mutarea datelor” instalat pe site-ul
 * vechi raspunde cu o cheie; platforma descarca tabelele intr-o copie SQLite separata (nu in baza ei) si fisierele
 * necesare (PDF-uri, fotografii, acte), apoi ruleaza proba si importul cu importatoarele existente.
 *
 * Pasii grei ruleaza din cron (hikevet:wordpress-migration), fara limita de timp a paginilor web.
 * Starea si jurnalul stau in storage/app/private/wordpress-import/state.json (fara date personale).
 */
class WordPressMigration
{
    public const STEPS = ['download' => 'Descărcarea datelor', 'dryrun' => 'Proba', 'import' => 'Importul', 'cleanup' => 'Ștergerea copiei'];

    /** Tabele de sistem care nu contin date ale clinicii (jurnale de securitate, cache-uri). */
    public const SKIP_TABLES = '/^(wf|litespeed|actionscheduler_logs|wc_sessions|woocommerce_sessions|yoast_|redirection_404|aiowps_|wpmailsmtp_debug|e_events)/i';

    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'];

    private const IDENTIFIER = '/^[A-Za-z0-9_]{1,64}$/';

    /** O cale primita de la site-ul vechi: relativa, fara „..”, fara „\\” si doar cu extensiile documentelor. */
    public static function safeRemotePath(string $path): bool
    {
        return $path !== '' && strlen($path) <= 400 && ! str_contains($path, "\0") && ! str_contains($path, '\\')
            && ! str_starts_with($path, '/') && ! preg_match('#(^|/)\.\.?(/|$)#', $path) && ! preg_match('#[\x00-\x1f]#', $path)
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    public function dir(): string
    {
        return storage_path('app/private/wordpress-import');
    }

    public function sqlitePath(): string
    {
        return $this->dir().'/sursa.sqlite';
    }

    public function uploadsPath(): string
    {
        return $this->dir().'/uploads';
    }

    // ---------------------------------------------------------------- legatura si stare

    /** @return array{url: string, key: string}|null */
    public function credentials(): ?array
    {
        $saved = Settings::get('wordpress.export');

        return is_array($saved) && ! empty($saved['url']) && ! empty($saved['key']) ? $saved : null;
    }

    public function saveCredentials(string $url, string $key): void
    {
        $url = rtrim(trim($url), '/');
        // Doar https: datele si fisierele vin de pe site-ul vechi si nu trebuie sa poata fi schimbate pe drum.
        $url = 'https://'.preg_replace('#^[a-z]+://#i', '', $url);
        Settings::set('wordpress.export', ['url' => $url, 'key' => trim($key)], true);
    }

    public function forgetCredentials(): void
    {
        Settings::set('wordpress.export', null, true);
    }

    public function state(): array
    {
        $path = $this->dir().'/state.json';
        $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return (is_array($state) ? $state : []) + ['request' => null, 'status' => 'idle', 'step' => null, 'progress' => [], 'log' => [],
            'downloaded' => false, 'dry_run_ok' => false, 'imported' => false];
    }

    private function save(array $state): void
    {
        File::ensureDirectoryExists($this->dir(), 0700);
        $state['log'] = array_slice($state['log'] ?? [], -80);
        file_put_contents($this->dir().'/state.json', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function note(array &$state, string $message): void
    {
        $state['log'][] = now()->format('d.m H:i:s').' · '.$message;
        $this->save($state);
    }

    /** Cererea din admin: se executa la urmatoarea rulare a cron-ului (cel mult un minut). */
    public function request(string $step): void
    {
        if (! array_key_exists($step, self::STEPS)) {
            throw new RuntimeException('Pas necunoscut.');
        }
        $state = $this->state();
        // Un pas „in curs” de peste 3 ore s-a oprit fara sa apuce sa scrie (de ex. serverul a fost repornit).
        if ($state['status'] === 'running' && isset($state['started_at']) && now()->subHours(3)->gt($state['started_at'])) {
            $state['status'] = 'failed';
            $this->note($state, 'Pasul anterior nu s-a încheiat în 3 ore; poate fi pornit din nou.');
        }
        if ($state['status'] === 'running') {
            throw new RuntimeException('Un pas rulează deja. Așteaptă să se termine.');
        }
        if ($step === 'dryrun' && ! $state['downloaded']) {
            throw new RuntimeException('Întâi descarcă datele.');
        }
        if ($step === 'import' && ! $state['dry_run_ok']) {
            throw new RuntimeException('Întâi rulează proba și verifică rezultatul.');
        }
        $state['request'] = $step;
        $state['status'] = 'queued';
        $this->note($state, self::STEPS[$step].': pornește la următoarea rulare a cron-ului.');
    }

    // ---------------------------------------------------------------- conexiunea catre copie

    /**
     * Conexiunea „wp” catre copia descarcata. Daca .env indica o baza WordPress (WP_DB_DATABASE), aceea are prioritate
     * (calea veche, cu export SQL); altfel se foloseste copia SQLite, daca exista.
     */
    public function connect(): bool
    {
        if (filled(config('database.connections.wp.database')) && config('database.connections.wp.driver') !== 'sqlite') {
            return true;
        }
        if (! is_file($this->sqlitePath())) {
            return false;
        }
        config(['database.connections.wp' => ['driver' => 'sqlite', 'database' => $this->sqlitePath(), 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('wp');

        return true;
    }

    // ---------------------------------------------------------------- legatura cu site-ul vechi

    private function call(string $what, array $params = [], ?string $sink = null)
    {
        $credentials = $this->credentials() ?? throw new RuntimeException('Lipsesc adresa site-ului vechi și cheia.');
        $request = Http::asForm()->timeout($sink ? 600 : 120)->connectTimeout(20)->retry(3, 2000, throw: false)
            ->withUserAgent('HiKeVet-Migrare/1.0');
        if ($sink) {
            $request = $request->sink($sink);
        }
        $response = $request->post($credentials['url'].'/wp-admin/admin-ajax.php', ['action' => 'hikevet_export', 'what' => $what, 'key' => $credentials['key']] + $params);

        if ($response->status() === 403) {
            throw new RuntimeException('Site-ul vechi a refuzat cheia. Verifică cheia din WordPress → Instrumente → Mutare HiKeVet.');
        }
        if (! $response->successful()) {
            $error = $sink ? null : ($response->json('error') ?? null);
            throw new RuntimeException('Site-ul vechi a răspuns cu eroarea '.$response->status().($error ? ': '.$error : '').'. Este activ modulul „HiKeVet – mutarea datelor”?');
        }

        return $response;
    }

    /** Verifica legatura: intoarce ce contine site-ul vechi (tabele, randuri). */
    public function manifest(): array
    {
        $manifest = $this->call('manifest')->json();
        if (! is_array($manifest) || empty($manifest['prefix']) || ! isset($manifest['tables'])) {
            throw new RuntimeException('Răspunsul site-ului vechi nu pare să vină de la modulul HiKeVet. Verifică adresa.');
        }

        return $manifest;
    }

    // ---------------------------------------------------------------- pasii

    /** Ruleaza pasul cerut din admin, daca exista unul. Apelat din cron. */
    public function runPending(?callable $out = null): ?string
    {
        $state = $this->state();
        if ($state['status'] !== 'queued' || ! $state['request']) {
            return null;
        }
        $step = $state['request'];
        $state = array_merge($state, ['status' => 'running', 'step' => $step, 'request' => null, 'started_at' => now()->toIso8601String()]);
        $this->note($state, self::STEPS[$step].': a pornit.');

        try {
            match ($step) {
                'download' => $this->download($state, $out),
                'dryrun' => $this->dryRun($state),
                'import' => $this->import($state),
                'cleanup' => $this->cleanup($state),
            };
            $state = $this->state();
            $state['status'] = 'done';
            $this->note($state, self::STEPS[$step].': gata.');
        } catch (Throwable $e) {
            report($e);
            $state = $this->state();
            $state['status'] = 'failed';
            $this->note($state, self::STEPS[$step].' s-a oprit: '.$e->getMessage());
        }

        return $step;
    }

    private function download(array &$state, ?callable $out): void
    {
        $manifest = $this->manifest();
        $prefix = $manifest['prefix'];
        File::ensureDirectoryExists($this->uploadsPath(), 0700);
        $state['downloaded'] = false;
        $state['dry_run_ok'] = false;
        $state['source'] = ['site' => $manifest['site'] ?? null, 'wordpress' => $manifest['wordpress'] ?? null, 'prefix' => $prefix];

        // Copia se reface de la zero de fiecare data: e mica si asa reflecta exact site-ul vechi in acest moment.
        @unlink($this->sqlitePath());
        $pdo = new PDO('sqlite:'.$this->sqlitePath());
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = OFF; PRAGMA synchronous = OFF');

        $tables = 0;
        $rows = 0;
        if (! preg_match(self::IDENTIFIER, (string) $prefix)) {
            throw new RuntimeException('Prefixul tabelelor trimis de site-ul vechi nu este valid.');
        }
        foreach ($manifest['tables'] as $table) {
            $name = (string) $table['name'];
            // Numele vin de pe site-ul vechi: doar litere, cifre si „_”, ca sa nu poata strecura comenzi SQL.
            if (! preg_match(self::IDENTIFIER, $name) || ! str_starts_with($name, $prefix) || preg_match(self::SKIP_TABLES, substr($name, strlen($prefix)))) {
                continue;
            }
            $rows += $this->downloadTable($pdo, $name);
            $tables++;
            $state['progress'] = ['tables' => $tables, 'rows' => $rows, 'current' => $name];
            $this->save($state);
            $out && $out("{$name}: gata");
        }
        $this->note($state, "Date: {$tables} tabele, {$rows} rânduri.");
        $pdo = null;

        // Fisierele: doar cele la care trimit datele (contracte, fotografii, acte) si folderul cu contracte.
        $this->connect();
        $wanted = $this->referencedFiles(new WordPressSource('wp'));
        $available = collect($this->call('files')->json('files') ?? [])->keyBy('path');
        $files = $bytes = $missing = 0;
        foreach ($available as $path => $file) {
            if (! isset($wanted[$path]) && ! str_starts_with($path, 'hikevet-contracte/')) {
                continue;
            }
            unset($wanted[$path]);
            $path = (string) $path;
            if (! self::safeRemotePath($path)) {
                continue; // cale suspecta trimisa de site-ul vechi: nu se scrie nimic in afara dosarului de import
            }
            $target = $this->uploadsPath().'/'.$path;
            if (is_file($target) && filesize($target) === (int) $file['size']) {
                $files++;

                continue; // deja descarcat la o rulare anterioara
            }
            File::ensureDirectoryExists(dirname($target), 0700);
            $root = realpath($this->uploadsPath());
            $dir = realpath(dirname($target));
            if ($root === false || $dir === false || ! str_starts_with($dir.'/', $root.'/')) {
                continue;
            }
            $response = $this->call('file', ['path' => $path], $target.'.part');
            $sha = $response->header('X-HV-Sha256');
            if ($sha && ! hash_equals($sha, hash_file('sha256', $target.'.part'))) {
                @unlink($target.'.part');
                throw new RuntimeException('Fișierul '.$path.' a ajuns incomplet. Pornește din nou descărcarea; ce e deja descărcat nu se mai ia o dată.');
            }
            rename($target.'.part', $target);
            $files++;
            $bytes += (int) $file['size'];
            if ($files % 25 === 0) {
                $state['progress'] = ['tables' => $tables, 'rows' => $rows, 'files' => $files, 'mb' => round($bytes / 1048576, 1)];
                $this->save($state);
            }
        }
        $missing = count($wanted);
        $state['progress'] = ['tables' => $tables, 'rows' => $rows, 'files' => $files, 'mb' => round($bytes / 1048576, 1), 'missing_files' => $missing];
        $state['downloaded'] = true;
        $state['downloaded_at'] = now()->toIso8601String();
        $this->note($state, "Fișiere: {$files} (".round($bytes / 1048576, 1).' MB noi)'.($missing ? ", {$missing} menționate în date dar inexistente pe site-ul vechi (apar în raportul probei)" : '').'.');
        Audit::log('import.wordpress_download', null, "Date WordPress descărcate: {$tables} tabele, {$rows} rânduri, {$files} fișiere");
    }

    private function downloadTable(PDO $pdo, string $name): int
    {
        $offset = 0;
        $count = 0;
        $insert = null;
        do {
            $page = $this->call('table', ['table' => $name, 'offset' => $offset, 'limit' => 500])->json();
            if (! is_array($page) || ! isset($page['columns'])) {
                throw new RuntimeException('Răspuns neașteptat pentru tabelul '.$name.'.');
            }
            if ($insert === null) {
                $columns = $page['columns'];
                $pdo->exec('DROP TABLE IF EXISTS "'.$name.'"');
                $pdo->exec('CREATE TABLE "'.$name.'" ('.implode(', ', array_map(fn ($c) => '"'.preg_replace('/[^A-Za-z0-9_]/', '', (string) $c['name']).'" '.$this->sqliteType((string) $c['type']), $columns)).')');
                $insert = $pdo->prepare('INSERT INTO "'.$name.'" VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')');
            }
            $pdo->beginTransaction();
            foreach ($page['rows'] as $row) {
                $insert->execute(array_map(fn ($v) => is_array($v) && isset($v['b64']) ? base64_decode($v['b64']) : $v, $row));
                $count++;
            }
            $pdo->commit();
            $offset += count($page['rows']);
        } while (! ($page['done'] ?? true) && count($page['rows']) > 0);

        return $count;
    }

    /** Tipul MySQL devine afinitatea SQLite potrivita, ca valorile numerice sa se compare ca numere. */
    private function sqliteType(string $mysql): string
    {
        $mysql = strtolower($mysql);

        return match (true) {
            str_contains($mysql, 'int') => 'INTEGER',
            str_starts_with($mysql, 'decimal'), str_starts_with($mysql, 'float'), str_starts_with($mysql, 'double') => 'REAL',
            str_contains($mysql, 'blob') || str_starts_with($mysql, 'binary') || str_starts_with($mysql, 'varbinary') => 'BLOB',
            default => 'TEXT',
        };
    }

    /**
     * Fisierele din uploads la care trimit datele clinicii: tabelele hv_* (campania, Wallet) si meta-urile hv_* (contracte,
     * consimtaminte). Nu se iau imaginile site-ului vechi, pe care platforma noua le are deja.
     *
     * @return array<string, true> cale relativa in uploads
     */
    public function referencedFiles(WordPressSource $source): array
    {
        $found = [];
        $extensions = implode('|', self::EXTENSIONS);
        $scan = function (?string $text) use (&$found, $extensions) {
            if (! is_string($text) || ! str_contains($text, 'uploads/')) {
                return;
            }
            $text = str_replace(['\\/', '%2F', '%2f'], '/', $text);
            if (preg_match_all('#uploads/([^"\'\s<>|,;?\#\]\)]+?\.(?:'.$extensions.'))#i', $text, $m)) {
                foreach ($m[1] as $relative) {
                    $relative = rawurldecode($relative);
                    if (! str_contains($relative, '..')) {
                        $found[$relative] = true;
                    }
                }
            }
        };

        $prefix = $source->prefix();
        foreach ($source->tables() as $table) {
            $short = substr($table, strlen($prefix));
            if (str_starts_with($short, 'hv_')) {
                foreach ($source->db()->table($table)->cursor() as $row) {
                    foreach ((array) $row as $value) {
                        $scan(is_string($value) ? $value : null);
                    }
                }
            }
        }
        foreach (['usermeta', 'postmeta'] as $meta) {
            if ($source->has($meta)) {
                foreach ($source->table($meta)->where('meta_key', 'like', 'hv_%')->orWhere('meta_key', 'like', '_hv_%')->cursor() as $row) {
                    $scan($row->meta_value);
                }
            }
        }

        return $found;
    }

    private function dryRun(array &$state): void
    {
        $this->connect() || throw new RuntimeException('Copia datelor lipsește. Descarcă din nou.');
        $source = new WordPressSource('wp');
        $source->prefix();
        if ($broken = $source->doubleEncoding()) {
            throw new RuntimeException('Diacriticele din copie par stricate ('.implode(', ', array_keys($broken)).'). Nu s-a importat nimic.');
        }
        $core = (new WordPressCoreImporter($source))->run(true, null, $this->uploadsPath());
        $sterilization = (new SterilizationImporter($source))->run(true, $this->uploadsPath());
        $state = $this->state();
        $state['dry_run_ok'] = $core->status === 'finished' && $sterilization->status === 'finished';
        $state['dry_run_batches'] = [$core->id, $sterilization->id];
        $this->note($state, 'Proba: loturile #'.$core->id.' și #'.$sterilization->id.($state['dry_run_ok'] ? '. Verifică totalurile mai jos.' : '. Proba nu s-a încheiat; vezi erorile.'));
        Audit::log('import.dry_run', null, 'Probă import WordPress din admin (fără terminal)');
    }

    private function import(array &$state): void
    {
        $this->connect() || throw new RuntimeException('Copia datelor lipsește. Descarcă din nou.');
        $source = new WordPressSource('wp');

        $this->note($state, 'Backup al platformei înainte de import…');
        if (Artisan::call('hikevet:backup', ['--label' => 'inainte-de-import-wordpress', '--verify' => true]) !== 0) {
            throw new RuntimeException('Backupul de siguranță nu a reușit, așa că importul nu a pornit. '.trim(Artisan::output()));
        }

        $core = (new WordPressCoreImporter($source))->run(false, null, $this->uploadsPath());
        $state = $this->state();
        $this->note($state, 'Conturi, animale, contracte, Wallet, consimțăminte: lotul #'.$core->id.' ('.$core->status.').');
        $wallet = app(WalletRuleSync::class)->run();
        $state = $this->state();
        $this->note($state, 'Wallet adus la regula nouă (bonus egal cu suma depusă, doar la servicii; o treime din bani la produse) pentru '.$wallet['clients'].' clienți.');
        $sterilization = (new SterilizationImporter($source))->run(false, $this->uploadsPath());
        $state = $this->state();
        $this->note($state, 'Arhiva campaniei de sterilizare: lotul #'.$sterilization->id.' ('.$sterilization->status.').');
        $stats = app(LegacyArchive::class)->snapshot($source);
        $state = $this->state();
        $this->note($state, 'Arhiva brută WordPress: '.$stats['tables'].' tabele, '.$stats['rows'].' rânduri.');

        $state['imported'] = $core->status === 'finished' && $sterilization->status === 'finished';
        $state['imported_at'] = now()->toIso8601String();
        $this->save($state);
        Audit::log('import.wordpress', null, 'Import WordPress din admin: loturile #'.$core->id.', #'.$sterilization->id);
    }

    private function cleanup(array &$state): void
    {
        DB::purge('wp');
        $keep = ['log' => $state['log'] ?? [], 'imported' => $state['imported'] ?? false, 'imported_at' => $state['imported_at'] ?? null];
        foreach (File::allFiles($this->dir(), true) as $file) {
            @unlink($file->getPathname());
        }
        File::deleteDirectory($this->dir(), true);
        $this->forgetCredentials();
        $state = array_merge($this->state(), $keep, ['downloaded' => false, 'dry_run_ok' => false, 'progress' => []]);
        $this->note($state, 'Copia datelor, fișierele descărcate și cheia au fost șterse de pe server.');
        Audit::log('import.wordpress_cleanup', null, 'Copia WordPress descărcată a fost ștearsă');
    }

    /** Pentru pagina din admin: cate ceva despre copie, fara date personale. */
    public function summary(): ?array
    {
        if (! $this->connect() || ! is_file($this->sqlitePath())) {
            return null;
        }
        try {
            $source = new WordPressSource('wp');
            $prefix = $source->prefix();
            $count = fn (string $t) => $source->has($t) ? $source->table($t)->count() : null;

            return [
                'Conturi WordPress' => $count('users'),
                'Contracte de abonament' => $source->has('posts') ? $source->table('posts')->where('post_type', 'hv_abon_sub')->count() : null,
                'Mișcări Wallet' => $count('hv_wallet_tx'),
                'Tratamente' => $count('hv_treatments'),
                'Consimțăminte' => $source->has('posts') ? $source->table('posts')->where('post_type', 'hv_consent')->count() : null,
                'Dosare campanie sterilizare' => $count('hv_st_cases'),
                'Fișiere descărcate' => is_dir($this->uploadsPath()) ? count(File::allFiles($this->uploadsPath())) : 0,
                'Prefix tabele' => $prefix,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    public function sqliteAvailable(): bool
    {
        return extension_loaded('pdo_sqlite');
    }
}
