<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guest;

use App\Domain\TokenQueue;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Customer queue screen for a TV or tablet at the counter: preparing and ready token numbers.
 * No sign-in and no session: the hard-to-guess token in the link is the access check. Shows token
 * numbers only, never names, phone numbers or amounts.
 */
class QueueDisplayController extends Controller
{
    public function __construct(private readonly TokenQueue $tokens) {}

    public function show(string $token): Response
    {
        $restaurant = $this->tokens->restaurantForDisplay($token);
        if (! $restaurant) {
            return response()->view('guest.unavailable', [], 404);
        }

        return response()->view('queue.display', [
            'restaurantName' => $restaurant->name,
            'dataUrl' => route('queue.api', ['token' => $token]),
            'board' => $this->present(),
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function data(string $token): JsonResponse
    {
        $restaurant = $this->tokens->restaurantForDisplay($token);
        abort_unless($restaurant !== null, 404);

        return response()->json(['data' => $this->present()])->header('Cache-Control', 'no-store');
    }

    /** @return array{preparing: list<int>, ready: list<int>} */
    private function present(): array
    {
        $board = $this->tokens->board(forCustomers: true);

        return [
            'preparing' => $board['preparing']->map(fn (Order $o): int => (int) $o->token_number)->values()->all(),
            'ready' => $board['ready']->map(fn (Order $o): int => (int) $o->token_number)->values()->all(),
        ];
    }
}
