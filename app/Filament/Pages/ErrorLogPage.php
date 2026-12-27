<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Support\ErrorLog;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/** Ultimele erori ale aplicatiei, ca o eroare 500 sa poata fi citita fara acces la fisierele serverului. */
class ErrorLogPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Erori';

    protected static ?string $title = 'Ultimele erori ale aplicației';

    protected static ?string $slug = 'erori';

    protected static ?int $navigationSort = 56;

    protected string $view = 'filament.pages.error-log';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(Permission::SETTINGS_MANAGE) || $user?->can(Permission::PLATFORM_UPDATE));
    }

    protected function getViewData(): array
    {
        return ['entries' => ErrorLog::recent(), 'writable' => ErrorLog::writable()];
    }
}
