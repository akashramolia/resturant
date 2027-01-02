<?php

declare(strict_types=1);

namespace App\Filament\App\Widgets;

use App\Domain\InventoryService;
use App\Filament\App\Resources\InventoryItems\InventoryItemResource;
use App\Filament\App\Support\Staff;
use App\Models\InventoryItem;
use Filament\Widgets\Widget;

/** Dashboard alert listing raw materials at or below their low-stock level. Hidden when nothing is low. */
class LowStock extends Widget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = '120s';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.low-stock';

    public static function canView(): bool
    {
        return Staff::canManage() && Staff::feature('inventory') && app(InventoryService::class)->lowStock()->isNotEmpty();
    }

    /** @return list<array{name: string, stock: string, level: string}> */
    public function getItems(): array
    {
        return app(InventoryService::class)->lowStock()->map(fn (InventoryItem $i): array => [
            'name' => $i->name,
            'stock' => InventoryItem::qty($i->current_stock, $i->unit),
            'level' => InventoryItem::qty($i->low_stock_level, $i->unit),
        ])->values()->all();
    }

    public function getUrl(): string
    {
        return InventoryItemResource::getUrl('index', ['filters' => ['low' => ['isActive' => true]]]);
    }
}
