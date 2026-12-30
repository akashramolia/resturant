<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\ItemStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Token numbers for quick-service counters and the customer queue screen.
 *
 * When a restaurant switches tokens on, each new order of a chosen type (takeaway by default) gets
 * the next token number of the day. A token is "preparing" until the kitchen marks every item ready
 * (or staff mark it ready), then "ready" until staff mark it collected. The token lives on beside the
 * order's own status, so a counter that bills first still sees the token through to collection.
 */
final class TokenQueue
{
    public const PREPARING = 'preparing';

    public const READY = 'ready';

    public const COLLECTED = 'collected';

    public const STATUSES = [self::PREPARING, self::READY, self::COLLECTED];

    /** Ready tokens leave the customer screen this long after they were called. */
    public const READY_SCREEN_MINUTES = 30;

    /** @return list<string> */
    public static function orderTypes(Restaurant $restaurant): array
    {
        $types = [];
        foreach (explode(',', (string) $restaurant->token_order_types) as $value) {
            $type = OrderType::tryFrom(trim($value));
            if ($type) {
                $types[] = $type->value;
            }
        }

        return $types === [] ? [OrderType::Takeaway->value] : array_values(array_unique($types));
    }

    /**
     * Gives a new order its token when the restaurant uses tokens for that order type.
     * Call inside the order's transaction while the restaurant row is locked (OrderService::create does).
     */
    public function assign(Order $order): void
    {
        $restaurant = Restaurant::query()->find($order->restaurant_id);
        if (! $restaurant || ! $restaurant->token_enabled || $order->token_number !== null) {
            return;
        }
        $type = $order->type->value;
        if (! in_array($type, self::orderTypes($restaurant), true)) {
            return;
        }
        $next = (int) Order::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $order->restaurant_id)
            ->whereDate('order_date', $order->order_date)->max('token_number') + 1;
        $order->forceFill(['token_number' => $next, 'token_status' => self::PREPARING])->save();
    }

    /** Staff move a token to preparing, ready or collected. */
    public function setStatus(Order $order, string $status): Order
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new DomainException('Unknown token status.', 'INVALID_TOKEN_STATUS');
        }
        if ($order->token_number === null) {
            throw new DomainException('This order has no token.', 'NO_TOKEN');
        }
        if ($order->status === Order::STATUS_CANCELLED) {
            throw new DomainException('This order was cancelled.', 'ORDER_CANCELLED');
        }

        return DB::transaction(function () use ($order, $status): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->forceFill([
                'token_status' => $status,
                'token_ready_at' => match ($status) {
                    self::PREPARING => null,
                    self::READY => $order->token_status === self::READY ? $order->token_ready_at : now(),
                    default => $order->token_ready_at ?? now(),
                },
                'token_collected_at' => $status === self::COLLECTED ? now() : null,
            ])->save();

            return $order;
        });
    }

    /** Marks a preparing token ready once the kitchen has every sent item ready or served. */
    public function syncFromKitchen(int $orderId): void
    {
        $order = Order::query()->find($orderId);
        if (! $order || $order->token_status !== self::PREPARING) {
            return;
        }
        $statuses = $order->items()->where('status', '!=', ItemStatus::Cancelled->value)->pluck('status')
            ->map(fn ($s) => $s instanceof ItemStatus ? $s : ItemStatus::from((string) $s));
        if ($statuses->isEmpty()) {
            return;
        }
        $done = $statuses->every(fn (ItemStatus $s) => $s === ItemStatus::Ready || $s === ItemStatus::Served);
        if ($done) {
            $order->forceFill(['token_status' => self::READY, 'token_ready_at' => now()])->save();
        }
    }

    /**
     * Today's tokens still in play, oldest first. Caller has set the tenant scope.
     *
     * @return array{preparing: Collection<int, Order>, ready: Collection<int, Order>}
     */
    public function board(bool $forCustomers = false): array
    {
        $base = Order::query()->whereDate('order_date', now()->toDateString())
            ->whereNotNull('token_number')
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_MERGED]);

        $preparing = (clone $base)->where('token_status', self::PREPARING)->orderBy('token_number')->limit(200)->get();
        $ready = (clone $base)->where('token_status', self::READY)
            ->when($forCustomers, fn ($q) => $q->where('token_ready_at', '>=', now()->subMinutes(self::READY_SCREEN_MINUTES)))
            ->orderByDesc('token_ready_at')->orderByDesc('token_number')->limit(200)->get();

        return ['preparing' => $preparing, 'ready' => $ready];
    }

    /**
     * Orders whose KOTs belong on the kitchen screen: open orders, plus billed orders whose token is
     * still being prepared (counters that take payment before cooking).
     *
     * @param  Builder<Order>  $query
     */
    public static function kitchenOrders(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('status', Order::STATUS_OPEN)
            ->orWhere(fn (Builder $q) => $q->where('status', Order::STATUS_BILLED)->where('token_status', self::PREPARING)));
    }

    /** Link for the customer screen; creates its secret the first time. */
    public function displayUrl(Restaurant $restaurant): string
    {
        if (empty($restaurant->queue_display_token)) {
            $restaurant->forceFill(['queue_display_token' => Str::random(32)])->save();
        }

        return route('queue.display', ['token' => $restaurant->queue_display_token]);
    }

    /** Gives the customer screen a new link, so an old one stops working. */
    public function resetDisplayUrl(Restaurant $restaurant): string
    {
        $restaurant->forceFill(['queue_display_token' => Str::random(32)])->save();

        return route('queue.display', ['token' => $restaurant->queue_display_token]);
    }

    /** Restaurant behind a queue screen link, when tokens are switched on. Sets the tenant scope. */
    public function restaurantForDisplay(string $token): ?Restaurant
    {
        if (strlen($token) < 20 || strlen($token) > 48) {
            return null;
        }
        $restaurant = Restaurant::query()->where('queue_display_token', $token)->first();
        if (! $restaurant || ! $restaurant->isActive() || ! $restaurant->token_enabled) {
            return null;
        }
        app(CurrentRestaurant::class)->set($restaurant->id);

        return $restaurant;
    }
}
