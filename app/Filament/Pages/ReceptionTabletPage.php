<?php

namespace App\Filament\Pages;

use App\Enums\ConsentStatus;
use App\Enums\Permission;
use App\Filament\Resources\Consents\ConsentResource;
use App\Filament\Resources\TabletSlides\TabletSlideResource;
use App\Models\Consent;
use App\Models\TabletCommand;
use App\Models\TabletDevice;
use App\Models\TabletSlide;
use App\Services\Tablet\TabletHub;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use UnitEnum;

/**
 * „Tableta de receptie”: tableta din clinica (Surface Go 4) afiseaza in pauza certificarile, programul, telefonul de
 * urgenta si reclamele; documentele de semnat se trimit de aici si se deschid singure pe tableta.
 */
class ReceptionTabletPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-tablet';

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationLabel = 'Tableta de recepție';

    protected static ?string $title = 'Tableta de recepție';

    protected static ?string $slug = 'tableta-receptie';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.reception-tablet';

    public ?string $pairingCode = null;

    public ?string $pairingUntil = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::CONSENTS_MANAGE);
    }

    public static function getNavigationBadge(): ?string
    {
        return app(TabletHub::class)->anyOnline() ? 'pornită' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }

    private function hub(): TabletHub
    {
        return app(TabletHub::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('contract')->label('Abonament nou pe tabletă')->icon('heroicon-o-document-plus')
                ->visible(fn () => (bool) Settings::get('tablet.allow_contract', true))
                ->action(function () {
                    $this->hub()->push('contract', [], auth()->user());
                    Notification::make()->title($this->hub()->anyOnline() ? 'Formularul de abonament se deschide pe tabletă.' : 'Tableta nu e pornită; formularul se deschide când pornește (15 minute).')->success()->send();
                }),
            Action::make('slides')->label('Certificări și reclame')->icon('heroicon-o-photo')->color('gray')->url(TabletSlideResource::getUrl()),
            Action::make('settings')->label('Setări')->icon('heroicon-o-cog-6-tooth')->color('gray')
                ->modalHeading('Setările tabletei')->modalSubmitActionLabel('Salvează setările')
                ->fillForm(fn () => [
                    'welcome' => Settings::get('tablet.welcome'), 'idle_seconds' => Settings::get('tablet.idle_seconds'), 'slide_seconds' => Settings::get('tablet.slide_seconds'),
                    'emergency_phone' => Settings::get('tablet.emergency_phone'), 'emergency_note' => Settings::get('tablet.emergency_note'),
                    'show_hours' => (bool) Settings::get('tablet.show_hours'), 'show_emergency' => (bool) Settings::get('tablet.show_emergency'),
                    'auto_push' => (bool) Settings::get('tablet.auto_push'), 'video_sound' => (bool) Settings::get('tablet.video_sound'),
                    'allow_contract' => (bool) Settings::get('tablet.allow_contract'),
                ])
                ->schema([
                    Section::make('Pauza')->columns(2)->schema([
                        TextInput::make('welcome')->label('Mesajul de bun venit')->maxLength(80)->required()->columnSpanFull(),
                        TextInput::make('idle_seconds')->label('Revine la pauză după (secunde fără atingere)')->numeric()->minValue(15)->maxValue(600)->required(),
                        TextInput::make('slide_seconds')->label('Cât stă un slide (secunde)')->numeric()->minValue(4)->maxValue(60)->required(),
                        Toggle::make('show_hours')->label('Arată programul clinicii')->helperText('Programul se ia din Setări clinică.'),
                        Toggle::make('show_emergency')->label('Arată telefonul de urgență'),
                        TextInput::make('emergency_phone')->label('Telefon de urgență')->maxLength(40),
                        Textarea::make('emergency_note')->label('Text sub telefonul de urgență')->rows(2)->maxLength(160),
                        Toggle::make('video_sound')->label('Reclamele video au sunet')->helperText('Implicit rulează fără sunet.'),
                    ]),
                    Section::make('Documente')->columns(2)->schema([
                        Toggle::make('auto_push')->label('Consimțământul se deschide singur pe tabletă când generezi codul')
                            ->helperText('Codul de 6 cifre rămâne valabil și poate fi scris de client pe tabletă.')->columnSpanFull(),
                        Toggle::make('allow_contract')->label('Clientul poate începe singur un abonament de pe tabletă')->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $data) {
                    foreach (['welcome' => 'string', 'idle_seconds' => 'int', 'slide_seconds' => 'int', 'emergency_phone' => 'string', 'emergency_note' => 'string',
                        'show_hours' => 'bool', 'show_emergency' => 'bool', 'auto_push' => 'bool', 'video_sound' => 'bool', 'allow_contract' => 'bool'] as $key => $type) {
                        $value = $data[$key] ?? null;
                        Settings::set('tablet.'.$key, match ($type) { 'int' => (int) $value, 'bool' => (bool) $value, default => trim((string) $value) });
                    }
                    Audit::log('tablet.settings', null, 'Setările tabletei de recepție au fost modificate');
                    Notification::make()->title('Setările au fost salvate. Tableta le preia în câteva secunde.')->success()->send();
                }),
            Action::make('windows')->label('Pornire pentru Windows')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => response()->streamDownload(fn () => print($this->windowsLauncher()), 'Pornire tableta HiKeVet.cmd', ['Content-Type' => 'application/octet-stream'])),
        ];
    }

    public function pair(): void
    {
        $this->pairingCode = $this->hub()->pairingCode(auth()->user());
        $this->pairingUntil = now()->addMinutes(TabletHub::PAIRING_TTL_MINUTES)->format('H:i');
    }

    public function sendConsent(int $id): void
    {
        $consent = Consent::query()->findOrFail($id);
        if ($consent->status !== ConsentStatus::Pending) {
            Notification::make()->title('Documentul este deja semnat sau anulat.')->warning()->send();

            return;
        }
        $this->hub()->push('consent', ['consent_id' => $consent->id], auth()->user());
        Notification::make()->title('Documentul pentru '.($consent->pet_name ?: 'pacient').' se deschide pe tabletă.')->success()->send();
    }

    public function idle(): void
    {
        $this->hub()->push('idle', [], auth()->user());
        Notification::make()->title('Tableta revine la pauză (dacă nu e un document deschis).')->success()->send();
    }

    public function reload(): void
    {
        $this->hub()->push('reload', [], auth()->user());
        Notification::make()->title('Tableta se reîncarcă.')->success()->send();
    }

    public function revoke(int $id): void
    {
        $device = TabletDevice::query()->findOrFail($id);
        $device->forceFill(['revoked_at' => now()])->save();
        Audit::log('tablet.revoked', $device, 'Tabletă deconectată: '.$device->name);
        Notification::make()->title($device->name.' a fost deconectată. Pentru a o folosi din nou, asociaz-o cu un cod nou.')->success()->send();
    }

    protected function getViewData(): array
    {
        $pending = Consent::query()->where('status', ConsentStatus::Pending)->where('code_expires_at', '>', now())->latest()->limit(20)->get();

        return [
            'devices' => TabletDevice::query()->whereNull('revoked_at')->orderByDesc('last_seen_at')->get(),
            'pending' => $pending,
            'consentUrl' => fn (Consent $c) => ConsentResource::getUrl('view', ['record' => $c]),
            'newConsentUrl' => ConsentResource::getUrl('create'),
            'waiting' => TabletCommand::query()->whereNull('claimed_at')->where('expires_at', '>', now())->latest()->get(),
            'slides' => $this->hub()->slides(),
            'slideCount' => TabletSlide::query()->showing()->count(),
            'tabletUrl' => url('/tableta/'),
            'slidesUrl' => TabletSlideResource::getUrl(),
            'createSlideUrl' => TabletSlideResource::getUrl('create'),
            'hours' => $this->hub()->hours(),
            'settingsUrl' => ClinicSettings::getUrl(),
        ];
    }

    /** Fisierul .cmd care deschide tableta in Microsoft Edge, ca aplicatie pe tot ecranul; se pune in Startup ca sa porneasca singur. */
    public function windowsLauncher(): string
    {
        $url = url('/tableta/');

        return implode("\r\n", [
            '@echo off',
            'REM Tableta de receptie HiKeVet: deschide '.$url.' in Microsoft Edge, pe tot ecranul.',
            'REM Ca sa porneasca singura: Win + R, scrie shell:startup, Enter, si copiaza acest fisier in folderul care se deschide.',
            'REM Iesire din ecranul complet: tasta F11 sau Alt + F4 (cu tastatura Type Cover).',
            'set EDGE="%ProgramFiles(x86)%\\Microsoft\\Edge\\Application\\msedge.exe"',
            'if not exist %EDGE% set EDGE="%ProgramFiles%\\Microsoft\\Edge\\Application\\msedge.exe"',
            'start "" %EDGE% --app="'.$url.'" --start-fullscreen --kiosk-printing --autoplay-policy=no-user-gesture-required --disable-pinch --overscroll-history-navigation=0 --no-first-run',
            '',
        ]);
    }
}
