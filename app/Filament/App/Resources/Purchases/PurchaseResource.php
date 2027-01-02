<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Purchases;

use App\Domain\InventoryService;
use App\Filament\App\Support\Attempt;
use App\Filament\App\Support\Staff;
use App\Models\InventoryItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Stock received from suppliers. A purchase adds to stock; cancelling it takes the quantities back out. */
class PurchaseResource extends Resource
{
    protected static ?string $model = Purchase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Purchases';

    protected static ?int $navigationSort = 3;

    /** @return array<int, mixed> */
    public static function purchaseFormSchema(): array
    {
        return [
            DatePicker::make('purchase_date')->label('Date')->default(now()->toDateString())->maxDate(now())->required(),
            Select::make('supplier_id')->label('Supplier')->searchable()
                ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->createOptionForm([TextInput::make('name')->required()->maxLength(120), TextInput::make('phone')->maxLength(20)])
                ->createOptionUsing(fn (array $data): int => Supplier::query()->create(['name' => $data['name'], 'phone' => $data['phone'] ?? null])->id),
            TextInput::make('bill_number')->label('Supplier bill no.')->maxLength(40),
            TextInput::make('notes')->maxLength(255),
            Repeater::make('lines')->label('Items received')->required()->minItems(1)->defaultItems(1)->addActionLabel('Add item')
                ->columns(12)->columnSpanFull()
                ->schema([
                    Select::make('inventory_item_id')->label('Raw material')->required()->searchable()->columnSpan(6)
                        ->options(fn (): array => InventoryItem::query()->where('is_active', true)->orderBy('name')->get()
                            ->mapWithKeys(fn (InventoryItem $i): array => [$i->id => $i->name.' ('.$i->unit.')'])->all()),
                    TextInput::make('quantity')->numeric()->minValue(0.001)->required()->columnSpan(3),
                    TextInput::make('unit_price')->label('Price / unit')->numeric()->minValue(0)->prefix('₹')->columnSpan(3),
                ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'items.inventoryItem']))
            ->columns([
                TextColumn::make('purchase_date')->label('Date')->date('d-m-Y')->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->placeholder('-')->searchable(),
                TextColumn::make('bill_number')->label('Bill no.')->placeholder('-')->searchable(),
                TextColumn::make('items_summary')->label('Items')->wrap()
                    ->state(fn (Purchase $record): string => $record->items->map(fn (PurchaseItem $i): string => ($i->inventoryItem->name ?? '?').' '.InventoryItem::qty($i->quantity, $i->inventoryItem?->unit))->implode(', ')),
                TextColumn::make('total')->money('INR')->weight('bold')->summarize(Sum::make()->money('INR')->label('')),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === Purchase::STATUS_RECEIVED ? 'success' : 'danger'),
            ])
            ->filters([
                Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('to')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('purchase_date', '>=', $d))
                        ->when($data['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('purchase_date', '<=', $d))),
                SelectFilter::make('supplier_id')->label('Supplier')
                    ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('status')->options([Purchase::STATUS_RECEIVED => 'Received', Purchase::STATUS_CANCELLED => 'Cancelled'])
                    ->default(Purchase::STATUS_RECEIVED),
            ])
            ->recordActions([
                Action::make('cancelPurchase')->label('Cancel')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Purchase $record): bool => $record->status === Purchase::STATUS_RECEIVED)
                    ->requiresConfirmation()
                    ->modalDescription('The quantities are taken back out of stock. The purchase stays in the list as cancelled.')
                    ->action(fn (Purchase $record) => Attempt::run(
                        fn () => app(InventoryService::class)->cancelPurchase($record, Staff::user()),
                        'Purchase cancelled',
                    )),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
    }

    public static function canCreate(): bool
    {
        return Staff::canManage();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePurchases::route('/')];
    }
}
