<?php

namespace App\Filament\Resources\GiftCards;

use App\Enums\GiftCardStatus;
use App\Enums\Permission;
use App\Filament\Concerns\GatedByPermission;
use App\Models\GiftCard;
use App\Support\CardSerial;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Cardurile cadou fizice. Nu se creeaza si nu se editeaza ca formular: seriile vin din tipar,
 * iar activarea, platile si anularea sunt operatiuni din fisa cardului.
 */
class GiftCardResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = GiftCard::class;

    protected static ?string $slug = 'gift-cards';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationLabel = 'Carduri cadou';

    protected static ?string $modelLabel = 'card cadou';

    protected static ?string $pluralModelLabel = 'carduri cadou';

    protected static ?string $recordTitleAttribute = 'serial';

    protected static ?int $navigationSort = 25;

    public static function permission(): string
    {
        return Permission::WALLET_VIEW;
    }

    public static function getBreadcrumb(): string
    {
        return 'Carduri cadou';
    }

    protected static function writable(): bool
    {
        return false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['serial'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Stare' => $record->status->label(), 'Sold' => static::lei($record->balance)];
    }

    public static function lei($value): string
    {
        return number_format((float) $value, 2, ',', '.').' lei';
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('serial')->paginated([25, 50, 100])->modifyQueryUsing(fn (Builder $query) => $query->with('client'))
            ->searchPlaceholder('Serie (scanează codul) sau client')
            ->columns([
                TextColumn::make('serial')->label('Serie')->sortable()->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => CardSerial::whereLike($q, $search)
                        ->orWhereHas('client', fn ($c) => $c->where('name', 'like', '%'.$search.'%')))),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (GiftCardStatus $state) => $state->label())->color(fn (GiftCardStatus $state) => $state->color()),
                TextColumn::make('value')->label('Valoare inițială')->formatStateUsing(fn ($state) => static::lei($state))->placeholder('–'),
                TextColumn::make('balance')->label('Sold rămas')->formatStateUsing(fn ($state, GiftCard $r) => $r->status === GiftCardStatus::Available ? '–' : static::lei($state)),
                TextColumn::make('client.name')->label('Client')->placeholder('–'),
                TextColumn::make('activated_at')->label('Activat')->date('d.m.Y')->sortable()->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(collect(GiftCardStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
            ])
            ->recordUrl(fn (GiftCard $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([Action::make('open')->label('Deschide')->icon('heroicon-o-folder-open')->url(fn (GiftCard $record) => static::getUrl('view', ['record' => $record]))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGiftCards::route('/'),
            'view' => Pages\ViewGiftCard::route('/{record}'),
        ];
    }
}
