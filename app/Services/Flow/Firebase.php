<?php

namespace App\Services\Flow;

use App\Models\StaffDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Notificari push catre telefoanele echipei prin Firebase Cloud Messaging (API HTTP v1).
 *
 * Doua fisiere, puse de clinica pe server (din admin sau prin .env), niciodata in Git sau in chat:
 *  - contul de serviciu (JSON cu cheia privata): FIREBASE_CREDENTIALS sau storage/app/private/flux/firebase-service-account.json;
 *  - configurarea aplicatiei Android (google-services.json): FIREBASE_ANDROID_CONFIG sau storage/app/private/flux/google-services.json.
 * Fara ele, push-ul e oprit si alertele raman in aplicatie (telefonul le citeste la 4-5 secunde cat e pornit).
 */
class Firebase
{
    public const SERVICE_FILE = 'flux/firebase-service-account.json';

    public const CLIENT_FILE = 'flux/google-services.json';

    public const PACKAGE = 'ro.hikevet.flux';

    public function serviceAccount(): ?array
    {
        $json = $this->read(config('hikevet.firebase.credentials'), self::SERVICE_FILE);
        $data = $json ? json_decode($json, true) : null;

        return is_array($data) && ($data['type'] ?? '') === 'service_account' && ! empty($data['private_key']) && ! empty($data['client_email']) && ! empty($data['project_id'])
            ? $data : null;
    }

    /** Configurarea publica a aplicatiei Android, pe care aplicatia o cere la pornire (nu contine secrete). */
    public function clientConfig(): ?array
    {
        $json = $this->read(config('hikevet.firebase.android_config'), self::CLIENT_FILE);
        $data = $json ? json_decode($json, true) : null;
        if (! is_array($data)) {
            return null;
        }
        $client = collect($data['client'] ?? [])->first(fn ($c) => ($c['client_info']['android_client_info']['package_name'] ?? '') === self::PACKAGE);
        if (! $client) {
            return null;
        }

        return array_filter([
            'project_id' => $data['project_info']['project_id'] ?? null,
            'sender_id' => $data['project_info']['project_number'] ?? null,
            'app_id' => $client['client_info']['mobilesdk_app_id'] ?? null,
            'api_key' => $client['api_key'][0]['current_key'] ?? null,
            'storage_bucket' => $data['project_info']['storage_bucket'] ?? null,
        ]);
    }

    public function enabled(): bool
    {
        return $this->serviceAccount() !== null && $this->clientConfig() !== null;
    }

    /** Verifica un fisier inainte de salvare. Intoarce mesajul de eroare sau null. */
    public static function validate(string $kind, string $json): ?string
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return 'Fișierul nu este JSON valid.';
        }
        if ($kind === 'service') {
            return ($data['type'] ?? '') === 'service_account' && ! empty($data['private_key']) && ! empty($data['client_email'])
                ? null : 'Nu este un cont de serviciu Firebase (Setări proiect → Conturi de serviciu → Generează o cheie privată).';
        }
        $has = collect($data['client'] ?? [])->contains(fn ($c) => ($c['client_info']['android_client_info']['package_name'] ?? '') === self::PACKAGE);

        return $has ? null : 'Fișierul google-services.json nu conține aplicația Android „'.self::PACKAGE.'”. Adăugați aplicația în Firebase cu acest nume de pachet.';
    }

    public static function store(string $kind, string $json): void
    {
        $path = $kind === 'service' ? self::SERVICE_FILE : self::CLIENT_FILE;
        Storage::disk('local')->put($path, $json);
        @chmod(Storage::disk('local')->path($path), 0600);
        Cache::forget('flux:fcm-token');
    }

    public static function forget(string $kind): void
    {
        Storage::disk('local')->delete($kind === 'service' ? self::SERVICE_FILE : self::CLIENT_FILE);
        Cache::forget('flux:fcm-token');
    }

    /**
     * Trimite un mesaj de date (aplicatia decide sunetul si ecranul). Intoarce true daca Firebase l-a acceptat.
     * Tokenurile pe care Firebase le declara invalide se sterg de pe telefon.
     */
    public function send(StaffDevice $device, array $data, bool $urgent = false): bool
    {
        $account = $this->serviceAccount();
        if (! $account || ! $device->push_token) {
            return false;
        }
        $response = Http::withToken($this->accessToken($account))->timeout(8)
            ->post('https://fcm.googleapis.com/v1/projects/'.$account['project_id'].'/messages:send', ['message' => [
                'token' => $device->push_token,
                'data' => array_map('strval', array_filter($data, fn ($v) => $v !== null)),
                'android' => ['priority' => 'high', 'ttl' => $urgent ? '60s' : '600s'],
            ]]);
        if ($response->successful()) {
            $device->forceFill(['last_push_at' => now(), 'last_push_error' => null])->save();

            return true;
        }
        $error = (string) ($response->json('error.details.0.errorCode') ?? $response->json('error.status') ?? $response->status());
        $device->forceFill(['last_push_error' => mb_substr($error, 0, 190)]
            + (in_array($error, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true) ? ['push_token' => null] : []))->save();

        return false;
    }

    /** Token OAuth2 pentru FCM, obtinut cu un JWT semnat cu cheia contului de serviciu; pastrat 50 de minute. */
    private function accessToken(array $account): string
    {
        return Cache::remember('flux:fcm-token', now()->addMinutes(50), function () use ($account) {
            $now = time();
            $segments = [
                $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->b64(json_encode(['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600])),
            ];
            $key = openssl_pkey_get_private($account['private_key']);
            if (! $key || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Cheia contului de serviciu Firebase nu poate fi folosită.');
            }
            $response = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => implode('.', $segments).'.'.$this->b64($signature),
            ]);
            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Firebase a refuzat autentificarea: '.$response->status());
            }

            return (string) $response->json('access_token');
        });
    }

    private function read(?string $envPath, string $storagePath): ?string
    {
        if ($envPath && is_file($envPath) && is_readable($envPath)) {
            return (string) file_get_contents($envPath);
        }

        return Storage::disk('local')->exists($storagePath) ? Storage::disk('local')->get($storagePath) : null;
    }

    private function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
