<?php

namespace App\Filament\Resources\ClinicTasks\Pages;

use App\Enums\Permission;
use App\Filament\Pages\ClinicFlowPage;
use App\Filament\Resources\ClinicTasks\ClinicTaskResource;
use App\Services\Flow\TaskBoard;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListClinicTasks extends ListRecords
{
    protected static string $resource = ClinicTaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('flow')->label('Înapoi la Flux clinic')->color('gray')->url(ClinicFlowPage::getUrl()),
            Action::make('new')->label('Sarcină nouă')->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()->can(Permission::TASKS_MANAGE))
                ->modalHeading('Sarcină nouă')->modalSubmitActionLabel('Creează și anunță')
                ->schema(ClinicTaskResource::quickSchema(true))
                ->action(fn (array $data) => ClinicTaskResource::attempt(fn () => app(TaskBoard::class)->create(ClinicTaskResource::normalize($data), auth()->user()), 'Sarcina a fost creată și anunțată.')),
        ];
    }
}
