<?php

declare(strict_types=1);

use App\Domain\Chain\ChainMembers;
use App\Domain\Chain\MenuSync;
use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Chains\Pages\CreateChain;
use App\Filament\App\Pages\OutletPrices;
use App\Filament\App\Pages\Outlets as OutletsPage;
use App\Models\Chain;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\Outlets;
use Filament\Facades\Filament;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Support;

/** Two outlets in one chain; the first outlet's owner is the chain login. */
function chainOfTwo(): array
{
    $a = Support::restaurant('Dosa Hub Rajkot', ['invoice_prefix' => 'DHR']);
    $b = Support::restaurant('Dosa Hub Surat', ['invoice_prefix' => 'DHS']);
    $chain = Chain::query()->create(['name' => 'Dosa Hub']);
    app(ChainMembers::class)->sync($chain, [$a['restaurant']->id, $b['restaurant']->id], [$a['owner']->id]);

    // A dish only outlet B has.
    app(CurrentRestaurant::class)->set($b['restaurant']->id);
    $onlyB = MenuItem::query()->create(['menu_category_id' => MenuCategory::query()->firstOrFail()->id, 'name' => 'Surti Locho', 'price' => '80', 'gst_rate' => '5']);
    app(CurrentRestaurant::class)->set(null);

    return ['chain' => $chain, 'a' => $a, 'b' => $b, 'onlyB' => $onlyB, 'owner' => $a['owner']->refresh()];
}

function billIn(Restaurant $r, User $user, int $itemId, int $qty = 1): void
{
    app(CurrentRestaurant::class)->runAs($r->id, function () use ($r, $user, $itemId, $qty): void {
        $svc = app(OrderService::class);
        $order = $svc->create($r, $user, ['type' => 'takeaway'], [['menu_item_id' => $itemId, 'quantity' => $qty]]);
        $svc->bill($order, $user, [], [['mode' => 'cash']]);
    });
}

it('keeps a single-outlet login to its own restaurant', function () {
    $d = Support::restaurant();
    $other = Support::restaurant('Other Place');
    Sanctum::actingAs($d['owner']);

    $this->getJson('/api/v1/outlets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('can_switch', false)
        ->assertJsonPath('data.0.is_current', true);
    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $d['restaurant']->id])->assertOk();
    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $other['restaurant']->id])->assertForbidden()->assertJsonPath('code', 'OUTLET_NOT_ALLOWED');
    $this->getJson('/api/v1/chain/reports/summary')->assertForbidden();
});

it('lets a chain owner work in another outlet through the API', function () {
    $c = chainOfTwo();
    Sanctum::actingAs($c['owner']);
    $bId = $c['b']['restaurant']->id;

    $this->getJson('/api/v1/outlets')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('can_switch', true);

    // Without the header the login works in its own outlet.
    expect($this->getJson('/api/v1/menu')->assertOk()->content())->not->toContain('Surti Locho');

    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $bId])->assertOk()->assertSee('Surti Locho');
    $this->getJson('/api/v1/auth/me', [Outlets::HEADER => (string) $bId])->assertJsonPath('restaurant.name', 'Dosa Hub Surat');

    $order = $this->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $c['onlyB']->id, 'quantity' => 2]]], [Outlets::HEADER => (string) $bId])
        ->assertCreated()->json('data');
    expect(Order::query()->withoutGlobalScope('restaurant')->findOrFail($order['id'])->restaurant_id)->toBe($bId);

    $inv = $this->postJson('/api/v1/orders/'.$order['id'].'/bill', ['payments' => [['mode' => 'upi']]], [Outlets::HEADER => (string) $bId])
        ->assertCreated()->json('data');
    expect($inv['number'])->toStartWith('DHS/');

    // Outlet A cannot see outlet B's order.
    $this->getJson('/api/v1/orders/'.$order['id'])->assertNotFound();
});

it('refuses outlets outside the chain, suspended outlets and non-manager staff', function () {
    $c = chainOfTwo();
    $outside = Support::restaurant('Somewhere Else');
    $waiter = Support::staff($c['a']['restaurant'], UserRole::Waiter, 'waiter@dosahub.test');
    $waiter->forceFill(['chain_id' => $c['chain']->id])->save();

    Sanctum::actingAs($waiter);
    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $c['b']['restaurant']->id])->assertForbidden();

    Sanctum::actingAs($c['owner']);
    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $outside['restaurant']->id])->assertForbidden();
    $this->getJson('/api/v1/menu', [Outlets::HEADER => 'abc'])->assertForbidden();

    $c['b']['restaurant']->update(['status' => Restaurant::STATUS_SUSPENDED]);
    app(Outlets::class)->forget();
    $this->getJson('/api/v1/menu', [Outlets::HEADER => (string) $c['b']['restaurant']->id])->assertForbidden();
});

