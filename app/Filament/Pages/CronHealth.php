<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\ScheduledTaskRun;
use App\Services\Cron\CronMonitor;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/** Cron-ul: comanda exacta pentru cPanel, daca merge, ce PHP foloseste si ce sarcini au rulat. */
class CronHealth extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Cron';

    protected static ?string $title = 'Cron și sarcini programate';

    protected static ?string $slug = 'cron';

    protected static ?int $navigationSort = 55;

    protected string $view = 'filament.pages.cron-health';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(Permission::SETTINGS_MANAGE) || $user?->can(Permission::PLATFORM_UPDATE));
    }

    public static function getNavigationBadge(): ?string
    {
        return app(CronMonitor::class)->status() === 'ok' ? null : '!';
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected function getViewData(): array
    {
        $monitor = app(CronMonitor::class);
        $info = $monitor->info();

        return [
            'status' => $monitor->status(),
            'info' => $info,
            'coverage' => $monitor->coverage(),
            'command' => $monitor->command(),
            'commandLog' => $monitor->command(true),
            'candidates' => $monitor->candidates(),
            'sitePhp' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'phpMismatch' => ! empty($info['php_version']) && ! str_starts_with($info['php_version'], PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'),
            'pathMismatch' => ! empty($info['base_path']) && $info['base_path'] !== base_path(),
            'tasks' => $monitor->tasks(),
            'failures' => ScheduledTaskRun::query()->where('ok', false)->latest('id')->limit(10)->get(),
            'recent' => ScheduledTaskRun::query()->latest('id')->limit(15)->get(),
            'log' => $monitor->logTail(),
            'basePath' => base_path(),
        ];
    }
}
