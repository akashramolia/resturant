<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\InventoryItems;

use App\Domain\InventoryService;
use App\Filament\App\Resources\StockMovements\StockMovementResource;
use App\Filament\App\Support\Attempt;
use App\Filament\App\Support\Staff;
use App\Models\InventoryItem;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Raw materials with live stock. Stock changes only through purchases, bills, wastage and stock counts. */
class InventoryItemResource extends Resource
{
    protected static ?string $model = InventoryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Raw materials';

    protected static ?string $modelLabel = 'raw material';

    protected static ?string $slug = 'raw-materials';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. Dosa batter')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::restaurantId())),
            Select::make('unit')->options(InventoryItem::UNITS)->default('kg')->required()
                ->helperText('Recipes and purchases use this unit.'),
            TextInput::make('opening_stock')->label('Stock in hand now')->numeric()->minValue(0)->default(0)
                ->visibleOn('create'),
            TextInput::make('low_stock_level')->label('Alert me at or below')->numeric()->minValue(0)->default(0)
                ->helperText('0 turns the alert off.'),
            TextInput::make('cost_price')->label('Cost per unit')->numeric()->minValue(0)->prefix('₹')->default(0)
                ->helperText('Updated by each purchase.'),
            Toggle::make('is_active')->label('In use')->default(true)->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('current_stock')->label('In stock')->sortable()
                    ->formatStateUsing(fn (InventoryItem $record): string => InventoryItem::qty($record->current_stock, $record->unit))
                    ->color(fn (InventoryItem $record): ?string => $record->isLow() || Money::of($record->current_stock)->isNegative() ? 'danger' : null)
                    ->weight('bold'),
                TextColumn::make('low_stock_level')->label('Alert at')
                    ->formatStateUsing(fn (InventoryItem $record): string => Money::of($record->low_stock_level)->isPositive() ? InventoryItem::qty($record->low_stock_level, $record->unit) : 'Off'),
                TextColumn::make('cost_price')->label('Cost / unit')->money('INR'),
                TextColumn::make('value')->label('Stock value')->state(fn (InventoryItem $record): string => Money::format($record->stockValue())),
                TextColumn::make('status')->badge()
                    ->state(fn (InventoryItem $record): string => $record->isLow() ? 'Low' : ($record->is_active ? 'OK' : 'Not in use'))
                    ->color(fn (string $state): string => match ($state) {
                        'Low' => 'danger', 'OK' => 'success', default => 'gray'
                    }),
            ])
            ->filters([
                Filter::make('low')->label('Low stock only')
                    ->query(fn (Builder $query) => $query->where('low_stock_level', '>', 0)->whereColumn('current_stock', '<=', 'low_stock_level')),
                TernaryFilter::make('is_active')->label('In use')->default(true),
            ])
            ->recordActions([
                Action::make('wastage')->label('Wastage')->icon(Heroicon::OutlinedTrash)->color('warning')
                    ->modalHeading(fn (InventoryItem $record): string => 'Wastage of '.$record->name)
                    ->schema(fn (InventoryItem $record): array => [
                        TextInput::make('quantity')->numeric()->minValue(0.001)->required()->suffix($record->unit),
                        TextInput::make('note')->maxLength(255)->placeholder('e.g. batter turned sour'),
                    ])
                    ->action(fn (InventoryItem $record, array $data) => Attempt::run(
                        fn () => app(InventoryService::class)->recordWastage($record, (string) $data['quantity'], $data['note'] ?? null, Staff::user()),
                        'Wastage recorded',
                    )),
                Action::make('count')->label('Stock count')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->modalHeading(fn (InventoryItem $record): string => 'Count '.$record->name)
                    ->modalDescription(fn (InventoryItem $record): string => 'The app shows '.InventoryItem::qty($record->current_stock, $record->unit).'. Enter what you actually have; the difference is recorded.')
                    ->schema(fn (InventoryItem $record): array => [
                        TextInput::make('counted')->label('Counted stock')->numeric()->minValue(0)->required()->suffix($record->unit),
                        TextInput::make('note')->maxLength(255),
                    ])
                    ->action(fn (InventoryItem $record, array $data) => Attempt::run(
                        fn () => app(InventoryService::class)->recordCount($record, (string) $data['counted'], $data['note'] ?? null, Staff::user()),
                        'Stock updated',
                    )),
                ActionGroup::make([
                    EditAction::make(),
                    Action::make('history')->label('Stock history')->icon(Heroicon::OutlinedClock)
                        ->url(fn (InventoryItem $record): string => StockMovementResource::getUrl('index', ['filters' => ['inventory_item_id' => ['value' => $record->id]]])),
                ]),
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Staff::canManage()) {
            return null;
        }
        $low = app(InventoryService::class)->lowStock()->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Low on stock';
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
    }

    public static function canCreate(): bool
    {
        return Staff::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return Staff::canManage();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageInventoryItems::route('/')];
    }
}
