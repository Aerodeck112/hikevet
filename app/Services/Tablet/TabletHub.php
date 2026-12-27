<?php

namespace App\Services\Tablet;

use App\Enums\ConsentStatus;
use App\Models\Consent;
use App\Models\TabletCommand;
use App\Models\TabletDevice;
use App\Models\TabletSlide;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Legatura dintre panoul de control si tableta de receptie.
 *
 * Tableta se asociaza o singura data, cu un cod de 6 cifre generat in admin (valabil 10 minute); primeste un token
 * lung, pastrat doar intr-un cookie. Tableta intreaba serverul la 2 secunde ce are de facut (comenzi din admin:
 * deschide un consimtamant, deschide formularul de abonament, revino la pauza, reincarca) si raporteaza ce afiseaza.
 */
class TabletHub
{
    public const COOKIE = 'hv_tablet';

    public const PAIRING_TTL_MINUTES = 10;

    public const COMMAND_TTL_MINUTES = 15;

    /** Tableta gasita pentru tokenul cererii curente (cheia este amprenta tokenului). */
    private array $resolved = [];

    /** Cod nou de asociere, afisat o singura data in admin. */
    public function pairingCode(User $actor): string
    {
        $code = (string) random_int(100000, 999999);
        Settings::set('tablet.pairing', ['hash' => hash('sha256', $code), 'expires_at' => now()->addMinutes(self::PAIRING_TTL_MINUTES)->toIso8601String(), 'by' => $actor->id]);
        Audit::log('tablet.pairing_code', null, 'Cod de asociere pentru o tabletă nouă');

        return $code;
    }

