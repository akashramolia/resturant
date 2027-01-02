<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\DomainException;
use App\Domain\TokenQueue;
use App\Filament\App\Support\Staff;
use App\Models\Order;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Token queue for counter staff: preparing and ready tokens, with the customer screen link. Refreshes every 5 seconds. */
class TokenBoard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'Token queue';

    protected static ?string $title = 'Token queue';

    protected static ?string $slug = 'tokens';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.app.pages.token-board';

    public static function canAccess(): bool
    {
        return (Staff::canTakeOrders() || Staff::canBill() || Staff::canUseKitchen()) && Staff::feature('token_queue');
    }

    /** @return array{enabled: bool, display_url: ?string, can_manage: bool} */
    public function getSetup(): array
    {
        $r = Staff::restaurant();

        return [
            'enabled' => $r->token_enabled,
            'display_url' => $r->token_enabled ? app(TokenQueue::class)->displayUrl($r) : null,
            'can_manage' => Staff::canManage(),
        ];
    }

    /** @return array{preparing: Collection<int, Order>, ready: Collection<int, Order>} */
    public function getBoard(): array
    {
        return app(TokenQueue::class)->board();
    }

    /** @return Collection<int, Order> */
    public function getCollected(): Collection
    {
        return Order::query()->whereDate('order_date', now()->toDateString())
            ->where('token_status', TokenQueue::COLLECTED)->latest('token_collected_at')->limit(8)->get();
    }

    public function setToken(int $orderId, string $status): void
    {
        abort_unless(self::canAccess(), 403);
        try {
            $order = Order::query()->findOrFail($orderId);
            app(TokenQueue::class)->setStatus($order, $status);
            Notification::make()->success()->title('Token '.$order->token_number.' marked '.$status)->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    public function newDisplayLink(): void
    {
        abort_unless(Staff::canManage(), 403);
        app(TokenQueue::class)->resetDisplayUrl(Staff::restaurant());
        Notification::make()->success()->title('New screen link made. Open it again on the customer screen.')->send();
    }
}
