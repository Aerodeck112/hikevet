<?php

namespace App\Filament\Resources\TabletSlides\Pages;

use App\Filament\Resources\TabletSlides\TabletSlideResource;
use App\Models\TabletSlide;
use Filament\Resources\Pages\CreateRecord;

class CreateTabletSlide extends CreateRecord
{
    protected static string $resource = TabletSlideResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['media_type'] = TabletSlideResource::mediaType($data['media_path'] ?? null);
        $data['sort'] = (int) TabletSlide::max('sort') + 1;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
