<?php

namespace App\Filament\Resources\TabletSlides\Pages;

use App\Filament\Resources\TabletSlides\TabletSlideResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTabletSlide extends EditRecord
{
    protected static string $resource = TabletSlideResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['media_type'] = TabletSlideResource::mediaType($data['media_path'] ?? null);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
