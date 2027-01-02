<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\ItemStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMode;
use App\Models\Coupon;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Kot;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Orders, KOTs and billing. Web panel and API both call this class. */
final class OrderService
{
    public function __construct(private readonly BillCalculator $calculator, private readonly CouponService $coupons) {}

    /**
     * @param  array{type?: string, dining_table_id?: int|null, customer_name?: string|null, customer_phone?: string|null, guests?: int|null, notes?: string|null}  $data
     * @param  list<array{menu_item_id: int, quantity: string|int|float, notes?: string|null}>  $items
     */
    public function create(Restaurant $restaurant, User $user, array $data, array $items = [], bool $sendToKitchen = false): Order
    {
        $type = OrderType::tryFrom($data['type'] ?? 'dine_in') ?? OrderType::DineIn;
        $tableId = $type === OrderType::DineIn ? ($data['dining_table_id'] ?? null) : null;
        if ($type === OrderType::DineIn && ! $tableId) {
            throw new DomainException('Choose a table for a dine-in order.', 'TABLE_REQUIRED');
        }

        return DB::transaction(function () use ($restaurant, $user, $data, $items, $sendToKitchen, $type, $tableId): Order {
            Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->first();
            if ($tableId) {
                $table = DiningTable::query()->where('is_active', true)->find($tableId);
                if (! $table) {
                    throw new DomainException('That table does not exist.', 'TABLE_NOT_FOUND');
                }
                if (Order::query()->where('dining_table_id', $tableId)->where('status', Order::STATUS_OPEN)->exists()) {
                    throw new DomainException('Table '.$table->name.' already has an open order.', 'TABLE_BUSY');
                }
            }
            $today = now()->toDateString();
            $number = (int) Order::query()->whereDate('order_date', $today)->max('number') + 1;
            $order = Order::query()->create([
                'restaurant_id' => $restaurant->id,
                'order_date' => $today,
                'number' => $number,
                'type' => $type,
                'dining_table_id' => $tableId,
                'status' => Order::STATUS_OPEN,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'guests' => $data['guests'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            app(TokenQueue::class)->assign($order);
            if ($items !== []) {
                $this->addItems($order, $items);
            }
            if ($sendToKitchen) {
                $this->sendToKitchen($order, $user);
            }

            return $order->refresh();
        });
    }

    /** @param  list<array{menu_item_id: int, quantity: string|int|float, notes?: string|null}>  $items */
    public function addItems(Order $order, array $items): void
    {
        $this->assertOpen($order);
        DB::transaction(function () use ($order, $items): void {
            foreach ($items as $row) {
                $qty = Money::of($row['quantity']);
                if (! $qty->isPositive()) {
                    throw new DomainException('Quantity must be more than zero.', 'INVALID_QUANTITY');
                }
                $menu = MenuItem::query()->find($row['menu_item_id']);
                if (! $menu) {
                    throw new DomainException('That menu item does not exist.', 'ITEM_NOT_FOUND');
                }
                if (! $menu->is_available) {
                    throw new DomainException($menu->name.' is out of stock.', 'ITEM_UNAVAILABLE');
                }
                OrderItem::query()->create([
                    'restaurant_id' => $order->restaurant_id,
                    'order_id' => $order->id,
                    'menu_item_id' => $menu->id,
                    'name' => $menu->name,
                    'food_type' => $menu->food_type,
                    'station' => $menu->station,
                    'quantity' => (string) $qty->toScale(3),
                    'price' => (string) $menu->price,
                    'gst_rate' => (string) $menu->gst_rate,
                    'hsn' => $menu->hsn,
                    'notes' => $row['notes'] ?? null,
                    'status' => ItemStatus::New,
                ]);
            }
        });
    }

    /** Sends the lines not yet sent to the kitchen as one KOT. Returns null when nothing is new. */
    public function sendToKitchen(Order $order, User $user): ?Kot
    {
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $user): ?Kot {
            Restaurant::query()->whereKey($order->restaurant_id)->lockForUpdate()->first();
            $new = $order->items()->where('status', ItemStatus::New->value)->get();
            if ($new->isEmpty()) {
                return null;
            }
            $today = now()->toDateString();
            $kot = Kot::query()->create([
                'restaurant_id' => $order->restaurant_id,
                'order_id' => $order->id,
                'kot_date' => $today,
                'number' => (int) Kot::query()->whereDate('kot_date', $today)->max('number') + 1,
                'status' => ItemStatus::Pending->value,
                'created_by' => $user->id,
            ]);
            OrderItem::query()->whereIn('id', $new->pluck('id'))->update(['kot_id' => $kot->id, 'status' => ItemStatus::Pending->value]);

            return $kot;
        });
    }

    public function setItemStatus(OrderItem $item, ItemStatus $status): OrderItem
    {
        $allowed = [ItemStatus::Pending, ItemStatus::Preparing, ItemStatus::Ready, ItemStatus::Served];
        if (! in_array($status, $allowed, true) || $item->kot_id === null) {
            throw new DomainException('Send the item to the kitchen first.', 'NOT_SENT');
        }
        if ($item->status === ItemStatus::Cancelled) {
            throw new DomainException('This item was cancelled.', 'ITEM_CANCELLED');
        }
        $item->update(['status' => $status]);
        $this->refreshKotStatus($item->kot_id);

        return $item->refresh();
    }

    public function setKotStatus(Kot $kot, ItemStatus $status): Kot
    {
        $kot->items()->where('status', '!=', ItemStatus::Cancelled->value)->update(['status' => $status->value]);
        $this->refreshKotStatus($kot->id);

        return $kot->refresh();
    }

    public function cancelItem(OrderItem $item): void
    {
        $order = $item->order;
        $this->assertOpen($order);
        if ($item->status === ItemStatus::New) {
            $item->delete();

            return;
        }
        $item->update(['status' => ItemStatus::Cancelled]);
        if ($item->kot_id) {
            $this->refreshKotStatus($item->kot_id);
        }
    }

    public function cancelOrder(Order $order): void
    {
        $this->assertOpen($order);
        DB::transaction(function () use ($order): void {
            $order->items()->update(['status' => ItemStatus::Cancelled->value]);
            $order->kots()->update(['status' => ItemStatus::Cancelled->value]);
            $order->update(['status' => Order::STATUS_CANCELLED, 'closed_at' => now()]);
        });
    }

    /**
     * @param  array{discount_type?: string|null, discount_value?: string|int|float|null, service_charge?: bool|null, coupon_code?: string|null}  $options
     * @return array{item_total: string, discount_amount: string, coupon_discount: string, service_charge: string, taxable_value: string, cgst: string, sgst: string, round_off: string, grand_total: string, tax_breakup: list<array{rate: string, taxable: string, cgst: string, sgst: string}>, service_charge_percent: string, coupon_code: string|null, bill_discount: string}
     */
    public function preview(Order $order, array $options = []): array
    {
        return $this->totals($order, $options)[0];
    }

    /**
     * @param  array{discount_type?: string|null, discount_value?: string|int|float|null, service_charge?: bool|null, coupon_code?: string|null}  $options
     * @return array{0: array{item_total: string, discount_amount: string, coupon_discount: string, service_charge: string, taxable_value: string, cgst: string, sgst: string, round_off: string, grand_total: string, tax_breakup: list<array{rate: string, taxable: string, cgst: string, sgst: string}>, service_charge_percent: string, coupon_code: string|null, bill_discount: string}, 1: Coupon|null}
     */
    private function totals(Order $order, array $options): array
    {
        $restaurant = $order->restaurant()->firstOrFail();
        $lines = $order->activeItems()->get()->map(fn (OrderItem $i): array => [
            'price' => (string) $i->price, 'quantity' => (string) $i->quantity, 'gst_rate' => (string) $i->gst_rate,
        ])->values()->all();
        if ($lines === []) {
            throw new DomainException('Add at least one item before billing.', 'NO_ITEMS');
        }
        $itemTotal = BigDecimal::zero();
        foreach ($lines as $l) {
            $itemTotal = $itemTotal->plus(Money::round2(Money::of($l['price'])->multipliedBy(Money::of($l['quantity']))));
        }
        $coupon = $this->coupons->resolve($options['coupon_code'] ?? null, $itemTotal);
        $scPercent = ($options['service_charge'] ?? true) ? (string) $restaurant->service_charge_percent : '0';
        $type = $options['discount_type'] ?? null;
        $type = in_array($type, ['percent', 'amount'], true) ? $type : null;
        $totals = $this->calculator->calculate(
            $lines,
            $restaurant->prices_include_gst,
            $type,
            $type ? (string) ($options['discount_value'] ?? '0') : '0',
            $scPercent,
            (string) $restaurant->default_gst_rate,
            $coupon ? CouponService::terms($coupon) : null,
        );
        $totals['service_charge_percent'] = (string) Money::round2(Money::of($scPercent));
        $totals['coupon_code'] = $coupon?->code;
        $totals['bill_discount'] = Money::str(Money::of($totals['discount_amount'])->minus(Money::of($totals['coupon_discount'])));

        return [$totals, $coupon];
    }

    /**
     * Generates the GST invoice for an open order and closes it.
     *
     * @param  array{discount_type?: string|null, discount_value?: string|int|float|null, service_charge?: bool|null, coupon_code?: string|null, customer_name?: string|null, customer_phone?: string|null, customer_gstin?: string|null}  $options
     * @param  list<array{mode: string, amount?: string|int|float|null, reference?: string|null}>  $payments  empty = full amount in cash
     */
    public function bill(Order $order, User $user, array $options = [], array $payments = []): Invoice
    {
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $user, $options, $payments): Invoice {
            $restaurant = Restaurant::query()->whereKey($order->restaurant_id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);
            // Coupon limits are checked again here, under the restaurant lock, so two tills cannot overuse one code.
            [$t, $coupon] = $this->totals($order, $options);
            $grand = Money::of($t['grand_total']);

            if ($payments === []) {
                $payments = [['mode' => PaymentMode::Cash->value, 'amount' => (string) $grand]];
            }
            $paid = BigDecimal::zero();
            foreach ($payments as $i => $p) {
                if (! PaymentMode::tryFrom($p['mode'])) {
                    throw new DomainException('Unknown payment mode.', 'INVALID_PAYMENT');
                }
                if (count($payments) === 1 && ($p['amount'] ?? null) === null) {
                    $payments[$i]['amount'] = (string) $grand;
                }
                $paid = $paid->plus(Money::of($payments[$i]['amount'] ?? '0'));
            }
            if (! $paid->isEqualTo($grand)) {
                throw new DomainException('Payments ('.Money::str($paid).') must add up to the bill total ('.Money::str($grand).').', 'PAYMENT_MISMATCH');
            }

            [$fy, $seq] = $this->nextInvoiceNumber($restaurant, now());
            $type = $options['discount_type'] ?? null;
            $type = in_array($type, ['percent', 'amount'], true) ? $type : null;
            $invoice = Invoice::query()->create([
                'restaurant_id' => $restaurant->id,
                'order_id' => $order->id,
                'number' => $restaurant->invoice_prefix.'/'.str_replace('-', '', substr($fy, 2)).'/'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'fy' => $fy,
                'seq' => $seq,
                'invoice_date' => now(),
                'customer_name' => $options['customer_name'] ?? $order->customer_name,
                'customer_phone' => $options['customer_phone'] ?? $order->customer_phone,
                'customer_gstin' => $options['customer_gstin'] ?? null,
                'prices_include_gst' => $restaurant->prices_include_gst,
                'item_total' => $t['item_total'],
                'discount_type' => $type,
                'discount_value' => $type ? Money::str($options['discount_value'] ?? '0') : '0',
                'discount_amount' => $t['discount_amount'],
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'coupon_discount' => $t['coupon_discount'],
                'service_charge_percent' => $t['service_charge_percent'],
                'service_charge' => $t['service_charge'],
                'taxable_value' => $t['taxable_value'],
                'cgst' => $t['cgst'],
                'sgst' => $t['sgst'],
                'round_off' => $t['round_off'],
                'grand_total' => $t['grand_total'],
                'tax_breakup' => $t['tax_breakup'],
                'status' => Invoice::STATUS_PAID,
                'created_by' => $user->id,
            ]);
            foreach ($payments as $p) {
                if (Money::of($p['amount'] ?? '0')->isZero()) {
                    continue;
                }
                $invoice->payments()->create([
                    'restaurant_id' => $restaurant->id,
                    'mode' => $p['mode'],
                    'amount' => Money::str($p['amount'] ?? '0'),
                    'reference' => $p['reference'] ?? null,
                ]);
            }
            // Customer, loyalty points and feedback link (throws, and so rolls back the bill, if points cannot be used).
            app(CustomerLoyalty::class)->recordBill($restaurant, $invoice, $user);
            if ($order->token_status === TokenQueue::PREPARING) {
                // Token counters often bill first: lines not yet sent still go to the kitchen.
                $this->sendToKitchen($order, $user);
            }
            $order->items()->where('status', ItemStatus::New->value)->update(['status' => ItemStatus::Served->value]);
            $order->update(['status' => Order::STATUS_BILLED, 'closed_at' => now()]);

            return $invoice->refresh();
        });
    }

    /**
     * Merges other open orders (usually other tables) into $target: their items and KOTs move to $target, and they are
     * closed as "merged", which frees their tables. Bill $target as usual.
     *
     * @param  list<int>  $sourceIds
     */
    public function mergeOrders(Order $target, array $sourceIds): Order
    {
        $sourceIds = array_values(array_unique(array_map('intval', $sourceIds)));
        $sourceIds = array_values(array_filter($sourceIds, fn (int $id): bool => $id !== $target->id));
        if ($sourceIds === []) {
            throw new DomainException('Choose at least one other table to merge.', 'NOTHING_TO_MERGE');
        }
        $this->assertFeature($target, 'table_merge');

        return DB::transaction(function () use ($target, $sourceIds): Order {
            Restaurant::query()->whereKey($target->restaurant_id)->lockForUpdate()->first();
            $target = Order::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($target);
            $sources = Order::query()->whereIn('id', $sourceIds)->with('diningTable')->lockForUpdate()->get();
            if ($sources->count() !== count($sourceIds)) {
                throw new DomainException('One of those orders does not exist.', 'ORDER_NOT_FOUND');
            }
            $guests = $target->guests;
            $notes = [];
            foreach ($sources as $src) {
                if (! $src->isOpen()) {
                    throw new DomainException('Order '.$src->label().' is already closed.', 'ORDER_CLOSED');
                }
                if ($src->guests !== null) {
                    $guests = (int) $guests + $src->guests;
                }
                $notes[] = $src->label();
            }
            OrderItem::query()->whereIn('order_id', $sourceIds)->update(['order_id' => $target->id]);
            Kot::query()->whereIn('order_id', $sourceIds)->update(['order_id' => $target->id]);
            // QR orders that fed the merged tables now point at the order that took their items.
            SelfOrder::query()->whereIn('order_id', $sourceIds)->update(['order_id' => $target->id]);
            $first = $sources->first();
            $target->update([
                'guests' => $guests,
                'customer_name' => $target->customer_name ?? $first?->customer_name,
                'customer_phone' => $target->customer_phone ?? $first?->customer_phone,
                'notes' => trim(($target->notes ? $target->notes."\n" : '').'Merged: '.implode(', ', $notes)),
            ]);
            Order::query()->whereIn('id', $sourceIds)->update([
                'status' => Order::STATUS_MERGED, 'merged_into_order_id' => $target->id, 'closed_at' => now(),
            ]);

            return $target->refresh();
        });
    }

    /** Moves an open dine-in order to another free table. */
    public function moveTable(Order $order, int $tableId): Order
    {
        $this->assertFeature($order, 'table_merge');

        return DB::transaction(function () use ($order, $tableId): Order {
            Restaurant::query()->whereKey($order->restaurant_id)->lockForUpdate()->first();
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);
            if ($order->type !== OrderType::DineIn) {
                throw new DomainException('Only dine-in orders sit at a table.', 'NOT_DINE_IN');
            }
            if ($order->dining_table_id === $tableId) {
                throw new DomainException('The order is already at that table.', 'SAME_TABLE');
            }
            $table = DiningTable::query()->where('is_active', true)->find($tableId);
            if (! $table) {
                throw new DomainException('That table does not exist.', 'TABLE_NOT_FOUND');
            }
            if (Order::query()->where('dining_table_id', $tableId)->where('status', Order::STATUS_OPEN)->exists()) {
                throw new DomainException('Table '.$table->name.' already has an open order. Merge the tables instead.', 'TABLE_BUSY');
            }
            $order->update(['dining_table_id' => $table->id]);

            return $order->refresh();
        });
    }

    /** Indian financial year (April to March), e.g. "2026-27". */
    public static function financialYear(CarbonInterface $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    /** @return array{0: string, 1: int} Caller must hold the restaurant row lock. */
    private function nextInvoiceNumber(Restaurant $restaurant, CarbonInterface $date): array
    {
        $fy = self::financialYear($date);
        $seq = $restaurant->invoice_fy === $fy ? $restaurant->invoice_seq + 1 : 1;
        Restaurant::query()->whereKey($restaurant->id)->update(['invoice_fy' => $fy, 'invoice_seq' => $seq]);

        return [$fy, $seq];
    }

    private function refreshKotStatus(int $kotId): void
    {
        $kot = Kot::query()->find($kotId);
        if (! $kot) {
            return;
        }
        $statuses = $kot->items()->pluck('status')->map(fn ($s) => $s instanceof ItemStatus ? $s : ItemStatus::from((string) $s))
            ->reject(fn (ItemStatus $s) => $s === ItemStatus::Cancelled);
        if ($statuses->isEmpty()) {
            $kot->update(['status' => ItemStatus::Cancelled->value]);
            app(TokenQueue::class)->syncFromKitchen($kot->order_id);

            return;
        }
        $order = [ItemStatus::Pending, ItemStatus::Preparing, ItemStatus::Ready, ItemStatus::Served];
        foreach ($order as $s) {
            if ($statuses->contains($s)) {
                $kot->update(['status' => $s->value]);
                break;
            }
        }
        app(TokenQueue::class)->syncFromKitchen($kot->order_id);
    }

    private function assertOpen(Order $order): void
    {
        if (! $order->isOpen()) {
            throw new DomainException('This order is already closed.', 'ORDER_CLOSED');
        }
    }

    /** The platform admin can switch features off per restaurant (App\Support\Features). */
    private function assertFeature(Order $order, string $feature): void
    {
        $restaurant = Restaurant::query()->find($order->restaurant_id);
        if ($restaurant !== null && ! $restaurant->hasFeature($feature)) {
            throw new DomainException('This feature is switched off for your restaurant.', 'FEATURE_OFF');
        }
    }
}
