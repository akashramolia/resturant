<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\OrderType;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Models\SelfOrderItem;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * QR table ordering and kiosk. Customers place a pending order; staff accept it (it becomes a normal
 * order through OrderService, so KOT and billing work as before) or reject it.
 */
final class SelfOrderService
{
    /** Pending customer orders one table may have at once. */
    public const MAX_PENDING_PER_TABLE = 3;

    /** Pending kiosk orders a restaurant may have at once. */
    public const MAX_PENDING_KIOSK = 30;

    public const MAX_LINES = 30;

    public const MAX_QTY = 20;

    /** Pending orders older than this are expired. */
    public const EXPIRE_MINUTES = 30;

    public function __construct(private readonly OrderService $orders) {}

    /** Active table behind a QR token, when its restaurant takes QR orders. Sets the tenant scope. */
    public function tableForToken(string $token): ?DiningTable
    {
        if (strlen($token) < 20 || strlen($token) > 48) {
            return null;
        }
        $table = DiningTable::query()->withoutGlobalScope('restaurant')->where('qr_token', $token)->where('is_active', true)->first();
        if (! $table) {
            return null;
        }
        $restaurant = Restaurant::query()->find($table->restaurant_id);
        if (! $restaurant || ! $restaurant->isActive() || ! $restaurant->self_order_enabled) {
            return null;
        }
        app(CurrentRestaurant::class)->set($restaurant->id);
        $table->setRelation('restaurant', $restaurant);

        return $table;
    }

    /** Restaurant behind a kiosk token, when its kiosk is switched on. Sets the tenant scope. */
    public function restaurantForKiosk(string $token): ?Restaurant
    {
        if (strlen($token) < 20 || strlen($token) > 48) {
            return null;
        }
        $restaurant = Restaurant::query()->where('kiosk_token', $token)->first();
        if (! $restaurant || ! $restaurant->isActive() || ! $restaurant->kiosk_enabled) {
            return null;
        }
        app(CurrentRestaurant::class)->set($restaurant->id);

        return $restaurant;
    }

    /**
     * Menu for customers: active categories with their items. Caller has set the tenant scope.
     *
     * @return list<array{id: int, name: string, items: list<array{id: int, name: string, description: ?string, food_type: string, price: string, available: bool}>}>
     */
    public function menu(): array
    {
        $out = [];
        $cats = MenuCategory::query()->where('is_active', true)->orderBy('sort')->orderBy('name')
            ->with(['items' => fn ($q) => $q->orderBy('sort')->orderBy('name')])->get();
        foreach ($cats as $c) {
            $items = [];
            foreach ($c->items as $m) {
                $items[] = [
                    'id' => $m->id, 'name' => $m->name, 'description' => $m->description, 'food_type' => $m->food_type,
                    'price' => Money::str($m->price), 'available' => $m->is_available,
                ];
            }
            if ($items !== []) {
                $out[] = ['id' => $c->id, 'name' => $c->name, 'items' => $items];
            }
        }

        return $out;
    }

    /**
     * Places a pending customer order. Caller has set the tenant scope (tableForToken / restaurantForKiosk).
     *
     * @param  array{customer_name?: string|null, customer_phone?: string|null, notes?: string|null}  $data
     * @param  list<array{menu_item_id: int, quantity: int, notes?: string|null}>  $items
     */
    public function place(Restaurant $restaurant, ?DiningTable $table, array $data, array $items, ?string $ip = null): SelfOrder
    {
        $source = $table ? SelfOrder::SOURCE_TABLE : SelfOrder::SOURCE_KIOSK;
        if ($items === []) {
            throw new DomainException('Add at least one item.', 'NO_ITEMS');
        }
        if (count($items) > self::MAX_LINES) {
            throw new DomainException('That is too many items for one order. Please ask the staff.', 'TOO_MANY_ITEMS');
        }
        if ($source === SelfOrder::SOURCE_KIOSK && trim((string) ($data['customer_name'] ?? '')) === '') {
            throw new DomainException('Please enter your name so we can call you.', 'NAME_REQUIRED');
        }

        return DB::transaction(function () use ($restaurant, $table, $data, $items, $ip, $source): SelfOrder {
            Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->first();

            $pending = SelfOrder::query()->where('status', SelfOrder::STATUS_PENDING)->where('source', $source)
                ->when($table, fn ($q) => $q->where('dining_table_id', $table?->id));
            $limit = $table ? self::MAX_PENDING_PER_TABLE : self::MAX_PENDING_KIOSK;
            if ($pending->count() >= $limit) {
                throw new DomainException('Your earlier order is still waiting for the staff. Please wait a moment.', 'TOO_MANY_PENDING');
            }

            $lines = [];
            foreach ($items as $row) {
                $qty = (int) $row['quantity'];
                if ($qty < 1 || $qty > self::MAX_QTY) {
                    throw new DomainException('Quantity must be between 1 and '.self::MAX_QTY.'.', 'INVALID_QUANTITY');
                }
                $menu = MenuItem::query()->find($row['menu_item_id']);
                if (! $menu || ! $menu->category()->where('is_active', true)->exists()) {
                    throw new DomainException('That menu item does not exist.', 'ITEM_NOT_FOUND');
                }
                if (! $menu->is_available) {
                    throw new DomainException($menu->name.' is sold out.', 'ITEM_UNAVAILABLE');
                }
                $lines[] = [$menu, $qty, isset($row['notes']) ? Str::limit(trim((string) $row['notes']), 120, '') : null];
            }

            $today = now()->toDateString();
            $self = SelfOrder::query()->create([
                'restaurant_id' => $restaurant->id,
                'source' => $source,
                'dining_table_id' => $table?->id,
                'public_token' => Str::random(40),
                'order_date' => $today,
                'number' => (int) SelfOrder::query()->whereDate('order_date', $today)->max('number') + 1,
                'status' => SelfOrder::STATUS_PENDING,
                'customer_name' => self::clean($data['customer_name'] ?? null, 80),
                'customer_phone' => self::clean($data['customer_phone'] ?? null, 20),
                'notes' => self::clean($data['notes'] ?? null, 255),
                'ip_hash' => $ip ? hash('sha256', $ip.'|'.config('app.key')) : null,
            ]);
            foreach ($lines as [$menu, $qty, $notes]) {
                SelfOrderItem::query()->create([
                    'restaurant_id' => $restaurant->id,
                    'self_order_id' => $self->id,
                    'menu_item_id' => $menu->id,
                    'name' => $menu->name,
                    'food_type' => $menu->food_type,
                    'price' => (string) $menu->price,
                    'quantity' => (string) $qty,
                    'notes' => $notes === '' ? null : $notes,
                ]);
            }

            return $self->refresh();
        });
    }