it('adds up sales across outlets', function () {
    $c = chainOfTwo();
    billIn($c['a']['restaurant'], $c['owner'], $c['a']['items'][0]->id);       // 200 + 5% = 210
    billIn($c['b']['restaurant'], $c['owner'], $c['b']['items'][1]->id, 2);    // 300 + 5% = 315
    Sanctum::actingAs($c['owner']);

    $data = $this->getJson('/api/v1/chain/reports/summary')->assertOk()->json('data');
    expect($data['totals']['bills'])->toBe(2)
        ->and($data['totals']['net_sales'])->toBe('525.00')
        ->and($data['outlets'])->toHaveCount(2)
        ->and(collect($data['outlets'])->firstWhere('outlet', 'Dosa Hub Surat')['net_sales'])->toBe('315.00')
        ->and($data['payment_modes'][0]['amount'])->toBe('525.00');

    // A manager of a single outlet gets no chain report.
    Sanctum::actingAs(Support::staff($c['b']['restaurant'], UserRole::Manager, 'mgr@dosahub.test'));
    $this->getJson('/api/v1/chain/reports/summary')->assertForbidden();
});

it('copies a menu between outlets and keeps each outlet\'s prices', function () {
    $c = chainOfTwo();
    $aId = $c['a']['restaurant']->id;
    $bId = $c['b']['restaurant']->id;
    app(CurrentRestaurant::class)->set($aId);
    $dosa = MenuItem::query()->create(['menu_category_id' => MenuCategory::query()->firstOrFail()->id, 'name' => 'Masala Dosa', 'price' => '120', 'gst_rate' => '5']);
    $drinks = MenuCategory::query()->create(['name' => 'Drinks']);
    MenuItem::query()->create(['menu_category_id' => $drinks->id, 'name' => 'Chaas', 'price' => '30', 'gst_rate' => '5']);
    app(CurrentRestaurant::class)->set(null);

    $sync = app(MenuSync::class);
    $r = $sync->copy($aId, $bId);
    // Paneer Tikka and Naan already exist in B: linked, not duplicated.
    expect($r)->toBe(['categories_created' => 1, 'items_created' => 2, 'items_updated' => 2, 'items_skipped' => 0]);

    $inB = fn (string $name): MenuItem => MenuItem::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $bId)->where('name', $name)->firstOrFail();
    expect($inB('Masala Dosa')->source_item_id)->toBe($dosa->id)->and($inB('Masala Dosa')->price)->toBe('120.00');

    // B sets its own price; A renames the dish. Copying again renames in B and keeps B's price.
    $inB('Masala Dosa')->forceFill(['price' => '99'])->save();
    $dosa->forceFill(['name' => 'Mysore Masala Dosa'])->save();
    expect($sync->copy($aId, $bId)['items_created'])->toBe(0);
    expect($inB('Mysore Masala Dosa')->price)->toBe('99.00')
        ->and(MenuItem::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $bId)->count())->toBe(5);

    $sync->copy($aId, $bId, copyPrices: true);
    expect($inB('Mysore Masala Dosa')->price)->toBe('120.00');

    // B's own dish is untouched; copying back the other way adds it to A once.
    expect($sync->copy($bId, $aId)['items_created'])->toBe(1);
    expect($sync->copy($bId, $aId)['items_created'])->toBe(0);
    expect($sync->sameDish($dosa->refresh(), [$aId, $bId]))->toHaveCount(2);

    expect(fn () => $sync->copy($aId, $aId))->toThrow(DomainException::class);
});

it('sets one dish\'s price in every outlet', function () {
    $c = chainOfTwo();
    $aId = $c['a']['restaurant']->id;
    $bId = $c['b']['restaurant']->id;
    $sync = app(MenuSync::class);
    $sync->copy($aId, $bId);
    $tikkaA = $c['a']['items'][0];
    $tikkaB = $c['b']['items'][0]->refresh();

    $sync->setPrices($tikkaA, [$aId, $bId], [$tikkaB->id => ['price' => '210', 'is_available' => false]]);
    expect($tikkaB->refresh()->price)->toBe('210.00')->and($tikkaB->is_available)->toBeFalse()
        ->and($tikkaA->refresh()->price)->toBe('200.00');

    expect(fn () => $sync->setPrices($tikkaA, [$aId, $bId], [$tikkaA->id => ['price' => '-5']]))->toThrow(DomainException::class);

    // Outlets outside the list are never changed.
    $sync->setPrices($tikkaA, [$aId], [$tikkaB->id => ['price' => '1']]);
    expect($tikkaB->refresh()->price)->toBe('210.00');
});

