<?php

namespace App\Filament\Resources\Rooms;

use App\Enums\Flow\RoomStatus;
use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Models\Room;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Incaperile clinicii (cabinete, laborator, ATI...), cu starea lor: disponibil, ocupat, curatare. */
class RoomResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Room::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationParentItem = 'Flux clinic';

    protected static ?string $navigationLabel = 'Încăperi';

    protected static ?string $modelLabel = 'încăpere';

    protected static ?string $pluralModelLabel = 'încăperi';

    protected static ?string $slug = 'incaperi';

    protected static ?int $navigationSort = 6;

    public static function permission(): string
    {
        return Permission::FLOW_SETTINGS;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nume')->required()->maxLength(80)->placeholder('ex. Cabinet 1'),
            Select::make('kind')->label('Tip')->options(RoomStatus::kinds())->default('cabinet')->required(),
            Toggle::make('auto_cleaning')->label('După plecarea pacientului se creează sarcina de curățenie')->default(true)->columnSpanFull()
                ->helperText('Încăperea trece în „Curățare” și devine disponibilă când cineva confirmă curățenia din telefon.'),
            Toggle::make('is_active')->label('Folosită')->default(true),
            TextInput::make('sort')->label('Ordine')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')->columns([
            TextColumn::make('name')->label('Nume')->searchable()->weight('bold'),
            TextColumn::make('kind')->label('Tip')->formatStateUsing(fn ($state) => RoomStatus::kinds()[$state] ?? $state),
            TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (RoomStatus $state) => $state->label())->color(fn (RoomStatus $state) => $state->color()),
            IconColumn::make('auto_cleaning')->label('Curățenie automată')->boolean(),
            IconColumn::make('is_active')->label('Folosită')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRooms::route('/')];
    }
}
