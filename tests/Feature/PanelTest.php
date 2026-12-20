<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Restaurants\Pages\CreateRestaurant;
use App\Filament\App\Pages\Kitchen;
use App\Filament\App\Pages\SalesReport;
use App\Filament\App\Pages\TableBoard;
use App\Filament\App\Resources\Orders\Pages\CreateOrder;
use App\Filament\App\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Support;

function admin(): User
{
    $u = new User(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'password']);
    $u->is_platform_admin = true;
    $u->save();

    return $u;
}

it('lets a platform admin add a restaurant with its owner login', function () {
    $this->actingAs(admin());
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(CreateRestaurant::class)
        ->fillForm([
            'name' => 'Spice Hub', 'plan' => 'free', 'status' => 'active', 'invoice_prefix' => 'SH',
            'default_gst_rate' => 5, 'service_charge_percent' => 0, 'prices_include_gst' => false,
            'owner_name' => 'Asha', 'owner_email' => 'asha@spicehub.test', 'owner_password' => 'secret123',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $r = Restaurant::query()->where('name', 'Spice Hub')->firstOrFail();
    $owner = User::query()->where('email', 'asha@spicehub.test')->firstOrFail();
    expect($owner->restaurant_id)->toBe($r->id)->and($owner->role?->value)->toBe('owner')->and($owner->canUseRestaurant())->toBeTrue();
});

it('keeps platform admins out of the restaurant panel', function () {
    $this->actingAs(admin())->get('/admin/restaurants')->assertOk();
    $this->get('/app')->assertForbidden();
});

it('keeps restaurant staff out of the admin panel', function () {
    $d = Support::restaurant();
    $this->actingAs($d['owner'])->get('/app')->assertOk();
    $this->get('/admin')->assertForbidden();
});

it('renders the restaurant panel pages', function () {
    $d = Support::restaurant();
    $this->actingAs($d['owner']);
    foreach (['/app', '/app/tables', '/app/orders', '/app/orders/create', '/app/kitchen', '/app/invoices', '/app/reports', '/app/settings', '/app/staff', '/app/menu-items', '/app/menu-categories', '/app/dining-tables'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('takes an order and bills it from the web panel', function () {
    $d = Support::restaurant();
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    Livewire::test(CreateOrder::class)
        ->fillForm([
            'type' => 'dine_in', 'dining_table_id' => $d['tables'][1]->id, 'send_to_kitchen' => true,
            'lines' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1, 'notes' => null]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->where('restaurant_id', $d['restaurant']->id)->latest('id')->firstOrFail();
    expect($order->dining_table_id)->toBe($d['tables'][1]->id)->and($order->kots()->count())->toBe(1);

    Livewire::test(TableBoard::class)->assertSee('T2');
    Livewire::test(Kitchen::class)->assertSee('Paneer Tikka');

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('bill', data: ['payments' => [['mode' => 'card', 'amount' => null, 'reference' => null]]]);

    expect($order->refresh()->status)->toBe(Order::STATUS_BILLED)
        ->and($order->invoice?->grand_total)->toBe('210.00');

    Livewire::test(SalesReport::class)->assertSee('210.00');
});
