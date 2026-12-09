<?php

namespace App\Filament\Resources\GiftCards\Pages;

use App\Filament\Concerns\CardListActions;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Models\GiftCard;
use Filament\Resources\Pages\ListRecords;

class ListGiftCards extends ListRecords
{
    use CardListActions;

    protected static string $resource = GiftCardResource::class;

    protected function getHeaderActions(): array
    {
        return $this->cardListActions(GiftCard::class, GiftCardResource::class);
    }
}
