<?php

namespace App\Services\Flow;

use App\Enums\Permission;
use App\Models\StaffDevice;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Telefoanele echipei si PIN-ul fiecarui angajat.
 *
 * Un telefon se activeaza o data, cu un cod de 6 cifre din admin (sau din codul QR din etapa 2), si primeste un token
 * lung pastrat doar pe telefon. PIN-ul functioneaza numai pe telefoanele activate: asa un PIN scurt ramane sigur.
 * Orice angajat isi poate pune PIN-ul pe orice telefon; telefonul devine „al lui” pana la blocare sau pana se
 * autentifica pe alt telefon. Telefonul se blocheaza singur dupa cateva minute fara atingere.
 */
class StaffAccess
{
    public const COOKIE = 'hv_staff';

    public const HEADER = 'X-Staff-Device';

    public const PAIRING_TTL_MINUTES = 15;

    public const MAX_FAILURES = 5;

    public const LOCK_MINUTES = 10;

    private array $resolved = [];

    public function pairingCode(User $actor): string
    {
        $code = (string) random_int(100000, 999999);
        Settings::set('flow.device_pairing', ['hash' => hash('sha256', $code), 'expires_at' => now()->addMinutes(self::PAIRING_TTL_MINUTES)->toIso8601String(), 'by' => $actor->id]);
        Audit::log('flow.device_pairing_code', null, 'Cod de activare pentru un telefon al echipei');

        return $code;
    }

