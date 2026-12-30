<?php

declare(strict_types=1);

use App\Domain\TokenQueue;
use App\Enums\UserRole;
use App\Filament\App\Pages\RestaurantSettings;
use App\Filament\App\Pages\TokenBoard;
use App\Models\DiningTable;
use App\Models\Kot;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Support;

/** @return array{restaurant: Restaurant, owner: User, items: list<MenuItem>, tables: list<DiningTable>} */
function tokenRestaurant(string $name = 'Token Cafe', bool $on = true, string $types = 'takeaway'): array
{
    $d = Support::restaurant($name);
    $d['restaurant']->update(['token_enabled' => $on, 'token_order_types' => $types]);

    return $d;
}

/** @param array{restaurant: Restaurant, owner: User, items: list<MenuItem>} $d */
function takeaway(array $d, bool $kitchen = true): array
{
    return test()->postJson('/api/v1/orders', [
        'type' => 'takeaway', 'customer_name' => 'Ravi', 'send_to_kitchen' => $kitchen,
        'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]],
    ])->assertCreated()->json('data');
}

function displayToken(Restaurant $r): string
{
    $r->refresh();
    app(TokenQueue::class)->displayUrl($r);

    return (string) $r->refresh()->queue_display_token;
}

it('gives takeaway orders a token number that starts again each day', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);

    $a = takeaway($d);
    $b = takeaway($d);
    $dine = $this->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id])->assertCreated()->json('data');

    expect($a['token_number'])->toBe(1)->and($a['token_status'])->toBe('preparing')
        ->and($b['token_number'])->toBe(2)
        ->and($dine['token_number'])->toBeNull();

    Carbon::setTestNow(now()->addDay());
    expect(takeaway($d)['token_number'])->toBe(1);
    Carbon::setTestNow();
});

it('gives no token while tokens are switched off', function () {
    $d = tokenRestaurant(on: false);
    Sanctum::actingAs($d['owner']);

    expect(takeaway($d)['token_number'])->toBeNull();
});

it('uses the order types the restaurant picked', function () {
    $d = tokenRestaurant(types: 'dine_in,delivery');
    Sanctum::actingAs($d['owner']);

    expect(takeaway($d)['token_number'])->toBeNull();
    $dine = $this->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id])->assertCreated()->json('data');
    expect($dine['token_number'])->toBe(1);
});

it('marks a token ready when the kitchen has every item ready', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = takeaway($d);

    $kot = $this->getJson('/api/v1/kitchen/kots')->assertOk()->json('data.0');
    expect($kot['order']['token_number'])->toBe(1);
    $this->postJson('/api/v1/kitchen/kots/'.$kot['id'].'/status', ['status' => 'ready'])->assertOk();

    $this->getJson('/api/v1/orders/'.$order['id'])->assertJsonPath('data.token_status', 'ready');
    $board = $this->getJson('/api/v1/tokens')->assertOk()->json();
    expect($board['enabled'])->toBeTrue()->and($board['preparing'])->toBe([])
        ->and($board['ready'][0]['token_number'])->toBe(1)->and($board['display_url'])->toContain('/queue/');
});

it('keeps a billed token order in the kitchen until it is ready, and sends unsent items there', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = takeaway($d, kitchen: false);

    $inv = $this->postJson('/api/v1/orders/'.$order['id'].'/bill', ['payments' => [['mode' => 'cash']]])->assertCreated()->json('data');
    expect($inv['order']['token_number'])->toBe(1);

    $kots = $this->getJson('/api/v1/kitchen/kots')->assertOk()->json('data');
    expect($kots)->toHaveCount(1)->and($kots[0]['order']['id'])->toBe($order['id']);

    $this->postJson('/api/v1/kitchen/kots/'.$kots[0]['id'].'/status', ['status' => 'ready'])->assertOk();
    expect($this->getJson('/api/v1/kitchen/kots')->json('data'))->toBe([]);
    $this->getJson('/api/v1/orders/'.$order['id'])->assertJsonPath('data.status', 'billed')->assertJsonPath('data.token_status', 'ready');
});

it('lets staff move a token along by hand', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = takeaway($d);

    $this->postJson('/api/v1/orders/'.$order['id'].'/token', ['status' => 'ready'])->assertOk()->assertJsonPath('data.status', 'ready');
    $this->postJson('/api/v1/orders/'.$order['id'].'/token', ['status' => 'collected'])->assertOk()->assertJsonPath('data.status', 'collected');
    $this->postJson('/api/v1/orders/'.$order['id'].'/token', ['status' => 'eaten'])->assertStatus(422);

    $board = $this->getJson('/api/v1/tokens')->json();
    expect($board['preparing'])->toBe([])->and($board['ready'])->toBe([]);

    $dine = $this->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id])->assertCreated()->json('data');
    $this->postJson('/api/v1/orders/'.$dine['id'].'/token', ['status' => 'ready'])->assertStatus(422)->assertJsonPath('code', 'NO_TOKEN');
});

it('drops a cancelled order from the queue', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = takeaway($d);
    $this->postJson('/api/v1/orders/'.$order['id'].'/cancel')->assertOk();

    expect($this->getJson('/api/v1/tokens')->json('preparing'))->toBe([]);
    $this->postJson('/api/v1/orders/'.$order['id'].'/token', ['status' => 'ready'])->assertStatus(422)->assertJsonPath('code', 'ORDER_CANCELLED');
});

