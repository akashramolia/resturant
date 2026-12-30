<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\OrderService;
use App\Domain\TokenQueue;
use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Models\Kot;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KitchenController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(): JsonResponse
    {
        $kots = Kot::query()->whereIn('status', ['pending', 'preparing', 'ready'])
            ->whereHas('order', TokenQueue::kitchenOrders(...))
            ->with(['order.diningTable', 'items'])->orderBy('id')->limit(100)->get();

        return response()->json(['data' => $kots->map(fn (Kot $k) => ApiPresenter::kot($k))->all()]);
    }

    public function itemStatus(Request $request, OrderItem $item): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['pending', 'preparing', 'ready', 'served'])]]);
        $this->orders->setItemStatus($item, ItemStatus::from($data['status']));

        return response()->json(['data' => ApiPresenter::item($item->refresh())]);
    }

    public function kotStatus(Request $request, Kot $kot): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['pending', 'preparing', 'ready', 'served'])]]);
        $kot = $this->orders->setKotStatus($kot, ItemStatus::from($data['status']));

        return response()->json(['data' => ApiPresenter::kot($kot)]);
    }
}
