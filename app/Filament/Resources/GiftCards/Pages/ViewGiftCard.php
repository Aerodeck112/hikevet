<?php

namespace App\Filament\Resources\GiftCards\Pages;

use App\Enums\GiftCardStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Models\User;
use App\Services\Cards\CardDesk;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/** Fisa unui card cadou: sold, client, miscari si operatiunile de la receptie. */
class ViewGiftCard extends ViewRecord
{
    protected static string $resource = GiftCardResource::class;

    protected string $view = 'filament.cards.gift';

    public function getTitle(): string|Htmlable
    {
        return 'Card cadou '.$this->record->serial;
    }

    protected function getViewData(): array
    {
        return ['card' => $this->record->load(['client', 'activator', 'movements.actor'])];
    }

    private function can(string $permission): bool
    {
        return (bool) auth()->user()?->can($permission);
    }

    private function run(callable $operation, string $success): void
    {
        try {
            $operation();
            Notification::make()->title($success)->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }
        $this->record->refresh();
    }

    public static function clientSelect(string $name = 'user_id'): Select
    {
        return Select::make($name)->label('Client (opțional)')->searchable()
            ->getSearchResultsUsing(fn (string $search) => User::query()->role(Role::Client->value)
                ->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%'))
                ->orderBy('name')->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->phone ? ' · '.$u->phone : '')])->all())
            ->getOptionLabelUsing(fn ($value) => User::query()->find($value)?->name);
    }

    protected function getHeaderActions(): array
    {
        $desk = app(CardDesk::class);

        return [
            Action::make('activate')->label('Activează cardul')->icon('heroicon-o-bolt')->color('success')
                ->visible(fn () => $this->record->status === GiftCardStatus::Available && $this->can(Permission::WALLET_OPERATE))
                ->modalHeading('Activează cardul '.$this->record->serial)->modalSubmitActionLabel('Activează')
                ->modalDescription('Valoarea se încarcă pe card și devine soldul din care se plătesc serviciile. Încasarea se face separat, la casă.')
                ->schema([
                    TextInput::make('value')->label('Valoare')->numeric()->minValue(1)->suffix('lei')->required(),
                    static::clientSelect()->helperText('Dacă știi cine va folosi cardul. Se poate lăsa gol.'),
                    Textarea::make('note')->label('Observații')->rows(2)->maxLength(255),
                ])
                ->action(fn (array $data) => $this->run(fn () => $desk->activateGift($this->record, (float) $data['value'], $data['user_id'] ?? null, $data['note'] ?? null, auth()->user()), 'Cardul a fost activat')),
            Action::make('redeem')->label('Plătește cu cardul')->icon('heroicon-o-banknotes')->color('primary')
                ->visible(fn () => $this->record->status === GiftCardStatus::Active && $this->can(Permission::WALLET_OPERATE))
                ->modalHeading(fn () => 'Plată cu cardul '.$this->record->serial)->modalSubmitActionLabel('Scade din sold')
                ->modalDescription(fn () => 'Sold disponibil: '.GiftCardResource::lei($this->record->balance).'.')
                ->schema([
                    TextInput::make('amount')->label('Suma')->numeric()->minValue(0.01)->maxValue(fn () => (float) $this->record->balance)->suffix('lei')->required(),
                    TextInput::make('note')->label('Pentru ce')->placeholder('ex. consultație, vaccin')->maxLength(255),
                ])
                ->action(fn (array $data) => $this->run(fn () => $desk->redeemGift($this->record, (float) $data['amount'], $data['note'] ?? null, auth()->user()), 'Suma a fost scăzută din sold')),
            Action::make('cancel')->label('Anulează cardul')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn () => $this->record->status !== GiftCardStatus::Cancelled && $this->can(Permission::WALLET_ADJUST))
                ->modalHeading('Anulează cardul '.$this->record->serial)->modalSubmitActionLabel('Anulează cardul')
                ->modalDescription('Cardul nu mai poate fi folosit, iar soldul rămas devine zero. Operațiunea rămâne în jurnal.')
                ->schema([Textarea::make('reason')->label('Motiv')->placeholder('ex. card pierdut, card deteriorat')->rows(2)->required()->maxLength(255)])
                ->action(fn (array $data) => $this->run(fn () => $desk->cancelGift($this->record, (string) $data['reason'], auth()->user()), 'Cardul a fost anulat')),
        ];
    }
}
