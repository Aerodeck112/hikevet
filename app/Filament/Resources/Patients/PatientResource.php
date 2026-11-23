<?php

namespace App\Filament\Resources\Patients;

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Concerns\GatedByPermission;
use App\Models\Pet;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

/** Pacientii clinicii (animalele), cu fisa medicala. Echivalentul ecranului „Pacienți” din SoftVet. */
class PatientResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Pet::class;

    protected static ?string $slug = 'pacienti';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationLabel = 'Pacienți';

    protected static ?string $modelLabel = 'pacient';

    protected static ?string $pluralModelLabel = 'pacienți';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 6;

    public static function permission(): string
    {
        return Permission::CLIENTS_VIEW;
    }

    protected static function allows(string $action, ?Model $record = null): bool
    {
        $user = auth()->user();

        return match ($action) {
            'viewAny', 'view' => (bool) $user?->can(Permission::CLIENTS_VIEW),
            'create', 'update' => (bool) $user?->can(Permission::CLIENTS_MANAGE),
            default => false,
        };
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'microchip', 'record_number', 'owner.name', 'owner.phone'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->name.' '.$record->fileNumber();
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Proprietar' => $record->owner?->name, 'Specie' => $record->speciesLabel()];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Proprietar')->columnSpanFull()->schema([
                Select::make('user_id')->label('Proprietar')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => User::query()->role(Role::Client->value)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->limit(30)->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->phone ? ' · '.$u->phone : '')]))
                    ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? $u->name.($u->phone ? ' · '.$u->phone : '') : null)
                    ->default(fn () => request()->integer('owner') ?: null)
                    ->createOptionForm([
                        TextInput::make('name')->label('Nume și prenume')->required()->maxLength(120),
                        TextInput::make('phone')->label('Telefon')->tel()->required()->maxLength(60),
                        TextInput::make('email')->label('Email')->email()->maxLength(190)->unique('users', 'email'),
                        TextInput::make('city')->label('Localitate')->maxLength(120),
                    ])
                    ->createOptionUsing(function (array $data) {
                        $user = new User;
                        $user->forceFill($data + ['password' => bcrypt(\Illuminate\Support\Str::random(40)), 'must_set_password' => true, 'is_active' => true])->save();
                        $user->assignRole(Role::Client->value);

                        return $user->id;
                    }),
            ]),
            Section::make('Pacient')->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nume')->required()->maxLength(120),
                Select::make('species')->label('Specie')->options(Pet::SPECIES)->required(),
                TextInput::make('breed')->label('Rasă')->maxLength(190),
                Select::make('sex')->label('Sex')->options(['male' => 'Mascul', 'female' => 'Femelă']),
                TextInput::make('color')->label('Culoare')->maxLength(60),
                DatePicker::make('date_of_birth')->label('Data nașterii')->native(false)->displayFormat('d.m.Y')->maxDate(now()),
                TextInput::make('weight_kg')->label('Greutate (kg)')->numeric()->minValue(0)->maxValue(150),
                TextInput::make('microchip')->label('Microcip / crotaliu')->maxLength(40),
                TextInput::make('carnet_number')->label('Număr carnet')->maxLength(40),
                TextInput::make('passport_number')->label('Pașaport')->maxLength(40),
                TextInput::make('blood_type')->label('Grupă sanguină')->maxLength(30),
                TextInput::make('record_number')->label('Număr fișă')->numeric()->unique(ignoreRecord: true)->helperText('Gol = se folosește ID-ul.'),
            ]),
            Section::make('Stare și atenționări')->columns(3)->columnSpanFull()->schema([
                Select::make('sterilized')->label('Sterilizat / castrat')->options(['da' => 'Da', 'nu' => 'Nu']),
                DatePicker::make('sterilized_at')->label('Data sterilizării')->native(false)->displayFormat('d.m.Y')->maxDate(now()),
                Toggle::make('annual_vaccination')->label('Vaccinare anuală')->inline(false),
                Select::make('vaccination_month')->label('Luna vaccinării')->options(self::months()),
                Toggle::make('rabies_vaccinated')->label('Vaccin antirabic')->inline(false),
                Toggle::make('special_diet')->label('Dietă specială')->inline(false),
                TextInput::make('allergies')->label('Alergii')->maxLength(250),
                TextInput::make('chronic_conditions')->label('Boli cronice')->maxLength(250),
                Toggle::make('aggressive')->label('Agresiv (atenție la manipulare)')->inline(false),
                Toggle::make('is_deceased')->label('Decedat')->inline(false)->live(),
                DatePicker::make('deceased_at')->label('Data decesului')->native(false)->displayFormat('d.m.Y')->maxDate(now())->visible(fn ($get) => $get('is_deceased')),
                Toggle::make('euthanized')->label('Eutanasiat')->inline(false)->visible(fn ($get) => $get('is_deceased')),
                Textarea::make('internal_notes')->label('Observații interne (doar personalul)')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function months(): array
    {
        return [1 => 'Ianuarie', 2 => 'Februarie', 3 => 'Martie', 4 => 'Aprilie', 5 => 'Mai', 6 => 'Iunie', 7 => 'Iulie',
            8 => 'August', 9 => 'Septembrie', 10 => 'Octombrie', 11 => 'Noiembrie', 12 => 'Decembrie'];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner')->addSelect(['last_visit' => \App\Models\Consultation::query()->select('occurred_at')
                ->whereColumn('consultations.pet_id', 'pets.id')->orderByDesc('occurred_at')->limit(1)]))
            ->searchPlaceholder('Animal, proprietar, telefon, nr. fișă, microcip, carnet')
            ->columns([
                TextColumn::make('record_number')->label('Fișă')->formatStateUsing(fn ($state, Pet $record) => $record->fileNumber())->default('–')->sortable(),
                TextColumn::make('name')->label('Pacient')->weight('bold')->sortable()
                    ->description(fn (Pet $record) => trim($record->speciesLabel().($record->breed ? ' · '.$record->breed : '')))
                    ->searchable(query: function (Builder $query, string $search) {
                        $like = '%'.$search.'%';
                        $query->where(function (Builder $q) use ($like, $search) {
                            $q->where('name', 'like', $like)->orWhere('microchip', 'like', $like)->orWhere('carnet_number', 'like', $like)
                                ->orWhere('breed', 'like', $like)
                                ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
                            if (ctype_digit(ltrim($search, '#'))) {
                                $q->orWhere('record_number', (int) ltrim($search, '#'))->orWhere('id', (int) ltrim($search, '#'));
                            }
                        });
                    }),
                TextColumn::make('owner.name')->label('Proprietar')->description(fn (Pet $record) => $record->owner?->phone),
                TextColumn::make('microchip')->label('Microcip')->placeholder('–')->toggleable(),
                TextColumn::make('last_visit')->label('Ultima vizită')->dateTime('d.m.Y')->placeholder('–')->sortable(),
                TextColumn::make('flags')->label('')->badge()->color(fn ($state) => $state === 'Decedat' ? 'gray' : 'danger')
                    ->state(fn (Pet $record) => array_values(array_filter([$record->is_deceased ? 'Decedat' : null, $record->aggressive ? 'Agresiv' : null, $record->allergies ? 'Alergii' : null]))),
            ])
            ->filters([
                SelectFilter::make('species')->label('Specie')->options(Pet::SPECIES),
                Filter::make('alive')->label('Fără decedați')->default()->query(fn (Builder $query) => $query->where('is_deceased', false)),
                Filter::make('no_visit')->label('Fără vizită în ultimul an')->query(fn (Builder $query) => $query->whereDoesntHave('consultations', fn ($c) => $c->where('occurred_at', '>', now()->subYear()))),
            ])
            ->recordUrl(fn (Pet $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([Action::make('open')->label('Fișa')->icon('heroicon-o-folder-open')->url(fn (Pet $record) => static::getUrl('view', ['record' => $record]))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPatients::route('/'),
            'create' => Pages\CreatePatient::route('/create'),
            'view' => Pages\ViewPatient::route('/{record}'),
            'edit' => Pages\EditPatient::route('/{record}/edit'),
        ];
    }
}
