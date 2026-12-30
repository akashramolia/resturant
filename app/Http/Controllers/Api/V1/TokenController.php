<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\TokenQueue;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Token queue for the app: today's preparing and ready tokens, and moving a token along. */
class TokenController extends Controller
{
    public function __construct(private readonly TokenQueue $tokens) {}

    public function index(Request $request): JsonResponse
    {
        $this->assertCanUse($request);
        $restaurant = app(CurrentRestaurant::class)->get() ?? abort(403);
        $board = $this->tokens->board();

        return response()->json([
            'enabled' => $restaurant->token_enabled,
            'display_url' => $restaurant->token_enabled ? $this->tokens->displayUrl($restaurant) : null,
            'preparing' => $board['preparing']->map(fn (Order $o) => ApiPresenter::token($o))->values()->all(),
            'ready' => $board['ready']->map(fn (Order $o) => ApiPresenter::token($o))->values()->all(),
        ]);
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $this->assertCanUse($request);
        $data = $request->validate(['status' => ['required', Rule::in(TokenQueue::STATUSES)]]);
        $order = $this->tokens->setStatus($order, $data['status']);

        return response()->json(['data' => ApiPresenter::token($order)]);
    }

    private function assertCanUse(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canTakeOrders() || $user->canBill() || $user->canUseKitchen(), 403, 'Your role cannot use the token queue.');
    }
}
