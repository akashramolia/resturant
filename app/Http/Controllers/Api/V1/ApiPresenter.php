<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\CustomerLoyalty;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Kot;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Models\SelfOrderItem;
use App\Models\User;
use App\Support\Features;
use App\Support\Money;
use Illuminate\Support\Facades\URL;

/** JSON shapes for the app. Money is always a string with 2 decimals. */
final class ApiPresenter
{
    /** @return array<string, mixed> */
    public static function user(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'mobile' => $u->mobile, 'role' => $u->role?->value];
    }

    /** @return array<string, mixed> */
    public static function restaurant(Restaurant $r): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'gstin' => $r->gstin, 'phone' => $r->phone, 'address' => $r->address,
            'city' => $r->city, 'state' => $r->state, 'prices_include_gst' => $r->prices_include_gst,
            'default_gst_rate' => Money::str($r->default_gst_rate), 'service_charge_percent' => Money::str($r->service_charge_percent),
            'bill_footer' => $r->bill_footer,
            'loyalty' => [
                'enabled' => $r->loyalty_enabled, 'points_per_100' => Money::str($r->loyalty_points_per_100),
                'point_value' => Money::str($r->loyalty_point_value), 'min_redeem' => $r->loyalty_min_redeem,
            ],
            'feedback_enabled' => $r->feedback_enabled,
            'token_enabled' => $r->token_enabled,
            // The platform admin's switches: the app hides the menus of a feature that is false.
            'features' => array_combine(Features::keys(), array_map(fn (string $k): bool => $r->hasFeature($k), Features::keys())),
        ];
    }

    /** @return array<string, mixed> */
    public static function customer(Customer $c, Restaurant $r): array
    {
        return [
            'id' => $c->id, 'phone' => $c->phone, 'name' => $c->name, 'email' => $c->email,
            'birthday' => $c->birthday?->toDateString(), 'anniversary' => $c->anniversary?->toDateString(),
            'notes' => $c->notes, 'sms_opt_in' => $c->sms_opt_in, 'visits' => $c->visits,
            'total_spent' => Money::str($c->total_spent), 'points_balance' => $c->points_balance,
            'redeemable_value' => app(CustomerLoyalty::class)->redeemableValue($r, $c),
            'last_visit_at' => $c->last_visit_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function menuItem(MenuItem $m): array
    {
        return [
            'id' => $m->id, 'category_id' => $m->menu_category_id, 'name' => $m->name, 'short_code' => $m->short_code,
            'description' => $m->description, 'food_type' => $m->food_type, 'price' => Money::str($m->price),
            'gst_rate' => Money::str($m->gst_rate), 'is_available' => $m->is_available,
        ];
    }

    /** @return array<string, mixed> */
    public static function table(DiningTable $t): array
    {
        $o = $t->openOrder;

        return [
            'id' => $t->id, 'name' => $t->name, 'area' => $t->area, 'seats' => $t->seats,
            'status' => $o ? 'occupied' : 'free',
            'open_order' => $o ? ['id' => $o->id, 'number' => $o->number, 'amount' => (string) $o->itemTotal(), 'since' => $o->created_at?->toIso8601String()] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function item(OrderItem $i): array
    {
        return [
            'id' => $i->id, 'menu_item_id' => $i->menu_item_id, 'name' => $i->name, 'food_type' => $i->food_type,
            'quantity' => $i->qtyLabel(), 'price' => Money::str($i->price), 'gst_rate' => Money::str($i->gst_rate),
            'amount' => Money::str(Money::of($i->price)->multipliedBy(Money::of($i->quantity))),
            'notes' => $i->notes, 'status' => $i->status->value, 'kot_id' => $i->kot_id,
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Order $o, bool $withItems = true): array
    {
        $o->loadMissing(['diningTable', 'activeItems', 'invoice']);
        $out = [
            'id' => $o->id, 'number' => $o->number, 'date' => $o->order_date->toDateString(), 'type' => $o->type?->value,
            'table' => $o->diningTable ? ['id' => $o->diningTable->id, 'name' => $o->diningTable->name] : null,
            'status' => $o->status, 'merged_into_order_id' => $o->merged_into_order_id, 'customer_name' => $o->customer_name, 'customer_phone' => $o->customer_phone,
            'guests' => $o->guests, 'notes' => $o->notes, 'item_total' => (string) $o->itemTotal(),
            'item_count' => $o->activeItems->count(),
            'unsent_count' => $o->activeItems->where('status.value', 'new')->count(),
            'invoice_id' => $o->invoice?->id, 'created_at' => $o->created_at?->toIso8601String(),
            'token_number' => $o->token_number, 'token_status' => $o->token_status,
        ];
        if ($withItems) {
            $out['items'] = $o->items()->orderBy('id')->get()->map(fn (OrderItem $i) => self::item($i))->all();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function token(Order $o): array
    {
        return [
            'order_id' => $o->id, 'order_number' => $o->number, 'token_number' => $o->token_number, 'status' => $o->token_status,
            'type' => $o->type?->value, 'order_status' => $o->status, 'customer_name' => $o->customer_name,
            'created_at' => $o->created_at?->toIso8601String(), 'ready_at' => $o->token_ready_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function coupon(Coupon $c): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'description' => $c->description, 'summary' => $c->summary(),
            'type' => $c->type, 'value' => Money::str($c->value),
            'max_discount' => $c->max_discount !== null ? Money::str($c->max_discount) : null,
            'min_bill' => Money::str($c->min_bill), 'valid_until' => $c->valid_until?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function kot(Kot $k): array
    {
        $k->loadMissing(['order.diningTable', 'items']);

        return [
            'id' => $k->id, 'number' => $k->number, 'status' => $k->status, 'created_at' => $k->created_at?->toIso8601String(),
            'order' => ['id' => $k->order->id, 'number' => $k->order->number, 'type' => $k->order->type?->value, 'table' => $k->order->diningTable?->name, 'token_number' => $k->order->token_number],
            'items' => $k->items->map(fn (OrderItem $i) => self::item($i))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $inv): array
    {
        $inv->loadMissing(['payments', 'order.diningTable', 'order.activeItems', 'customer', 'feedback', 'loyaltyTransactions']);

        return [
            'id' => $inv->id, 'number' => $inv->number, 'date' => $inv->invoice_date->toIso8601String(), 'status' => $inv->status,
            'order' => ['id' => $inv->order->id, 'number' => $inv->order->number, 'type' => $inv->order->type?->value, 'table' => $inv->order->diningTable?->name, 'token_number' => $inv->order->token_number],
            'customer_name' => $inv->customer_name, 'customer_phone' => $inv->customer_phone, 'customer_gstin' => $inv->customer_gstin,
            'item_total' => Money::str($inv->item_total), 'discount_amount' => Money::str($inv->discount_amount),
            'coupon_code' => $inv->coupon_code, 'coupon_discount' => Money::str($inv->coupon_discount),
            'service_charge' => Money::str($inv->service_charge), 'taxable_value' => Money::str($inv->taxable_value),
            'cgst' => Money::str($inv->cgst), 'sgst' => Money::str($inv->sgst), 'round_off' => Money::str($inv->round_off),
            'grand_total' => Money::str($inv->grand_total), 'tax_breakup' => $inv->tax_breakup ?? [],
            'payments' => $inv->payments->map(fn ($p) => ['mode' => $p->mode, 'amount' => Money::str($p->amount), 'reference' => $p->reference])->all(),
            'items' => $inv->order->activeItems->map(fn (OrderItem $i) => self::item($i))->values()->all(),
            'print_url' => URL::temporarySignedRoute('invoice.print', now()->addDays(7), ['invoice' => $inv->id]),
            'customer' => $inv->customer ? ['id' => $inv->customer->id, 'name' => $inv->customer->name, 'phone' => $inv->customer->phone] : null,
            'loyalty' => $inv->customer ? [
                'earned' => (int) $inv->loyaltyTransactions->where('type', 'earn')->sum('points'),
                'redeemed' => -(int) $inv->loyaltyTransactions->where('type', 'redeem')->sum('points'),
                'balance' => $inv->customer->points_balance,
            ] : null,
            'feedback_url' => $inv->feedback?->url(),
        ];
    }

    /** @return array<string, mixed> */
    public static function selfOrder(SelfOrder $s): array
    {
        $s->loadMissing(['diningTable', 'items']);

        return [
            'id' => $s->id, 'code' => $s->code(), 'source' => $s->source, 'status' => $s->status,
            'table' => $s->diningTable ? ['id' => $s->diningTable->id, 'name' => $s->diningTable->name] : null,
            'customer_name' => $s->customer_name, 'customer_phone' => $s->customer_phone, 'notes' => $s->notes,
            'total' => (string) $s->itemTotal(), 'order_id' => $s->order_id, 'reject_reason' => $s->reject_reason,
            'created_at' => $s->created_at?->toIso8601String(),
            'items' => $s->items->map(fn (SelfOrderItem $i): array => [
                'name' => $i->name, 'food_type' => $i->food_type, 'quantity' => $i->qtyLabel(),
                'price' => Money::str($i->price), 'notes' => $i->notes,
            ])->values()->all(),
        ];
    }
}