    public function pair(string $code, string $name, Request $request): ?string
    {
        $pairing = (array) Settings::get('flow.device_pairing', []);
        $code = preg_replace('/\D+/', '', $code);
        if (! $pairing || empty($pairing['hash']) || now()->gt($pairing['expires_at'] ?? now()->subMinute())
            || ! hash_equals((string) $pairing['hash'], hash('sha256', (string) $code))) {
            // Un singur cod activ: dupa 10 incercari gresite (de oriunde) se anuleaza si se genereaza altul din admin.
            if ($pairing && ! empty($pairing['hash']) && (int) ($pairing['failures'] ?? 0) + 1 >= 10) {
                Settings::set('flow.device_pairing', []);
                Log::error('Securitate: codul de asociere a fost anulat după 10 încercări greșite (flow.device_pairing).');
            } elseif ($pairing && ! empty($pairing['hash'])) {
                Settings::set('flow.device_pairing', ['failures' => (int) ($pairing['failures'] ?? 0) + 1] + $pairing);
            }

            return null;
        }
        Settings::set('flow.device_pairing', []);
        $token = Str::random(64);
        $device = StaffDevice::create(['name' => trim($name) !== '' ? Str::limit(trim(strip_tags($name)), 60, '') : 'Telefon echipă '.(StaffDevice::count() + 1),
            'token_hash' => hash('sha256', $token), 'last_seen_at' => now(), 'last_ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'created_by' => $pairing['by'] ?? null]);
        Audit::log('flow.device_paired', $device, 'Telefon al echipei activat: '.$device->name);

        return $token;
    }

    public function device(Request $request): ?StaffDevice
    {
        $token = (string) ($request->header(self::HEADER) ?: $request->cookie(self::COOKIE, ''));
        if (strlen($token) !== 64) {
            return null;
        }
        $hash = hash('sha256', $token);
        if (! array_key_exists($hash, $this->resolved)) {
            $this->resolved = [$hash => StaffDevice::query()->where('token_hash', $hash)->whereNull('revoked_at')->first()];
        }

        return $this->resolved[$hash];
    }

    public function autoLockSeconds(): int
    {
        return max(30, (int) Settings::get('flow.auto_lock_seconds', 180));
    }

    /** Angajatul autentificat acum pe telefon, sau null daca telefonul e blocat (inclusiv dupa inactivitate). */
    public function currentUser(StaffDevice $device): ?User
    {
        if (! $device->current_user_id) {
            return null;
        }
        $user = $device->currentUser;
        $idle = ! $device->last_activity_at || $device->last_activity_at->lt(now()->subSeconds($this->autoLockSeconds()));
        if (! $user || ! $user->is_active || ! $user->can(Permission::TASKS_WORK) || $idle) {
            $this->lock($device, $idle ? 'inactivitate' : 'cont inactiv');

            return null;
        }

        return $user;
    }

    public function touch(StaffDevice $device, Request $request): void
    {
        $device->forceFill(['last_activity_at' => now(), 'last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
    }

    public function seen(StaffDevice $device, Request $request): void
    {
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subSeconds(10))) {
            $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
        }
    }

    /** Angajatii care se pot autentifica pe telefoane (au PIN si pot lucra cu sarcini). */
    public function roster()
    {
        return User::query()->where('is_active', true)->whereNotNull('pin_hash')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->can(Permission::TASKS_WORK))->values();
    }

    /**
     * Verifica PIN-ul. Dupa 5 incercari gresite contul se blocheaza 10 minute; pe telefon, cel mult 10 incercari pe minut.
     *
     * @throws FlowException
     */
    public function login(StaffDevice $device, User $user, string $pin, Request $request): User
    {
        $key = 'staff-pin:'.$device->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw new FlowException('Prea multe încercări pe acest telefon. Așteptați '.RateLimiter::availableIn($key).' secunde.');
        }
        RateLimiter::hit($key, 60);
        if (! $user->is_active || ! $user->pin_hash || ! $user->can(Permission::TASKS_WORK)) {
            throw new FlowException('Contul nu are PIN activ. Cereți administratorului să îl seteze.');
        }
        if ($user->pin_locked_until && $user->pin_locked_until->isFuture()) {
            throw new FlowException('PIN blocat după prea multe încercări greșite. Încercați din nou după '.$user->pin_locked_until->format('H:i').'.');
        }
        if (! Hash::check(preg_replace('/\D+/', '', $pin), $user->pin_hash)) {
            $failures = $user->pin_failures + 1;
            $lock = $failures >= self::MAX_FAILURES;
            $user->forceFill(['pin_failures' => $lock ? 0 : $failures, 'pin_locked_until' => $lock ? now()->addMinutes(self::LOCK_MINUTES) : null])->save();
            Audit::log($lock ? 'flow.pin_locked' : 'flow.pin_failed', $user, ($lock ? 'PIN blocat ' : 'PIN greșit ').'pe '.$device->name);
            throw new FlowException($lock ? 'PIN greșit de prea multe ori. Contul e blocat pe telefoane '.self::LOCK_MINUTES.' minute.' : 'PIN greșit.');
        }
        RateLimiter::clear($key);
        $user->forceFill(['pin_failures' => 0, 'pin_locked_until' => null])->save();
        // Un angajat e activ pe un singur telefon: alertele lui personale ajung acolo.
        StaffDevice::query()->where('current_user_id', $user->id)->whereKeyNot($device->id)->update(['current_user_id' => null, 'user_since' => null]);
        $device->forceFill(['current_user_id' => $user->id, 'user_since' => now(), 'last_activity_at' => now(), 'last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
        Audit::log('flow.pin_login', $user, $user->name.' pe '.$device->name);

        return $user;
    }

    public function lock(StaffDevice $device, string $reason = 'manual'): void
    {
        if ($device->current_user_id) {
            $device->forceFill(['current_user_id' => null, 'user_since' => null])->save();
        }
    }

    /** Seteaza PIN-ul (4–8 cifre, fara secvente evidente). Nu se pastreaza decat amprenta. */
    public function setPin(User $user, string $pin, ?User $actor = null): void
    {
        $error = self::pinError($pin);
        if ($error) {
            throw new FlowException($error);
        }
        $user->forceFill(['pin_hash' => Hash::make($pin), 'pin_set_at' => now(), 'pin_failures' => 0, 'pin_locked_until' => null])->save();
        Audit::log('flow.pin_set', $user, 'PIN setat pentru '.$user->name.($actor && $actor->id !== $user->id ? ' de '.$actor->name : ''));
    }

    public function clearPin(User $user): void
    {
        $user->forceFill(['pin_hash' => null, 'pin_set_at' => null, 'pin_failures' => 0, 'pin_locked_until' => null])->save();
        StaffDevice::query()->where('current_user_id', $user->id)->update(['current_user_id' => null, 'user_since' => null]);
        Audit::log('flow.pin_cleared', $user, 'PIN șters pentru '.$user->name);
    }

    public static function pinError(string $pin): ?string
    {
        if (! preg_match('/^\d{4,8}$/', $pin)) {
            return 'PIN-ul are 4–8 cifre.';
        }
        $digits = array_map('intval', str_split($pin));
        $steps = array_map(fn ($a, $b) => $b - $a, array_slice($digits, 0, -1), array_slice($digits, 1));
        if (count(array_unique($digits)) === 1 || count(array_unique($steps)) === 1 && in_array($steps[0], [1, -1], true)) {
            return 'Alegeți un PIN mai greu de ghicit (nu 1111 sau 1234).';
        }

        return null;
    }
}
