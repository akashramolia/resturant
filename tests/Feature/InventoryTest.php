<?php

declare(strict_types=1);

use App\Domain\DomainException;
use App\Domain\InventoryService;
use App\Domain\OrderService;
use App\Enums\UserRole;
use App\Filament\App\Resources\InventoryItems\Pages\ManageInventoryItems;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\StockMovement;
use App\Support\CurrentRestaurant;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Support;

/** Sets up a restaurant with two raw materials and a recipe for Paneer Tikka (0.15 kg paneer, 0.02 l oil). */
function inventoryKitchen(string $name = 'Test Diner'): array
{
    $d = Support::restaurant($name);
    app(CurrentRestaurant::class)->set($d['restaurant']->id);
    $inv = app(InventoryService::class);
    $paneer = $inv->createItem(['name' => 'Paneer', 'unit' => 'kg', 'opening_stock' => '2', 'low_stock_level' => '1', 'cost_price' => '400'], $d['owner']);
    $oil = $inv->createItem(['name' => 'Oil', 'unit' => 'l', 'opening_stock' => '5', 'cost_price' => '150'], $d['owner']);
    $inv->setRecipe($d['items'][0], [
        ['inventory_item_id' => $paneer->id, 'quantity' => '0.15'],
        ['inventory_item_id' => $oil->id, 'quantity' => '0.02'],
    ]);

    return [...$d, 'paneer' => $paneer, 'oil' => $oil];
}

function billTakeaway(array $d, array $items): Invoice
{
    $orders = app(OrderService::class);
    $order = $orders->create($d['restaurant'], $d['owner'], ['type' => 'takeaway'], $items);

    return $orders->bill($order, $d['owner']);
}

function ledgerTotal(InventoryItem $item): BigDecimal
{
    return StockMovement::query()->where('inventory_item_id', $item->id)->get()
        ->reduce(fn (BigDecimal $c, StockMovement $m) => $c->plus(Money::of($m->quantity)), BigDecimal::zero());
}

it('takes recipe quantities out of stock when a bill is settled', function () {
    $d = inventoryKitchen();
    [$tikka, $naan] = $d['items'];

    $invoice = billTakeaway($d, [['menu_item_id' => $tikka->id, 'quantity' => 3], ['menu_item_id' => $naan->id, 'quantity' => 2]]);

    // 2 - 3 x 0.15 = 1.55 kg paneer, 5 - 3 x 0.02 = 4.94 l oil. Naan has no recipe.
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.550')
        ->and((string) $d['oil']->refresh()->current_stock)->toBe('4.940')
        ->and(StockMovement::query()->where('invoice_id', $invoice->id)->where('type', StockMovement::SALE)->count())->toBe(2);

    // Running it again does not deduct twice.
    app(InventoryService::class)->deductForInvoice($invoice);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.550');
});

it('leaves out cancelled items and does not deduct an unbilled order', function () {
    $d = inventoryKitchen();
    $orders = app(OrderService::class);
    $order = $orders->create($d['restaurant'], $d['owner'], ['type' => 'takeaway'], [['menu_item_id' => $d['items'][0]->id, 'quantity' => 2]], true);
    $orders->addItems($order, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]);
    $orders->sendToKitchen($order, $d['owner']);

    expect((string) $d['paneer']->refresh()->current_stock)->toBe('2.000');

    $orders->cancelItem($order->items()->latest('id')->firstOrFail());
    $orders->bill(Order::query()->findOrFail($order->id), $d['owner']);

    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.700');
});

it('puts stock back when a bill is cancelled', function () {
    $d = inventoryKitchen();
    $invoice = billTakeaway($d, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 4]]);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.400');

    $invoice->update(['status' => Invoice::STATUS_CANCELLED]);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('2.000');

    // Saving again does not restore twice.
    $invoice->update(['customer_name' => 'Ravi']);
    app(InventoryService::class)->restoreForInvoice($invoice);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('2.000');
});

it('never blocks a bill when stock runs out', function () {
    $d = inventoryKitchen();
    billTakeaway($d, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 20]]);

    expect((string) $d['paneer']->refresh()->current_stock)->toBe('-1.000')
        ->and(app(InventoryService::class)->lowStock()->pluck('name')->all())->toBe(['Paneer']);
});

