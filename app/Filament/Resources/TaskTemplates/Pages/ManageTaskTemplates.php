<?php

namespace App\Filament\Resources\TaskTemplates\Pages;

use App\Filament\Pages\ClinicFlowPage;
use App\Filament\Resources\TaskTemplates\TaskTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaskTemplates extends ManageRecords
{
    protected static string $resource = TaskTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('flow')->label('Înapoi la Flux clinic')->color('gray')->url(ClinicFlowPage::getUrl()),
            CreateAction::make()->label('Adaugă șablon'),
        ];
    }
}
