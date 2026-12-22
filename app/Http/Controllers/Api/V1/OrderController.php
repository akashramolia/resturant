<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\OrderService;
use App\Enums\OrderType;
use App\Enums\PaymentMode;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', Order::STATUS_OPEN);
        $q = Order::query()->with(['diningTable', 'activeItems', 'invoice'])->latest('id');
        if (in_array($status, [Order::STATUS_OPEN, Order::STATUS_BILLED, Order::STATUS_CANCELLED, Order::STATUS_MERGED], true)) {
            $q->where('status', $status);
        }
        if ($status !== Order::STATUS_OPEN) {
            $q->whereDate('order_date', $request->query('date', now()->toDateString()));
        }

        return response()->json(['data' => $q->limit(200)->get()->map(fn (Order $o) => ApiPresenter::order($o, false))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot take orders.');
        $data = $request->validate([
            'type' => ['required', Rule::enum(OrderType::class)],
            'dining_table_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'send_to_kitchen' => ['nullable', 'boolean'],
            ...$this->itemRules(false),
        ]);
        $order = $this->orders->create(app(CurrentRestaurant::class)->get() ?? abort(403), $user, $data, $this->items($data), (bool) ($data['send_to_kitchen'] ?? false));

        return response()->json(['data' => ApiPresenter::order($order)], 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json(['data' => ApiPresenter::order($order)]);
    }

    public function addItems(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot take orders.');
        $data = $request->validate([...$this->itemRules(true), 'send_to_kitchen' => ['nullable', 'boolean']]);
        $this->orders->addItems($order, $this->items($data));
        if ($data['send_to_kitchen'] ?? false) {
            $this->orders->sendToKitchen($order, $user);
        }

        return response()->json(['data' => ApiPresenter::order($order->refresh())]);
    }

    public function kot(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot take orders.');
        $kot = $this->orders->sendToKitchen($order, $user);

        return response()->json(['data' => ApiPresenter::order($order->refresh()), 'kot' => $kot ? ApiPresenter::kot($kot) : null]);
    }

    public function cancelItem(Request $request, Order $order, OrderItem $item): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($item->order_id === $order->id, 404);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot change orders.');
        abort_if($item->kot_id !== null && ! $user->canBill(), 403, 'Only owner, manager or cashier can cancel an item already sent to the kitchen.');
        $this->orders->cancelItem($item);

        return response()->json(['data' => ApiPresenter::order($order->refresh())]);
    }

    public function preview(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate($this->billRules());

        return response()->json(['data' => $this->orders->preview($order, $data)]);
    }

    public function bill(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canBill(), 403, 'Only owner, manager or cashier can bill.');
        $data = $request->validate([
            ...$this->billRules(),
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'customer_gstin' => ['nullable', 'string', 'size:15'],
            'payments' => ['nullable', 'array', 'max:5'],
            'payments.*.mode' => ['required', 'string', Rule::enum(PaymentMode::class)],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:60'],
        ]);
        $payments = array_values(array_map(fn (array $p): array => [
            'mode' => (string) $p['mode'],
            'amount' => isset($p['amount']) ? (string) $p['amount'] : null,
            'reference' => $p['reference'] ?? null,
        ], $data['payments'] ?? []));
        $invoice = $this->orders->bill($order, $user, $data, $payments);

        return response()->json(['data' => ApiPresenter::invoice($invoice)], 201);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canBill(), 403, 'Only owner, manager or cashier can cancel an order.');
        $this->orders->cancelOrder($order);

        return response()->json(['data' => ApiPresenter::order($order->refresh())]);
    }

    /** Merges other open orders (tables) into this one. Body: {"order_ids": [12, 15]}. */
    public function merge(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot change orders.');
        $data = $request->validate(['order_ids' => ['required', 'array', 'min:1', 'max:20'], 'order_ids.*' => ['required', 'integer']]);
        $merged = $this->orders->mergeOrders($order, array_values(array_map('intval', $data['order_ids'])));

        return response()->json(['data' => ApiPresenter::order($merged)]);
    }

    /** Moves an open dine-in order to a free table. Body: {"dining_table_id": 7}. */
    public function move(Request $request, Order $order): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot change orders.');
        $data = $request->validate(['dining_table_id' => ['required', 'integer']]);
        $moved = $this->orders->moveTable($order, (int) $data['dining_table_id']);

        return response()->json(['data' => ApiPresenter::order($moved->load('diningTable'))]);
    }

    private function staff(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return array<string, list<string>> */
    private function itemRules(bool $required): array
    {
        return [
            'items' => [$required ? 'required' : 'nullable', 'array', 'max:100'],
            'items.*.menu_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, list<string>> */
    private function billRules(): array
    {
        return [
            'discount_type' => ['nullable', 'in:percent,amount'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'service_charge' => ['nullable', 'boolean'],
            'coupon_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{menu_item_id: int, quantity: string, notes: string|null}>
     */
    private function items(array $data): array
    {
        $out = [];
        foreach ((array) ($data['items'] ?? []) as $row) {
            $out[] = ['menu_item_id' => (int) $row['menu_item_id'], 'quantity' => (string) $row['quantity'], 'notes' => $row['notes'] ?? null];
        }

        return $out;
    }
}
