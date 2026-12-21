<?php

declare(strict_types=1);

use App\Domain\CustomerLoyalty;
use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Domain\SmsOffers;
use App\Enums\UserRole;
use App\Filament\App\Resources\Customers\Pages\ViewCustomer;
use App\Filament\App\Resources\Orders\Pages\ViewOrder;
use App\Filament\App\Resources\SmsCampaigns\Pages\ManageSmsCampaigns;
use App\Models\Customer;
use App\Models\Feedback;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Sms\SmsSender;
use App\Support\CurrentRestaurant;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\FailingSmsSender;
use Tests\Feature\Support;

/** Restaurant with loyalty on: 5 points per Rs 100, 1 point = Rs 1, 50 points before redeeming. */
function loyaltyDiner(string $name = 'Test Diner'): array
{
    return Support::restaurant($name, ['loyalty_enabled' => true, 'loyalty_points_per_100' => 5, 'loyalty_point_value' => 1, 'loyalty_min_redeem' => 50]);
}

/** Takeaway order for one Paneer Tikka (200 + 5% = 210). Returns the order id. */
function tikkaOrder(array $d): int
{
    return (int) test()->postJson('/api/v1/orders', ['type' => 'takeaway', 'items' => [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]])->json('data.id');
}

function giveCustomer(array $d, string $phone, int $points, string $name = 'Ravi'): Customer
{
    app(CurrentRestaurant::class)->set($d['restaurant']->id);
    $c = Customer::query()->create(['phone' => $phone, 'name' => $name, 'points_balance' => $points]);
    app(CurrentRestaurant::class)->set(null);

    return $c;
}

it('normalises Indian mobile numbers', function () {
    expect(Customer::normalisePhone('+91 98765-43210'))->toBe('9876543210')
        ->and(Customer::normalisePhone('09876543210'))->toBe('9876543210')
        ->and(Customer::normalisePhone('919876543210'))->toBe('9876543210')
        ->and(Customer::normalisePhone('12345'))->toBeNull()
        ->and(Customer::normalisePhone('5876543210'))->toBeNull()
        ->and(Customer::normalisePhone(null))->toBeNull();
});

it('creates the customer, gives points and a feedback link when a bill has a phone number', function () {
    $d = loyaltyDiner();
    Sanctum::actingAs($d['owner']);

    $inv = $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', ['customer_name' => 'Ravi Patel', 'customer_phone' => '+91 98765 43210'])
        ->assertCreated()->json('data');

    // 210 x 5 / 100 = 10.5 -> 10 points.
    expect($inv['customer']['phone'])->toBe('9876543210')
        ->and($inv['loyalty'])->toBe(['earned' => 10, 'redeemed' => 0, 'balance' => 10])
        ->and($inv['feedback_url'])->toContain('/feedback/');

    $c = $this->getJson('/api/v1/customers/lookup?phone=9876543210')->assertOk()->json('data');
    expect($c['name'])->toBe('Ravi Patel')->and($c['visits'])->toBe(1)->and($c['total_spent'])->toBe('210.00')
        ->and($c['points_balance'])->toBe(10)->and($c['redeemable_value'])->toBe('0.00');

    // Second visit adds to the same customer.
    $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', ['customer_phone' => '9876543210'])->assertCreated();
    $this->getJson('/api/v1/customers/lookup?phone=09876543210')->assertJsonPath('data.visits', 2)->assertJsonPath('data.points_balance', 20);
    $this->getJson('/api/v1/customers/lookup?phone=9000000000')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

    $this->get($inv['print_url'])->assertOk()->assertSee('Loyalty points')->assertSee($inv['feedback_url']);
});

it('does not give points when loyalty is off, but still keeps the customer', function () {
    $d = Support::restaurant();
    Sanctum::actingAs($d['owner']);

    $inv = $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', ['customer_phone' => '9876543210'])->assertCreated()->json('data');

    expect($inv['loyalty'])->toBe(['earned' => 0, 'redeemed' => 0, 'balance' => 0]);
    $this->getJson('/api/v1/customers/lookup?phone=9876543210')->assertJsonPath('data.visits', 1);
});

