<?php

declare(strict_types=1);

use App\Domain\SelfOrderService;
use App\Enums\UserRole;
use App\Filament\App\Pages\RestaurantSettings;
use App\Filament\App\Pages\SelfOrders;
use App\Models\DiningTable;
use App\Models\Kot;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Support;

/** @return array{restaurant: Restaurant, owner: User, items: list<MenuItem>, tables: list<DiningTable>} */
function qrRestaurant(string $name = 'Test Diner', bool $qr = true, bool $kiosk = true): array
{
    $d = Support::restaurant($name);
    $d['restaurant']->update(['self_order_enabled' => $qr, 'kiosk_enabled' => $kiosk]);
    foreach ($d['tables'] as $t) {
        $t->refresh();
    }

    return $d;
}

function tableToken(DiningTable $t): string
{
    return (string) DiningTable::query()->withoutGlobalScope('restaurant')->whereKey($t->id)->value('qr_token');
}

/** @return Builder<SelfOrder> */
function selfOrders(): Builder
{
    return SelfOrder::query()->withoutGlobalScope('restaurant');
}

it('gives every table its own QR token', function () {
    $d = Support::restaurant();
    $a = tableToken($d['tables'][0]);
    $b = tableToken($d['tables'][1]);

    expect(strlen($a))->toBe(32)->and($a)->not->toBe($b);
});

it('shows the table menu only when QR ordering is on', function () {
    $d = qrRestaurant(qr: false);
    $token = tableToken($d['tables'][0]);

    $this->get('/order/t/'.$token)->assertNotFound()->assertSee('not available');

    $d['restaurant']->update(['self_order_enabled' => true]);
    $res = $this->get('/order/t/'.$token)->assertOk()->assertSee('Table T1')->assertSee('Paneer Tikka')->assertSee('Test Diner')
        ->assertHeader('X-Robots-Tag', 'noindex');
    // No session cookie for anonymous customers.
    expect($res->headers->getCookies())->toBe([]);

    $this->get('/order/t/'.str_repeat('x', 32))->assertNotFound();
});

it('takes a table order from a customer and lets staff accept it into the kitchen', function () {
    $d = qrRestaurant();
    [$tikka, $naan] = $d['items'];
    $token = tableToken($d['tables'][0]);

    $placed = $this->postJson('/api/v1/public/tables/'.$token.'/orders', [
        'items' => [['menu_item_id' => $tikka->id, 'quantity' => 2], ['menu_item_id' => $naan->id, 'quantity' => 1, 'notes' => 'butter']],
        'customer_name' => 'Ravi', 'notes' => 'Less spicy',
    ])->assertCreated()->json('data');

    expect($placed['status'])->toBe('pending')->and($placed['code'])->toBe('Q1')->and($placed['total'])->toBe('550.00');
    // Nothing reaches the kitchen or the table until staff accept.
    expect(Order::query()->withoutGlobalScope('restaurant')->count())->toBe(0);

    Sanctum::actingAs($d['owner']);
    $list = $this->getJson('/api/v1/self-orders')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0]['table']['name'])->toBe('T1')->and($list[0]['items'])->toHaveCount(2);

    $res = $this->postJson('/api/v1/self-orders/'.$list[0]['id'].'/accept', ['send_to_kitchen' => true])->assertOk()->json();
    expect($res['data']['status'])->toBe('accepted')
        ->and($res['order']['table']['name'])->toBe('T1')
        ->and($res['order']['item_total'])->toBe('550.00')
        ->and($res['order']['unsent_count'])->toBe(0);
    expect(Kot::query()->withoutGlobalScope('restaurant')->count())->toBe(1);

    // Accepting twice is refused.
    $this->postJson('/api/v1/self-orders/'.$list[0]['id'].'/accept')->assertStatus(422)->assertJsonPath('code', 'ALREADY_HANDLED');

    // The customer sees the confirmation.
    $this->getJson('/api/v1/public/self-orders/'.$placed['token'])->assertOk()
        ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.message', 'Confirmed. Your order is going to the kitchen.');
});