it('adds purchases to stock, updates cost and can cancel them', function () {
    $d = inventoryKitchen();
    $inv = app(InventoryService::class);

    $purchase = $inv->recordPurchase(['supplier_name' => 'Rajkot Dairy', 'bill_number' => 'RD-12'], [
        ['inventory_item_id' => $d['paneer']->id, 'quantity' => '3.5', 'unit_price' => '380'],
        ['inventory_item_id' => $d['oil']->id, 'quantity' => '2', 'unit_price' => '160.50'],
    ], $d['owner']);

    expect((string) $purchase->total)->toBe('1651.00')
        ->and($purchase->supplier?->name)->toBe('Rajkot Dairy')
        ->and((string) $d['paneer']->refresh()->current_stock)->toBe('5.500')
        ->and((string) $d['paneer']->cost_price)->toBe('380.00')
        ->and((string) $d['oil']->refresh()->current_stock)->toBe('7.000');

    $inv->cancelPurchase($purchase, $d['owner']);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('2.000')
        ->and($purchase->refresh()->status)->toBe('cancelled');

    expect(fn () => $inv->cancelPurchase($purchase, $d['owner']))->toThrow(DomainException::class);
    expect(fn () => $inv->recordPurchase(['purchase_date' => now()->addDay()->toDateString()], [['inventory_item_id' => $d['oil']->id, 'quantity' => '1']]))
        ->toThrow(DomainException::class);
});

it('records wastage and stock counts, and the ledger always matches stock', function () {
    $d = inventoryKitchen();
    $inv = app(InventoryService::class);

    $inv->recordWastage($d['paneer'], '0.25', 'Sour', $d['owner']);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.750');

    $inv->recordCount($d['paneer'], '1.6', 'Night count', $d['owner']);
    expect((string) $d['paneer']->refresh()->current_stock)->toBe('1.600')
        ->and(StockMovement::query()->where('type', StockMovement::ADJUSTMENT)->value('quantity'))->toBe('-0.150');

    billTakeaway($d, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 2]]);
    foreach ([$d['paneer'], $d['oil']] as $item) {
        expect((string) ledgerTotal($item)->toScale(3))->toBe((string) $item->refresh()->current_stock);
    }

    expect(fn () => $inv->recordWastage($d['paneer'], '0'))->toThrow(DomainException::class)
        ->and(fn () => $inv->recordCount($d['paneer'], '-1'))->toThrow(DomainException::class);
});

it('rejects bad recipes and duplicate raw materials', function () {
    $d = inventoryKitchen();
    $inv = app(InventoryService::class);

    expect(fn () => $inv->setRecipe($d['items'][1], [['inventory_item_id' => $d['oil']->id, 'quantity' => '0']]))->toThrow(DomainException::class)
        ->and(fn () => $inv->setRecipe($d['items'][1], [
            ['inventory_item_id' => $d['oil']->id, 'quantity' => '1'], ['inventory_item_id' => $d['oil']->id, 'quantity' => '2'],
        ]))->toThrow(DomainException::class)
        ->and(fn () => $inv->createItem(['name' => 'Paneer', 'unit' => 'kg']))->toThrow(DomainException::class);

    // 0.15 x 400 + 0.02 x 150 = 63.
    expect($inv->recipeCost($d['items'][0]))->toBe('63.00');
});

it('builds the day-end stock report', function () {
    $d = inventoryKitchen();
    $inv = app(InventoryService::class);
    $inv->recordPurchase([], [['inventory_item_id' => $d['paneer']->id, 'quantity' => '1', 'unit_price' => '400']], $d['owner']);
    billTakeaway($d, [['menu_item_id' => $d['items'][0]->id, 'quantity' => 10]]);
    $inv->recordWastage($d['paneer'], '0.5');

    $r = $inv->report(CarbonImmutable::today(), CarbonImmutable::today());
    $paneer = collect($r['rows'])->firstWhere('name', 'Paneer');

    expect($paneer)->toMatchArray([
        'opening' => '0', 'purchased' => '3', 'used' => '1.5', 'wasted' => '0.5', 'adjusted' => '0', 'closing' => '1',
        'is_low' => true, 'used_value' => '600.00',
    ])->and($r['low_count'])->toBe(1)->and($r['purchases_total'])->toBe('400.00');

    // Tomorrow's report opens with today's closing stock.
    $next = $inv->report(CarbonImmutable::tomorrow(), CarbonImmutable::tomorrow());
    expect(collect($next['rows'])->firstWhere('name', 'Paneer'))->toMatchArray(['opening' => '1', 'closing' => '1']);
});