    /** Asociaza tableta daca codul e corect si inca valabil; intoarce tokenul pentru cookie. */
    public function pair(string $code, string $name, Request $request): ?string
    {
        $pairing = (array) Settings::get('tablet.pairing', []);
        $code = preg_replace('/\D+/', '', $code);
        if (! $pairing || empty($pairing['hash']) || now()->gt($pairing['expires_at'] ?? now()->subMinute())
            || ! hash_equals((string) $pairing['hash'], hash('sha256', $code))) {
            // Un singur cod activ: dupa 10 incercari gresite (de oriunde) se anuleaza si se genereaza altul din admin.
            if ($pairing && ! empty($pairing['hash']) && (int) ($pairing['failures'] ?? 0) + 1 >= 10) {
                Settings::set('tablet.pairing', []);
                Log::error('Securitate: codul de asociere a fost anulat după 10 încercări greșite (tablet.pairing).');
            } elseif ($pairing && ! empty($pairing['hash'])) {
                Settings::set('tablet.pairing', ['failures' => (int) ($pairing['failures'] ?? 0) + 1] + $pairing);
            }

            return null;
        }
        Settings::set('tablet.pairing', []);
        $token = Str::random(64);
        $device = TabletDevice::create(['name' => trim($name) !== '' ? Str::limit(trim(strip_tags($name)), 60, '') : 'Tableta recepție',
            'token_hash' => hash('sha256', $token), 'screen' => 'idle', 'last_seen_at' => now(), 'last_ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'created_by' => $pairing['by'] ?? null]);
        Audit::log('tablet.paired', $device, 'Tabletă asociată: '.$device->name);

        return $token;
    }

    public function device(Request $request): ?TabletDevice
    {
        $token = (string) $request->cookie(self::COOKIE, '');
        if (strlen($token) !== 64) {
            return null;
        }
        $hash = hash('sha256', $token);
        if (! array_key_exists($hash, $this->resolved)) {
            $this->resolved = [$hash => TabletDevice::query()->where('token_hash', $hash)->whereNull('revoked_at')->first()];
        }

        return $this->resolved[$hash];
    }

    public function heartbeat(TabletDevice $device, ?string $screen, Request $request): void
    {
        $screen = in_array($screen, ['idle', 'home', 'code', 'document', 'contract', 'done'], true) ? $screen : $device->screen;
        $device->forceFill(['screen' => $screen, 'last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
    }

    /** Trimite o comanda spre tableta (sau spre prima tableta libera, daca nu e aleasa una). */
    public function push(string $type, array $payload = [], ?User $actor = null, ?int $deviceId = null): TabletCommand
    {
        // O comanda noua de acelasi fel o inlocuieste pe cea neluata inca.
        TabletCommand::query()->whereNull('claimed_at')->where('type', $type)->where('expires_at', '>', now())
            ->when($deviceId, fn ($q) => $q->where('device_id', $deviceId))->update(['expires_at' => now()]);

        return TabletCommand::create(['type' => $type, 'payload' => $payload, 'device_id' => $deviceId, 'created_by' => $actor?->id,
            'expires_at' => now()->addMinutes(self::COMMAND_TTL_MINUTES)]);
    }

    /** Prima comanda in asteptare pentru aceasta tableta; o marcheaza luata, ca sa nu o deschida si alta tableta. */
    public function claim(TabletDevice $device): ?TabletCommand
    {
        return DB::transaction(function () use ($device) {
            $command = TabletCommand::query()->whereNull('claimed_at')->where('expires_at', '>', now())
                ->where(fn ($q) => $q->whereNull('device_id')->orWhere('device_id', $device->id))
                ->orderBy('id')->lockForUpdate()->first();
            if (! $command) {
                return null;
            }
            $command->forceFill(['claimed_by' => $device->id, 'claimed_at' => now()])->save();

            return $command;
        });
    }

    /** Dupa ce receptia genereaza codul de 6 cifre, documentul apare singur pe tableta (daca e pornita si setarea e activa). */
    public function offerConsent(Consent $consent, ?User $actor = null): bool
    {
        if (! Settings::get('tablet.auto_push', true) || $consent->status !== ConsentStatus::Pending || ! $this->anyOnline()) {
            return false;
        }
        $this->push('consent', ['consent_id' => $consent->id], $actor);

        return true;
    }

    public function anyOnline(): bool
    {
        return TabletDevice::query()->whereNull('revoked_at')->where('last_seen_at', '>', now()->subSeconds(20))->exists();
    }

    /** Slide-urile din pauza, in ordinea in care ruleaza: bun venit, program, urgente, certificari, reclame si anunturi. */
    public function slides(): array
    {
        $out = [['type' => 'welcome', 'title' => (string) Settings::get('tablet.welcome'), 'seconds' => $this->seconds()]];
        $hours = $this->hours();
        if (Settings::get('tablet.show_hours', true) && $hours) {
            $out[] = ['type' => 'hours', 'title' => 'Programul clinicii', 'lines' => $hours, 'seconds' => $this->seconds()];
        }
        if (Settings::get('tablet.show_emergency', true) && trim((string) Settings::get('tablet.emergency_phone')) !== '') {
            $out[] = ['type' => 'emergency', 'title' => 'Telefon de urgență', 'phone' => (string) Settings::get('tablet.emergency_phone'),
                'note' => (string) Settings::get('tablet.emergency_note'), 'seconds' => $this->seconds()];
        }
        $slides = TabletSlide::query()->showing()->get();
        $certs = $slides->where('kind', 'certificare')->filter(fn (TabletSlide $s) => $s->media_path)->values();
        if ($certs->isNotEmpty()) {
            $out[] = ['type' => 'certs', 'title' => 'Certificările clinicii', 'seconds' => max($this->seconds(), 4 + 3 * $certs->count()),
                'items' => $certs->map(fn (TabletSlide $s) => ['title' => $s->title, 'caption' => $s->caption, 'src' => $s->mediaUrl()])->all()];
        }
        foreach ($slides->where('kind', '!=', 'certificare') as $slide) {
            $out[] = ['type' => $slide->media_path ? ($slide->media_type === 'video' ? 'video' : 'image') : 'text', 'kind' => $slide->kind,
                'title' => $slide->title, 'caption' => $slide->caption, 'src' => $slide->mediaUrl(),
                'seconds' => (int) ($slide->duration_seconds ?: $this->seconds())];
        }

        return $out;
    }

    /** Amprenta continutului: cand se schimba (slide nou, setari), tableta se reincarca singura. */
    public function version(): string
    {
        $slides = TabletSlide::query()->selectRaw('COUNT(*) as n, MAX(updated_at) as u')->first();

        return substr(hash('sha256', json_encode([$slides?->n, $slides?->u, $this->slides(), Settings::get('tablet.idle_seconds'),
            Settings::get('tablet.video_sound'), Settings::get('tablet.allow_contract'), today()->toDateString()])), 0, 16);
    }

    /** „Mo-Fr 09:00-18:00” devine „Luni – Vineri: 09:00 – 18:00”. */
    public function hours(): array
    {
        $days = ['Mo' => 'Luni', 'Tu' => 'Marți', 'We' => 'Miercuri', 'Th' => 'Joi', 'Fr' => 'Vineri', 'Sa' => 'Sâmbătă', 'Su' => 'Duminică'];
        $out = [];
        foreach (array_filter((array) Settings::get('clinic.hours', [])) as $line) {
            $line = trim((string) $line);
            if (preg_match('/^([A-Za-z,\-\s]+?)\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $line, $m)) {
                $label = preg_replace_callback('/\b(Mo|Tu|We|Th|Fr|Sa|Su)\b/', fn ($d) => $days[$d[1]], trim($m[1]));
                $out[] = ['days' => str_replace(['-', ','], [' – ', ', '], $label), 'time' => $m[2].' – '.$m[3]];
            } else {
                $out[] = ['days' => $line, 'time' => ''];
            }
        }

        return $out;
    }

    public function seconds(): int
    {
        return max(4, min(60, (int) Settings::get('tablet.slide_seconds', 9)));
    }
}
