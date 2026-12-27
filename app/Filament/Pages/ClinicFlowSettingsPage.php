<?php

namespace App\Filament\Pages;

use App\Enums\Flow\TaskPriority;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Flow\Firebase;
use App\Services\Flow\FlowException;
use App\Services\Flow\FluxApp;
use App\Services\Flow\StaffAccess;
use App\Services\Flow\TaskAccess;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

/**
 * Telefoanele echipei (activare cu cod, revocare), PIN-urile angajatilor si regulile de alertare din specificatie
 * (repetare si escaladare pe prioritate), blocarea automata si curatenia dupa pacient.
 */
class ClinicFlowSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationParentItem = 'Flux clinic';

    protected static ?string $navigationLabel = 'Telefoane echipă și setări';

    protected static ?string $title = 'Telefoane echipă și setări';

    protected static ?string $slug = 'flux-clinic/telefoane';

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.pages.clinic-flow-settings';

    public ?string $pairingCode = null;

    public ?string $pairingUntil = null;

    /** Codul QR de configurare a unui telefon nou (imagine base64), valabil cat codul de activare din el. */
    public ?string $provisionQr = null;

    public ?string $provisionName = null;

    public ?string $provisionUntil = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::FLOW_SETTINGS);
    }

    private function access(): StaffAccess
    {
        return app(StaffAccess::class);
    }

    public function pair(): void
    {
        $this->pairingCode = $this->access()->pairingCode(auth()->user());
        $this->pairingUntil = now()->addMinutes(StaffAccess::PAIRING_TTL_MINUTES)->format('H:i');
    }

    public function lockDevice(int $id): void
    {
        $device = StaffDevice::findOrFail($id);
        $this->access()->lock($device, 'admin');
        Notification::make()->title($device->name.' a fost blocat.')->success()->send();
    }

    public function revokeDevice(int $id): void
    {
        $device = StaffDevice::findOrFail($id);
        $device->forceFill(['revoked_at' => now(), 'current_user_id' => null, 'user_since' => null, 'push_token' => null])->save();
        Audit::log('flow.device_revoked', $device, 'Telefon al echipei dezactivat: '.$device->name);
        Notification::make()->title($device->name.' nu mai are acces. Pentru a-l folosi din nou, activați-l cu un cod nou.')->success()->send();
    }

    /**
     * Angajatul caruia i se seteaza sau sterge PIN-ul: activ, din echipa, si nu super-administratorul (decat de el insusi
     * sau de alt super-administrator), ca nimeni sa nu poata semna pe telefoane in numele lui.
     */
    private function pinTarget(int $userId): User
    {
        $user = User::query()->whereKey($userId)->where('is_active', true)->firstOrFail();
        $actor = auth()->user();
        abort_unless($user->isStaff(), 403);
        abort_if($user->hasRole(Role::SuperAdmin->value) && $actor?->id !== $user->id && ! $actor?->hasRole(Role::SuperAdmin->value), 403);

        return $user;
    }

    public function clearPin(int $userId): void
    {
        $user = $this->pinTarget($userId);
        $this->access()->clearPin($user);
        Notification::make()->title('PIN-ul lui '.$user->name.' a fost șters.')->success()->send();
    }

    public function setPinAction(): Action
    {
        return Action::make('setPin')->label('Setează PIN')->size('xs')
            ->modalHeading(fn (array $arguments) => 'PIN pentru '.User::find($arguments['user'] ?? 0)?->name)
            ->modalDescription('4–8 cifre, nu 1111 sau 1234. Angajatul îl poate folosi pe oricare telefon al echipei. Nu trimiteți PIN-ul pe chat sau email; spuneți-l direct persoanei.')
            ->modalSubmitActionLabel('Salvează PIN-ul')
            ->schema([
                TextInput::make('pin')->label('PIN')->password()->revealable()->required()->minLength(4)->maxLength(8)->regex('/^\d+$/')->autocomplete('new-password'),
                TextInput::make('pin_confirmation')->label('Repetă PIN-ul')->password()->required()->same('pin')->autocomplete('new-password'),
            ])
            ->action(function (array $data, array $arguments) {
                $user = $this->pinTarget((int) ($arguments['user'] ?? 0));
                try {
                    $this->access()->setPin($user, $data['pin'], auth()->user());
                    Notification::make()->title('PIN salvat pentru '.$user->name.'.')->success()->send();
                } catch (FlowException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function provisionAction(): Action
    {
        return Action::make('provision')->label('Cod QR pentru telefon nou')->icon('heroicon-o-qr-code')
            ->disabled(fn () => ! app(FluxApp::class)->meta())
            ->modalHeading('Cod QR pentru un telefon nou')
            ->modalDescription('Telefonul trebuie resetat la setările din fabrică. Pe ecranul de bun venit atingeți de 6 ori același loc; se deschide cititorul de coduri QR. Codul e valabil 15 minute și merge pentru un singur telefon.')
            ->modalSubmitActionLabel('Arată codul QR')
            ->schema([
                TextInput::make('name')->label('Numele telefonului')->maxLength(60)->placeholder('ex. Telefon 1 – asistente'),
                TextInput::make('ssid')->label('Rețeaua Wi-Fi a clinicii (opțional)')->maxLength(64)
                    ->helperText('Dacă o completați, telefonul se conectează singur. Altfel o alegeți pe telefon înainte de scanare.'),
                TextInput::make('wifi_password')->label('Parola Wi-Fi (opțional)')->password()->revealable()->maxLength(64)
                    ->helperText('Apare doar în codul QR de pe ecran; nu se salvează. Nu fotografiați codul.'),
            ])
            ->action(function (array $data) {
                try {
                    $p = app(FluxApp::class)->provisioningPayload(auth()->user(), (string) ($data['name'] ?? ''), $data['ssid'] ?? null, $data['wifi_password'] ?? null);
                } catch (FlowException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                $this->provisionQr = app(FluxApp::class)->qr($p['payload']);
                $this->provisionName = trim((string) ($data['name'] ?? '')) ?: null;
                $this->provisionUntil = now()->addMinutes(StaffAccess::PAIRING_TTL_MINUTES)->format('H:i');
                $this->pairingCode = $p['code'];
                $this->pairingUntil = $this->provisionUntil;
            });
    }

    public function hideQr(): void
    {
        $this->provisionQr = null;
    }

    public function firebaseAction(): Action
    {
        return Action::make('firebase')->label('Fișiere Firebase')->icon('heroicon-o-bell')->color('gray')
            ->modalHeading('Notificări push (Firebase)')
            ->modalDescription('Încărcați cele două fișiere din consola Firebase. Se păstrează doar pe server, în spațiul privat; nu le trimiteți pe email sau chat. Un câmp gol păstrează fișierul existent.')
            ->modalSubmitActionLabel('Salvează')
            ->schema([
                FileUpload::make('service')->label('Cont de serviciu (JSON cu cheia privată)')->storeFiles(false)->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(64)
                    ->helperText('Firebase → Setări proiect → Conturi de serviciu → Generează o cheie privată nouă.'),
                FileUpload::make('client')->label('google-services.json (aplicația Android ro.hikevet.flux)')->storeFiles(false)->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(64)
                    ->helperText('Firebase → Setări proiect → Aplicațiile tale → Android → descarcă google-services.json.'),
            ])
            ->action(function (array $data) {
                foreach (['service' => 'Contul de serviciu', 'client' => 'google-services.json'] as $kind => $label) {
                    $file = $data[$kind] ?? null;
                    $file = is_array($file) ? reset($file) : $file;
                    if (! $file) {
                        continue;
                    }
                    $json = (string) file_get_contents($file->getRealPath());
                    if ($error = Firebase::validate($kind, $json)) {
                        Notification::make()->title($label.': '.$error)->danger()->persistent()->send();

                        return;
                    }
                    Firebase::store($kind, $json);
                    Audit::log('flow.firebase_file', null, $label.' Firebase încărcat');
                }
                Notification::make()->title(app(Firebase::class)->enabled() ? 'Notificările push sunt pornite.' : 'Salvat. Mai lipsește un fișier pentru notificări.')->success()->send();
            });
    }

    public function maintenanceAction(): Action
    {
        return Action::make('maintenance')->label('Cod de mentenanță')->icon('heroicon-o-wrench-screwdriver')->color('gray')
            ->modalHeading('Cod de mentenanță pentru telefoane')
            ->modalDescription('Cu acest cod, pe telefon (7 atingeri pe sigla din colțul ecranului de blocare), aplicația iese din modul kiosk ca să schimbați Wi-Fi-ul sau să faceți actualizări de sistem. Telefonul revine singur în kiosk la repornirea aplicației.')
            ->modalSubmitActionLabel('Salvează codul')
            ->schema([
                TextInput::make('code')->label('Cod (6–12 cifre)')->password()->revealable()->required()->regex('/^\d{6,12}$/')->autocomplete('new-password'),
                TextInput::make('code_confirmation')->label('Repetă codul')->password()->required()->same('code')->autocomplete('new-password'),
            ])
            ->action(function (array $data) {
                Settings::set('flow.maintenance_code_hash', Hash::make($data['code']));
                Audit::log('flow.maintenance_code', null, 'Codul de mentenanță al telefoanelor a fost schimbat');
                Notification::make()->title('Codul de mentenanță a fost salvat.')->success()->send();
            });
    }

    public function testPush(int $id): void
    {
        $device = StaffDevice::findOrFail($id);
        try {
            $ok = app(Firebase::class)->send($device, ['type' => 'test', 'priority' => 'normala', 'title' => 'Test HiKeVet', 'body' => 'Notificarea funcționează.']);
        } catch (\Throwable $e) {
            $ok = false;
            $device->forceFill(['last_push_error' => mb_substr($e->getMessage(), 0, 190)])->save();
        }
        Notification::make()->title($ok ? 'Notificarea a plecat spre '.$device->name.'.' : 'Notificarea nu a plecat: '.($device->refresh()->last_push_error ?? 'telefonul nu are token push'))
            ->{$ok ? 'success' : 'danger'}()->send();
    }

    protected function getHeaderActions(): array
    {
        $fields = [];
        foreach (TaskPriority::cases() as $p) {
            $d = $p->defaults();
            $fields[] = Section::make($p->label())->columns(2)->schema([
                TextInput::make('repeat_'.$p->value)->label($p === TaskPriority::Scheduled ? 'Repetă după termen la (secunde)' : 'Repetă alerta la (secunde)')
                    ->numeric()->minValue(15)->maxValue(3600)->required()->placeholder((string) $d['repeat']),
                TextInput::make('escalate_'.$p->value)->label('Alertează medicul după (secunde)')->numeric()->minValue(30)->maxValue(7200)->required()->placeholder((string) $d['escalate']),
            ]);
        }

        return [
            Action::make('settings')->label('Reguli de alertare')->icon('heroicon-o-bell-alert')
                ->modalHeading('Reguli de alertare și telefoane')->modalSubmitActionLabel('Salvează')
                ->fillForm(function () {
                    $data = ['auto_lock_seconds' => Settings::get('flow.auto_lock_seconds', 180), 'auto_cleaning' => (bool) Settings::get('flow.auto_cleaning', true),
                        'urgent_start_minutes' => Settings::get('flow.urgent_start_minutes', 2)];
                    foreach (TaskPriority::cases() as $p) {
                        $data['repeat_'.$p->value] = $p->repeatSeconds();
                        $data['escalate_'.$p->value] = $p->escalateSeconds();
                    }

                    return $data;
                })
                ->schema([
                    ...$fields,
                    Section::make('Telefoane și încăperi')->columns(2)->schema([
                        TextInput::make('auto_lock_seconds')->label('Telefonul se blochează după (secunde fără atingere)')->numeric()->minValue(30)->maxValue(1800)->required(),
                        TextInput::make('urgent_start_minutes')->label('O urgență preluată trebuie începută în (minute)')->numeric()->minValue(1)->maxValue(30)->required(),
                        Toggle::make('auto_cleaning')->label('Încăperea trece în „Curățare” după plecarea pacientului')->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $data) {
                    foreach (TaskPriority::cases() as $p) {
                        Settings::set('flow.repeat.'.$p->value, max(15, (int) $data['repeat_'.$p->value]));
                        Settings::set('flow.escalate.'.$p->value, max(30, (int) $data['escalate_'.$p->value]));
                    }
                    Settings::set('flow.auto_lock_seconds', max(30, (int) $data['auto_lock_seconds']));
                    Settings::set('flow.urgent_start_minutes', max(1, (int) $data['urgent_start_minutes']));
                    Settings::set('flow.auto_cleaning', (bool) $data['auto_cleaning']);
                    Audit::log('flow.settings', null, 'Regulile de alertare ale fluxului clinic au fost modificate');
                    Notification::make()->title('Setările au fost salvate.')->success()->send();
                }),
            Action::make('open')->label('Deschide aplicația echipei')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->url(url('/flux'), true),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'devices' => StaffDevice::query()->with('currentUser')->orderByRaw('revoked_at IS NOT NULL')->latest('last_seen_at')->get(),
            'staff' => User::query()->where('is_active', true)->role([...TaskAccess::rolesFor(null), Role::Admin->value, Role::SuperAdmin->value])->orderBy('name')->get(),
            'rules' => collect(TaskPriority::cases())->map(fn ($p) => [$p->label(), $p->repeatSeconds(), $p->escalateSeconds()]),
            'autoLock' => $this->access()->autoLockSeconds(),
            'apk' => app(FluxApp::class)->meta(),
            'firebase' => app(Firebase::class)->enabled() ? app(Firebase::class)->clientConfig() : null,
            'firebasePartial' => ! app(Firebase::class)->enabled() && (app(Firebase::class)->serviceAccount() || app(Firebase::class)->clientConfig()),
            'maintenanceSet' => (bool) Settings::get('flow.maintenance_code_hash'),
        ];
    }
}
