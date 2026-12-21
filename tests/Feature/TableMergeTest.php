<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\Kot;
use App\Models\Order;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Support;

/** @param  list<array{menu_item_id: int, quantity: int}>  $items */
function tableOrder(object $test, int $tableId, array $items, bool $kot = true): array
{
    return $test->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $tableId, 'guests' => 2, 'send_to_kitchen' => $kot, 'items' => $items])
        ->assertCreated()->json('data');
}

it('merges two tables into one order and one bill', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    [$t1, $t2] = $d['tables'];
    $a = tableOrder($this, $t1->id, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]);
    $b = tableOrder($this, $t2->id, [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]);

    $merged = $this->postJson('/api/v1/orders/'.$a['id'].'/merge', ['order_ids' => [$b['id']]])->assertOk()->json('data');
    expect($merged['item_total'])->toBe('350.00')->and($merged['item_count'])->toBe(2)->and($merged['guests'])->toBe(4)
        ->and($merged['notes'])->toContain('Merged: #2 · Table T2');

    $this->getJson('/api/v1/orders/'.$b['id'])->assertJsonPath('data.status', 'merged')->assertJsonPath('data.merged_into_order_id', $a['id']);
    // T2 is free again, both KOTs now belong to the merged order.
    $this->getJson('/api/v1/tables')->assertJsonPath('data.0.status', 'occupied')->assertJsonPath('data.1.status', 'free');
    expect(Kot::query()->withoutGlobalScopes()->where('order_id', $a['id'])->count())->toBe(2);
    $this->getJson('/api/v1/kitchen/kots')->assertJsonPath('data.1.order.table', 'T1');

    // 350 + 5% = 367.50 rounds to 368.
    $this->postJson('/api/v1/orders/'.$a['id'].'/bill', [])->assertCreated()->assertJsonPath('data.grand_total', '368.00');
    $this->postJson('/api/v1/orders/'.$b['id'].'/bill', [])->assertStatus(422)->assertJsonPath('code', 'ORDER_CLOSED');
    $this->getJson('/api/v1/orders?status=merged')->assertJsonCount(1, 'data');
});

it('refuses merges that make no sense', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);
    $a = tableOrder($this, $d['tables'][0]->id, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]);
    $b = tableOrder($this, $d['tables'][1]->id, [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]);

    $this->postJson('/api/v1/orders/'.$a['id'].'/merge', ['order_ids' => [$a['id']]])->assertStatus(422)->assertJsonPath('code', 'NOTHING_TO_MERGE');
    $this->postJson('/api/v1/orders/'.$b['id'].'/bill', [])->assertCreated();
    $this->postJson('/api/v1/orders/'.$a['id'].'/merge', ['order_ids' => [$b['id']]])->assertStatus(422)->assertJsonPath('code', 'ORDER_CLOSED');
    $this->postJson('/api/v1/orders/'.$b['id'].'/merge', ['order_ids' => [$a['id']]])->assertStatus(422)->assertJsonPath('code', 'ORDER_CLOSED');
    expect(Order::query()->withoutGlobalScopes()->find($a['id'])?->status)->toBe('open');
});

it('moves an order to a free table, not to a busy one', function () {
    $d = Support::restaurant();
    $t3 = DiningTable::query()->create(['restaurant_id' => $d['restaurant']->id, 'name' => 'T3']);
    $waiter = Support::staff($d['restaurant'], UserRole::Waiter, 'waiter@test.local');
    Sanctum::actingAs($waiter);
    $a = tableOrder($this, $d['tables'][0]->id, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]], false);
    tableOrder($this, $d['tables'][1]->id, [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]], false);

    $this->postJson('/api/v1/orders/'.$a['id'].'/move', ['dining_table_id' => $d['tables'][1]->id])->assertStatus(422)->assertJsonPath('code', 'TABLE_BUSY');
    $this->postJson('/api/v1/orders/'.$a['id'].'/move', ['dining_table_id' => $t3->id])->assertOk()->assertJsonPath('data.table.name', 'T3');
    $this->getJson('/api/v1/tables')->assertJsonPath('data.0.status', 'free');

    $take = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]])->json('data');
    $this->postJson('/api/v1/orders/'.$take['id'].'/move', ['dining_table_id' => $d['tables'][0]->id])->assertStatus(422)->assertJsonPath('code', 'NOT_DINE_IN');
});

it('lets only order-taking roles merge or move', function () {
    $d = Support::restaurant();
    $kitchen = Support::staff($d['restaurant'], UserRole::Kitchen, 'kitchen@test.local');
    Sanctum::actingAs($d['owner']);
    $a = tableOrder($this, $d['tables'][0]->id, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]);
    $b = tableOrder($this, $d['tables'][1]->id, [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]);

    Sanctum::actingAs($kitchen);
    $this->postJson('/api/v1/orders/'.$a['id'].'/merge', ['order_ids' => [$b['id']]])->assertForbidden();
    $this->postJson('/api/v1/orders/'.$a['id'].'/move', ['dining_table_id' => $d['tables'][1]->id])->assertForbidden();
});

it('cannot merge or move across restaurants (tenant isolation)', function () {
    $a = Support::restaurant('Alpha');
    $b = Support::restaurant('Beta');
    Sanctum::actingAs($a['owner']);
    $alphaOrder = tableOrder($this, $a['tables'][0]->id, [['menu_item_id' => $a['items'][0]->id, 'quantity' => 1]]);

    Sanctum::actingAs($b['owner']);
    $betaOrder = tableOrder($this, $b['tables'][0]->id, [['menu_item_id' => $b['items'][0]->id, 'quantity' => 1]]);
    $this->postJson('/api/v1/orders/'.$betaOrder['id'].'/merge', ['order_ids' => [$alphaOrder['id']]])->assertStatus(422)->assertJsonPath('code', 'ORDER_NOT_FOUND');
    $this->postJson('/api/v1/orders/'.$alphaOrder['id'].'/merge', ['order_ids' => [$betaOrder['id']]])->assertNotFound();
    $this->postJson('/api/v1/orders/'.$betaOrder['id'].'/move', ['dining_table_id' => $a['tables'][1]->id])->assertStatus(422)->assertJsonPath('code', 'TABLE_NOT_FOUND');

    expect(Order::query()->withoutGlobalScopes()->find($alphaOrder['id'])?->status)->toBe('open');
});
