<?php

namespace App\Filament\Concerns;

use App\Enums\Permission;
use App\Services\Cards\CardDesk;
use App\Support\CardSerial;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/** Actiunile comune listelor de carduri: deschiderea cardului dupa serie (cititor de coduri) si adaugarea de serii noi. */
trait CardListActions
{
    /** @param class-string $model @param class-string $resource */
    protected function cardListActions(string $model, string $resource): array
    {
        return [
            Action::make('scan')->label('Scanează card')->icon('heroicon-o-magnifying-glass')->color('primary')
                ->modalHeading('Deschide un card')->modalSubmitActionLabel('Deschide')->modalWidth('md')
                ->modalDescription('Pune cursorul în câmp și scanează codul de bare de pe spatele cardului. Poți scrie și seria de mână.')
                ->schema([TextInput::make('serial')->label('Seria cardului')->placeholder('HKV-…')->autofocus()->required()->maxLength(40)])
                ->action(function (array $data) use ($model, $resource) {
                    $card = CardSerial::whereExact($model::query(), (string) $data['serial'])->first();
                    if (! $card) {
                        Notification::make()->title('Nu există niciun card cu seria '.$data['serial'].'.')->danger()->send();

                        return;
                    }
                    $this->redirect($resource::getUrl('view', ['record' => $card]));
                }),
            Action::make('addSerials')->label('Adaugă serii')->icon('heroicon-o-plus')->color('gray')
                ->visible(fn () => (bool) auth()->user()?->can(Permission::SETTINGS_MANAGE))
                ->modalHeading('Adaugă serii noi')->modalSubmitActionLabel('Adaugă')->modalWidth('md')
                ->modalDescription('Folosește-l doar după ce s-au tipărit carduri noi: seriile continuă numerotarea existentă și trebuie să fie aceleași cu cele de pe carduri.')
                ->schema([TextInput::make('count')->label('Câte carduri noi')->integer()->minValue(1)->maxValue(500)->required()])
                ->action(function (array $data) use ($model) {
                    try {
                        [$first, $last] = app(CardDesk::class)->addSerials($model, (int) $data['count']);
                        Notification::make()->title('Serii adăugate: '.$first.' – '.$last)->success()->send();
                    } catch (\DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
