<?php

namespace App\Filament\Resources\TabletSlides;

use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Models\TabletSlide;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Slide-urile din pauza tabletei de receptie: certificarile clinicii, reclame (de exemplu TBI Bank), anunturi. */
class TabletSlideResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = TabletSlide::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationLabel = 'Tabletă: certificări și reclame';

    protected static ?string $navigationParentItem = 'Tableta de recepție';

    protected static ?string $modelLabel = 'slide';

    protected static ?string $pluralModelLabel = 'certificări și reclame pe tabletă';

    protected static ?string $slug = 'tableta-slideuri';

    protected static ?int $navigationSort = 3;

    public static function permission(): string
    {
        return Permission::CONSENTS_MANAGE;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('kind')->label('Tip')->options(TabletSlide::KINDS)->default('reclama')->required()->live()
                ->helperText('Certificările apar împreună, pe un slide „Certificările clinicii”. Reclamele și anunțurile au slide-ul lor.'),
            TextInput::make('title')->label('Titlu')->required()->maxLength(160)->placeholder('ex. Plătește în rate cu TBI Bank'),
            FileUpload::make('media_path')->label('Imagine sau videoclip')->disk('public')->directory('tableta')->columnSpanFull()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm'])->maxSize(204800)
                ->required(fn (Get $get) => $get('kind') === 'certificare')
                ->helperText('JPG, PNG, WEBP sau videoclip MP4 (până la 200 MB). Ecranul tabletei e 3:2, de exemplu 1920 × 1280. Imaginile cu alt format apar întregi, pe fundal estompat.'),
            Textarea::make('caption')->label('Text scurt (opțional)')->rows(2)->maxLength(300)->columnSpanFull()
                ->helperText('Apare peste imagine. La un anunț fără imagine, acesta e textul anunțului.'),
            TextInput::make('duration_seconds')->label('Cât stă pe ecran (secunde)')->numeric()->minValue(4)->maxValue(600)
                ->helperText('Gol = durata standard din Tableta de recepție. Videoclipurile rulează până la capăt.'),
            Toggle::make('active')->label('Afișat pe tabletă')->default(true)->inline(false),
            DatePicker::make('starts_on')->label('Afișat de la (opțional)')->native(false)->displayFormat('d.m.Y'),
            DatePicker::make('ends_on')->label('Afișat până la (opțional)')->native(false)->displayFormat('d.m.Y')->afterOrEqual('starts_on'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')->columns([
            ImageColumn::make('media_path')->label('')->disk('public')->height(56)->defaultImageUrl(asset('favicon.svg')),
            TextColumn::make('kind')->label('Tip')->formatStateUsing(fn ($state) => TabletSlide::KINDS[$state] ?? $state)->badge()
                ->color(fn ($state) => match ($state) { 'certificare' => 'info', 'reclama' => 'warning', default => 'gray' }),
            TextColumn::make('title')->label('Titlu')->searchable()->wrap(),
            TextColumn::make('media_type')->label('Fișier')->formatStateUsing(fn ($state, TabletSlide $record) => $record->media_path ? ($state === 'video' ? 'Video' : 'Imagine') : 'Doar text'),
            TextColumn::make('period')->label('Perioadă')->state(fn (TabletSlide $r) => ($r->starts_on || $r->ends_on)
                ? ($r->starts_on?->format('d.m.Y') ?? '…').' – '.($r->ends_on?->format('d.m.Y') ?? '…') : 'mereu'),
            ToggleColumn::make('active')->label('Pe tabletă'),
        ])->recordActions([EditAction::make()])->toolbarActions([DeleteBulkAction::make()])
            ->emptyStateHeading('Niciun slide încă')->emptyStateDescription('Adaugă certificările clinicii și reclamele (de exemplu TBI Bank). Programul și telefonul de urgență apar singure.');
    }

    /** Tipul fisierului se deduce din extensie la salvare. */
    public static function mediaType(?string $path): string
    {
        return $path && preg_match('/\.(mp4|webm)$/i', $path) ? 'video' : 'image';
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTabletSlides::route('/'), 'create' => Pages\CreateTabletSlide::route('/create'), 'edit' => Pages\EditTabletSlide::route('/{record}/edit')];
    }
}