it('adds a QR order to the table order that is already open', function () {
    $d = qrRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = $this->postJson('/api/v1/orders', [
        'type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id, 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]],
    ])->assertCreated()->json('data');

    $this->postJson('/api/v1/public/tables/'.tableToken($d['tables'][0]).'/orders', ['items' => [['menu_item_id' => $d['items'][1]->id, 'quantity' => 2]]])
        ->assertCreated();
    $id = selfOrders()->value('id');

    $res = $this->postJson('/api/v1/self-orders/'.$id.'/accept', ['send_to_kitchen' => false])->assertOk()->json('order');
    expect($res['id'])->toBe($order['id'])->and($res['item_total'])->toBe('500.00')->and($res['item_count'])->toBe(2);
    expect(Order::query()->withoutGlobalScope('restaurant')->count())->toBe(1);
});

it('lets staff reject a QR order and tells the customer', function () {
    $d = qrRestaurant();
    $placed = $this->postJson('/api/v1/public/tables/'.tableToken($d['tables'][1]).'/orders', ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated()->json('data');

    Sanctum::actingAs($d['owner']);
    $id = selfOrders()->value('id');
    $this->postJson('/api/v1/self-orders/'.$id.'/reject', ['reason' => 'Kitchen closed'])->assertOk()->assertJsonPath('data.status', 'rejected');

    $this->getJson('/api/v1/public/self-orders/'.$placed['token'])->assertJsonPath('data.status', 'rejected');
    expect(Order::query()->withoutGlobalScope('restaurant')->count())->toBe(0);
});

it('takes kiosk orders as takeaway and needs a name', function () {
    $d = qrRestaurant();
    $token = basename($d['restaurant']->kioskUrl());

    $this->get('/order/k/'.$token)->assertOk()->assertSee('pay at the counter');

    $this->postJson('/api/v1/public/kiosk/'.$token.'/orders', ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertStatus(422)->assertJsonValidationErrors('customer_name');
    $this->postJson('/api/v1/public/kiosk/'.$token.'/orders', ['customer_name' => 'Meena', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated()->assertJsonPath('data.source', 'kiosk');

    $cashier = Support::staff($d['restaurant'], UserRole::Cashier, 'cashier@test.local');
    Sanctum::actingAs($cashier);
    $order = $this->postJson('/api/v1/self-orders/'.selfOrders()->value('id').'/accept')->assertOk()->json('order');
    expect($order['type'])->toBe('takeaway')->and($order['customer_name'])->toBe('Meena')->and($order['table'])->toBeNull();

    // Kiosk switched off: link stops working.
    $d['restaurant']->update(['kiosk_enabled' => false]);
    $this->get('/order/k/'.$token)->assertNotFound();
    $this->postJson('/api/v1/public/kiosk/'.$token.'/orders', ['customer_name' => 'X', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertNotFound();
});

it('guards the public ordering link against abuse', function () {
    $d = qrRestaurant();
    $token = tableToken($d['tables'][0]);
    $url = '/api/v1/public/tables/'.$token.'/orders';
    $one = ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]];

    // Honeypot, silly quantities and too many lines.
    $this->postJson($url, [...$one, 'website' => 'http://spam.test'])->assertStatus(422);
    $this->postJson($url, ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 500]]])->assertStatus(422);
    $this->postJson($url, ['items' => array_fill(0, 31, ['menu_item_id' => $d['items'][0]->id, 'quantity' => 1])])->assertStatus(422);

    // Sold-out items are refused.
    $d['items'][1]->update(['is_available' => false]);
    $this->postJson($url, ['items' => [['menu_item_id' => $d['items'][1]->id, 'quantity' => 1]]])->assertStatus(422)->assertJsonPath('code', 'ITEM_UNAVAILABLE');

    // At most 3 waiting orders per table (wait out the per-link rate limit first).
    $this->travel(61)->seconds();
    foreach (range(1, SelfOrderService::MAX_PENDING_PER_TABLE) as $i) {
        $this->postJson($url, $one)->assertCreated();
    }
    $this->postJson($url, $one)->assertStatus(422)->assertJsonPath('code', 'TOO_MANY_PENDING');
    expect(selfOrders()->count())->toBe(3);
});

it('rate limits one table link', function () {
    $d = qrRestaurant();
    $url = '/api/v1/public/tables/'.tableToken($d['tables'][0]).'/orders';
    foreach (range(1, 6) as $i) {
        $this->postJson($url, ['items' => []])->assertStatus(422);
    }
    $this->postJson($url, ['items' => []])->assertStatus(429);
});

it('keeps restaurants apart for QR orders (tenant isolation)', function () {
    $a = qrRestaurant('Alpha');
    $b = qrRestaurant('Beta');

    // A table link cannot order another restaurant's menu item.
    $this->postJson('/api/v1/public/tables/'.tableToken($a['tables'][0]).'/orders', ['items' => [['menu_item_id' => $b['items'][0]->id, 'quantity' => 1]]])
        ->assertStatus(422)->assertJsonPath('code', 'ITEM_NOT_FOUND');
    $this->postJson('/api/v1/public/tables/'.tableToken($a['tables'][0]).'/orders', ['items' => [['menu_item_id' => $a['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated();
    $id = selfOrders()->value('id');

    Sanctum::actingAs($b['owner']);
    $this->getJson('/api/v1/self-orders')->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/self-orders/'.$id.'/accept')->assertNotFound();
    $this->postJson('/api/v1/self-orders/'.$id.'/reject')->assertNotFound();

    Sanctum::actingAs($a['owner']);
    $this->getJson('/api/v1/self-orders')->assertJsonCount(1, 'data');
});

it('does not let kitchen staff accept QR orders', function () {
    $d = qrRestaurant();
    $this->postJson('/api/v1/public/tables/'.tableToken($d['tables'][0]).'/orders', ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated();
    Sanctum::actingAs(Support::staff($d['restaurant'], UserRole::Kitchen, 'kitchen@test.local'));

    $this->postJson('/api/v1/self-orders/'.selfOrders()->value('id').'/accept')->assertForbidden();
});

it('expires QR orders nobody handled', function () {
    $d = qrRestaurant();
    $this->postJson('/api/v1/public/tables/'.tableToken($d['tables'][0]).'/orders', ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated();
    $this->travel(31)->minutes();

    $this->artisan('restaurant:expire-self-orders')->assertSuccessful();
    expect(selfOrders()->value('status'))->toBe('expired');
});

it('schedules every job inside the scheduler process', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('expire-self-orders')->assertSuccessful();
    $this->artisan('schedule:list')->expectsOutputToContain('prune-api-tokens')->assertSuccessful();
    $this->artisan('schedule:list')->doesntExpectOutputToContain('artisan')->assertSuccessful();
});

it('shows QR orders in the panel and accepts them there', function () {
    $d = qrRestaurant();
    $this->postJson('/api/v1/public/tables/'.tableToken($d['tables'][0]).'/orders', ['items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 2]]])
        ->assertCreated();
    app(CurrentRestaurant::class)->set(null);

    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $this->get('/app/qr-orders')->assertOk()->assertSee('Q1')->assertSee('Paneer Tikka')->assertSee('Print table QR codes');
    $this->get('/app/tables')->assertOk()->assertSee('1 customer order is waiting');

    Livewire::test(SelfOrders::class)->call('accept', selfOrders()->value('id'), true)->assertHasNoErrors();
    expect(selfOrders()->value('status'))->toBe('accepted')
        ->and(Order::query()->withoutGlobalScope('restaurant')->value('dining_table_id'))->toBe($d['tables'][0]->id);

    // New table codes stop the old link.
    $old = tableToken($d['tables'][0]);
    Livewire::test(SelfOrders::class)->call('newTableCodes');
    expect(tableToken($d['tables'][0]))->not->toBe($old);
    $this->get('/order/t/'.$old)->assertNotFound();
});

it('prints a QR code for each table from a signed link', function () {
    $d = qrRestaurant();
    $url = URL::temporarySignedRoute('table-qr.print', now()->addMinutes(30), ['restaurant' => $d['restaurant']->id]);

    $this->get($url)->assertOk()->assertSee('Table T1')->assertSee('Table T2')->assertSee('data:image/svg+xml;base64,', false);
    $this->get('/print/table-qr/'.$d['restaurant']->id)->assertForbidden();
});

it('saves the QR and kiosk switches in settings', function () {
    $d = Support::restaurant();
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    Livewire::test(RestaurantSettings::class)
        ->set('data.self_order_enabled', true)
        ->set('data.kiosk_enabled', true)
        ->call('save')
        ->assertHasNoErrors();

    $r = $d['restaurant']->refresh();
    expect($r->self_order_enabled)->toBeTrue()->and($r->kiosk_enabled)->toBeTrue();
});
