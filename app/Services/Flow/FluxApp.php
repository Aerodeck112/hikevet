<?php

namespace App\Services\Flow;

use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Aplicatia Android „HiKeVet Flux”: APK-ul vine cu pachetul de actualizare (resources/flux), iar telefoanele noi se
 * configureaza scanand un cod QR la prima pornire (dupa resetare): Android descarca aplicatia, o face administrator
 * al telefonului (mod kiosk) si ii da codul de activare, deci telefonul ajunge direct la lista cu PIN-uri.
 */
class FluxApp
{
    public const ADMIN_COMPONENT = 'ro.hikevet.flux/ro.hikevet.flux.AdminReceiver';

    public function apkPath(): string
    {
        return resource_path('flux/hikevet-flux.apk');
    }

    /** {version_code, version_name, sha256, signature_checksum} sau null daca APK-ul lipseste. */
    public function meta(): ?array
    {
        $file = resource_path('flux/hikevet-flux.json');
        if (! is_file($this->apkPath()) || ! is_file($file)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($file), true);

        return is_array($meta) && ! empty($meta['version_code']) && ! empty($meta['signature_checksum']) ? $meta : null;
    }

    public function apkUrl(): string
    {
        return url('/flux/aplicatie/hikevet-flux.apk');
    }

    /**
     * Continutul codului QR de configurare (Android 10+; pe Android 12+ prin GET_PROVISIONING_MODE).
     * Parola Wi-Fi, daca e data, ajunge doar in cod; nu se salveaza nicaieri.
     */
    public function provisioningPayload(User $actor, string $deviceName = '', ?string $ssid = null, ?string $password = null): array
    {
        $meta = $this->meta() ?? throw new FlowException('Aplicația Android nu este în această versiune a platformei.');
        $code = app(StaffAccess::class)->pairingCode($actor);
        $payload = [
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME' => self::ADMIN_COMPONENT,
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION' => $this->apkUrl(),
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_SIGNATURE_CHECKSUM' => $meta['signature_checksum'],
            'android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED' => true,
            'android.app.extra.PROVISIONING_TIME_ZONE' => 'Europe/Bucharest',
            'android.app.extra.PROVISIONING_LOCALE' => 'ro_RO',
            'android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE' => [
                'server' => rtrim(url('/'), '/'), 'pairing_code' => $code, 'device_name' => mb_substr(trim($deviceName), 0, 60),
            ],
        ];
        if ($ssid !== null && trim($ssid) !== '') {
            $payload['android.app.extra.PROVISIONING_WIFI_SSID'] = trim($ssid);
            $payload['android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE'] = $password ? 'WPA' : 'NONE';
            if ($password) {
                $payload['android.app.extra.PROVISIONING_WIFI_PASSWORD'] = $password;
            }
        }

        return ['payload' => $payload, 'code' => $code];
    }

    public function qr(array $payload): string
    {
        return (new QRCode(new QROptions(['outputBase64' => true, 'scale' => 5, 'eccLevel' => QRCode::ECC_L])))
            ->render(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
