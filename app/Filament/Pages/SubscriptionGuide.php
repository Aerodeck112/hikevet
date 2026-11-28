<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/** Ghidul personalului pentru abonamente, puncte si Wallet, cu exemple pe cifre. */
class SubscriptionGuide extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationLabel = 'Ghid abonamente și Wallet';

    protected static ?string $title = 'Ghid: abonamente, puncte și Wallet';

    protected static ?string $slug = 'ghid-abonamente-wallet';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.subscription-guide';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::CLIENTS_VIEW);
    }
}
