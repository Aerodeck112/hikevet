<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\ClinicFlowSettingsPage;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Flow\Alerts\AlertEngine;
use App\Services\Flow\Firebase;
use App\Services\Flow\FluxApp;
use App\Services\Flow\StaffAccess;
use App\Services\Flow\VisitFlow;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** HiKeVet Flow, etapa 2: aplicatia Android (activare, push prin Firebase simulat, mentenanta). Date fictive. */
class FluxAppTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        Storage::fake('local');
        $this->admin = $this->staff(Role::Admin);
        $this->nurse = $this->staff(Role::Assistant);
    }

    private function pairApp(string $name = 'Telefon test'): array
    {
        $code = app(StaffAccess::class)->pairingCode($this->admin);
        $token = $this->postJson('/flux/aplicatie/activare', ['code' => $code, 'name' => $name, 'app_version' => '1.0.0'])->assertOk()->json('token');

        return [$token, [StaffAccess::HEADER => $token]];
    }

    private function fakeFirebase($fcm = null): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        Firebase::store('service', json_encode(['type' => 'service_account', 'project_id' => 'hikevet-test', 'private_key' => $pem, 'client_email' => 'fcm@hikevet-test.iam.gserviceaccount.com']));
        Firebase::store('client', json_encode(['project_info' => ['project_id' => 'hikevet-test', 'project_number' => '123456'],
            'client' => [['client_info' => ['mobilesdk_app_id' => '1:123456:android:abc', 'android_client_info' => ['package_name' => 'ro.hikevet.flux']], 'api_key' => [['current_key' => 'cheie-publica-test']]]]]));
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok-test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => $fcm ?? Http::response(['name' => 'projects/hikevet-test/messages/1']),
        ]);
    }

    public function test_app_pairs_registers_push_token_and_gets_config(): void
    {
        $this->postJson('/flux/aplicatie/activare', ['code' => '123456'])->assertStatus(422);
        [$token, $h] = $this->pairApp();
        $this->assertSame(64, strlen($token));
        $device = StaffDevice::firstOrFail();
        $this->assertSame(['Telefon test', '1.0.0'], [$device->name, $device->app_version]);
        $this->getJson('/flux/aplicatie/config')->assertStatus(401);
        $this->getJson('/flux/aplicatie/config', $h)->assertOk()->assertJsonPath('firebase', null)->assertJsonPath('maintenance', false);

        $this->fakeFirebase();
        $this->getJson('/flux/aplicatie/config', $h)->assertOk()->assertJsonPath('firebase.project_id', 'hikevet-test')->assertJsonPath('firebase.api_key', 'cheie-publica-test')
            ->assertJsonMissingPath('firebase.private_key');
        $this->postJson('/flux/aplicatie/push', ['token' => 'fcm-token-fictiv'], $h)->assertOk();
        $this->assertSame('fcm-token-fictiv', $device->refresh()->push_token);

        // Pagina deschisa de aplicatie cu antetul primeste cookie-ul, ca cererile din pagina sa mearga mai departe.
        $this->get('/flux', $h)->assertOk()->assertCookie(StaffAccess::COOKIE);
    }

    public function test_alerts_reach_the_logged_in_phone_and_urgencies_ring_locked_phones_without_patient_data(): void
    {
        $this->fakeFirebase();
        [, $h1] = $this->pairApp('Telefon 1');
        [, $h2] = $this->pairApp('Telefon 2');
        $this->postJson('/flux/aplicatie/push', ['token' => 'tok-1'], $h1)->assertOk();
        $this->postJson('/flux/aplicatie/push', ['token' => 'tok-2'], $h2)->assertOk();
        app(StaffAccess::class)->setPin($this->nurse, '4826');
        $this->postJson('/flux/pin', ['user_id' => $this->nurse->id, 'pin' => '4826'], $h1)->assertOk();

        app(VisitFlow::class)->walkIn(['pet_name' => 'Pacient Secret', 'client_name' => 'Proprietar Secret', 'priority' => 'urgenta'], $this->admin);
        $sent = collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'fcm.googleapis.com'));
        $tokens = $sent->map(fn (HttpRequest $r) => $r['message']['token'])->all();
        $this->assertContains('tok-1', $tokens, 'Telefonul deblocat al asistentei primește alerta.');
        $this->assertContains('tok-2', $tokens, 'Telefonul blocat primește urgența.');
        foreach ($sent as $r) {
            $this->assertStringNotContainsString('Secret', json_encode($r->data()), 'Push-ul nu conține date despre pacient.');
            $this->assertSame('high', $r['message']['android']['priority']);
        }
        $locked = $sent->filter(fn (HttpRequest $r) => $r['message']['token'] === 'tok-2');
        $this->assertCount(1, $locked);
        $this->assertSame('urgent_locked', $locked->first()['message']['data']['type']);

        // Repetarea la 30 s suna din nou pe ambele telefoane.
        $this->travel(31)->seconds();
        app(AlertEngine::class)->tick();
        $tokens = collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'fcm.googleapis.com'))
            ->map(fn (HttpRequest $r) => $r['message']['token'])->countBy();
        $this->assertSame(2, $tokens['tok-2']);
        $this->assertGreaterThanOrEqual(2, $tokens['tok-1']);
    }

    public function test_invalid_push_tokens_are_dropped(): void
    {
        $this->fakeFirebase(Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404));
        [, $h] = $this->pairApp();
        $this->postJson('/flux/aplicatie/push', ['token' => 'tok-vechi'], $h)->assertOk();
        $device = StaffDevice::firstOrFail();
        $this->assertFalse(app(Firebase::class)->send($device, ['type' => 'test']));
        $this->assertNull($device->refresh()->push_token);
        $this->assertSame('UNREGISTERED', $device->last_push_error);
    }

    public function test_maintenance_code_unlocks_kiosk_with_limits(): void
    {
        [, $h] = $this->pairApp();
        $this->postJson('/flux/aplicatie/mentenanta', ['code' => '123456'], $h)->assertStatus(403);
        Settings::set('flow.maintenance_code_hash', Hash::make('48261937'));
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/flux/aplicatie/mentenanta', ['code' => '00000000'], $h)->assertStatus(403);
        }
        $this->postJson('/flux/aplicatie/mentenanta', ['code' => '48261937'], $h)->assertStatus(429);
        $this->travel(11)->minutes();
        $this->postJson('/flux/aplicatie/mentenanta', ['code' => '48261937'], $h)->assertOk();
        $this->assertTrue(AuditLog::where('action', 'flow.maintenance')->exists());
    }

    public function test_admin_page_shows_android_section_and_firebase_upload_validation(): void
    {
        $this->assertNotNull(Firebase::validate('service', '{"type":"x"}'));
        $this->assertNotNull(Firebase::validate('client', '{"client":[]}'));
        Livewire::actingAs($this->admin)->test(ClinicFlowSettingsPage::class)->assertOk()
            ->assertSee('Telefoane noi cu aplicația HiKeVet Flux')
            ->callAction('maintenance', data: ['code' => '48261937', 'code_confirmation' => '48261937'])->assertHasNoActionErrors();
        $this->assertTrue(Hash::check('48261937', (string) Settings::get('flow.maintenance_code_hash')));
    }

    public function test_apk_is_served_and_qr_provisions_a_kiosk_phone(): void
    {
        $meta = app(FluxApp::class)->meta();
        $this->assertNotNull($meta, 'APK-ul vine cu platforma.');
        $this->assertSame(hash_file('sha256', resource_path('flux/hikevet-flux.apk')), $meta['sha256'], 'Amprenta APK-ului e la zi.');
        $this->get('/flux/aplicatie/hikevet-flux.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');

        $p = app(FluxApp::class)->provisioningPayload($this->admin, 'Telefon 3', 'Clinica', 'parola-wifi-fictiva');
        $q = $p['payload'];
        $this->assertSame('ro.hikevet.flux/ro.hikevet.flux.AdminReceiver', $q['android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME']);
        $this->assertSame($meta['signature_checksum'], $q['android.app.extra.PROVISIONING_DEVICE_ADMIN_SIGNATURE_CHECKSUM']);
        $this->assertSame(url('/flux/aplicatie/hikevet-flux.apk'), $q['android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION']);
        $this->assertSame('WPA', $q['android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE']);
        $extras = $q['android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE'];
        $this->assertSame([$p['code'], 'Telefon 3'], [$extras['pairing_code'], $extras['device_name']]);
        $this->assertStringNotContainsString('parola-wifi-fictiva', json_encode(Setting::query()->get()->toArray()), 'Parola Wi-Fi nu se salvează.');

        // Codul din QR activeaza aplicatia o singura data.
        $this->postJson('/flux/aplicatie/activare', ['code' => $extras['pairing_code'], 'name' => 'Telefon 3'])->assertOk();
        $this->postJson('/flux/aplicatie/activare', ['code' => $extras['pairing_code']])->assertStatus(422);

        Livewire::actingAs($this->admin)->test(ClinicFlowSettingsPage::class)
            ->callAction('provision', data: ['name' => 'Telefon 4'])->assertHasNoActionErrors()
            ->assertSet('provisionQr', fn ($v) => str_starts_with((string) $v, 'data:image/'));
    }
}