it('lets the customer pay part of a bill with points', function () {
    $d = loyaltyDiner();
    giveCustomer($d, '9876543210', 120);
    Sanctum::actingAs($d['owner']);

    $inv = $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', [
        'customer_phone' => '9876543210',
        'payments' => [['mode' => 'loyalty', 'amount' => 100], ['mode' => 'cash', 'amount' => 110]],
    ])->assertCreated()->json('data');

    // Points earned only on the Rs 110 paid in cash: 5.5 -> 5. GST is on the full bill.
    expect($inv['grand_total'])->toBe('210.00')->and($inv['cgst'])->toBe('5.00')
        ->and($inv['loyalty'])->toBe(['earned' => 5, 'redeemed' => 100, 'balance' => 25]);

    $this->getJson('/api/v1/reports/summary')->assertJsonPath('data.net_sales', '210.00');
    expect(collect($this->getJson('/api/v1/reports/summary')->json('data.payment_modes'))->pluck('amount', 'mode')->all())
        ->toBe(['loyalty' => '100.00', 'cash' => '110.00']);
});

it('refuses to use points without a phone, below the minimum or beyond the balance, and does not use up a bill number', function () {
    $d = loyaltyDiner();
    giveCustomer($d, '9876543210', 120);
    giveCustomer($d, '9123456780', 40, 'Meena');
    Sanctum::actingAs($d['owner']);
    $order = tikkaOrder($d);
    $pay = fn (int $points) => [['mode' => 'loyalty', 'amount' => $points], ['mode' => 'cash', 'amount' => 210 - $points]];

    $this->postJson('/api/v1/orders/'.$order.'/bill', ['payments' => $pay(50)])->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_REQUIRED');
    $this->postJson('/api/v1/orders/'.$order.'/bill', ['customer_phone' => '9876543210', 'payments' => $pay(150)])
        ->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_POINTS');
    $this->postJson('/api/v1/orders/'.$order.'/bill', ['customer_phone' => '9123456780', 'payments' => $pay(20)])
        ->assertStatus(422)->assertJsonPath('code', 'BELOW_MIN_REDEEM');

    expect(Invoice::query()->withoutGlobalScope('restaurant')->count())->toBe(0)
        ->and(Order::query()->withoutGlobalScope('restaurant')->find($order)?->status)->toBe(Order::STATUS_OPEN)
        ->and(Customer::query()->withoutGlobalScope('restaurant')->where('phone', '9876543210')->value('points_balance'))->toBe(120);

    $this->postJson('/api/v1/orders/'.$order.'/bill', ['customer_phone' => '9876543210', 'payments' => $pay(50)])
        ->assertCreated()->assertJsonPath('data.number', fn (string $n) => str_ends_with($n, '/0001'));
});

it('takes back points and the visit when a bill is cancelled', function () {
    $d = loyaltyDiner();
    giveCustomer($d, '9876543210', 120);
    Sanctum::actingAs($d['owner']);
    $inv = $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', [
        'customer_phone' => '9876543210', 'payments' => [['mode' => 'loyalty', 'amount' => 60], ['mode' => 'upi', 'amount' => 150]],
    ])->json('data');
    // 120 - 60 + 7 = 67.
    expect($inv['loyalty']['balance'])->toBe(67);

    app(CurrentRestaurant::class)->set($d['restaurant']->id);
    $invoice = Invoice::query()->findOrFail($inv['id']);
    app(CustomerLoyalty::class)->reverseBill($invoice);
    app(CustomerLoyalty::class)->reverseBill($invoice); // second call does nothing

    $c = Customer::query()->where('phone', '9876543210')->firstOrFail();
    expect($c->points_balance)->toBe(120)->and($c->visits)->toBe(0)->and($c->total_spent)->toBe('0.00')
        ->and(LoyaltyTransaction::query()->where('type', 'reverse')->count())->toBe(1);
});

