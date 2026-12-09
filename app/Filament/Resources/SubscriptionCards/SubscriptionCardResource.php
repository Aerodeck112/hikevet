<?php

namespace App\Filament\Resources\SubscriptionCards;

use App\Enums\Permission;
use App\Enums\SubscriptionCardStatus;
use App\Filament\Concerns\GatedByPermission;
use App\Models\SubscriptionCard;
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

/** Cardurile de abonament fizice: fiecare card se da pentru un singur contract de abonament. */
class SubscriptionCardResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = SubscriptionCard::class;

    protected static ?string $slug = 'subscription-cards';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationLabel = 'Carduri abonament';

    protected static ?string $modelLabel = 'card de abonament';

    protected static ?string $pluralModelLabel = 'carduri de abonament';

    protected static ?string $recordTitleAttribute = 'serial';

    protected static ?int $navigationSort = 21;

    public static function permission(): string
    {
        return Permission::CONTRACTS_VIEW;
    }

    public static function getBreadcrumb(): string
    {
        return 'Carduri abonament';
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
        return array_filter(['Stare' => $record->status->label(), 'Abonament' => $record->contract?->number, 'Animal' => $record->contract?->pet_name]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('serial')->paginated([25, 50, 100])->modifyQueryUsing(fn (Builder $query) => $query->with('contract.client'))
            ->searchPlaceholder('Serie (scanează codul), client, animal sau contract')
            ->columns([
                TextColumn::make('serial')->label('Serie')->sortable()->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => CardSerial::whereLike($q, $search)
                        ->orWhereHas('contract', fn ($c) => $c->where('number', 'like', '%'.$search.'%')->orWhere('pet_name', 'like', '%'.$search.'%')
                            ->orWhereHas('client', fn ($u) => $u->where('name', 'like', '%'.$search.'%'))))),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn (SubscriptionCardStatus $state) => $state->label())->color(fn (SubscriptionCardStatus $state) => $state->color()),
                TextColumn::make('contract.number')->label('Abonament')->placeholder('–')->description(fn (SubscriptionCard $r) => $r->contract?->status->label()),
                TextColumn::make('contract.client.name')->label('Client')->placeholder('–'),
                TextColumn::make('contract.pet_name')->label('Animal')->placeholder('–'),
                TextColumn::make('contract.expires_at')->label('Abonament valabil până la')->date('d.m.Y')->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(collect(SubscriptionCardStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
            ])
            ->recordUrl(fn (SubscriptionCard $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([Action::make('open')->label('Deschide')->icon('heroicon-o-folder-open')->url(fn (SubscriptionCard $record) => static::getUrl('view', ['record' => $record]))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptionCards::route('/'),
            'view' => Pages\ViewSubscriptionCard::route('/{record}'),
        ];
    }
}
