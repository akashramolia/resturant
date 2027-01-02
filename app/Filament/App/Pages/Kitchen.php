<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Domain\TokenQueue;
use App\Enums\ItemStatus;
use App\Filament\App\Support\Staff;
use App\Models\Kot;
use App\Models\OrderItem;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Kitchen display: open KOTs, oldest first. Refreshes every 10 seconds. */
class Kitchen extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFire;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'Kitchen (KOT)';

    protected static ?string $title = 'Kitchen';

    protected static ?string $slug = 'kitchen';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.app.pages.kitchen';

    public static function canAccess(): bool
    {
        return Staff::canUseKitchen() && Staff::feature('kitchen');
    }

    /** @return Collection<int, Kot> */
    public function getKots(): Collection
    {
        return Kot::query()->whereIn('status', ['pending', 'preparing', 'ready'])
            ->whereHas('order', TokenQueue::kitchenOrders(...))
            ->with(['order.diningTable', 'items'])->orderBy('id')->limit(60)->get();
    }

    public function setKot(int $kotId, string $status): void
    {
        $kot = Kot::query()->findOrFail($kotId);
        app(OrderService::class)->setKotStatus($kot, ItemStatus::from($status));
        Notification::make()->success()->title('KOT #'.$kot->number.' marked '.$status)->send();
    }

    public function setItem(int $itemId, string $status): void
    {
        try {
            $item = OrderItem::query()->findOrFail($itemId);
            app(OrderService::class)->setItemStatus($item, ItemStatus::from($status));
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }
}
