<?php

namespace App\Filament\Resources\TabletSlides\Pages;

use App\Filament\Pages\ReceptionTabletPage;
use App\Filament\Resources\TabletSlides\TabletSlideResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTabletSlides extends ListRecords
{
    protected static string $resource = TabletSlideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tablet')->label('Înapoi la Tableta de recepție')->color('gray')->url(ReceptionTabletPage::getUrl()),
            CreateAction::make()->label('Adaugă certificare sau reclamă'),
        ];
    }
}