it('keeps customers apart between restaurants and from waiters', function () {
    $a = loyaltyDiner('Alpha');
    $b = loyaltyDiner('Beta');
    $alphaCustomer = giveCustomer($a, '9876543210', 100);
    giveCustomer($b, '9876543210', 60, 'Same phone at Beta');

    Sanctum::actingAs($b['owner']);
    $this->getJson('/api/v1/customers/'.$alphaCustomer->id)->assertNotFound();
    $this->patchJson('/api/v1/customers/'.$alphaCustomer->id, ['name' => 'X'])->assertNotFound();
    $this->getJson('/api/v1/customers')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Same phone at Beta');
    $this->getJson('/api/v1/customers/lookup?phone=9876543210')->assertJsonPath('data.points_balance', 60);
    // Beta cannot spend Alpha's points.
    $o = tikkaOrder($b);
    $this->postJson('/api/v1/orders/'.$o.'/bill', ['customer_phone' => '9876543210', 'payments' => [['mode' => 'loyalty', 'amount' => 100], ['mode' => 'cash', 'amount' => 110]]])
        ->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_POINTS');

    $waiter = Support::staff($a['restaurant'], UserRole::Waiter, 'waiter@test.local');
    Sanctum::actingAs($waiter);
    $this->getJson('/api/v1/customers')->assertForbidden();
    $this->getJson('/api/v1/customers/lookup?phone=9876543210')->assertForbidden();

    Sanctum::actingAs($a['owner']);
    $this->patchJson('/api/v1/customers/'.$alphaCustomer->id, ['name' => 'Ravi P', 'sms_opt_in' => false])
        ->assertOk()->assertJsonPath('data.name', 'Ravi P')->assertJsonPath('data.sms_opt_in', false);
    $this->getJson('/api/v1/customers/'.$alphaCustomer->id)->assertOk()->assertJsonPath('data.redeemable_value', '100.00');
});

it('takes guest feedback once from the link on the bill', function () {
    $d = loyaltyDiner();
    Sanctum::actingAs($d['owner']);
    $inv = $this->postJson('/api/v1/orders/'.tikkaOrder($d).'/bill', ['customer_phone' => '9876543210'])->json('data');
    $path = parse_url($inv['feedback_url'], PHP_URL_PATH);
    auth()->forgetGuards();

    $this->get($path)->assertOk()->assertSee('Test Diner')->assertSee('How was your visit overall?');
    $this->post($path, ['comment' => 'no stars'])->assertSessionHasErrors('overall');
    $this->post($path, ['overall' => 5, 'food' => 4, 'comment' => 'Lovely dosa'])->assertRedirect();
    $this->post($path, ['overall' => 1, 'comment' => 'changed my mind']);

    $fb = Feedback::query()->withoutGlobalScope('restaurant')->firstOrFail();
    expect($fb->overall)->toBe(5)->and($fb->food)->toBe(4)->and($fb->comment)->toBe('Lovely dosa')->and($fb->customer_id)->not->toBeNull();
    $this->get($path)->assertSee('Thank you for your feedback');
    $this->get('/feedback/'.str_repeat('a', 20))->assertNotFound();
    $this->get('/feedback/short')->assertNotFound();
});

