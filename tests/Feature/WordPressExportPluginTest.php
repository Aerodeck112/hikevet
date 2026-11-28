<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Modulul pentru WordPress-ul vechi, rulat intr-un WordPress simulat (tests/fixtures/wp-plugin-harness.php). */
class WordPressExportPluginTest extends TestCase
{
    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads = sys_get_temp_dir().'/hv-plugin-'.uniqid();
        mkdir($this->uploads.'/hikevet-contracte', 0777, true);
        file_put_contents($this->uploads.'/hikevet-contracte/contract_1.pdf', '%PDF sintetic');
        file_put_contents($this->uploads.'/hikevet-contracte/contract_1-300x200.jpg', 'varianta');
        file_put_contents($this->uploads.'/shell.php', '<?php echo 1;');
        file_put_contents(dirname($this->uploads).'/secret-'.basename($this->uploads).'.pdf', 'in afara uploads');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->uploads.'/hikevet-contracte/*') ?: []);
        @rmdir($this->uploads.'/hikevet-contracte');
        @unlink($this->uploads.'/shell.php');
        @rmdir($this->uploads);
        @unlink(dirname($this->uploads).'/secret-'.basename($this->uploads).'.pdf');
        parent::tearDown();
    }

    /** @return array{0: int, 1: string} status HTTP si corpul raspunsului */
    private function plugin(array $post): array
    {
        $process = new Process([PHP_BINARY, base_path('tests/fixtures/wp-plugin-harness.php'), resource_path('wordpress/hikevet-export/hikevet-export.php'), $this->uploads, json_encode($post)]);
        $process->run();

        return [(int) $process->getErrorOutput(), $process->getOutput()];
    }

    public function test_wrong_or_missing_key_is_refused(): void
    {
        [$status, $body] = $this->plugin(['what' => 'manifest', 'key' => 'hv_cheie_gresita']);
        $this->assertSame(403, $status);
        $this->assertStringContainsString('Cheie gre', $body);
        $this->assertSame(403, $this->plugin(['what' => 'manifest'])[0]);
    }

    public function test_manifest_lists_only_this_sites_tables(): void
    {
        [$status, $body] = $this->plugin(['what' => 'manifest', 'key' => 'hv_cheie_corecta']);
        $this->assertSame(200, $status, $body);
        $manifest = json_decode($body, true);
        $this->assertSame('wpx_', $manifest['prefix']);
        $this->assertSame([['name' => 'wpx_users', 'rows' => 6]], $manifest['tables']);
    }

    public function test_table_pages_keep_types_and_encode_binary_values(): void
    {
        [, $body] = $this->plugin(['what' => 'table', 'key' => 'hv_cheie_corecta', 'table' => 'wpx_users', 'offset' => 4, 'limit' => 5]);
        $page = json_decode($body, true);
        $this->assertSame('bigint(20) unsigned', $page['columns'][0]['type']);
        $this->assertCount(2, $page['rows']);
        $this->assertTrue($page['done']);
        $this->assertSame(['b64' => base64_encode("\xFF\x00\xFE")], $page['rows'][1][1]);
        $this->assertSame(404, $this->plugin(['what' => 'table', 'key' => 'hv_cheie_corecta', 'table' => 'altsite_users'])[0]);
    }

    public function test_only_pdfs_and_images_inside_uploads_can_leave(): void
    {
        [, $body] = $this->plugin(['what' => 'files', 'key' => 'hv_cheie_corecta']);
        $this->assertSame(['hikevet-contracte/contract_1.pdf'], array_column(json_decode($body, true)['files'], 'path'));

        [$status, $body] = $this->plugin(['what' => 'file', 'key' => 'hv_cheie_corecta', 'path' => 'hikevet-contracte/contract_1.pdf']);
        $this->assertSame(200, $status);
        $this->assertSame('%PDF sintetic', $body);
        foreach (['shell.php', '../secret-'.basename($this->uploads).'.pdf', '/etc/passwd'] as $path) {
            $this->assertSame(404, $this->plugin(['what' => 'file', 'key' => 'hv_cheie_corecta', 'path' => $path])[0], $path);
        }
    }
}
