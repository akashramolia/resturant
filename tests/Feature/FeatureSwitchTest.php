<?php

declare(strict_types=1);

use App\Domain\Chain\ChainMembers;
use App\Filament\Admin\Resources\Restaurants\Pages\CreateRestaurant;
use App\Filament\Admin\Resources\Restaurants\Pages\EditRestaurant;
use App\Filament\App\Pages\Kitchen;
use App\Filament\App\Pages\RestaurantSettings;
use App\Filament\App\Pages\SalesReport;
use App\Filament\App\Pages\TokenBoard;
use App\Filament\App\Resources\Coupons\CouponResource;
use App\Filament\App\Resources\Customers\CustomerResource;
use App\Filament\App\Resources\InventoryItems\InventoryItemResource;
use App\Models\Chain;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Features;
use Filament\Facades\Filament;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Support;

function featureAdmin(): User
{
    $u = new User(['name' => 'Admin', 'email' => 'features-admin@test.local', 'password' => 'password']);
    $u->is_platform_admin = true;
    $u->save();

    return $u;
}

/** @param  list<string>  $off */
function switchOff(Restaurant $r, array $off): void
{
    $r->forceFill(['disabled_features' => $off])->save();
}

it('keeps every feature on for a restaurant the admin has not changed', function () {
    $d = Support::restaurant();
    $r = $d['restaurant']->refresh();

    expect($r->disabled_features)->toBeNull()
        ->and(collect(Features::keys())->every(fn (string $k): bool => $r->hasFeature($k)))->toBeTrue();

    Sanctum::actingAs($d['owner']);
    $features = $this->getJson('/api/v1/auth/me')->assertOk()->json('restaurant.features');
    expect($features)->toBe(array_fill_keys(Features::keys(), true));
});

it('lets the admin switch features off and on for one restaurant only', function () {
    $d = Support::restaurant();
    $other = Support::restaurant('Other Place');
    $this->actingAs(featureAdmin());
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $on = array_values(array_diff(Features::keys(), ['inventory', 'coupons']));
    Livewire::test(EditRestaurant::class, ['record' => $d['restaurant']->getRouteKey()])
        ->assertFormSet(['enabled_features' => Features::keys()])
        ->fillForm(['enabled_features' => $on])
        ->call('save')
        ->assertHasNoFormErrors();

    $r = $d['restaurant']->refresh();
    expect($r->disabled_features)->toBe(['coupons', 'inventory'])
        ->and($r->hasFeature('inventory'))->toBeFalse()
        ->and($r->hasFeature('kitchen'))->toBeTrue()
        ->and($other['restaurant']->refresh()->hasFeature('inventory'))->toBeTrue();

    Livewire::test(EditRestaurant::class, ['record' => $r->getRouteKey()])
        ->assertFormSet(['enabled_features' => $on])
        ->fillForm(['enabled_features' => Features::keys()])
        ->call('save');
    expect($r->refresh()->disabled_features)->toBe([]);
});