it('sends SMS offers only to customers who agreed, through the configured driver', function () {
    $a = loyaltyDiner('Alpha');
    $b = loyaltyDiner('Beta');
    giveCustomer($b, '9000000001', 0, 'Beta guest');
    app(CurrentRestaurant::class)->set($a['restaurant']->id);
    Customer::query()->create(['phone' => '9000000002', 'name' => 'Asha Shah', 'last_visit_at' => now()->subDays(3)]);
    Customer::query()->create(['phone' => '9000000003', 'name' => 'Old Friend', 'last_visit_at' => now()->subDays(90)]);
    Customer::query()->create(['phone' => '9000000004', 'name' => 'No Thanks', 'sms_opt_in' => false, 'last_visit_at' => now()]);

    $offers = app(SmsOffers::class);
    expect($offers->count('all', null))->toBe(2)
        ->and($offers->count('recent', 30))->toBe(1)
        ->and($offers->count('lapsed', 30))->toBe(1)
        ->and($offers->count('top', null))->toBe(2);

    $c = SmsCampaign::query()->create(['name' => 'Weekend', 'message' => 'Hi {name}, 10% off at {restaurant}!', 'audience' => 'all']);
    $offers->send($c); // queue is sync in tests

    $c->refresh();
    expect($c->status)->toBe(SmsCampaign::SENT)->and($c->recipients)->toBe(2)->and($c->sent)->toBe(2)->and($c->driver)->toBe('log')
        ->and(SmsMessage::query()->where('phone', '9000000002')->value('body'))->toBe('Hi Asha, 10% off at Alpha!')
        ->and(SmsMessage::query()->pluck('status')->unique()->all())->toBe(['logged'])
        ->and(SmsMessage::query()->withoutGlobalScope('restaurant')->where('phone', '9000000001')->exists())->toBeFalse();

    expect(fn () => $offers->send($c))->toThrow(DomainException::class);
});

it('marks failed messages from the SMS provider', function () {
    $d = loyaltyDiner();
    giveCustomer($d, '9000000002', 0);
    app()->bind(SmsSender::class, fn () => new FailingSmsSender);
    app(CurrentRestaurant::class)->set($d['restaurant']->id);
    $c = SmsCampaign::query()->create(['name' => 'X', 'message' => 'Hello', 'audience' => 'all']);
    app(SmsOffers::class)->send($c);

    expect($c->refresh()->status)->toBe(SmsCampaign::FAILED)->and($c->failed)->toBe(1)
        ->and(SmsMessage::query()->value('error'))->toBe('Template not approved');
});

it('renders the customer screens and bills with points from the web panel', function () {
    $d = loyaltyDiner();
    $c = giveCustomer($d, '9876543210', 80);
    $this->actingAs($d['owner']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    foreach (['/app/customers', '/app/customers/'.$c->id, '/app/feedback', '/app/sms-campaigns', '/app/loyalty-settings'] as $url) {
        $this->get($url)->assertOk();
    }

    Livewire::test(ViewCustomer::class, ['record' => $c->getRouteKey()])
        ->callAction('adjustPoints', data: ['points' => 20, 'note' => 'Birthday'])
        ->assertHasNoActionErrors();
    expect($c->refresh()->points_balance)->toBe(100);

    Livewire::test(ManageSmsCampaigns::class)
        ->callAction('create', data: ['name' => 'Diwali', 'audience' => 'all', 'message' => 'Hi {name}'])
        ->assertHasNoActionErrors();
    expect(SmsCampaign::query()->where('name', 'Diwali')->value('status'))->toBe('draft');

    app(CurrentRestaurant::class)->set($d['restaurant']->id);
    $order = app(OrderService::class)->create($d['restaurant'], $d['owner'], ['type' => 'takeaway'], [['menu_item_id' => $d['items'][0]->id, 'quantity' => 1]]);
    app(CurrentRestaurant::class)->set(null);
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('bill', data: [
            'customer_phone' => '9876543210',
            'payments' => [['mode' => 'loyalty', 'amount' => 100, 'reference' => null], ['mode' => 'cash', 'amount' => 110, 'reference' => null]],
        ]);
    expect($order->refresh()->status)->toBe(Order::STATUS_BILLED)->and($c->refresh()->points_balance)->toBe(5);
});

it('keeps customer screens from waiters', function () {
    $d = loyaltyDiner();
    $this->actingAs(Support::staff($d['restaurant'], UserRole::Waiter, 'waiter@test.local'));
    foreach (['/app/customers', '/app/feedback', '/app/sms-campaigns', '/app/loyalty-settings'] as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('drains the job queue inside the scheduler, without starting a process', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => $e->description === 'drain-queue');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('* * * * *');
});
