<?php

namespace App\Filament\Resources\SubscriptionCards\Pages;

use App\Enums\ContractStatus;
use App\Enums\Permission;
use App\Enums\SubscriptionCardStatus;
use App\Filament\Resources\SubscriptionCards\SubscriptionCardResource;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Services\Cards\CardDesk;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/** Fisa unui card de abonament: abonamentul, clientul si animalul pentru care a fost dat. */
class ViewSubscriptionCard extends ViewRecord
{
    protected static string $resource = SubscriptionCardResource::class;

    protected string $view = 'filament.cards.subscription';

    public function getTitle(): string|Htmlable
    {
        return 'Card de abonament '.$this->record->serial;
    }

    protected function getViewData(): array
    {
        $card = $this->record->load(['contract.client', 'assigner']);

        return [
            'card' => $card,
            'history' => AuditLog::query()->where('subject_type', $card->getMorphClass())->where('subject_id', $card->id)->latest('id')->limit(50)->get(),
        ];
    }

    private function allowed(): bool
    {
        return (bool) auth()->user()?->can(Permission::CONTRACTS_VALIDATE_PAYMENT);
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

    public static function contractLabel(Contract $c): string
    {
        return $c->number.' · '.$c->pet_name.' · '.($c->client?->name ?? 'fără client').' · '.$c->status->label();
    }

    protected function getHeaderActions(): array
    {
        $desk = app(CardDesk::class);

        return [
            Action::make('assign')->label('Dă cardul unui abonament')->icon('heroicon-o-link')->color('success')
                ->visible(fn () => $this->record->status === SubscriptionCardStatus::Available && $this->allowed())
                ->modalHeading('Dă cardul '.$this->record->serial)->modalSubmitActionLabel('Leagă cardul')
                ->modalDescription('Caută contractul după număr, numele animalului sau al clientului. Apar doar abonamentele active sau care așteaptă plata și care nu au deja card.')
                ->schema([
                    Select::make('contract_id')->label('Abonament')->searchable()->required()
                        ->getSearchResultsUsing(fn (string $search) => Contract::query()->with('client')
                            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::AwaitingClinic->value])
                            ->whereDoesntHave('card')
                            ->where(fn ($q) => $q->where('number', 'like', '%'.$search.'%')->orWhere('pet_name', 'like', '%'.$search.'%')
                                ->orWhereHas('client', fn ($u) => $u->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')))
                            ->latest('id')->limit(20)->get()->mapWithKeys(fn (Contract $c) => [$c->id => static::contractLabel($c)])->all())
                        ->getOptionLabelUsing(fn ($value) => ($c = Contract::query()->with('client')->find($value)) ? static::contractLabel($c) : null),
                ])
                ->action(fn (array $data) => $this->run(fn () => $desk->assignSubscription($this->record, Contract::query()->findOrFail($data['contract_id']), auth()->user()), 'Cardul a fost legat de abonament')),
            Action::make('release')->label('Corectează alocarea')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => $this->record->status === SubscriptionCardStatus::Assigned && $this->allowed())
                ->modalHeading('Desface legătura cu abonamentul')->modalSubmitActionLabel('Desface legătura')
                ->modalDescription('Pentru cazul în care cardul a fost legat din greșeală de alt abonament. Cardul redevine disponibil. Dacă s-a pierdut sau s-a deteriorat, folosește „Anulează cardul”.')
                ->schema([Textarea::make('reason')->label('Motiv')->rows(2)->required()->maxLength(255)])
                ->action(fn (array $data) => $this->run(fn () => $desk->releaseSubscription($this->record, (string) $data['reason'], auth()->user()), 'Cardul este din nou disponibil')),
            Action::make('cancel')->label('Anulează cardul')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn () => $this->record->status !== SubscriptionCardStatus::Cancelled && $this->allowed())
                ->modalHeading('Anulează cardul '.$this->record->serial)->modalSubmitActionLabel('Anulează cardul')
                ->modalDescription('Cardul nu mai poate fi folosit. Abonamentul rămâne neschimbat; clientul poate primi alt card.')
                ->schema([Textarea::make('reason')->label('Motiv')->placeholder('ex. card pierdut, card deteriorat')->rows(2)->required()->maxLength(255)])
                ->action(fn (array $data) => $this->run(fn () => $desk->cancelSubscription($this->record, (string) $data['reason'], auth()->user()), 'Cardul a fost anulat')),
        ];
    }
}
