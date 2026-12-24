<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Services\Campaign\CampaignMailer;
use App\Services\Campaign\CaseFields;
use App\Services\Payments\StripeCheckout;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/** Datele clinicii, destinatarii emailurilor si modul de programare. */
class ClinicSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Setări clinică';

    protected static ?string $title = 'Setări clinică';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.settings-form';

    public ?array $data = [];

    /** cheie formular => cheie setare */
    protected const MAP = [
        'name' => 'clinic.name', 'legal_name' => 'clinic.legal_name', 'tagline' => 'clinic.tagline', 'phone' => 'clinic.phone', 'email' => 'clinic.email',
        'address' => 'clinic.address', 'city' => 'clinic.city', 'maps_query' => 'clinic.maps_query', 'review_url' => 'clinic.review_url',
        'instagram' => 'clinic.instagram', 'facebook' => 'clinic.facebook', 'tiktok' => 'clinic.tiktok', 'hours' => 'clinic.hours',
        'closed_on_holidays' => 'clinic.closed_on_holidays', 'closed_dates' => 'clinic.closed_dates', 'special_hours' => 'clinic.special_hours',
        'notice_enabled' => 'notice.enabled', 'notice_title' => 'notice.title', 'notice_from' => 'notice.from', 'notice_until' => 'notice.until', 'notice_image' => 'notice.image', 'parking' => 'clinic.parking',
        'google_rating' => 'clinic.google_rating', 'callback_promise' => 'booking.callback_promise',
        'booking_mode' => 'booking.mode', 'digitail_url' => 'booking.digitail_url',
        'mail_from' => 'mail.from_address', 'mail_from_name' => 'mail.from_name', 'mail_reply_to' => 'mail.reply_to',
        'clinic_recipients' => 'mail.clinic_recipients', 'booking_notify' => 'booking.notify_emails', 'sterilization_recipients' => 'mail.sterilization_recipients',
        'expiry_notice_days' => 'subscriptions.expiry_notice_days', 'code_ttl_hours' => 'consent.code_ttl_hours', 'max_attempts' => 'consent.max_attempts',
        'campaign_active' => 'campaign.active', 'campaign_doctors' => 'campaign.doctori', 'campaign_assistants' => 'campaign.asistenti', 'campaign_copy' => 'campaign.copy_addresses',
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::SETTINGS_MANAGE);
    }

    public function mount(): void
    {
        $state = collect(static::MAP)->map(fn ($key) => Settings::get($key))->all();
        // Campania: daca listele nu au fost inca setate, se afiseaza valorile din pluginul vechi (cele folosite oricum).
        $state['campaign_active'] = CampaignMailer::active();
        $state['stripe_enabled'] = (bool) Settings::get('payments.stripe_enabled', false);
        if (array_key_exists('notice_from', static::MAP)) {
            $state['notice_from'] = ($state['notice_from'] ?? null) ?: null;
            $state['notice_until'] = ($state['notice_until'] ?? null) ?: null;
        }
        $state['campaign_doctors'] = CaseFields::staffList('doctori');
        $state['campaign_assistants'] = CaseFields::staffList('asistenti');
        $state['campaign_copy'] = CampaignMailer::copyAddresses();
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Clinica')->columns(2)->schema([
                TextInput::make('name')->label('Nume afișat')->required()->maxLength(80),
                TextInput::make('legal_name')->label('Denumire juridică')->maxLength(120),
                TextInput::make('tagline')->label('Descriere scurtă')->maxLength(200)->columnSpanFull(),
                TextInput::make('phone')->label('Telefon')->required()->maxLength(30),
                TextInput::make('email')->label('Email public')->email()->required(),
                TextInput::make('address')->label('Adresă')->required()->maxLength(160),
                TextInput::make('city')->label('Localitate')->required()->maxLength(80),
                TextInput::make('maps_query')->label('Căutare pentru harta Google')->maxLength(200)->columnSpanFull(),
                TagsInput::make('hours')->label('Program')->placeholder('Mo-Fr 09:00-18:00')->columnSpanFull()
                    ->helperText('Format schema.org, câte un interval: Mo-Fr 09:00-18:00, Sa 09:00-13:00. Zilele care nu apar sunt închise. Programul apare pe site (prima pagină, Contact, subsol) și formularul de programare oferă doar zilele și intervalele din el. Gol = nu se afișează și formularul acceptă orice zi.'),
                Toggle::make('closed_on_holidays')->label('Închis în zilele libere legale')->columnSpanFull()
                    ->helperText(fn () => 'Formularul de programare nu mai oferă aceste zile. Următoarele: '.self::nextHolidays().'.'),
                TagsInput::make('closed_dates')->label('Alte zile închise (concediu, program de sărbători)')->placeholder('2026-12-24..2026-12-27')->columnSpanFull()
                    ->nestedRecursiveRules(['regex:/^\d{4}-\d{2}-\d{2}(\.\.\d{4}-\d{2}-\d{2})?$/'])
                    ->helperText('O zi (2026-12-31) sau o perioadă (2026-12-24..2026-12-27). În aceste zile formularul de programare nu primește cereri. Zilele trecute pot fi șterse oricând.'),
                TagsInput::make('special_hours')->label('Program special (zile cu alt program)')->placeholder('2026-12-24 10:00-16:00')->columnSpanFull()
                    ->nestedRecursiveRules(['regex:/^\d{4}-\d{2}-\d{2}(\.\.\d{4}-\d{2}-\d{2})? \d{1,2}:\d{2}-\d{1,2}:\d{2}$/'])
                    ->helperText('O zi sau o perioadă, apoi intervalul: 2026-12-24 10:00-16:00 sau 2027-01-06..2027-01-07 13:00-19:00. Are prioritate față de zilele închise și zilele libere legale: în aceste zile site-ul și formularul de programare folosesc intervalul de aici.'),
            ]),
            Section::make('Pop-up cu programul de sărbători')->columns(3)
                ->description('Apare pe site o singură dată pentru fiecare vizitator, cu Hiko și Raza. Lista se face singură din Program special, Alte zile închise și zilele libere legale dintre cele două date. Zilele trecute nu se mai arată, iar după ultima zi pop-up-ul dispare singur.')
                ->schema([
                    Toggle::make('notice_enabled')->label('Arată pop-up-ul pe site')->columnSpanFull(),
                    TextInput::make('notice_title')->label('Titlu')->placeholder('Programul de sărbători')->maxLength(60),
                    DatePicker::make('notice_from')->label('Lista începe cu')->requiredIf('notice_enabled', true),
                    DatePicker::make('notice_until')->label('Ultima zi din listă')->afterOrEqual('notice_from')->requiredIf('notice_enabled', true)
                        ->helperText('Ziua de după apare la final: „Din … program normal”.'),
                    TextInput::make('notice_image')->label('Imagine cu programul (opțional)')->placeholder('media/2026/12/hikevet-program-sarbatori-2026.webp')->columnSpanFull()
                        ->maxLength(200)->regex('/^[A-Za-z0-9_\/.\-]+\.(webp|png|jpe?g)$/')
                        ->helperText('Cale din folderul public al site-ului. Cu imagine, pop-up-ul și pagina Contact arată imaginea (lista rămâne pentru cititoarele de ecran). Gol = lista generată din program. Dacă schimbați programul, goliți câmpul sau puneți o imagine nouă.'),
                    Placeholder::make('notice_preview')->label('Cum arată acum (după salvare)')->columnSpanFull()
                        ->content(fn () => ($n = \App\Support\ClinicHours::notice())
                            ? collect($n['rows'])->map(fn ($r) => trim($r['days'].' '.$r['dates']).': '.$r['label'])->implode(' · ')
                            : 'Pop-up-ul nu apare acum (oprit, fără date sau perioada a trecut).'),
                ]),
            Section::make('Lângă butoanele de programare')->columns(3)
                ->description('Răspunsurile la ce verifică un client nou înainte să se programeze. Se afișează pe prima pagină, pe Contact și pe pagina de programare doar cele completate. Treceți doar ce puteți respecta.')
                ->schema([
                    TextInput::make('parking')->label('Parcare')->placeholder('Parcare gratuită')->maxLength(60),
                    TextInput::make('google_rating')->label('Nota pe Google')->placeholder('4,8')->maxLength(4)->regex('/^[1-5]([,.][0-9])?$/')
                        ->helperText('Actualizați-o când se schimbă.'),
                    TextInput::make('callback_promise')->label('În cât timp sunați înapoi')->placeholder('Te sunăm în cel mult 2 ore lucrătoare')->maxLength(90)
                        ->helperText('Apare și deasupra butonului „Trimite cererea” și după trimitere.'),
                ]),
            Section::make('Rețele sociale')->columns(2)->collapsed()->schema([
                TextInput::make('instagram')->label('Instagram')->url(), TextInput::make('facebook')->label('Facebook')->url(),
                TextInput::make('tiktok')->label('TikTok')->url(), TextInput::make('review_url')->label('Link recenzii Google')->url(),
            ]),
            Section::make('Programări')->columns(2)
                ->description('Un singur sistem primește programări la un moment dat. Comută pe sistemul propriu doar după ce orarul medicilor este completat și fluxul a fost testat.')
                ->schema([
                    Select::make('booking_mode')->label('Butoanele „Programează-te” duc la')->required()
                        ->options(['digitail' => 'Digitail (ca pe site-ul actual)', 'internal' => 'Sistemul propriu de programări']),
                    TextInput::make('digitail_url')->label('Adresa Digitail')->url()->required(),
                    TagsInput::make('booking_notify')->label('Cererile de programare ajung mereu și la')->placeholder('adresa@exemplu.ro')->nestedRecursiveRules(['email'])
                        ->helperText('Pe lângă „Emailuri clinică”. Implicit contact@hikevet.com.')->columnSpanFull(),
                ]),
            Section::make('Emailuri trimise de site')->columns(2)
                ->description('Site-ul trimite emailurile de pe serverul lui ('.\App\Support\MailSender::siteDomain().'). Expeditorul trebuie să fie o adresă de pe acest domeniu; altfel serverele de email (de exemplu Titan, la contact@hikevet.com) le resping pentru SPF. Răspunsurile clienților merg la adresa de mai jos.')
                ->schema([
                    Placeholder::make('mail_warning')->label('')->columnSpanFull()->visible(fn () => \App\Support\MailSender::warning() !== null)
                        ->content(fn () => '⚠ '.\App\Support\MailSender::warning()),
                    TextInput::make('mail_from')->label('Expeditor (adresa de pe care pleacă emailurile)')->email()->placeholder(fn () => \App\Support\MailSender::suggested())
                        ->helperText(fn () => 'Gol = adresa din fișierul .env ('.env('MAIL_FROM_ADDRESS', '–').'). Recomandat: '.\App\Support\MailSender::suggested().'.'),
                    TextInput::make('mail_from_name')->label('Numele expeditorului')->maxLength(60)->required(),
                    TextInput::make('mail_reply_to')->label('Răspunsurile clienților merg la')->email()->required(),
                ]),
            Section::make('Notificări')->columns(2)->schema([
                TagsInput::make('clinic_recipients')->label('Emailuri clinică (contracte, programări, mesaje)')->placeholder('adresa@exemplu.ro')->nestedRecursiveRules(['email']),
                TagsInput::make('sterilization_recipients')->label('Emailuri pentru campania de sterilizare')->placeholder('adresa@exemplu.ro')->nestedRecursiveRules(['email']),
                TextInput::make('expiry_notice_days')->label('Avertizare expirare abonament (zile înainte)')->numeric()->minValue(1)->maxValue(30)->required(),
            ]),
            Section::make('Campanie sterilizare')->columns(1)->collapsed()->schema([
                Toggle::make('campaign_active')->label('Campania este activă')
                    ->helperText('Oprită: campania rămâne doar ca istoric. Nu se trimite niciun email al campaniei, nu se fac programări și nu se încarcă fotografii; dosarele și rapoartele pentru Primărie rămân disponibile.'),
                TagsInput::make('campaign_doctors')->label('Medici (medic operator, doctor responsabil, validat de)')->required(),
                TagsInput::make('campaign_assistants')->label('Asistenți'),
                TagsInput::make('campaign_copy')->label('Copie internă a emailurilor campaniei')->nestedRecursiveRules(['email'])->required(),
            ]),
            Section::make('Plăți online cu cardul (Stripe)')->columns(1)->collapsed()
                ->description('Clienții plătesc pe pagina securizată Stripe; datele cardului nu ajung pe acest server. Factura se emite manual: plățile încasate apar în Abonamente → Plăți online.')
                ->schema([
                    Placeholder::make('stripe_status')->label('Stare')->content(fn () => ! StripeCheckout::configured() ? 'Cheia Stripe nu este configurată.'
                        : (StripeCheckout::liveMode() ? 'Cheie reală: plățile încasează bani.' : 'Cheie de test: nu se încasează bani reali (carduri de test Stripe).')
                        .(StripeCheckout::webhookSecret() ? ' Notificările Stripe (webhook) sunt configurate.' : ' Notificările Stripe (webhook) nu sunt configurate: plățile se confirmă la întoarcerea clientului și prin verificarea orară.')),
                    Toggle::make('stripe_enabled')->label('Clienții pot plăti online cu cardul (Wallet și abonament)')
                        ->helperText('Se poate porni doar după ce cheia Stripe este salvată.'),
                    TextInput::make('stripe_secret')->label('Cheia secretă Stripe (sk_test_… sau sk_live_…)')->password()->autocomplete('off')
                        ->placeholder(fn () => StripeCheckout::configured() ? 'salvată (…'.substr(StripeCheckout::secret(), -4).'); completează doar pentru a o schimba' : '')
                        ->rule('nullable')->regex('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/')->dehydrated(fn ($state) => filled($state)),
                    TextInput::make('stripe_webhook_secret')->label('Secretul notificărilor Stripe (whsec_…)')->password()->autocomplete('off')
                        ->placeholder(fn () => StripeCheckout::webhookSecret() ? 'salvat; completează doar pentru a-l schimba' : '')
                        ->helperText(fn () => 'În Stripe, la Developers → Webhooks, adresa este '.url('/stripe/webhook').', cu evenimentele checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed și checkout.session.expired.')
                        ->regex('/^whsec_[A-Za-z0-9]+$/')->dehydrated(fn ($state) => filled($state)),
                ]),
            Section::make('Consimțământ pe tabletă')->columns(2)->collapsed()->schema([
                TextInput::make('code_ttl_hours')->label('Valabilitatea codului (ore)')->numeric()->minValue(1)->maxValue(72)->required(),
                TextInput::make('max_attempts')->label('Încercări greșite permise')->numeric()->minValue(3)->maxValue(20)->required(),
            ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $changed = [];
        foreach (static::MAP as $field => $key) {
            $value = $state[$field] ?? null;
            if (in_array($field, ['expiry_notice_days', 'code_ttl_hours', 'max_attempts'], true)) {
                $value = (int) $value;
            }
            if (in_array($field, ['notice_from', 'notice_until'], true)) {
                $value = $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : '';
            }
            if (in_array($field, ['notice_title', 'notice_image'], true)) {
                $value = trim((string) $value);
            }
            if (in_array($field, ['closed_on_holidays', 'notice_enabled'], true)) {
                $value = (bool) $value;
            }
            if (in_array($field, ['parking', 'google_rating', 'callback_promise'], true)) {
                $value = trim((string) $value);
            }
            if ($field === 'campaign_active') {
                $value = (bool) $value;
                if ($value === CampaignMailer::active()) {
                    continue;
                }
            }
            if (Settings::get($key) !== $value) {
                Settings::set($key, $value);
                $changed[] = $key;
            }
        }
        foreach (['stripe_secret' => 'payments.stripe_secret', 'stripe_webhook_secret' => 'payments.stripe_webhook_secret'] as $field => $key) {
            if (filled($state[$field] ?? null)) {
                Settings::set($key, trim((string) $state[$field]), true);
                $changed[] = $key;
            }
        }
        $enable = (bool) ($state['stripe_enabled'] ?? false);
        if ($enable && ! StripeCheckout::configured()) {
            $enable = false;
            Notification::make()->title('Plata online rămâne oprită: lipsește cheia Stripe.')->warning()->send();
        }
        if ($enable !== (bool) Settings::get('payments.stripe_enabled', false)) {
            Settings::set('payments.stripe_enabled', $enable);
            $changed[] = 'payments.stripe_enabled';
        }
        $this->data['stripe_secret'] = $this->data['stripe_webhook_secret'] = null;
        if ($changed) {
            Audit::log('settings.updated', null, 'Setări modificate: '.implode(', ', $changed));
        }
        Notification::make()->title('Setările au fost salvate')->success()->send();
    }

    /** Urmatoarele 4 zile libere legale, pentru textul de ajutor. */
    private static function nextHolidays(): string
    {
        $today = now()->toDateString();
        $year = (int) now()->format('Y');
        $list = collect(\App\Support\ClinicHours::legalHolidays($year) + \App\Support\ClinicHours::legalHolidays($year + 1))
            ->filter(fn ($name, $date) => $date >= $today)->take(4);

        return $list->map(fn ($name, $date) => \Carbon\Carbon::parse($date)->format('d.m').' '.$name)->implode(', ');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testMail')->label('Trimite un email de test')->icon('heroicon-o-envelope')->color('gray')
                ->modalHeading('Email de test')->modalSubmitActionLabel('Trimite')
                ->modalDescription('Salvează întâi setările. Emailul pleacă imediat, cu expeditorul setat acum.')
                ->schema([TextInput::make('to')->label('Trimite la')->email()->required()->default(fn () => Settings::get('mail.reply_to') ?: auth()->user()->email)])
                ->action(function (array $data) {
                    $from = (string) config('mail.from.address');
                    try {
                        \Illuminate\Support\Facades\Mail::raw("Acesta este un email de test de la site-ul HiKeVet.\n\nExpeditor: {$from}\nRăspunsurile merg la: "
                            .(config('mail.reply_to.address') ?: $from)."\n\nDacă l-ai primit, emailurile site-ului ajung corect.", function ($m) use ($data) {
                                $m->to($data['to'])->subject('HiKeVet – email de test');
                            });
                    } catch (\Throwable $e) {
                        Notification::make()->title('Emailul nu a putut fi trimis')->body(\Illuminate\Support\Str::limit($e->getMessage(), 300))->danger()->persistent()->send();

                        return;
                    }
                    Notification::make()->title('Email trimis către '.$data['to'])->body('Expeditor: '.$from.'. Dacă nu ajunge în câteva minute, verifică și Spam; un mesaj „Mail delivery failed” înseamnă că serverul destinatar l-a refuzat.')
                        ->success()->persistent()->send();
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [Action::make('save')->label('Salvează setările')->submit('save')];
    }
}
