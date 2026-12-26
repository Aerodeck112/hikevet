<?php

namespace App\Filament\Resources\TaskTemplates;

use App\Enums\Flow\TaskPriority;
use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Models\Service;
use App\Models\TaskTemplate;
use App\Services\Flow\TaskAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Sabloane de sarcini (de exemplu „Recoltare sange”, „Monitorizare ATI”): cine le poate prelua, termene, lista de
 * verificare si serviciul din lista de preturi, pentru legatura ulterioara cu facturarea din ERP.
 */
class TaskTemplateResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = TaskTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationParentItem = 'Flux clinic';

    protected static ?string $navigationLabel = 'Șabloane de sarcini';

    protected static ?string $modelLabel = 'șablon de sarcină';

    protected static ?string $pluralModelLabel = 'șabloane de sarcini';

    protected static ?string $slug = 'sabloane-sarcini';

    protected static ?int $navigationSort = 7;

    public static function permission(): string
    {
        return Permission::FLOW_SETTINGS;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nume')->required()->maxLength(120)->placeholder('ex. Recoltare sânge'),
            Select::make('kind')->label('Tip')->options(['medical' => 'Medicală (legată de pacient)', 'administrativ' => 'Administrativă'])->default('medical')->required(),
            Select::make('priority')->label('Prioritate implicită')->options(collect(TaskPriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all())
                ->default(TaskPriority::Normal->value)->required(),
            Select::make('eligible_role')->label('Cine o poate prelua')->options(array_filter(TaskAccess::groups(), fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY))->placeholder('Toată echipa'),
            Select::make('service_id')->label('Serviciu din lista de prețuri (opțional)')->searchable()->preload()
                ->options(fn () => Service::query()->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('Recepția vede serviciul la închiderea vizitei. Facturarea automată vine odată cu integrarea ERP.')->columnSpanFull(),
            Textarea::make('instructions')->label('Instrucțiuni')->rows(3)->maxLength(2000)->columnSpanFull(),
            Section::make('Termene (minute, socotite de la crearea sarcinii)')->columns(4)->columnSpanFull()->schema([
                TextInput::make('claim_minutes')->label('Preluare')->numeric()->minValue(1)->maxValue(1440),
                TextInput::make('start_minutes')->label('Începere')->numeric()->minValue(1)->maxValue(1440),
                TextInput::make('done_minutes')->label('Finalizare')->numeric()->minValue(1)->maxValue(10080),
                TextInput::make('repeat_every_minutes')->label('Se repetă la fiecare')->numeric()->minValue(5)->maxValue(1440)
                    ->helperText('Pentru monitorizări: următoarea apare după execuție, cât timp pacientul e în clinică.'),
            ]),
            Repeater::make('checklist')->label('Lista de verificare')->columnSpanFull()->columns(4)->addActionLabel('Adaugă un pas')->defaultItems(0)
                ->schema([
                    TextInput::make('label')->label('Pas / valoare')->required()->maxLength(120)->columnSpan(2),
                    Select::make('type')->label('Tip')->options(['check' => 'Bifă', 'number' => 'Număr', 'text' => 'Text'])->default('check')->required(),
                    TextInput::make('unit')->label('Unitate')->maxLength(12)->placeholder('°C, bpm'),
                    Toggle::make('required')->label('Obligatoriu')->default(true),
                ]),
            Toggle::make('requires_validation')->label('Cere validarea medicului după execuție'),
            Toggle::make('mandatory')->label('Blochează încheierea medicală până e gata')->default(true),
            Toggle::make('is_active')->label('Activ')->default(true),
            TextInput::make('sort')->label('Ordine')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')->columns([
            TextColumn::make('name')->label('Nume')->searchable()->weight('bold'),
            TextColumn::make('priority')->label('Prioritate')->badge()->formatStateUsing(fn (TaskPriority $state) => $state->label())->color(fn (TaskPriority $state) => $state->color()),
            TextColumn::make('eligible_role')->label('Cine o preia')->formatStateUsing(fn ($state) => TaskAccess::groups()[$state] ?? 'Toată echipa')->placeholder('Toată echipa'),
            TextColumn::make('service.name')->label('Serviciu')->placeholder('–')->toggleable(),
            IconColumn::make('requires_validation')->label('Validare')->boolean(),
            IconColumn::make('is_active')->label('Activ')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTaskTemplates::route('/')];
    }
}
