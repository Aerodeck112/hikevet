<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\ImportBatch;
use App\Models\SterilizationCase;
use App\Models\User;
use App\Services\Import\WordPressMigration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Mutarea fara terminal: platforma ia datele de la modulul „hikevet-export” al site-ului vechi (simulat aici
 * cu baza WordPress sintetica), le pune intr-o copie SQLite, ruleaza proba si importul. Date 100% fictive.
 */
class WordPressMigrationTest extends WordPressFixtureTestCase
{
    private const KEY = 'hv_cheie_de_test_0123456789abcdef0123456789abcdef';

    private array $tables = [];

    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 09:00:00');
        File::deleteDirectory(storage_path('app/private/wordpress-import'));

        // O imagine a site-ului vechi, la care nu trimite nicio data: nu trebuie descarcata.
        mkdir($this->uploads.'/2023/05', 0777, true);
        file_put_contents($this->uploads.'/2023/05/coperta-site.jpg', 'imagine-site');

        // „Site-ul vechi”: tabelele sintetice, servite exact ca modulul WordPress (pagini, tipuri MySQL).
        $wp = DB::connection('wp');
        foreach (\App\Support\Tables::of('wp') as $table) {
            $columns = collect($wp->select('PRAGMA table_info("'.$table.'")'))->map(fn ($c) => ['name' => $c->name,
                'type' => str_contains(strtolower($c->type), 'int') ? 'bigint(20) unsigned' : 'longtext', 'null' => true, 'key' => $c->pk ? 'PRI' : ''])->all();
            $this->tables[$table] = ['columns' => $columns, 'rows' => array_map(fn ($r) => array_values((array) $r), $wp->table($table)->get()->all())];
        }
        Http::fake(fn (Request $request) => $this->oldSite($request));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/wordpress-import'));
        @unlink($this->uploads.'/2023/05/coperta-site.jpg');
        @rmdir($this->uploads.'/2023/05');
        @rmdir($this->uploads.'/2023');
        parent::tearDown();
    }

    private function oldSite(Request $request)
    {
        $data = $request->data();
        $this->requests[] = $data['what'] ?? null;
        if ($request->url() !== 'https://vechi.example.test/wp-admin/admin-ajax.php' || ($data['action'] ?? '') !== 'hikevet_export') {
            return Http::response(['error' => 'nu'], 404);
        }
        if (($data['key'] ?? '') !== self::KEY) {
            return Http::response(['error' => 'Cheie greșită sau lipsă.'], 403);
        }

        return match ($data['what']) {
            'manifest' => Http::response(['plugin' => '1.0.0', 'wordpress' => '6.8', 'prefix' => self::P, 'site' => 'https://vechi.example.test/',
                'tables' => collect($this->tables)->map(fn ($t, $name) => ['name' => $name, 'rows' => count($t['rows'])])->values()->all()
                    + [999 => ['name' => self::P.'wfhits', 'rows' => 5000]]]),
            'table' => Http::response([
                'table' => $data['table'], 'columns' => $this->tables[$data['table']]['columns'],
                'rows' => array_slice($this->tables[$data['table']]['rows'], (int) $data['offset'], (int) $data['limit']),
                'done' => (int) $data['offset'] + (int) $data['limit'] >= count($this->tables[$data['table']]['rows']),
            ]),
            'files' => Http::response(['files' => collect(File::allFiles($this->uploads))->map(fn ($f) => ['path' => str_replace('\\', '/', $f->getRelativePathname()), 'size' => $f->getSize()])->values()->all()]),
            'file' => is_file($this->uploads.'/'.$data['path'])
                ? Http::response(file_get_contents($this->uploads.'/'.$data['path']), 200, ['X-HV-Sha256' => hash_file('sha256', $this->uploads.'/'.$data['path'])])
                : Http::response(['error' => 'Fișier indisponibil.'], 404),
        };
    }

    private function migration(): WordPressMigration
    {
        return app(WordPressMigration::class);
    }

    public function test_wrong_key_is_reported_in_plain_words(): void
    {
        $this->migration()->saveCredentials('vechi.example.test', 'cheie-gresita');

        $this->expectExceptionMessage('Site-ul vechi a refuzat cheia');
        $this->migration()->manifest();
    }

    public function test_download_dry_run_import_and_cleanup_without_a_terminal(): void
    {
        Mail::fake();
        $m = $this->migration();
        $m->saveCredentials('https://vechi.example.test/', self::KEY);
        $this->assertSame('6.8', $m->manifest()['wordpress']);

        // Pasii se fac in ordine; fiecare ruleaza din cron.
        $this->assertNull($m->runPending());
        try {
            $m->request('dryrun');
            $this->fail('Proba nu poate porni înaintea descărcării.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('descarcă', $e->getMessage());
        }

        $m->request('download');
        $this->assertSame('queued', $m->state()['status']);
        $this->artisan('hikevet:wordpress-migration')->assertSuccessful();
        $state = $m->state();
        $this->assertSame('done', $state['status'], implode("\n", $state['log']));
        $this->assertTrue($state['downloaded']);
        $this->assertNotContains(self::P.'wfhits', \App\Support\Tables::of('wp')); // jurnalul Wordfence nu se ia
        $this->assertSame('Client.Import@Example.com', DB::connection('wp')->table(self::P.'users')->where('ID', 41)->value('user_email'));
        $this->assertSame(41, DB::connection('wp')->table(self::P.'users')->where('ID', 41)->value('ID')); // numerele raman numere

        // Fisierele: PDF-ul contractului, semnatura si fotografia din dosar; nu si imaginile site-ului vechi.
        $dir = storage_path('app/private/wordpress-import/uploads');
        $this->assertFileExists($dir.'/hikevet-contracte/contract_20260302_100500_abc123.pdf');
        $this->assertFileExists($dir.'/2026/08/pacient-2.jpg');
        $this->assertFileDoesNotExist($dir.'/2023/05/coperta-site.jpg');
        $this->assertSame(1, $state['progress']['missing_files']); // lipsa.jpg: mentionata in dosar, inexistenta pe site

        $m->request('dryrun');
        $m->runPending();
        $state = $m->state();
        $this->assertTrue($state['dry_run_ok'], implode("\n", $state['log']));
        $this->assertSame(0, Contract::query()->count()); // proba nu scrie
        $this->assertSame(2, ImportBatch::query()->where('dry_run', true)->count());

        Artisan::shouldReceive('call')->once()->with('hikevet:backup', ['--label' => 'inainte-de-import-wordpress', '--verify' => true])->andReturn(0);
        $m->request('import');
        $m->runPending();
        $state = $m->state();
        $this->assertTrue($state['imported'], implode("\n", $state['log']));
        $contract = Contract::query()->where('wp_post_id', 900)->sole();
        $this->assertNotNull($contract->pdf_path);
        $this->assertTrue(User::query()->where('email', 'client.import@example.com')->exists());
        $this->assertSame(3, SterilizationCase::query()->count());
        Mail::assertNothingSent();

        $m->request('cleanup');
        $m->runPending();
        $this->assertDirectoryDoesNotExist($dir);
        $this->assertFileDoesNotExist($m->sqlitePath());
        $this->assertNull($m->credentials());
        $this->assertTrue($m->state()['imported']); // jurnalul si rezultatul raman
        $this->assertNotContains(null, $this->requests);
    }

    public function test_admin_page_and_plugin_download_require_the_import_permission(): void
    {
        $admin = $this->staff(\App\Enums\Role::Admin);
        $this->actingAs($admin)->get('/admin/data-migration')->assertOk()->assertSee('hikevet-export.zip');
        $zip = $this->actingAs($admin)->get(route('admin.wordpress-plugin'))->assertOk();
        $this->assertStringContainsString('hikevet-export.zip', $zip->headers->get('content-disposition'));

        $this->actingAs($this->staff(\App\Enums\Role::Reception))->get('/admin/data-migration')->assertForbidden();
        $this->actingAs($this->staff(\App\Enums\Role::Reception))->get(route('admin.wordpress-plugin'))->assertForbidden();
    }
}
