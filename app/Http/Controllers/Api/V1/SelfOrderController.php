<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\SelfOrderService;
use App\Http\Controllers\Controller;
use App\Models\SelfOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff side of QR table and kiosk orders: list, accept, reject. */
class SelfOrderController extends Controller
{
    public function __construct(private readonly SelfOrderService $selfOrders) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', SelfOrder::STATUS_PENDING);
        $q = SelfOrder::query()->with(['diningTable', 'items']);
        if ($status === SelfOrder::STATUS_PENDING) {
            $q->where('status', SelfOrder::STATUS_PENDING)->oldest('id');
        } else {
            $q->where('status', '!=', SelfOrder::STATUS_PENDING)->whereDate('order_date', now()->toDateString())->latest('id');
        }

        return response()->json(['data' => $q->limit(100)->get()->map(fn (SelfOrder $s) => ApiPresenter::selfOrder($s))->all()]);
    }

    public function accept(Request $request, SelfOrder $selfOrder): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot take orders.');
        $data = $request->validate(['send_to_kitchen' => ['nullable', 'boolean']]);
        $order = $this->selfOrders->accept($selfOrder, $user, (bool) ($data['send_to_kitchen'] ?? true));

        return response()->json(['data' => ApiPresenter::selfOrder($selfOrder->refresh()), 'order' => ApiPresenter::order($order)]);
    }

    public function reject(Request $request, SelfOrder $selfOrder): JsonResponse
    {
        $user = $this->staff($request);
        abort_unless($user->canTakeOrders(), 403, 'Your role cannot take orders.');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:160']]);
        $self = $this->selfOrders->reject($selfOrder, $user, $data['reason'] ?? null);

        return response()->json(['data' => ApiPresenter::selfOrder($self)]);
    }

    private function staff(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
