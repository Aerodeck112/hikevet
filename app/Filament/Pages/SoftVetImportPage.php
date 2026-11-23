<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\TeamMember;
use App\Services\Import\SoftVetImporter;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Throwable;
use UnitEnum;

/**
 * Mutarea datelor din SoftVet: se incarca exporturile CSV (Backup baze de date → Export ...),
 * se potrivesc medicii, se ruleaza proba, apoi importul. Fisierele stau pe discul privat si se sterg dupa import.
 */
class SoftVetImportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-right-end-on-rectangle';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Import SoftVet';

    protected static ?string $title = 'Mutarea datelor din SoftVet';

    protected static ?string $slug = 'import-softvet';

    protected static ?int $navigationSort = 45;

    protected string $view = 'filament.pages.softvet-import';

    public const DIR = 'softvet-import';

    /** @var array<string, int|string|null> */
    public array $doctorMap = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::IMPORT_RUN);
    }

    public function mount(): void
    {
        $this->doctorMap = array_map(fn ($v) => $v ? (string) $v : '', (array) Settings::get('softvet.doctor_map', []));
        foreach ($this->importer()?->doctorCodes() ?? [] as $row) {
            $this->doctorMap[$row['code']] ??= $row['team_member_id'] ? (string) $row['team_member_id'] : '';
        }
    }

    private function path(): string
    {
        return Storage::disk('private')->path(self::DIR);
    }

    private function hasFiles(): bool
    {
        return (bool) glob($this->path().'/export_*.csv');
    }

    private function importer(): ?SoftVetImporter
    {
        if (! $this->hasFiles()) {
            return null;
        }
        $map = array_map(fn ($v) => $v !== '' && $v !== null ? (int) $v : null, $this->doctorMap);

        return new SoftVetImporter($this->path(), $map);
    }

    public function saveDoctors(): void
    {
        Settings::set('softvet.doctor_map', array_map(fn ($v) => $v !== '' ? (int) $v : null, $this->doctorMap));
        Notification::make()->title('Potrivirea medicilor a fost salvată')->success()->send();
    }

    private function execute(bool $dryRun): void
    {
        try {
            $this->saveDoctors();
            $report = $this->importer()->run($dryRun);
            Settings::set('softvet.last_report', $report);
            Audit::log($dryRun ? 'import.softvet_dry_run' : 'import.softvet', null, $dryRun ? 'Probă import SoftVet' : 'Import SoftVet scris în baza de date');
            if (! $dryRun) {
                Storage::disk('private')->deleteDirectory(self::DIR);
            }
            Notification::make()->title($dryRun ? 'Proba s-a încheiat. Nu s-a scris nimic.' : 'Importul s-a încheiat. Fișierele încărcate au fost șterse.')->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Importul nu a putut rula')->body($e->getMessage())->danger()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Încarcă exporturile')->icon('heroicon-o-arrow-up-tray')
                ->modalDescription('Din SoftVet: Backup baze de date → Export Proprietari, Animale, Consultații, Programări (și Doctori, dacă există). Fișierele rămân doar pe server, nu ajung în public.')
                ->schema([
                    FileUpload::make('files')->label('Fișiere CSV')->multiple()->required()->disk('private')->directory(self::DIR)
                        ->preserveFilenames()->maxSize(51200)->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv']),
                ])
                ->action(function () {
                    $this->mount();
                    Notification::make()->title('Fișierele au fost încărcate. Verifică medicii, apoi rulează proba.')->success()->send();
                }),
            Action::make('dryRun')->label('Rulează proba')->icon('heroicon-o-beaker')->color('gray')
                ->visible(fn () => $this->hasFiles())
                ->action(fn () => $this->execute(true)),
            Action::make('commit')->label('Importă')->icon('heroicon-o-check')->color('success')
                ->visible(fn () => $this->hasFiles())
                ->requiresConfirmation()->modalHeading('Scrie datele în baza de date?')
                ->modalDescription('Proprietarii, animalele, consultațiile și programările se adaugă sau se actualizează (după codul SoftVet). Nu se trimite niciun email sau SMS. Poți rula importul din nou mai târziu, cu exporturi mai noi; nu se creează dubluri.')
                ->action(fn () => $this->execute(false)),
            Action::make('clear')->label('Șterge fișierele încărcate')->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => $this->hasFiles())->requiresConfirmation()
                ->action(function () {
                    Storage::disk('private')->deleteDirectory(self::DIR);
                    Notification::make()->title('Fișierele au fost șterse')->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $importer = $this->importer();
        $preflight = null;
        try {
            $preflight = $importer?->preflight();
        } catch (Throwable $e) {
            $preflight = ['error' => $e->getMessage()];
        }

        return [
            'preflight' => $preflight,
            'doctors' => TeamMember::query()->orderBy('name')->pluck('name', 'id'),
            'report' => Settings::get('softvet.last_report'),
        ];
    }
}
