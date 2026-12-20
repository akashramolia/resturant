<?php

declare(strict_types=1);

use App\Domain\OrderService;
use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\Restaurant;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Support;

it('signs in with email and password', function () {
    Support::restaurant();

    $this->postJson('/api/v1/auth/login', ['email' => 'testdiner@test.local', 'password' => 'password'])
        ->assertOk()->assertJsonStructure(['token', 'user' => ['role'], 'restaurant' => ['name']]);

    $this->postJson('/api/v1/auth/login', ['email' => 'testdiner@test.local', 'password' => 'wrong'])->assertStatus(422);
});

it('blocks sign-in for a suspended restaurant', function () {
    $d = Support::restaurant();
    $d['restaurant']->update(['status' => Restaurant::STATUS_SUSPENDED]);

    $this->postJson('/api/v1/auth/login', ['email' => 'testdiner@test.local', 'password' => 'password'])->assertStatus(403);
});

it('runs an order from table to KOT to GST bill', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    [$tikka, $naan] = $d['items'];

    $order = $this->postJson('/api/v1/orders', [
        'type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id, 'send_to_kitchen' => true,
        'items' => [['menu_item_id' => $tikka->id, 'quantity' => 2], ['menu_item_id' => $naan->id, 'quantity' => 1]],
    ])->assertCreated()->json('data');

    expect($order['item_total'])->toBe('550.00')->and($order['unsent_count'])->toBe(0);

    // Table is now busy.
    $this->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id])
        ->assertStatus(422)->assertJsonPath('code', 'TABLE_BUSY');
    $this->getJson('/api/v1/tables')->assertJsonPath('data.0.status', 'occupied');

    $kots = $this->getJson('/api/v1/kitchen/kots')->assertOk()->json('data');
    expect($kots)->toHaveCount(1)->and($kots[0]['items'])->toHaveCount(2);
    $this->postJson('/api/v1/kitchen/kots/'.$kots[0]['id'].'/status', ['status' => 'ready'])->assertJsonPath('data.status', 'ready');

    $this->postJson('/api/v1/orders/'.$order['id'].'/preview-bill', ['discount_type' => 'percent', 'discount_value' => 10])
        ->assertJsonPath('data.grand_total', '520.00');

    $inv = $this->postJson('/api/v1/orders/'.$order['id'].'/bill', [
        'discount_type' => 'percent', 'discount_value' => 10, 'payments' => [['mode' => 'upi']],
    ])->assertCreated()->json('data');

    expect($inv['number'])->toBe('TD/'.str_replace('-', '', substr(OrderService::financialYear(now()), 2)).'/0001')
        ->and($inv['cgst'])->toBe('12.38')->and($inv['sgst'])->toBe('12.37')
        ->and($inv['grand_total'])->toBe('520.00')->and($inv['payments'][0]['mode'])->toBe('upi');

    // Closed order cannot be billed again; table is free.
    $this->postJson('/api/v1/orders/'.$order['id'].'/bill', [])->assertStatus(422)->assertJsonPath('code', 'ORDER_CLOSED');
    $this->getJson('/api/v1/tables')->assertJsonPath('data.0.status', 'free');

    $this->getJson('/api/v1/reports/summary')->assertJsonPath('data.bills', 1)->assertJsonPath('data.net_sales', '520.00');
    $this->get($inv['print_url'])->assertOk()->assertSee('TAX INVOICE')->assertSee('520');
});

it('requires split payments to add up to the bill', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    $order = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]])->json('data');

    $this->postJson('/api/v1/orders/'.$order['id'].'/bill', ['payments' => [['mode' => 'cash', 'amount' => 100], ['mode' => 'card', 'amount' => 10]]])
        ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_MISMATCH');
    // 150 + 5% = 157.50 -> 158.
    $this->postJson('/api/v1/orders/'.$order['id'].'/bill', ['payments' => [['mode' => 'cash', 'amount' => 100], ['mode' => 'card', 'amount' => 58]]])
        ->assertCreated()->assertJsonPath('data.grand_total', '158.00');
});

it('numbers bills in sequence per restaurant', function () {
    $a = Support::restaurant('Alpha');
    $b = Support::restaurant('Beta');
    foreach ([$a, $a, $b] as $d) {
        Sanctum::actingAs($d['owner']);
        $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])->json('data');
        $this->postJson('/api/v1/orders/'.$o['id'].'/bill', [])->assertCreated();
    }
    expect(Invoice::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $a['restaurant']->id)->orderBy('seq')->pluck('seq')->all())->toBe([1, 2])
        ->and(Invoice::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $b['restaurant']->id)->pluck('seq')->all())->toBe([1]);
});

it('keeps restaurants apart (tenant isolation)', function () {
    $a = Support::restaurant('Alpha');
    $b = Support::restaurant('Beta');
    Sanctum::actingAs($a['owner']);
    $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $a['items'][0]->id, 'quantity' => 1]]])->json('data');

    Sanctum::actingAs($b['owner']);
    $this->getJson('/api/v1/orders/'.$o['id'])->assertNotFound();
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', [])->assertNotFound();
    $this->getJson('/api/v1/orders')->assertJsonCount(0, 'data');
    // Beta cannot order Alpha's menu item.
    $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $a['items'][0]->id, 'quantity' => 1]]])
        ->assertStatus(422)->assertJsonPath('code', 'ITEM_NOT_FOUND');
    expect(collect($this->getJson('/api/v1/menu')->json('data.0.items'))->pluck('id')->all())
        ->toBe(collect($b['items'])->sortBy('name')->pluck('id')->values()->all());
});

it('limits what each role can do', function () {
    $d = Support::restaurant();
    $waiter = Support::staff($d['restaurant'], UserRole::Waiter, 'waiter@test.local');
    $kitchen = Support::staff($d['restaurant'], UserRole::Kitchen, 'kitchen@test.local');

    Sanctum::actingAs($waiter);
    $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated()->json('data');
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', [])->assertForbidden();
    $this->getJson('/api/v1/reports/summary')->assertForbidden();

    Sanctum::actingAs($kitchen);
    $this->postJson('/api/v1/orders', ['type' => 'takeaway'])->assertForbidden();
});

it('marks out-of-stock items and refuses to order them', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    $this->patchJson('/api/v1/menu/items/'.$d['items'][0]->id.'/availability', ['is_available' => false])->assertJsonPath('data.is_available', false);
    $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertStatus(422)->assertJsonPath('code', 'ITEM_UNAVAILABLE');
});
