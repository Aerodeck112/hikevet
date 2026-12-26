<?php

namespace App\Filament\Resources\ClinicTasks;

use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Models\ClinicTask;
use App\Models\Room;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Services\Flow\FlowException;
use App\Services\Flow\TaskAccess;
use App\Services\Flow\TaskBoard;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Toate sarcinile clinicii: cine a preluat, cât a durat, ce s-a consemnat. Istoricul nu se poate modifica. */
class ClinicTaskResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = ClinicTask::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationParentItem = 'Flux clinic';

    protected static ?string $navigationLabel = 'Sarcini';

    protected static ?string $modelLabel = 'sarcină';

    protected static ?string $pluralModelLabel = 'sarcini';

    protected static ?string $slug = 'sarcini';

    protected static ?int $navigationSort = 5;

    public static function permission(): string
    {
        return Permission::TASKS_WORK;
    }

    protected static function allows(string $action, ?Model $record = null): bool
    {
        $user = auth()->user();
        if (! $user?->can(Permission::TASKS_WORK)) {
            return false;
        }

        // Sarcinile se schimba doar prin actiunile lor (preluare, executie, validare), ca istoricul sa ramana complet.
        return in_array($action, ['viewAny', 'view'], true) || ($action === 'create' && $user->can(Permission::TASKS_MANAGE));
    }

    /** Formularul scurt de sarcina noua, folosit si in Flux clinic. */
    public static function quickSchema(bool $withVisit = false): array
    {
        return [
            Select::make('template_id')->label('Șablon')->placeholder('Fără șablon')->searchable()->live()
                ->options(fn () => TaskTemplate::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                ->afterStateUpdated(function ($state, callable $set) {
                    if ($t = TaskTemplate::find($state)) {
                        $set('priority', $t->priority->value);
                        $set('eligible_role', $t->eligible_role ?? '');
                        $set('kind', $t->kind);
                        $set('requires_validation', $t->requires_validation);
                    }
                }),
            TextInput::make('title')->label('Ce trebuie făcut')->maxLength(155)->required(fn (Get $get) => ! $get('template_id'))->placeholder('Gol = numele șablonului'),
            ...($withVisit ? [Select::make('visit_id')->label('Pacient (vizită activă)')->placeholder('Fără pacient (administrativ)')->live()
                ->options(fn () => Visit::query()->whereNull('closed_at')->where('arrived_at', '>=', now()->subDays(3))->orderBy('arrived_at')->get()
                    ->mapWithKeys(fn (Visit $v) => [$v->id => $v->title()])->all())] : []),
            Select::make('kind')->label('Tip')->options(['medical' => 'Medicală', 'administrativ' => 'Administrativă'])->default('medical')->required(),
            Select::make('priority')->label('Prioritate')->options(collect(TaskPriority::cases())->reject(fn ($p) => $p === TaskPriority::Scheduled)
                ->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all())->default(TaskPriority::Normal->value)->required()
                ->helperText('Urgențele sună imediat pe telefoane, la 30 de secunde, până le preia cineva.'),
            DateTimePicker::make('scheduled_at')->label('Programată la (opțional)')->seconds(false)->native(false)->displayFormat('d.m.Y H:i'),
            Select::make('eligible_role')->label('Cine o poate prelua')->options(TaskAccess::groups())->default('medical')->selectablePlaceholder(false),
            Select::make('assigned_to')->label('Desemnată unei persoane (opțional)')->searchable()
                ->options(fn () => User::query()->where('is_active', true)->role(TaskAccess::rolesFor(null))->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('room_id')->label('Încăpere (opțional)')->options(fn () => Room::query()->where('is_active', true)->orderBy('sort')->pluck('name', 'id')->all()),
            Textarea::make('instructions')->label('Instrucțiuni')->rows(2)->maxLength(2000),
            Toggle::make('requires_validation')->label('Cere validarea medicului după execuție'),
        ];
    }

    public static function normalize(array $data): array
    {
        return collect($data)->reject(fn ($v, $k) => ($v === null || $v === '') && $k !== 'eligible_role')->all();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->poll('15s')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['visit', 'assignee', 'room']))
            ->columns([
                TextColumn::make('created_at')->label('Creată')->dateTime('d.m H:i')->sortable(),
                TextColumn::make('priority')->label('Prioritate')->badge()->formatStateUsing(fn (TaskPriority $state) => $state->label())->color(fn (TaskPriority $state) => $state->color()),
                TextColumn::make('title')->label('Sarcina')->searchable()->weight('bold')->wrap()
                    ->description(fn (ClinicTask $r) => $r->subjectLabel()),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (TaskStatus $state) => $state->label())->color(fn (TaskStatus $state) => $state->color())
                    ->description(fn (ClinicTask $r) => $r->overdueStage() ? 'termen depășit: '.$r->overdueStage() : null),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('nepreluată'),
                TextColumn::make('claim_time')->label('Preluare')->state(fn (ClinicTask $r) => ClinicTask::duration($r->timings()['claim']))->placeholder('–'),
                TextColumn::make('work_time')->label('Execuție')->state(fn (ClinicTask $r) => ClinicTask::duration($r->timings()['work']))->placeholder('–'),
                TextColumn::make('version')->label('Versiune')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('active')->label('Doar active')->default()->query(fn (Builder $query) => $query->whereIn('status', ['deschisa', 'preluata', 'in_curs', 'retrimisa', 'blocata', 'executata'])),
                SelectFilter::make('status')->label('Stare')->options(collect(TaskStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('priority')->label('Prioritate')->options(collect(TaskPriority::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('assignee_id')->label('Responsabil')->relationship('assignee', 'name'),
                Filter::make('today')->label('Azi')->query(fn (Builder $query) => $query->whereDate('created_at', today())),
            ])
            ->recordActions([
                ViewAction::make()->label('Detalii')->modalHeading(fn (ClinicTask $r) => $r->title)->modalWidth('3xl')
                    ->schema([View::make('filament.flow.task-detail')]),
                Action::make('validate')->label('Validează')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (ClinicTask $r) => $r->status === TaskStatus::Done && $r->requires_validation && auth()->user()->can(Permission::TASKS_VALIDATE))
                    ->schema([Textarea::make('note')->label('Observații (opțional)')->rows(2)])
                    ->action(fn (ClinicTask $r, array $data) => static::attempt(fn () => app(TaskBoard::class)->validate($r, auth()->user(), $data['note'] ?? null), 'Validată.')),
                Action::make('return')->label('Retrimite')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn (ClinicTask $r) => $r->status === TaskStatus::Done && $r->requires_validation && auth()->user()->can(Permission::TASKS_VALIDATE))
                    ->schema([Textarea::make('note')->label('Ce trebuie corectat')->required()->rows(2)])
                    ->action(fn (ClinicTask $r, array $data) => static::attempt(fn () => app(TaskBoard::class)->returnForCorrection($r, auth()->user(), $data['note']), 'Retrimisă pentru corectare.')),
                Action::make('transfer')->label('Transferă')->icon('heroicon-o-arrows-right-left')->color('gray')
                    ->visible(fn (ClinicTask $r) => $r->status->isActive() && auth()->user()->can(Permission::TASKS_MANAGE))
                    ->schema([
                        Select::make('to')->label('Către')->placeholder('Înapoi la echipă (o poate prelua oricine)')
                            ->options(fn () => User::query()->where('is_active', true)->role(TaskAccess::rolesFor(null))->orderBy('name')->pluck('name', 'id')->all()),
                        Textarea::make('note')->label('Motiv')->required()->rows(2),
                    ])
                    ->action(fn (ClinicTask $r, array $data) => static::attempt(fn () => app(TaskBoard::class)->transfer($r, auth()->user(), ! empty($data['to']) ? User::find($data['to']) : null, $data['note']), 'Transferată.')),
                Action::make('cancel')->label('Anulează')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (ClinicTask $r) => $r->status->isActive() && auth()->user()->can(Permission::TASKS_MANAGE))
                    ->schema([Textarea::make('note')->label('Motiv')->required()->rows(2)])
                    ->action(fn (ClinicTask $r, array $data) => static::attempt(fn () => app(TaskBoard::class)->cancel($r, auth()->user(), $data['note']), 'Anulată.')),
            ]);
    }

    public static function attempt(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (FlowException $e) {
            Notification::make()->title($e->getMessage())->body($e->details ? implode("\n", $e->details) : null)->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListClinicTasks::route('/')];
    }
}