it('starts a new restaurant with every feature on', function () {
    $this->actingAs(featureAdmin());
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(CreateRestaurant::class)
        ->assertFormSet(['enabled_features' => Features::keys()])
        ->fillForm([
            'name' => 'Fresh Cafe', 'plan' => 'free', 'status' => 'active', 'invoice_prefix' => 'FC',
            'default_gst_rate' => 5, 'service_charge_percent' => 0, 'prices_include_gst' => false,
            'owner_name' => 'Nita', 'owner_email' => 'nita@fresh.test', 'owner_password' => 'secret123',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $r = Restaurant::query()->where('name', 'Fresh Cafe')->firstOrFail();
    expect($r->disabled_features)->toBe([])->and($r->hasFeature('chain'))->toBeTrue();
});

it('hides the pages of a switched-off feature in the restaurant panel', function () {
    $d = Support::restaurant();
    switchOff($d['restaurant'], ['kitchen', 'reports', 'inventory', 'coupons', 'customers', 'token_queue']);
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    foreach ([Kitchen::getUrl(), SalesReport::getUrl(), TokenBoard::getUrl(), InventoryItemResource::getUrl(), CouponResource::getUrl(), CustomerResource::getUrl()] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get('/app')->assertOk()->assertDontSee('Sales report');
    $this->get(RestaurantSettings::getUrl())->assertOk()->assertDontSee('Give orders a token number');
});

it('shows the same pages for a restaurant with its features on', function () {
    $d = Support::restaurant();
    switchOff(Support::restaurant('Other Place')['restaurant'], ['kitchen', 'reports', 'inventory']);
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    foreach ([Kitchen::getUrl(), SalesReport::getUrl(), InventoryItemResource::getUrl()] as $url) {
        $this->get($url)->assertOk();
    }
});

it('refuses the API of a switched-off feature and tells the app', function () {
    $d = Support::restaurant();
    switchOff($d['restaurant'], ['inventory', 'kitchen', 'customers', 'reports', 'table_merge']);
    Sanctum::actingAs($d['owner']);

    $features = $this->getJson('/api/v1/auth/me')->assertOk()->json('restaurant.features');
    expect($features['inventory'])->toBeFalse()->and($features['kitchen'])->toBeFalse()
        ->and($features['loyalty'])->toBeFalse() // needs customers
        ->and($features['coupons'])->toBeTrue();

    foreach (['/api/v1/inventory/items', '/api/v1/kitchen/kots', '/api/v1/customers', '/api/v1/reports/summary'] as $url) {
        $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'FEATURE_OFF');
    }
    $a = $this->postJson('/api/v1/orders', ['type' => 'dine_in', 'dining_table_id' => $d['tables'][0]->id])->assertCreated()->json('data');
    $this->postJson('/api/v1/orders/'.$a['id'].'/move', ['dining_table_id' => $d['tables'][1]->id])
        ->assertForbidden()->assertJsonPath('code', 'FEATURE_OFF');

    // Core features keep working.
    $this->getJson('/api/v1/menu')->assertOk();
    $this->getJson('/api/v1/coupons')->assertOk();
});

it('refuses a coupon on a bill when coupons are off', function () {
    $d = Support::restaurant();
    Coupon::query()->create(['restaurant_id' => $d['restaurant']->id, 'code' => 'DOSA10', 'type' => 'percent', 'value' => '10']);
    switchOff($d['restaurant'], ['coupons']);
    Sanctum::actingAs($d['owner']);

    $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated()->json('data');
    $this->postJson('/api/v1/orders/'.$o['id'].'/preview-bill', ['coupon_code' => 'DOSA10'])
        ->assertStatus(422)->assertJsonPath('code', 'COUPON_FEATURE_OFF');
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', [])->assertCreated();
});

it('treats the restaurant\'s own switches as off while the admin has the feature off', function () {
    $d = Support::restaurant('Token Cafe', ['token_enabled' => true, 'self_order_enabled' => true, 'loyalty_enabled' => true, 'feedback_enabled' => true]);
    $r = $d['restaurant'];
    switchOff($r, ['token_queue', 'qr_ordering', 'customers', 'feedback']);
    $r->refresh();

    expect($r->token_enabled)->toBeFalse()->and($r->self_order_enabled)->toBeFalse()
        ->and($r->loyalty_enabled)->toBeFalse()->and($r->feedback_enabled)->toBeFalse()
        ->and($r->getAttributes()['token_enabled'])->toBeTruthy(); // the owner's choice is kept for when it comes back

    Sanctum::actingAs($d['owner']);
    $o = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])
        ->assertCreated()->json('data');
    expect($o['token_number'])->toBeNull();

    // Customers off: the bill keeps the number, but no customer record or feedback link is made.
    $this->postJson('/api/v1/orders/'.$o['id'].'/bill', ['customer_phone' => '9876543210'])->assertCreated();
    expect(Customer::query()->withoutGlobalScopes()->count())->toBe(0);

    switchOff($r, []);
    expect($r->refresh()->token_enabled)->toBeTrue();
});

it('stops outlet switching when the chain feature is off', function () {
    $a = Support::restaurant('Dosa Hub Rajkot', ['invoice_prefix' => 'DHR']);
    $b = Support::restaurant('Dosa Hub Surat', ['invoice_prefix' => 'DHS']);
    $chain = Chain::query()->create(['name' => 'Dosa Hub']);
    app(ChainMembers::class)->sync($chain, [$a['restaurant']->id, $b['restaurant']->id], [$a['owner']->id]);
    switchOff($a['restaurant']->refresh(), ['chain']);
    Sanctum::actingAs($a['owner']->refresh());

    $this->getJson('/api/v1/outlets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('can_switch', false);
    $this->getJson('/api/v1/menu', ['X-Outlet-Id' => (string) $b['restaurant']->id])
        ->assertForbidden()->assertJsonPath('code', 'OUTLET_NOT_ALLOWED');
});
