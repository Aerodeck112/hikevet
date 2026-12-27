<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Setari editabile din admin, cu valori implicite luate din site-ul si pluginurile existente. */
class Settings
{
    public const DEFAULTS = [
        'clinic.name' => 'HiKeVet',
        'clinic.legal_name' => 'S.C. FEST4PETS S.R.L.',
        'clinic.tagline' => 'Oferim servicii medicale de înaltă calitate și îngrijire personalizată.',
        'clinic.phone' => '+40 771 280 345',
        'clinic.email' => 'contact@hikevet.com',
        'clinic.address' => 'Str. Băneasa nr. 23',
        'clinic.city' => 'Târgu Mureș',
        'clinic.maps_query' => 'HiKeVet, Strada Băneasa 23, Târgu Mureș',
        'clinic.review_url' => 'https://g.page/r/CXkK4U8d4SSqEBM/review',
        'clinic.instagram' => '',
        'clinic.facebook' => '',
        'clinic.tiktok' => '',
        'clinic.hours' => [],
        // Zilele inchise: zilele libere legale (bifat din Setari) si zile/perioade trecute de clinica („2026-12-24..2027-01-07”).
        'clinic.closed_on_holidays' => false,
        'clinic.closed_dates' => [],
        // Program special pe zile („2026-12-24 10:00-16:00”, „2027-01-06..2027-01-07 13:00-19:00”); are prioritate fata de zilele inchise.
        'clinic.special_hours' => [],
        // Pop-up-ul cu programul de sarbatori: perioada din lista; dupa ultima zi dispare singur.
        'notice.enabled' => false,
        'notice.title' => '',
        'notice.from' => '',
        'notice.until' => '',
        // Imaginea cu programul (cale din public/, de exemplu „media/2026/12/program.webp”); goala = lista din program.
        'notice.image' => '',
        // Informatii scurte afisate langa butoanele de programare; goale = nu se afiseaza (le completeaza clinica).
        'clinic.parking' => '',
        'clinic.google_rating' => '',
        'booking.callback_promise' => '',
        'assistant.enabled' => false,
        'assistant.model' => 'claude-opus-5-5',
        'assistant.effort' => 'medium',
        'assistant.daily_limit' => 30,
        'booking.digitail_url' => 'https://vet.digitail.io/clinics/clinica-veterinara-hikevet',
        'booking.mode' => 'internal',
        'mail.clinic_recipients' => ['contact@hikevet.com'],
        // Expeditorul emailurilor site-ului (gol = cel din .env) si adresa la care raspund clientii.
        'mail.from_address' => '',
        'mail.from_name' => 'HiKeVet',
        'mail.reply_to' => 'contact@hikevet.com',
        // Cererile de programare ajung mereu si aici, pe langa emailurile clinicii (cerinta clinicii, 21.11.2026).
        'booking.notify_emails' => ['contact@hikevet.com'],
        'mail.sterilization_recipients' => ['site@hikevet.com'],
        'subscriptions.expiry_notice_days' => 5,
        'consent.code_ttl_hours' => 12,
        'consent.max_attempts' => 5,
        // Tableta de receptie (Surface Go 4): pauza cu slide-uri, telefon de urgenta, trimitere automata a documentelor.
        'tablet.idle_seconds' => 45,
        'tablet.slide_seconds' => 9,
        'tablet.emergency_phone' => '0733 449 966',
        'tablet.emergency_note' => 'Urgențe în afara programului: sunați înainte să veniți.',
        'tablet.welcome' => 'Bine ați venit la HiKeVet!',
        'tablet.show_hours' => true,
        'tablet.show_emergency' => true,
        'tablet.auto_push' => true,
        'tablet.video_sound' => false,
        'tablet.allow_contract' => true,
        // HiKeVet Flow: blocare automata a telefoanelor echipei, curatenie dupa pacient, termen de incepere la urgente.
        'flow.auto_lock_seconds' => 180,
        'flow.auto_cleaning' => true,
        'flow.urgent_start_minutes' => 2,
        'marketing.gtm_id' => '',
        'marketing.ga4_id' => '',
        'marketing.search_console_verification' => '',
        'marketing.google_ads_id' => '',
        'seo.robots_extra' => '',
        'seo.default_description' => 'Clinică veterinară în Târgu Mureș: consultații, imagistică, chirurgie, abonamente de sănătate pentru câini și pisici.',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return $all[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function set(string $key, mixed $value, bool $encrypted = false): void
    {
        Setting::updateOrCreate(['key' => $key], [
            'group' => explode('.', $key)[0],
            'value' => ['v' => $encrypted ? Crypt::encryptString(json_encode($value)) : $value],
            'is_encrypted' => $encrypted,
        ]);
        Cache::forget('settings.all');
        Cache::forget('settings.all.v2');
    }

    private const ENCRYPTED = '__hv_encrypted';

    /** @var array<string, mixed> valori decriptate, dupa textul criptat (acelasi text = aceeasi valoare) */
    private static array $decrypted = [];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        try {
            // In cache, valorile secrete (chei Stripe, AI etc.) raman criptate; se decripteaza doar in memorie.
            $raw = Cache::rememberForever('settings.all.v2', function () {
                return Setting::all()->mapWithKeys(function (Setting $s) {
                    $value = $s->value['v'] ?? null;

                    return [$s->key => $s->is_encrypted && is_string($value) ? [self::ENCRYPTED => $value] : $value];
                })->all();
            });

            return array_map(function ($value) {
                if (! is_array($value) || ! isset($value[self::ENCRYPTED]) || count($value) !== 1) {
                    return $value;
                }
                $cipher = (string) $value[self::ENCRYPTED];

                return self::$decrypted[$cipher] ??= json_decode(Crypt::decryptString($cipher), true);
            }, $raw);
        } catch (\Throwable) {
            // Inainte de instalare tabela nu exista inca.
            return [];
        }
    }

    /** @return list<string> */
    public static function emails(string $key): array
    {
        return array_values(array_filter(array_map('trim', (array) self::get($key, [])), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }
}
