<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Restaurant;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Support;

/** @param  array<string, mixed>  $attrs */
function coupon(Restaurant $r, array $attrs = []): Coupon
{
    return Coupon::query()->create(['restaurant_id' => $r->id, 'code' => 'DOSA10', 'type' => 'percent', 'value' => '10', ...$attrs]);
}

/** Opens a takeaway order with one Paneer Tikka (200) and one Naan (150) = 350. */
function openOrder(object $test, array $d): array
{
    return $test->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [
        ['menu_item_id' => $d['items'][0]->id, 'quantity' => 1], ['menu_item_id' => $d['items'][1]->id, 'quantity' => 1],
    ]])->assertCreated()->json('data');
}

it('applies a coupon on preview and bill and records it on the invoice', function () {
    $d = Support::restaurant();
    coupon($d['restaurant'], ['type' => 'percent', 'value' => '20', 'max_discount' => '50']);
    Sanctum::actingAs($d['owner']);
    $o = openOrder($this, $d);

    // 350: 20% = 70, capped at 50. Taxable 300, 5% GST = 15, total 315.
    $this->postJson('/api/v1/orders/'.$o['id'].'/preview-bill', ['coupon_code' => ' dosa10 '])
        ->assertOk()->assertJsonPath('data.coupon_discount', '50.00')->assertJsonPath('data.coupon_code', 'DOSA10')
        ->assertJsonPath('data.grand_total', '315.00');

    $inv = $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['coupon_code' => 'DOSA10'])->assertCreated()->json('data');
    expect($inv['coupon_code'])->toBe('DOSA10')->and($inv['coupon_discount'])->toBe('50.00')
        ->and($inv['discount_amount'])->toBe('50.00')->and($inv['grand_total'])->toBe('315.00');

    $this->get($inv['print_url'])->assertOk()->assertSee('Coupon DOSA10')->assertSee('-50.00');
    // Reports count coupon money as discount given.
    $this->getJson('/api/v1/reports/summary')->assertJsonPath('data.net_sales', '315.00');
});

it('stacks a coupon on a bill discount', function () {
    $d = Support::restaurant();
    coupon($d['restaurant'], ['type' => 'flat', 'value' => '50']);
    Sanctum::actingAs($d['owner']);
    $o = openOrder($this, $d);

    // 350 - 35 (10%) - 50 = 265; 5% = 13.25; 278.25 rounds to 278.
    $inv = $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['discount_type' => 'percent', 'discount_value' => 10, 'coupon_code' => 'DOSA10'])
        ->assertCreated()->json('data');
    expect($inv['discount_amount'])->toBe('85.00')->and($inv['coupon_discount'])->toBe('50.00')->and($inv['grand_total'])->toBe('278.00');
});

it('refuses coupons that cannot be used', function (array $attrs, string $code) {
    $d = Support::restaurant();
    coupon($d['restaurant'], $attrs);
    Sanctum::actingAs($d['owner']);
    $o = openOrder($this, $d);

    $this->postJson('/api/v1/orders/'.$o['id'].'/preview-bill', ['coupon_code' => 'DOSA10'])->assertStatus(422)->assertJsonPath('code', $code);
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['coupon_code' => 'DOSA10'])->assertStatus(422)->assertJsonPath('code', $code);
    expect(Invoice::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'switched off' => [['is_active' => false], 'COUPON_INACTIVE'],
    // Closures, so the dates use the app's time zone at run time (datasets load before the app boots).
    'expired' => [fn () => ['valid_until' => now()->subDay()->toDateString()], 'COUPON_EXPIRED'],
    'not started' => [fn () => ['valid_from' => now()->addDay()->toDateString()], 'COUPON_NOT_STARTED'],
    'bill too small' => [['min_bill' => '500'], 'COUPON_MIN_BILL'],
]);

it('says when a code does not exist', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    $o = openOrder($this, $d);

    $this->postJson('/api/v1/orders/'.$o['id'].'/preview-bill', ['coupon_code' => 'NOPE'])->assertStatus(422)->assertJsonPath('code', 'COUPON_NOT_FOUND');
});

it('stops a coupon after its usage limit, and a cancelled bill gives the use back', function () {
    $d = Support::restaurant();
    coupon($d['restaurant'], ['usage_limit' => 1]);
    Sanctum::actingAs($d['owner']);
    $first = openOrder($this, $d);
    $second = openOrder($this, $d);

    $inv = $this->postJson('/api/v1/orders/'.$first['id'].'/bill', ['coupon_code' => 'DOSA10'])->assertCreated()->json('data');
    $this->postJson('/api/v1/orders/'.$second['id'].'/bill', ['coupon_code' => 'DOSA10'])->assertStatus(422)->assertJsonPath('code', 'COUPON_USED_UP');

    Invoice::query()->withoutGlobalScopes()->whereKey($inv['id'])->update(['status' => Invoice::STATUS_CANCELLED]);
    $this->postJson('/api/v1/orders/'.$second['id'].'/bill', ['coupon_code' => 'DOSA10'])->assertCreated();
});

it('lists only coupons that are on and valid today', function () {
    $d = Support::restaurant();
    coupon($d['restaurant'], ['code' => 'LIVE']);
    coupon($d['restaurant'], ['code' => 'OFF', 'is_active' => false]);
    coupon($d['restaurant'], ['code' => 'OLD', 'valid_until' => now()->subDay()->toDateString()]);
    $waiter = Support::staff($d['restaurant'], UserRole::Waiter, 'waiter@test.local');
    Sanctum::actingAs($waiter);

    $this->getJson('/api/v1/coupons')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'LIVE')->assertJsonPath('data.0.summary', '10% off');
});

it('keeps coupons apart between restaurants (tenant isolation)', function () {
    $a = Support::restaurant('Alpha');
    $b = Support::restaurant('Beta');
    coupon($a['restaurant'], ['code' => 'ALPHA20']);

    Sanctum::actingAs($b['owner']);
    $this->getJson('/api/v1/coupons')->assertJsonCount(0, 'data');
    $o = openOrder($this, $b);
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['coupon_code' => 'ALPHA20'])->assertStatus(422)->assertJsonPath('code', 'COUPON_NOT_FOUND');

    // Same code can exist in both restaurants.
    coupon($b['restaurant'], ['code' => 'ALPHA20', 'type' => 'flat', 'value' => '10']);
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['coupon_code' => 'ALPHA20'])->assertCreated()->assertJsonPath('data.coupon_discount', '10.00');
});
