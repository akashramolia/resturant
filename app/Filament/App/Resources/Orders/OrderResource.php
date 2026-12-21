<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Orders;

use App\Enums\OrderType;
use App\Filament\App\Support\MenuOptions;
use App\Filament\App\Support\Staff;
use App\Models\Order;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'Orders';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $n = Order::query()->where('status', Order::STATUS_OPEN)->count();

        return $n > 0 ? (string) $n : null;
    }

    /** Repeater for order lines (create order, add items). */
    public static function linesRepeater(string $name = 'lines'): Repeater
    {
        return Repeater::make($name)->label('Items')->required()->minItems(1)->defaultItems(1)->addActionLabel('Add item')
            ->columns(12)
            ->schema([
                Select::make('menu_item_id')->label('Item')->options(fn (): array => MenuOptions::items())->searchable()->required()->columnSpan(6),
                TextInput::make('quantity')->numeric()->minValue(0.001)->default(1)->required()->columnSpan(2),
                TextInput::make('notes')->placeholder('e.g. less spicy')->maxLength(255)->columnSpan(4),
            ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Order')->columns(3)->schema([
                ToggleButtons::make('type')->options(OrderType::options())->default(OrderType::DineIn->value)->inline()->required()->live()->columnSpanFull(),
                Select::make('dining_table_id')->label('Table')->options(fn (): array => MenuOptions::tables())
                    ->default(fn (): ?int => request()->integer('table') ?: null)
                    ->visible(fn (Get $get): bool => $get('type') === OrderType::DineIn->value)
                    ->required(fn (Get $get): bool => $get('type') === OrderType::DineIn->value),
                TextInput::make('guests')->numeric()->minValue(1)->maxValue(500),
                TextInput::make('customer_name')->maxLength(120),
                TextInput::make('customer_phone')->tel()->maxLength(20),
                Textarea::make('notes')->label('Order note for kitchen')->rows(1)->maxLength(1000)->columnSpan(2),
            ]),
            Section::make('Items')->schema([
                self::linesRepeater(),
                Toggle::make('send_to_kitchen')->label('Send to kitchen now (KOT)')->default(true),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('number')->label('Order')->formatStateUsing(fn ($state): string => '#'.$state),
                TextEntry::make('type')->formatStateUsing(fn (?OrderType $state): string => $state?->label() ?? '-'),
                TextEntry::make('diningTable.name')->label('Table')->placeholder('-'),
                TextEntry::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'open' => 'warning', 'billed' => 'success', 'merged' => 'gray', default => 'danger'
                }),
                TextEntry::make('customer_name')->placeholder('-'),
                TextEntry::make('customer_phone')->placeholder('-'),
                TextEntry::make('total')->label('Item total')->state(fn (Order $record): string => Money::format($record->itemTotal())),
                TextEntry::make('created_at')->label('Opened')->dateTime('d-m-Y h:i A'),
                TextEntry::make('notes')->label('Kitchen note')->placeholder('-')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->poll('20s')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['diningTable', 'activeItems', 'invoice']))
            ->columns([
                TextColumn::make('number')->label('Order')->formatStateUsing(fn ($state): string => '#'.$state)->searchable(),
                TextColumn::make('order_date')->label('Date')->date('d-m-Y')->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (?OrderType $state): string => $state?->label() ?? '-'),
                TextColumn::make('diningTable.name')->label('Table')->placeholder('-'),
                TextColumn::make('customer_name')->label('Customer')->placeholder('-')->toggleable(),
                TextColumn::make('item_count')->label('Items')->state(fn (Order $r): int => $r->activeItems->count()),
                TextColumn::make('amount')->label('Amount')->state(fn (Order $r): string => Money::format($r->invoice->grand_total ?? $r->itemTotal())),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'open' => 'warning', 'billed' => 'success', 'merged' => 'gray', default => 'danger'
                }),
                TextColumn::make('created_at')->label('Time')->time('h:i A'),
            ])
            ->filters([
                SelectFilter::make('status')->options([Order::STATUS_OPEN => 'Open', Order::STATUS_BILLED => 'Billed', Order::STATUS_CANCELLED => 'Cancelled', Order::STATUS_MERGED => 'Merged'])
                    ->default(Order::STATUS_OPEN),
                SelectFilter::make('type')->options(OrderType::options()),
                Filter::make('order_date')->schema([DatePicker::make('date')->label('Date')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['date'] ?? null, fn (Builder $q, $d) => $q->whereDate('order_date', $d))),
            ])
            ->recordUrl(fn (Order $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([ViewAction::make()->label('Open')]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canTakeOrders();
    }

    public static function canCreate(): bool
    {
        return Staff::canTakeOrders();
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ItemsRelationManager::class, RelationManagers\KotsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];
    }
}
