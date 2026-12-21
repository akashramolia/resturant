<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\Orders\OrderResource;
use App\Filament\App\Support\Staff;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\SelfOrder;
use App\Support\Money;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Live table board: free and occupied tables; tap to open or start an order. */
class TableBoard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquaresPlus;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'Tables';

    protected static ?string $title = 'Tables';

    protected static ?string $slug = 'tables';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.app.pages.table-board';

    public static function canAccess(): bool
    {
        return Staff::canTakeOrders();
    }

    /** @return list<array{id: int, name: string, area: ?string, seats: int, order_id: ?int, order_no: ?int, amount: ?string, since: ?string, url: string}> */
    public function getTables(): array
    {
        $out = [];
        $tables = DiningTable::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->with('openOrder.activeItems')->get();
        foreach ($tables as $t) {
            /** @var Order|null $o */
            $o = $t->openOrder;
            $out[] = [
                'id' => $t->id, 'name' => $t->name, 'area' => $t->area, 'seats' => $t->seats,
                'order_id' => $o?->id, 'order_no' => $o?->number,
                'amount' => $o ? Money::format($o->itemTotal()) : null,
                'since' => $o?->created_at?->diffForHumans(short: true),
                'url' => $o ? OrderResource::getUrl('view', ['record' => $o]) : OrderResource::getUrl('create', ['table' => $t->id]),
            ];
        }

        return $out;
    }

    /** @return list<array{label: string, amount: string, url: string}> */
    public function getCounterOrders(): array
    {
        return Order::query()->where('status', Order::STATUS_OPEN)->whereNull('dining_table_id')->with('activeItems')->latest('id')->get()
            ->map(fn (Order $o): array => ['label' => $o->label(), 'amount' => Money::format($o->itemTotal()), 'url' => OrderResource::getUrl('view', ['record' => $o])])
            ->all();
    }

    public function newOrderUrl(): string
    {
        return OrderResource::getUrl('create');
    }

    public function pendingSelfOrders(): int
    {
        return SelfOrder::query()->where('status', SelfOrder::STATUS_PENDING)->count();
    }

    public function selfOrdersUrl(): string
    {
        return SelfOrders::getUrl();
    }
}
