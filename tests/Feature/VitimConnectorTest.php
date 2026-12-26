<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Support\Vitim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Conectorul VITIM AI: doar semnalul orar si remedierile SEO semnate. Cod de conectare si date fictive. */
class VitimConnectorTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = '<html><head><title>Pagina test</title></head><body><main><p>Un paragraf de test suficient de lung pentru a putea deveni descrierea paginii in remediere.</p></main></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        $this->app->useStoragePath(sys_get_temp_dir().'/hv-vitim-'.Str::random(8));
        Vitim::forget();
        foreach (['/vitim-test/pagina', '/campanie/vitim-test', '/admin/vitim-test'] as $path) {
            Route::middleware('web')->get($path, fn () => response(self::HTML));
        }
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Vitim::forget();
        parent::tearDown();
    }

    private function connect(): void
    {
        $code = 'VITIM1-'.rtrim(strtr(base64_encode(json_encode(['u' => 'https://ai.vitim.test', 'k' => 'cheie-site-fictiva', 's' => 'secret-fictiv'])), '+/', '-_'), '=');
        config(['services.vitim.code' => $code]);
    }

    private function command(array $payload, ?string $nonce = null, string $secret = 'secret-fictiv')
    {
        $body = json_encode($payload);
        $ts = (string) time();
        $nonce ??= Str::random(24);

        return $this->call('POST', '/vitim/command', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_VITIM_KEY' => 'cheie-site-fictiva', 'HTTP_X_VITIM_TIMESTAMP' => $ts, 'HTTP_X_VITIM_NONCE' => $nonce,
            'HTTP_X_VITIM_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$nonce.'.'.$body, $secret),
        ], $body);
    }

    public function test_without_a_connection_code_the_connector_does_nothing(): void
    {
        Http::fake();
        $this->assertFalse(Vitim::heartbeat());
        $this->command(['action' => 'scan'])->assertStatus(401);
        $this->get('/llms.txt')->assertNotFound();
        Http::assertNothingSent();
        $this->assertStringNotContainsString('ai.vitim', $this->get('/')->getContent(), 'Asistentul de chat al panoului nu se încarcă.');
    }

    public function test_heartbeat_sends_only_technical_data_signed(): void
    {
        $this->connect();
        Http::fake(['ai.vitim.test/*' => Http::response(['ok' => true])]);
        $this->assertTrue(Vitim::heartbeat());
        Http::assertSent(function (HttpRequest $r) {
            $keys = array_keys($r->data());
            $allowed = ['platform', 'site_url', 'connector_version', 'php_version', 'core_version', 'app_version', 'disk_free_mb', 'https', 'command_url', 'remote_fixes'];

            return $r->url() === 'https://ai.vitim.test/connector/v1/heartbeat'
                && array_diff($keys, $allowed) === []
                && hash_equals(hash_hmac('sha256', $r->header('X-Vitim-Timestamp')[0].'.'.$r->header('X-Vitim-Nonce')[0].'.'.$r->body(), 'secret-fictiv'), $r->header('X-Vitim-Signature')[0]);
        });
    }

    public function test_only_signed_commands_are_accepted_once(): void
    {
        $this->connect();
        $this->command(['action' => 'scan'], null, 'secret-gresit')->assertStatus(401);
        $this->postJson('/vitim/command', ['action' => 'scan'])->assertStatus(401);
        $this->command(['action' => 'scan'], 'NonceFictiv1234567890')->assertOk()->assertJsonPath('ok', true);
        $this->command(['action' => 'scan'], 'NonceFictiv1234567890')->assertStatus(401);
        $this->command(['action' => 'sterge_tot'])->assertStatus(422);

        config(['services.vitim.remote_fixes' => false]);
        $this->command(['action' => 'scan'])->assertStatus(403);
    }

    public function test_seo_fixes_touch_only_public_pages_for_guests(): void
    {
        $this->connect();
        $this->command(['action' => 'seo_fix', 'target' => 'meta.title'])->assertOk()->assertJsonPath('applied', ['meta', 'title']);
        Vitim::forget();

        $this->get('/vitim-test/pagina')->assertOk()->assertSee('rel="canonical"', false)->assertSee('name="description"', false);
        foreach (['/campanie/vitim-test', '/admin/vitim-test'] as $path) {
            $this->assertSame(self::HTML, $this->get($path)->getContent(), $path.' rămâne neatinsă.');
        }
        $this->actingAs($this->staff(Role::Admin));
        $this->assertSame(self::HTML, $this->get('/vitim-test/pagina')->getContent(), 'Paginile pentru utilizatori autentificați rămân neatinse.');
    }
}
