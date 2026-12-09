<?php

namespace App\Filament\Resources\SubscriptionCards\Pages;

use App\Filament\Concerns\CardListActions;
use App\Filament\Resources\SubscriptionCards\SubscriptionCardResource;
use App\Models\SubscriptionCard;
use Filament\Resources\Pages\ListRecords;

class ListSubscriptionCards extends ListRecords
{
    use CardListActions;

    protected static string $resource = SubscriptionCardResource::class;

    protected function getHeaderActions(): array
    {
        return $this->cardListActions(SubscriptionCard::class, SubscriptionCardResource::class);
    }
}