    /**
     * Staff accept a pending order. A table order joins the table's open order (or starts one);
     * a kiosk order becomes a takeaway order. Returns the normal order.
     */
    public function accept(SelfOrder $self, User $user, bool $sendToKitchen = true): Order
    {
        return DB::transaction(function () use ($self, $user, $sendToKitchen): Order {
            $restaurant = Restaurant::query()->whereKey($self->restaurant_id)->lockForUpdate()->firstOrFail();
            $self = SelfOrder::query()->whereKey($self->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($self);

            $items = $self->items()->orderBy('id')->get()->map(fn (SelfOrderItem $i): array => [
                'menu_item_id' => (int) $i->menu_item_id,
                'quantity' => (string) $i->quantity,
                'notes' => $i->notes,
            ])->values()->all();
            foreach ($items as $row) {
                if ($row['menu_item_id'] === 0) {
                    throw new DomainException('An item in this order was removed from the menu. Please reject it and take the order by hand.', 'ITEM_NOT_FOUND');
                }
            }

            $note = 'QR order '.$self->code().($self->notes ? ': '.$self->notes : '');
            if ($self->source === SelfOrder::SOURCE_TABLE) {
                if (! $self->dining_table_id) {
                    throw new DomainException('This table no longer exists. Please reject the order.', 'TABLE_NOT_FOUND');
                }
                $order = Order::query()->where('dining_table_id', $self->dining_table_id)->where('status', Order::STATUS_OPEN)->latest('id')->first();
                if ($order) {
                    $this->orders->addItems($order, $items);
                    $order->update(['notes' => Str::limit(trim(($order->notes ? $order->notes."\n" : '').$note), 1000, '')]);
                } else {
                    $order = $this->orders->create($restaurant, $user, [
                        'type' => OrderType::DineIn->value,
                        'dining_table_id' => $self->dining_table_id,
                        'customer_name' => $self->customer_name,
                        'customer_phone' => $self->customer_phone,
                        'notes' => $note,
                    ], $items);
                }
            } else {
                $order = $this->orders->create($restaurant, $user, [
                    'type' => OrderType::Takeaway->value,
                    'customer_name' => $self->customer_name,
                    'customer_phone' => $self->customer_phone,
                    'notes' => $note,
                ], $items);
            }
            if ($sendToKitchen) {
                $this->orders->sendToKitchen($order, $user);
            }
            $self->update([
                'status' => SelfOrder::STATUS_ACCEPTED,
                'order_id' => $order->id,
                'handled_by' => $user->id,
                'handled_at' => now(),
            ]);

            return $order->refresh();
        });
    }

    public function reject(SelfOrder $self, User $user, ?string $reason = null): SelfOrder
    {
        return DB::transaction(function () use ($self, $user, $reason): SelfOrder {
            $self = SelfOrder::query()->whereKey($self->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($self);
            $self->update([
                'status' => SelfOrder::STATUS_REJECTED,
                'handled_by' => $user->id,
                'handled_at' => now(),
                'reject_reason' => self::clean($reason, 160),
            ]);

            return $self;
        });
    }

    /** Marks old pending orders as expired, for every restaurant. Returns how many. */
    public function expireStale(int $minutes = self::EXPIRE_MINUTES): int
    {
        return SelfOrder::query()->withoutGlobalScope('restaurant')
            ->where('status', SelfOrder::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->update(['status' => SelfOrder::STATUS_EXPIRED, 'updated_at' => now()]);
    }

    /** What the customer sees on the status screen. */
    public static function statusText(SelfOrder $self): string
    {
        return match ($self->status) {
            SelfOrder::STATUS_PENDING => 'Waiting for the staff to confirm your order.',
            SelfOrder::STATUS_ACCEPTED => $self->source === SelfOrder::SOURCE_KIOSK
                ? ($self->order?->token_number
                    ? 'Confirmed. Your token number is '.$self->order->token_number.'. Please pay at the counter and watch the screen.'
                    : 'Confirmed. Please pay at the counter and we will call '.$self->code().'.')
                : 'Confirmed. Your order is going to the kitchen.',
            SelfOrder::STATUS_REJECTED => 'The staff could not take this order'.($self->reject_reason ? ': '.$self->reject_reason : '.').' Please ask a staff member.',
            default => 'This order timed out. Please ask a staff member.',
        };
    }

    private function assertPending(SelfOrder $self): void
    {
        if (! $self->isPending()) {
            throw new DomainException('This customer order was already handled.', 'ALREADY_HANDLED');
        }
    }

    private static function clean(?string $v, int $max): ?string
    {
        $v = trim(strip_tags((string) $v));

        return $v === '' ? null : Str::limit($v, $max, '');
    }
}
