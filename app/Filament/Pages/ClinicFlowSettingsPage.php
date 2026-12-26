<?php

namespace App\Filament\Pages;

use App\Enums\Flow\TaskPriority;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Flow\FlowException;
use App\Services\Flow\StaffAccess;
use App\Services\Flow\TaskAccess;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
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

    public function clearPin(int $userId): void
    {
        $user = User::findOrFail($userId);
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
                $user = User::findOrFail($arguments['user']);
                try {
                    $this->access()->setPin($user, $data['pin'], auth()->user());
                    Notification::make()->title('PIN salvat pentru '.$user->name.'.')->success()->send();
                } catch (FlowException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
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
        ];
    }
}