it('shows the customer screen with token numbers only, while tokens are on', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $a = takeaway($d);
    takeaway($d);
    $this->postJson('/api/v1/orders/'.$a['id'].'/token', ['status' => 'ready'])->assertOk();
    $token = displayToken($d['restaurant']);

    $this->get('/queue/'.$token)->assertOk()->assertSee('Token Cafe')->assertSee('PREPARING')->assertDontSee('Ravi');
    $this->getJson('/api/v1/public/queue/'.$token)->assertOk()
        ->assertExactJson(['data' => ['preparing' => [2], 'ready' => [1]]]);

    $this->get('/queue/'.str_repeat('x', 32))->assertNotFound();
    $d['restaurant']->update(['token_enabled' => false]);
    $this->get('/queue/'.$token)->assertNotFound();
    $this->getJson('/api/v1/public/queue/'.$token)->assertNotFound();
});

it('takes ready tokens off the customer screen after a while', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $a = takeaway($d);
    $this->postJson('/api/v1/orders/'.$a['id'].'/token', ['status' => 'ready'])->assertOk();
    $token = displayToken($d['restaurant']);

    Carbon::setTestNow(now()->addMinutes(31));
    $this->getJson('/api/v1/public/queue/'.$token)->assertExactJson(['data' => ['preparing' => [], 'ready' => []]]);
    expect($this->getJson('/api/v1/tokens')->json('ready'))->toHaveCount(1);
    Carbon::setTestNow();
});

it('keeps tokens and the queue screen inside their own restaurant', function () {
    $a = tokenRestaurant('Cafe A');
    $b = tokenRestaurant('Cafe B');
    Sanctum::actingAs($a['owner']);
    $orderA = takeaway($a);

    Sanctum::actingAs($b['owner']);
    $orderB = takeaway($b);
    expect($orderB['token_number'])->toBe(1);
    expect($this->getJson('/api/v1/tokens')->json('preparing'))->toHaveCount(1);
    $this->postJson('/api/v1/orders/'.$orderA['id'].'/token', ['status' => 'ready'])->assertNotFound();

    $this->getJson('/api/v1/public/queue/'.displayToken($b['restaurant']))->assertExactJson(['data' => ['preparing' => [1], 'ready' => []]]);
    expect(Order::query()->withoutGlobalScope('restaurant')->find($orderA['id'])->token_status)->toBe('preparing');
});

it('lets kitchen staff use the token queue', function () {
    $d = tokenRestaurant();
    $kitchen = Support::staff($d['restaurant'], UserRole::Kitchen, 'cook@test.local');
    Sanctum::actingAs($kitchen);
    $this->getJson('/api/v1/tokens')->assertOk();
});

it('prints the token on the bill and the KOT', function () {
    $d = tokenRestaurant();
    Sanctum::actingAs($d['owner']);
    $order = takeaway($d);
    $kotPrint = $this->getJson('/api/v1/orders/'.$order['id'])->json('data');
    $inv = $this->postJson('/api/v1/orders/'.$order['id'].'/bill', ['payments' => [['mode' => 'cash']]])->assertCreated()->json('data');

    $this->get($inv['print_url'])->assertOk()->assertSee('TOKEN 1');
    $kot = Kot::query()->withoutGlobalScope('restaurant')->where('order_id', $kotPrint['id'])->firstOrFail();
    $this->get(URL::temporarySignedRoute('kot.print', now()->addMinutes(5), ['kot' => $kot->id]))
        ->assertOk()->assertSee('TOKEN 1');
});

it('tells a kiosk customer their token number once staff accept the order', function () {
    $d = tokenRestaurant();
    $d['restaurant']->update(['kiosk_enabled' => true]);
    $kioskToken = (string) str($d['restaurant']->refresh()->kioskUrl())->afterLast('/');

    $placed = $this->postJson('/api/v1/public/kiosk/'.$kioskToken.'/orders', [
        'customer_name' => 'Meera', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]],
    ])->assertCreated()->json('data');

    Sanctum::actingAs($d['owner']);
    $id = SelfOrder::query()->withoutGlobalScope('restaurant')->value('id');
    $this->postJson('/api/v1/self-orders/'.$id.'/accept')->assertOk()->assertJsonPath('order.token_number', 1);

    $this->getJson('/api/v1/public/self-orders/'.$placed['token'])->assertOk()
        ->assertJsonPath('data.queue_token', 1)
        ->assertJsonPath('data.message', 'Confirmed. Your token number is 1. Please pay at the counter and watch the screen.');
});

it('lets the owner switch tokens on in settings and staff use the token page', function () {
    $d = tokenRestaurant(on: false);
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    Livewire::test(RestaurantSettings::class)
        ->set('data.token_enabled', true)
        ->set('data.token_order_types', ['takeaway', 'delivery'])
        ->call('save')
        ->assertHasNoErrors();
    $r = $d['restaurant']->refresh();
    expect($r->token_enabled)->toBeTrue()->and($r->token_order_types)->toBe('takeaway,delivery');

    Sanctum::actingAs($d['owner']);
    $order = takeaway($d);
    $this->actingAs($d['owner']);

    Livewire::test(TokenBoard::class)
        ->assertSee('Open customer screen')
        ->call('setToken', $order['id'], 'ready')
        ->assertNotified();
    expect(Order::query()->withoutGlobalScope('restaurant')->find($order['id'])->token_status)->toBe('ready');

    $old = (string) $r->refresh()->queue_display_token;
    Livewire::test(TokenBoard::class)->call('newDisplayLink');
    expect($r->refresh()->queue_display_token)->not->toBe($old);
    $this->get('/queue/'.$old)->assertNotFound();
});