it('runs inventory through the API for owners only', function () {
    $d = inventoryKitchen();
    app(CurrentRestaurant::class)->set(null);
    Sanctum::actingAs($d['owner']);

    $this->getJson('/api/v1/inventory/items')->assertOk()
        ->assertJsonPath('data.0.name', 'Oil')->assertJsonPath('meta.low_count', 0);

    $this->postJson('/api/v1/inventory/items', ['name' => 'Rice', 'unit' => 'kg', 'opening_stock' => 10, 'low_stock_level' => 2])
        ->assertCreated()->assertJsonPath('data.current_stock', '10');

    $this->postJson('/api/v1/inventory/purchases', [
        'supplier_name' => 'Patel Traders', 'items' => [['inventory_item_id' => $d['paneer']->id, 'quantity' => 1.5, 'unit_price' => 390]],
    ])->assertCreated()->assertJsonPath('data.total', '585.00')->assertJsonPath('data.items.0.quantity', '1.5');

    $this->postJson('/api/v1/inventory/items/'.$d['paneer']->id.'/wastage', ['quantity' => 0.5])->assertOk()
        ->assertJsonPath('data.current_stock', '3');
    $this->postJson('/api/v1/inventory/items/'.$d['paneer']->id.'/count', ['counted' => 0.8])->assertOk()
        ->assertJsonPath('data.current_stock', '0.8')->assertJsonPath('data.is_low', true);
    $this->getJson('/api/v1/inventory/items?low=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.low_count', 1);
    $this->getJson('/api/v1/inventory/items/'.$d['paneer']->id.'/movements')->assertOk()->assertJsonPath('data.0.type', 'adjustment');
    $this->getJson('/api/v1/inventory/suppliers')->assertJsonPath('data.0.name', 'Patel Traders');
    $this->getJson('/api/v1/inventory/report')->assertOk()->assertJsonStructure(['data' => ['rows', 'used_value', 'closing_value', 'low_count']]);

    $purchaseId = $this->getJson('/api/v1/inventory/purchases')->json('data.0.id');
    $this->postJson('/api/v1/inventory/purchases/'.$purchaseId.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson('/api/v1/inventory/purchases/'.$purchaseId.'/cancel')->assertStatus(422)->assertJsonPath('code', 'ALREADY_CANCELLED');

    $waiter = Support::staff($d['restaurant'], UserRole::Waiter, 'waiter@test.local');
    Sanctum::actingAs($waiter);
    $this->getJson('/api/v1/inventory/items')->assertForbidden();
    $this->postJson('/api/v1/inventory/items/'.$d['paneer']->id.'/wastage', ['quantity' => 1])->assertForbidden();
});

it('keeps inventory apart between restaurants (tenant isolation)', function () {
    $a = inventoryKitchen('Alpha');
    $b = inventoryKitchen('Beta');
    app(CurrentRestaurant::class)->set(null);

    Sanctum::actingAs($b['owner']);
    expect(collect($this->getJson('/api/v1/inventory/items')->json('data'))->pluck('id')->all())
        ->toEqualCanonicalizing([$b['paneer']->id, $b['oil']->id]);
    $this->postJson('/api/v1/inventory/items/'.$a['paneer']->id.'/wastage', ['quantity' => 1])->assertNotFound();
    $this->postJson('/api/v1/inventory/items/'.$a['paneer']->id.'/count', ['counted' => 0])->assertNotFound();
    $this->getJson('/api/v1/inventory/items/'.$a['paneer']->id.'/movements')->assertNotFound();
    $this->postJson('/api/v1/inventory/purchases', ['items' => [['inventory_item_id' => $a['paneer']->id, 'quantity' => 1]]])
        ->assertStatus(422)->assertJsonPath('code', 'ITEM_NOT_FOUND');

    // Beta's bill only touches Beta's stock.
    Sanctum::actingAs($b['owner']);
    $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $b['items'][0]->id, 'quantity' => 2]]])->json('data');
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', [])->assertCreated();

    expect((string) InventoryItem::query()->withoutGlobalScope('restaurant')->findOrFail($b['paneer']->id)->current_stock)->toBe('1.700')
        ->and((string) InventoryItem::query()->withoutGlobalScope('restaurant')->findOrFail($a['paneer']->id)->current_stock)->toBe('2.000');
});

it('renders the inventory pages and adds a raw material from the panel', function () {
    $d = inventoryKitchen();
    app(CurrentRestaurant::class)->set(null);
    $this->actingAs($d['owner']);
    foreach (['/app/raw-materials', '/app/recipes', '/app/purchases', '/app/suppliers', '/app/stock-history', '/app/stock-report'] as $url) {
        $this->get($url)->assertOk();
    }

    Filament::setCurrentPanel(Filament::getPanel('app'));
    Livewire::test(ManageInventoryItems::class)
        ->callAction('create', data: ['name' => 'Urad dal', 'unit' => 'kg', 'opening_stock' => 4, 'low_stock_level' => 1, 'cost_price' => 120])
        ->assertHasNoActionErrors();

    $dal = InventoryItem::query()->where('name', 'Urad dal')->firstOrFail();
    expect((string) $dal->current_stock)->toBe('4.000')->and($dal->restaurant_id)->toBe($d['restaurant']->id);

    $waiter = Support::staff($d['restaurant'], UserRole::Waiter, 'waiter2@test.local');
    $this->flushSession();
    $this->actingAs($waiter)->get('/app/raw-materials')->assertForbidden();
});
