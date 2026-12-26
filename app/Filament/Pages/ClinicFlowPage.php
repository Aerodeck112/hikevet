<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\Flow\FinancialStatus;
use App\Enums\Flow\RoomStatus;
use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Flow\VisitStatus;
use App\Enums\FlowStatus;
use App\Enums\Permission;
use App\Filament\Resources\ClinicTasks\ClinicTaskResource;
use App\Models\Appointment;
use App\Models\ClinicTask;
use App\Models\Pet;
use App\Models\Room;
use App\Models\TeamMember;
use App\Models\Visit;
use App\Services\Flow\Alerts\AlertEngine;
use App\Services\Flow\FlowException;
use App\Services\Flow\TaskBoard;
use App\Services\Flow\VisitFlow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use UnitEnum;

/**
 * „Flux clinic”: panoul de receptie si al medicilor, in timp real. Sosiri, coada de asteptare, chemare in cabinet,
 * investigatii, incheiere medicala, incasare si inchidere; incaperile si urgentele nepreluate.
 */
class ClinicFlowPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationLabel = 'Flux clinic';

    protected static ?string $title = 'Flux clinic';

    protected static ?string $slug = 'flux-clinic';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.clinic-flow';

    public string $filter = 'toate';

    public ?int $historyFor = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->can(Permission::VISITS_MANAGE) || $u?->can(Permission::TASKS_VALIDATE));
    }

    public static function getNavigationBadge(): ?string
    {
        $urgent = ClinicTask::where('status', TaskStatus::Open->value)->where('priority', TaskPriority::Urgent->value)->count();

        return $urgent ? $urgent.' urgență' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    private function flow(): VisitFlow
    {
        return app(VisitFlow::class);
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (FlowException $e) {
            Notification::make()->title($e->getMessage())->body($e->details ? implode("\n", $e->details) : null)->danger()->persistent()->send();
        }
    }

    public function arrive(int $appointmentId): void
    {
        $this->authorizeVisits();
        $appointment = Appointment::findOrFail($appointmentId);
        $this->run(fn () => $this->flow()->arrive($appointment, auth()->user()), ($appointment->pet_name ?: $appointment->client_name).': a sosit, în așteptare.');
    }

    public function toInvestigations(int $visitId): void
    {
        $this->authorizeVisits();
        $visit = Visit::findOrFail($visitId);
        $this->run(fn () => $this->flow()->setStatus($visit, VisitStatus::Investigations, auth()->user()), $visit->petLabel().': investigații.');
    }

    public function backToConsult(int $visitId): void
    {
        $this->authorizeVisits();
        $visit = Visit::findOrFail($visitId);
        $this->run(fn () => $this->flow()->setStatus($visit, VisitStatus::Consultation, auth()->user(), 'Revenire la consultație'), $visit->petLabel().': înapoi la consultație.');
    }

    public function roomStatus(int $roomId, string $status): void
    {
        $this->authorizeVisits();
        $room = Room::findOrFail($roomId);
        $to = RoomStatus::from($status);
        if ($to === RoomStatus::Free && $room->currentVisits()->exists()) {
            Notification::make()->title('În '.$room->name.' este încă un pacient. Mutați-l întâi.')->danger()->send();

            return;
        }
        if ($to === RoomStatus::Free) {
            foreach (ClinicTask::where('room_id', $room->id)->where('kind', 'curatare')->whereIn('status', ['deschisa', 'preluata', 'in_curs'])->get() as $task) {
                app(TaskBoard::class)->cancel($task, auth()->user(), 'Încăperea a fost marcată disponibilă din Flux clinic');
            }
        }
        $this->flow()->setRoomStatus($room, $to, auth()->user());
    }

    public function toggleHistory(int $visitId): void
    {
        $this->historyFor = $this->historyFor === $visitId ? null : $visitId;
    }

    private function authorizeVisits(): void
    {
        abort_unless(auth()->user()?->can(Permission::VISITS_MANAGE), 403);
    }

    private function roomOptions(): array
    {
        return Room::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->mapWithKeys(fn (Room $r) => [$r->id => $r->name.' – '.$r->status->label()])->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('walkIn')->label('Pacient neprogramat')->icon('heroicon-o-user-plus')
                ->visible(fn () => auth()->user()?->can(Permission::VISITS_MANAGE))
                ->modalHeading('Pacient neprogramat')->modalSubmitActionLabel('Creează vizita')
                ->schema([
                    Select::make('pet_id')->label('Pacient din fișe')->searchable()->placeholder('Caută după nume, proprietar sau microcip')
                        ->getSearchResultsUsing(fn (string $search) => Pet::query()->with('owner')
                            ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('microchip', 'like', "%{$search}%")
                                ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
                            ->limit(20)->get()->mapWithKeys(fn (Pet $p) => [$p->id => $p->name.' ('.$p->species.') · '.($p->owner?->name ?? '–')])->all())
                        ->getOptionLabelUsing(fn ($value) => ($p = Pet::with('owner')->find($value)) ? $p->name.' · '.($p->owner?->name ?? '–') : null)
                        ->live()->helperText('Dacă pacientul e nou, lăsați gol și scrieți numele mai jos.'),
                    TextInput::make('pet_name')->label('Numele animalului')->maxLength(120)->visible(fn (Get $get) => ! $get('pet_id')),
                    Select::make('pet_species')->label('Specie')->options(['câine' => 'Câine', 'pisică' => 'Pisică', 'altă specie' => 'Altă specie'])->visible(fn (Get $get) => ! $get('pet_id')),
                    TextInput::make('client_name')->label('Proprietar')->maxLength(190)->visible(fn (Get $get) => ! $get('pet_id')),
                    TextInput::make('client_phone')->label('Telefon')->tel()->maxLength(60)->visible(fn (Get $get) => ! $get('pet_id')),
                    Textarea::make('reason')->label('Motivul venirii / triaj')->rows(2)->maxLength(490),
                    Select::make('priority')->label('Prioritate')->options([TaskPriority::Normal->value => 'Normală', TaskPriority::High->value => 'Prioritară',
                        TaskPriority::Urgent->value => 'URGENȚĂ (anunță imediat personalul medical)'])->default(TaskPriority::Normal->value)->required(),
                    Select::make('team_member_id')->label('Medic')->options(fn () => TeamMember::query()->whereNotNull('user_id')->orderBy('name')->pluck('name', 'id')->all())->placeholder('Primul medic disponibil'),
                ])
                ->action(function (array $data) {
                    $this->run(fn () => $this->flow()->walkIn($data, auth()->user()), 'Vizita a fost creată.');
                }),
            Action::make('tasks')->label('Toate sarcinile')->icon('heroicon-o-clipboard-document-check')->color('gray')->url(fn () => ClinicTaskResource::getUrl()),
        ];
    }

    public function callVisitAction(): Action
    {
        return Action::make('callVisit')->label('Cheamă în consult')->size('sm')->icon('heroicon-o-megaphone')->modalHeading(fn (array $arguments) => 'Cheamă în consultație: '.Visit::find($arguments['visit'] ?? 0)?->petLabel())
            ->modalSubmitActionLabel('Cheamă')
            ->fillForm(fn (array $arguments) => ['team_member_id' => Visit::find($arguments['visit'] ?? 0)?->team_member_id])
            ->schema([
                Select::make('room_id')->label('Încăpere')->options(fn () => $this->roomOptions())->placeholder('Fără încăpere'),
                Select::make('team_member_id')->label('Medic')->options(fn () => TeamMember::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(function (array $data, array $arguments) {
                $this->authorizeVisits();
                $visit = Visit::findOrFail($arguments['visit']);
                $this->run(fn () => $this->flow()->call($visit, ! empty($data['room_id']) ? Room::find($data['room_id']) : null,
                    ! empty($data['team_member_id']) ? TeamMember::find($data['team_member_id']) : null, auth()->user()), $visit->petLabel().': în consultație.');
            });
    }

    public function moveVisitAction(): Action
    {
        return Action::make('moveVisit')->label('Mută')->size('sm')->color('gray')->modalHeading('Mută pacientul')->modalSubmitActionLabel('Mută')
            ->schema([
                Select::make('room_id')->label('Încăpere nouă')->options(fn () => $this->roomOptions())->placeholder('Iese din încăperi (de exemplu, la recepție)'),
                TextInput::make('note')->label('Motiv (opțional)')->maxLength(200),
            ])
            ->action(function (array $data, array $arguments) {
                $this->authorizeVisits();
                $visit = Visit::findOrFail($arguments['visit']);
                $this->run(fn () => $this->flow()->moveTo($visit, ! empty($data['room_id']) ? Room::find($data['room_id']) : null, auth()->user(), $data['note'] ?? null),
                    'Transfer înregistrat.');
            });
    }

    public function closeClinicalAction(): Action
    {
        return Action::make('closeClinical')->label('Încheie medical')->size('sm')->color('success')
            ->visible(fn () => auth()->user()?->can(Permission::VISITS_CLINICAL))
            ->modalHeading(fn (array $arguments) => 'Încheiere medicală: '.Visit::find($arguments['visit'] ?? 0)?->petLabel())
            ->modalDescription(function (array $arguments) {
                $visit = Visit::find($arguments['visit'] ?? 0);
                $blockers = $visit ? $this->flow()->blockers($visit) : collect();

                return $blockers->isEmpty() ? 'Rezultatele, sarcinile obligatorii și planul de tratament sunt verificate. Recepția primește „De încasat”.'
                    : 'Sarcini obligatorii nefinalizate: '.$blockers->map(fn ($t) => $t->title.' ('.mb_strtolower($t->status->label()).')')->implode('; ').'. Puteți încheia doar cu o derogare motivată.';
            })
            ->modalSubmitActionLabel('Încheie medical')
            ->schema(fn (array $arguments) => ($v = Visit::find($arguments['visit'] ?? 0)) && $this->flow()->blockers($v)->isNotEmpty()
                ? [Textarea::make('override')->label('Motivul derogării (rămâne în istoric)')->required()->rows(2)->maxLength(490)] : [])
            ->action(function (array $data, array $arguments) {
                $visit = Visit::findOrFail($arguments['visit']);
                abort_unless(auth()->user()->can(Permission::VISITS_CLINICAL), 403);
                $this->run(fn () => $this->flow()->closeClinical($visit, auth()->user(), $data['override'] ?? null), $visit->petLabel().': de încasat. Recepția a fost anunțată.');
            });
    }

    public function closeVisitAction(): Action
    {
        return Action::make('closeVisit')->label('Închide vizita')->size('sm')->color('warning')
            ->modalHeading(fn (array $arguments) => 'Închide vizita: '.Visit::find($arguments['visit'] ?? 0)?->petLabel())
            ->modalDescription('Verificați serviciile și tarifele. O vizită fără plată se închide cu excepția potrivită și motiv, nu ca „încasată”.')
            ->modalSubmitActionLabel('Închide vizita')
            ->fillForm(fn (array $arguments) => ['mode' => Visit::find($arguments['visit'] ?? 0)?->status === VisitStatus::ClinicallyClosed ? 'incasat' : 'plecat'])
            ->schema(fn (array $arguments) => [
                Select::make('mode')->label('Cum se închide')->required()->live()
                    ->options(fn () => (Visit::find($arguments['visit'] ?? 0)?->status === VisitStatus::ClinicallyClosed ? ['incasat' => 'Încasat'] : [])
                        + (Visit::find($arguments['visit'] ?? 0)?->status === VisitStatus::ClinicallyClosed ? FinancialStatus::exceptions()
                            : array_intersect_key(FinancialStatus::exceptions(), array_flip(['neprezentat', 'plecat'])))),
                Textarea::make('note')->label(fn (Get $get) => $get('mode') === 'incasat' ? 'Observații (opțional: număr bon, metodă)' : 'Motiv (obligatoriu)')
                    ->required(fn (Get $get) => $get('mode') !== 'incasat')->rows(2)->maxLength(490),
                Text::make(fn () => $this->servicesText(Visit::find($arguments['visit'] ?? 0))),
            ])
            ->action(function (array $data, array $arguments) {
                $this->authorizeVisits();
                $visit = Visit::findOrFail($arguments['visit']);
                $this->run(fn () => $this->flow()->close($visit, auth()->user(), $data['mode'], $data['note'] ?? null), $visit->petLabel().': vizita a fost închisă.');
            });
    }

    public function taskAction(): Action
    {
        return Action::make('task')->label('+ Sarcină')->size('sm')->color('gray')->modalHeading(fn (array $arguments) => 'Sarcină nouă'.(($v = Visit::find($arguments['visit'] ?? 0)) ? ': '.$v->petLabel() : ''))
            ->modalSubmitActionLabel('Creează și anunță')
            ->visible(fn () => auth()->user()?->can(Permission::TASKS_MANAGE))
            ->schema(ClinicTaskResource::quickSchema(false))
            ->action(function (array $data, array $arguments) {
                $data['visit_id'] = $arguments['visit'] ?? ($data['visit_id'] ?? null);
                $this->run(fn () => app(TaskBoard::class)->create(ClinicTaskResource::normalize($data), auth()->user()), 'Sarcina a fost creată și anunțată.');
            });
    }

    /** Serviciile din sarcinile vizitei (o singura data pe serie, fara dubluri la repetare), de verificat la incasare. */
    public function servicesText(?Visit $visit): string
    {
        if (! $visit) {
            return '';
        }
        $services = $visit->tasks()->with('service')->whereNotNull('service_id')->whereIn('status', [TaskStatus::Done->value, TaskStatus::Validated->value])->get()
            ->unique(fn ($t) => $t->series_id ?: 't'.$t->id)->map(fn ($t) => $t->service?->name)->filter()->countBy();

        return $services->isEmpty() ? 'Servicii din sarcini: niciunul legat. Verificați fișa consultației.'
            : 'Servicii din sarcini: '.$services->map(fn ($n, $name) => $name.($n > 1 ? ' ×'.$n : ''))->implode(', ').'.';
    }

    protected function getViewData(): array
    {
        app(AlertEngine::class)->maybeTick();
        $visits = Visit::query()->with(['pet', 'client', 'room', 'doctor', 'tasks.assignee', 'appointment'])->whereNull('closed_at')
            ->where('status', '!=', VisitStatus::Cancelled->value)->where('arrived_at', '>=', now()->subDays(3))->orderBy('arrived_at')->get();
        $stages = $visits->groupBy(fn (Visit $v) => $v->stage());
        $filtered = match ($this->filter) {
            'asteptare' => $visits->filter(fn ($v) => $v->stage() === 'asteptare'),
            'clinic' => $visits->filter(fn ($v) => in_array($v->stage(), ['consultatie', 'investigatii', 'validare', 'internat'], true)),
            'de_incasat' => $visits->filter(fn ($v) => $v->stage() === 'de_incasat'),
            default => $visits,
        };
        $filtered = $filtered->sortBy(fn (Visit $v) => [$v->priority->rank(), $v->arrived_at?->timestamp])->values();
        $notArrived = Appointment::query()->with(['pet', 'doctor'])->whereDate('starts_at', today())->doesntHave('visit')
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->where(fn ($q) => $q->whereNull('flow_status')->orWhere('flow_status', FlowStatus::Scheduled->value))->orderBy('starts_at')->get();

        return [
            'visits' => $filtered,
            'counts' => ['asteptare' => $stages->get('asteptare', collect())->count(), 'clinic' => collect(['consultatie', 'investigatii', 'validare', 'internat'])->sum(fn ($s) => $stages->get($s, collect())->count()),
                'investigatii' => $stages->get('investigatii', collect())->count() + $stages->get('validare', collect())->count(), 'de_incasat' => $stages->get('de_incasat', collect())->count()],
            'notArrived' => $notArrived,
            'rooms' => Room::query()->where('is_active', true)->with('currentVisits')->orderBy('sort')->orderBy('name')->get(),
            'unclaimed' => ClinicTask::query()->with(['visit', 'room'])->where('status', TaskStatus::Open->value)
                ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))->get()
                ->sortBy(fn ($t) => [$t->priority->rank(), $t->created_at->timestamp])->values(),
            'canVisits' => (bool) auth()->user()?->can(Permission::VISITS_MANAGE),
            'canClinical' => (bool) auth()->user()?->can(Permission::VISITS_CLINICAL),
            'canTasks' => (bool) auth()->user()?->can(Permission::TASKS_MANAGE),
            'history' => $this->historyFor ? Visit::find($this->historyFor)?->events()->get() ?? collect() : collect(),
        ];
    }
}
