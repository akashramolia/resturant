<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\StockMovements;

use App\Filament\App\Support\Staff;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only stock ledger: every change to every raw material, newest first. */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock history';

    protected static ?string $modelLabel = 'stock entry';

    protected static ?string $slug = 'stock-history';

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['inventoryItem', 'invoice', 'purchase.supplier']))
            ->columns([
                TextColumn::make('moved_at')->label('When')->dateTime('d-m-Y h:i A')->sortable(),
                TextColumn::make('inventoryItem.name')->label('Raw material')->searchable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state): string => StockMovement::TYPES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        StockMovement::PURCHASE, StockMovement::OPENING, StockMovement::SALE_REVERSAL => 'success',
                        StockMovement::WASTAGE, StockMovement::PURCHASE_CANCEL => 'danger',
                        StockMovement::ADJUSTMENT => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('quantity')->label('Change')
                    ->formatStateUsing(fn (StockMovement $record): string => (str_starts_with((string) $record->quantity, '-') ? '' : '+').InventoryItem::qty($record->quantity, $record->inventoryItem?->unit))
                    ->color(fn (StockMovement $record): string => str_starts_with((string) $record->quantity, '-') ? 'danger' : 'success'),
                TextColumn::make('balance_after')->label('Stock after')
                    ->formatStateUsing(fn (StockMovement $record): string => InventoryItem::qty($record->balance_after, $record->inventoryItem?->unit)),
                TextColumn::make('reference')->label('Reference')->placeholder('-')
                    ->state(fn (StockMovement $record): ?string => $record->invoice->number
                        ?? ($record->purchase ? 'Purchase'.($record->purchase->supplier ? ' from '.$record->purchase->supplier->name : '') : null)),
                TextColumn::make('note')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('inventory_item_id')->label('Raw material')->searchable()
                    ->options(fn (): array => InventoryItem::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('type')->options(StockMovement::TYPES),
                Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('to')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('moved_at', '>=', $d.' 00:00:00'))
                        ->when($data['to'] ?? null, fn (Builder $q, $d) => $q->where('moved_at', '<=', $d.' 23:59:59'))),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