it('switches outlet in the web panel and copies the menu from the Outlets page', function () {
    $c = chainOfTwo();
    $bId = $c['b']['restaurant']->id;
    $this->actingAs($c['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $this->get('/app/outlets')->assertOk()->assertSee('Dosa Hub Surat');
    $this->get('/app/outlet-prices?item='.$c['a']['items'][0]->id)->assertOk();
    $this->get('/app/menu-items')->assertOk()->assertDontSee('Surti Locho');

    Livewire::test(OutletsPage::class)->call('switchTo', $bId)->assertRedirect();
    expect(session(Outlets::SESSION_KEY))->toBe($bId);

    $this->withSession([Outlets::SESSION_KEY => $bId])->get('/app/menu-items')->assertOk()->assertSee('Surti Locho');

    // A tampered session pointing outside the chain falls back to the login's own outlet.
    $outside = Support::restaurant('Somewhere Else');
    $this->withSession([Outlets::SESSION_KEY => $outside['restaurant']->id])->get('/app/menu-items')->assertOk()->assertDontSee('Surti Locho');

    session()->forget(Outlets::SESSION_KEY);
    Livewire::test(OutletsPage::class)
        ->callAction('copyMenu', data: ['from' => $bId, 'to' => [$c['a']['restaurant']->id], 'copy_prices' => false])
        ->assertHasNoActionErrors();
    expect(MenuItem::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $c['a']['restaurant']->id)->where('name', 'Surti Locho')->exists())->toBeTrue();
});

it('saves prices by outlet from the web panel', function () {
    $c = chainOfTwo();
    app(MenuSync::class)->copy($c['a']['restaurant']->id, $c['b']['restaurant']->id);
    $this->actingAs($c['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $tikkaB = $c['b']['items'][0]->refresh();

    Livewire::test(OutletPrices::class)
        ->set('itemId', $c['a']['items'][0]->id)
        ->assertSee('Dosa Hub Surat')
        ->set('rows.'.$tikkaB->id.'.price', '230')
        ->call('save');

    expect($tikkaB->refresh()->price)->toBe('230.00');
});

it('hides chain pages from single-outlet logins', function () {
    $d = Support::restaurant();
    $this->actingAs($d['owner']);
    $this->get('/app/outlets')->assertForbidden();
    $this->get('/app/outlet-prices')->assertForbidden();
});

it('lets the platform admin set up a chain', function () {
    $a = Support::restaurant('Spice One');
    $b = Support::restaurant('Spice Two');
    $taken = Support::restaurant('Taken Place');
    $other = Chain::query()->create(['name' => 'Other brand']);
    Restaurant::query()->whereKey($taken['restaurant']->id)->update(['chain_id' => $other->id]);

    $u = new User(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'password']);
    $u->is_platform_admin = true;
    $u->save();
    $this->actingAs($u);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->get('/admin/chains')->assertOk();

    // A restaurant already in another chain is not offered.
    Livewire::test(CreateChain::class)
        ->fillForm(['name' => 'Spice', 'outlet_ids' => [(string) $taken['restaurant']->id]])
        ->call('create')
        ->assertHasFormErrors(['outlet_ids.0']);

    Livewire::test(CreateChain::class)
        ->fillForm([
            'name' => 'Spice',
            'outlet_ids' => [(string) $a['restaurant']->id, (string) $b['restaurant']->id],
        ])
        ->fillForm(['user_ids' => [(string) $a['owner']->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    $chain = Chain::query()->where('name', 'Spice')->firstOrFail();

    // The sync itself never moves another chain's outlet or adds a login from outside the chain.
    app(ChainMembers::class)->sync($chain, [$a['restaurant']->id, $b['restaurant']->id, $taken['restaurant']->id], [$a['owner']->id, $taken['owner']->id]);

    expect($a['restaurant']->refresh()->chain_id)->toBe($chain->id)
        ->and($b['restaurant']->refresh()->chain_id)->toBe($chain->id)
        ->and($taken['restaurant']->refresh()->chain_id)->toBe($other->id)
        ->and($a['owner']->refresh()->chain_id)->toBe($chain->id)
        ->and($taken['owner']->refresh()->chain_id)->toBeNull()
        ->and(app(Outlets::class)->allowedIds($a['owner']))->toHaveCount(2);
});
