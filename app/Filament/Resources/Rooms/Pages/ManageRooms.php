<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Filament\Pages\ClinicFlowPage;
use App\Filament\Resources\Rooms\RoomResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRooms extends ManageRecords
{
    protected static string $resource = RoomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('flow')->label('Înapoi la Flux clinic')->color('gray')->url(ClinicFlowPage::getUrl()),
            CreateAction::make()->label('Adaugă încăpere'),
        ];
    }
}
