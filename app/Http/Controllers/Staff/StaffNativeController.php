<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\StaffDevice;
use App\Services\Flow\Firebase;
use App\Services\Flow\FluxApp;
use App\Services\Flow\StaffAccess;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Cererile aplicatiei Android (fara sesiune si fara CSRF). Telefonul se identifica prin tokenul primit la activare,
 * in antetul X-Staff-Device; tokenul nu se pastreaza pe server, doar amprenta lui.
 */
class StaffNativeController extends Controller
{
    public function __construct(private readonly StaffAccess $access) {}

    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'name' => ['nullable', 'string', 'max:60'], 'app_version' => ['nullable', 'string', 'max:20']]);
        $token = $this->access->pair($data['code'], (string) ($data['name'] ?? ''), $request);
        if (! $token) {
            return response()->json(['message' => 'Codul nu este corect sau a expirat. Generați unul nou din admin, la Telefoane echipă.'], 422);
        }
        StaffDevice::where('token_hash', hash('sha256', $token))->update(['app_version' => $data['app_version'] ?? null]);

        return response()->json(['token' => $token, 'url' => url('/flux/')]);
    }

    public function config(Request $request): JsonResponse
    {
        $device = $this->device($request);
        if ($request->filled('app_version')) {
            $device->forceFill(['app_version' => Str::limit((string) $request->input('app_version'), 20, '')])->save();
        }
        $meta = app(FluxApp::class)->meta();

        return response()->json([
            'device' => $device->name,
            'url' => url('/flux/'),
            'firebase' => app(Firebase::class)->enabled() ? app(Firebase::class)->clientConfig() : null,
            'app' => $meta ? ['version_code' => (int) $meta['version_code'], 'version_name' => $meta['version_name'] ?? null,
                'url' => app(FluxApp::class)->apkUrl(), 'sha256' => $meta['sha256'] ?? null] : null,
            'maintenance' => (bool) Settings::get('flow.maintenance_code_hash'),
        ]);
    }

    public function push(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate(['token' => ['nullable', 'string', 'max:4096'], 'app_version' => ['nullable', 'string', 'max:20']]);
        $device->forceFill(['push_token' => $data['token'] ?: null, 'push_token_at' => now(), 'last_push_error' => null]
            + (! empty($data['app_version']) ? ['app_version' => $data['app_version']] : []))->save();

        return response()->json(['ok' => true]);
    }

    /** Codul de mentenanta scoate telefonul din modul kiosk (pentru setari Wi-Fi, actualizari de sistem). */
    public function maintenance(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $key = 'flux-maint:'.$device->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Prea multe încercări. Așteptați '.RateLimiter::availableIn($key).' secunde.'], 429);
        }
        $hash = (string) Settings::get('flow.maintenance_code_hash', '');
        if ($hash === '') {
            return response()->json(['message' => 'Codul de mentenanță nu este setat în admin.'], 403);
        }
        $ok = Hash::check((string) $request->input('code', ''), $hash);
        if (! $ok) {
            RateLimiter::hit($key, 600);
            Audit::log('flow.maintenance_denied', $device, 'Cod de mentenanță greșit pe '.$device->name);

            return response()->json(['message' => 'Cod greșit.'], 403);
        }
        RateLimiter::clear($key);
        $this->access->lock($device, 'maintenance');
        Audit::log('flow.maintenance', $device, 'Mod mentenanță pornit pe '.$device->name);

        return response()->json(['ok' => true]);
    }

    public function apk()
    {
        $app = app(FluxApp::class);
        abort_unless($app->meta(), 404);

        return response()->download($app->apkPath(), 'hikevet-flux.apk', ['Content-Type' => 'application/vnd.android.package-archive', 'Cache-Control' => 'no-cache']);
    }

    private function device(Request $request): StaffDevice
    {
        $device = $this->access->device($request);
        abort_unless($device, 401, 'Telefonul nu este activat.');
        $this->access->seen($device, $request);

        return $device;
    }
}
