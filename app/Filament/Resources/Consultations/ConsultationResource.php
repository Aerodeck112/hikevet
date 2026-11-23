<?php

namespace App\Filament\Resources\Consultations;

use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Filament\Resources\Patients\PatientResource;
use App\Models\Consultation;
use App\Models\Pet;
use App\Models\TeamMember;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Consultatiile („Adaugă consultații” + „Istoric consultații” din SoftVet). */
class ConsultationResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Consultation::class;

    protected static ?string $slug = 'consultatii';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationLabel = 'Consultații';

    protected static ?string $modelLabel = 'consultație';

    protected static ?string $pluralModelLabel = 'consultații';

    protected static ?int $navigationSort = 7;

    public static function permission(): string
    {
        return Permission::CLIENTS_VIEW;
    }

    /** Citesc toti cei cu acces la clienti; scriu doar medicii. Consultatiile nu se sterg; cele inchise se redeschid explicit. */
    protected static function allows(string $action, ?Model $record = null): bool
    {
        $user = auth()->user();

        return match ($action) {
            'viewAny', 'view' => (bool) $user?->can(Permission::CLIENTS_VIEW),
            'create' => (bool) $user?->can(Permission::MEDICAL_NOTES),
            'update' => (bool) $user?->can(Permission::MEDICAL_NOTES) && (! $record || ! $record->isClosed()),
            default => false,
        };
    }

    public static function petLabel(?Pet $pet): ?string
    {
        return $pet ? $pet->name.' '.$pet->fileNumber().' · '.$pet->speciesLabel().($pet->owner ? ' · '.$pet->owner->name : '') : null;
    }

    public static function form(Schema $schema): Schema
    {
        $text = fn (string $field, int $rows = 3) => Textarea::make($field)->label(Consultation::SECTIONS[$field])->rows($rows)->autosize();

        return $schema->components([
            Section::make('Pacient și medic')->columns(3)->columnSpanFull()->schema([
                Select::make('pet_id')->label('Pacient')->required()->searchable()->disabledOn('edit')
                    ->getSearchResultsUsing(fn (string $search) => Pet::query()->with('owner')
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                            ->when(ctype_digit(ltrim($search, '#')), fn ($q) => $q->orWhere('record_number', (int) ltrim($search, '#'))))
                        ->limit(30)->get()->mapWithKeys(fn (Pet $p) => [$p->id => self::petLabel($p)]))
                    ->getOptionLabelUsing(fn ($value) => self::petLabel(Pet::with('owner')->find($value)))
                    ->default(fn () => request()->integer('pet') ?: null),
                Select::make('team_member_id')->label('Medic')
                    ->options(fn () => TeamMember::query()->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => TeamMember::query()->where('user_id', auth()->id())->value('id')),
                DateTimePicker::make('occurred_at')->label('Data și ora')->required()->native(false)->displayFormat('d.m.Y H:i')->seconds(false)->default(now()),
            ]),
            Section::make('De ce a venit')->columnSpanFull()->schema([$text('reason', 2), $text('history', 3)]),
            Section::make('Examen clinic')->columns(4)->columnSpanFull()->schema([
                TextInput::make('temperature')->label('Temperatură (°C)')->numeric()->minValue(30)->maxValue(45)->step(0.1),
                TextInput::make('weight_kg')->label('Greutate (kg)')->numeric()->minValue(0)->maxValue(150)->step(0.01),
                Select::make('body_condition')->label('Condiție corporală (1–9)')->options(array_combine(range(1, 9), array_map(fn ($i) => $i.match (true) { $i < 4 => ' · slab', $i <= 5 => ' · ideal', $i <= 7 => ' · supraponderal', default => ' · obez' }, range(1, 9)))),
                TextInput::make('pulse')->label('Puls')->maxLength(120),
                TextInput::make('respiration')->label('Respirație')->maxLength(120),
                TextInput::make('mucous')->label('Mucoase')->maxLength(120),
                TextInput::make('lymph_nodes')->label('Limfonoduli')->maxLength(160),
                TextInput::make('skin')->label('Piele și blană')->maxLength(250),
                $text('exam', 4)->columnSpanFull(),
            ]),
            Section::make('Diagnostic')->columns(2)->columnSpanFull()->schema([$text('assessment', 3)->columnSpanFull(), $text('diagnosis', 2), $text('diagnosis_confirmed', 2)]),
            Section::make('Tratament')->columns(2)->columnSpanFull()->schema([
                TextInput::make('services_text')->label('Servicii efectuate')->maxLength(500)->columnSpanFull()->placeholder('De exemplu: consultație, vaccinare antirabică, recoltare analize'),
                TextInput::make('anesthesia')->label('Anestezie')->maxLength(250)->columnSpanFull(),
                $text('treatment', 3)->columnSpanFull(),
            ]),
            Section::make('Plan și recomandări pentru proprietar')->columns(2)->columnSpanFull()->schema([$text('plan', 3), $text('recommendations', 3)]),
            Section::make('Observații interne')->collapsed()->columnSpanFull()->schema([
                Textarea::make('internal_notes')->label('Vizibile doar personalului; nu apar la tipărire')->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('occurred_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pet.owner', 'doctor']))
            ->searchPlaceholder('Pacient, proprietar, diagnostic')
            ->columns([
                TextColumn::make('occurred_at')->label('Data')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('pet.name')->label('Pacient')->weight('bold')->description(fn (Consultation $r) => $r->pet?->speciesLabel().($r->pet?->breed ? ' · '.$r->pet->breed : ''))
                    ->searchable(query: function (Builder $query, string $search) {
                        $like = '%'.$search.'%';
                        $query->where(fn ($q) => $q->whereHas('pet', fn ($p) => $p->where('name', 'like', $like)->orWhereHas('owner', fn ($o) => $o->where('name', 'like', $like)->orWhere('phone', 'like', $like)))
                            ->orWhere('diagnosis', 'like', $like)->orWhere('diagnosis_confirmed', 'like', $like)->orWhere('reason', 'like', $like));
                    }),
                TextColumn::make('pet.owner.name')->label('Proprietar')->description(fn (Consultation $r) => $r->pet?->owner?->phone),
                TextColumn::make('doctor_label')->label('Medic')->state(fn (Consultation $r) => $r->doctorLabel()),
                TextColumn::make('summary')->label('Rezumat')->state(fn (Consultation $r) => $r->summary(70))->wrap(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => $state === 'closed' ? 'Încheiată' : 'Deschisă')
                    ->color(fn ($state) => $state === 'closed' ? 'gray' : 'warning'),
            ])
            ->filters([
                Filter::make('today')->label('Azi')->query(fn (Builder $query) => $query->whereDate('occurred_at', today())),
                Filter::make('open')->label('Deschise')->query(fn (Builder $query) => $query->where('status', 'open')),
                SelectFilter::make('team_member_id')->label('Medic')->options(fn () => TeamMember::query()->orderBy('name')->pluck('name', 'id')),
            ])
            ->recordUrl(fn (Consultation $r) => static::getUrl('view', ['record' => $r]))
            ->recordActions([
                Action::make('patient')->label('Fișa')->icon('heroicon-o-folder-open')->url(fn (Consultation $r) => PatientResource::getUrl('view', ['record' => $r->pet_id])),
                Action::make('print')->label('Tipărește')->icon('heroicon-o-printer')->url(fn (Consultation $r) => route('admin.medical.print', $r))->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultations::route('/'),
            'create' => Pages\CreateConsultation::route('/create'),
            'view' => Pages\ViewConsultation::route('/{record}'),
            'edit' => Pages\EditConsultation::route('/{record}/edit'),
        ];
    }
}
