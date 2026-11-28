<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\ImportBatch;
use App\Services\Import\SterilizationImporter;
use App\Services\Import\WordPressMigration;
use App\Services\Import\WordPressSource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnitEnum;

/** Starea migrarii din WordPress: sursa asteptata, probe (dry-run), loturi, checksum, erori si totaluri. */
class DataMigration extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-on-square-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Migrare date';

    protected static ?string $title = 'Mutarea datelor din WordPress';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.data-migration';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::IMPORT_RUN);
    }

    private function migration(): WordPressMigration
    {
        return app(WordPressMigration::class);
    }

    private function source(): ?WordPressSource
    {
        if (! $this->migration()->connect()) {
            return null;
        }
        try {
            $source = new WordPressSource('wp');
            $source->prefix();

            return $source;
        } catch (Throwable) {
            return null;
        }
    }

    private function ask(string $step, string $message): void
    {
        try {
            $this->migration()->request($step);
            Notification::make()->title($message)->body('Pornește în cel mult un minut; pagina se actualizează singură.')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $state = fn () => $this->migration()->state();
        $busy = fn () => in_array($state()['status'], ['queued', 'running'], true);

        return [
            Action::make('connect')->label(fn () => $this->migration()->credentials() ? 'Schimbă legătura' : 'Leagă site-ul vechi')->icon('heroicon-o-link')
                ->color(fn () => $this->migration()->credentials() ? 'gray' : 'primary')
                ->modalHeading('Legătura cu WordPress-ul vechi')->modalSubmitActionLabel('Verifică și salvează')
                ->modalDescription('Pe site-ul vechi: Module → Adaugă → Încarcă modulul „hikevet-export.zip”, activează-l, apoi deschide Instrumente → Mutare HiKeVet și copiază de acolo adresa și cheia.')
                ->schema([
                    TextInput::make('url')->label('Adresa site-ului vechi')->placeholder('https://hikevet.com')->required()->maxLength(190),
                    TextInput::make('key')->label('Cheia de acces')->password()->revealable()->required()->maxLength(120),
                ])
                ->action(function (array $data) {
                    $this->migration()->saveCredentials($data['url'], $data['key']);
                    try {
                        $manifest = $this->migration()->manifest();
                        $rows = collect($manifest['tables'])->sum('rows');
                        Notification::make()->title('Legătura funcționează')->body('WordPress '.$manifest['wordpress'].', '.count($manifest['tables']).' tabele, '.number_format($rows, 0, ',', '.').' rânduri. Acum poți descărca datele.')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Legătura nu funcționează')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('download')->label(fn () => $state()['downloaded'] ? 'Descarcă din nou' : 'Descarcă datele')->icon('heroicon-o-arrow-down-tray')
                ->visible(fn () => $this->migration()->credentials() !== null)->disabled($busy)
                ->color(fn () => $state()['downloaded'] ? 'gray' : 'primary')
                ->requiresConfirmation()->modalDescription('Platforma copiază datele și fișierele site-ului vechi într-o copie separată pe server. Baza platformei nu se atinge.')
                ->action(fn () => $this->ask('download', 'Descărcarea a fost programată')),
            Action::make('dryRun')->label('Rulează proba')->icon('heroicon-o-beaker')
                ->visible(fn () => $state()['downloaded'])->disabled($busy)->color(fn () => $state()['dry_run_ok'] ? 'gray' : 'primary')
                ->action(fn () => $this->ask('dryrun', 'Proba a fost programată')),
            Action::make('import')->label('Importă')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn () => $state()['dry_run_ok'])->disabled($busy)
                ->requiresConfirmation()->modalHeading('Importul real')
                ->modalDescription('Întâi se face automat un backup al platformei. Apoi se scriu conturile, animalele, contractele cu PDF-urile, Wallet-ul, tratamentele, consimțămintele și arhiva campaniei. Clienții intră în cont cu parola din WordPress. Nu se trimite niciun email. Poate fi rulat din nou: actualizează, nu dublează.')
                ->action(fn () => $this->ask('import', 'Importul a fost programat')),
            Action::make('cleanup')->label('Șterge copia')->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => $state()['downloaded'] || $this->migration()->credentials() !== null)->disabled($busy)
                ->requiresConfirmation()->modalDescription('Se șterg de pe server copia datelor, fișierele descărcate și cheia site-ului vechi. Ce a fost deja importat rămâne în platformă.')
                ->action(fn () => $this->ask('cleanup', 'Ștergerea a fost programată')),
        ];
    }

    protected function getViewData(): array
    {
        $source = $this->source();
        $preflight = null;
        if ($source) {
            try {
                $preflight = (new SterilizationImporter($source))->preflight();
            } catch (Throwable $e) {
                $preflight = ['error' => $e->getMessage()];
            }
        }

        $cron = \Illuminate\Support\Facades\Cache::get('hikevet.last_cron_run');

        return [
            'state' => $this->migration()->state(),
            'linked' => $this->migration()->credentials()['url'] ?? null,
            'summary' => $this->migration()->summary(),
            'cronOk' => $cron && \Illuminate\Support\Carbon::parse($cron)->gt(now()->subMinutes(5)),
            'sqliteOk' => $this->migration()->sqliteAvailable(),
            'pluginUrl' => route('admin.wordpress-plugin'),
            'connected' => $source !== null,
            'preflight' => $preflight,
            'batches' => ImportBatch::query()->latest('id')->limit(12)->get(),
            'expected' => [
                'Tabele campanie' => 'hv_st_cases, hv_st_appointments, hv_st_email_log',
                'Tabele Wallet' => 'hv_wallet_tx, hv_treatments, hv_notifications, hv_email_log, hv_audit_log, hv_doctor_notes',
                'Tabele WordPress' => 'users, usermeta (inclusiv hv_pets, hv_contracts), posts și postmeta (hv_abon_sub, hv_consent), options (cheile hv_*)',
                'Fișiere' => 'wp-content/uploads (fotografii pacienți, acte scanate, contracte PDF)',
            ],
            'archive' => ['Dosare în arhivă' => DB::table('sterilization_cases')->count(), 'Documente păstrate' => DB::table('sterilization_documents')->where('is_missing', false)->count(),
                'Documente lipsă în sursă' => DB::table('sterilization_documents')->where('is_missing', true)->count(), 'Clienți migrați' => DB::table('users')->whereNotNull('wp_user_id')->count(),
                'Consimțăminte migrate' => DB::table('consents')->whereNotNull('wp_post_id')->count()],
        ];
    }
}
