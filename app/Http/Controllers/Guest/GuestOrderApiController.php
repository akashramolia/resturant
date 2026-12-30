<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guest;

use App\Domain\SelfOrderService;
use App\Http\Controllers\Controller;
use App\Models\DiningTable;
use App\Models\Restaurant;
use App\Models\SelfOrder;
use App\Support\CurrentRestaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public JSON for the QR and kiosk pages. Rate limited; the token in the link is the access check. */
class GuestOrderApiController extends Controller
{
    public function __construct(private readonly SelfOrderService $selfOrders) {}

    public function placeTable(Request $request, string $token): JsonResponse
    {
        $table = $this->selfOrders->tableForToken($token);
        abort_unless($table !== null, 404);
        /** @var Restaurant $restaurant */
        $restaurant = $table->restaurant;

        return $this->place($request, $restaurant, $table);
    }

    public function placeKiosk(Request $request, string $token): JsonResponse
    {
        $restaurant = $this->selfOrders->restaurantForKiosk($token);
        abort_unless($restaurant !== null, 404);

        return $this->place($request, $restaurant, null);
    }

    public function status(string $publicToken): JsonResponse
    {
        abort_unless(strlen($publicToken) >= 20 && strlen($publicToken) <= 48, 404);
        $self = SelfOrder::query()->withoutGlobalScope('restaurant')->where('public_token', $publicToken)->firstOrFail();
        app(CurrentRestaurant::class)->set($self->restaurant_id);

        return response()->json(['data' => $this->present($self)]);
    }

    private function place(Request $request, Restaurant $restaurant, ?DiningTable $table): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.SelfOrderService::MAX_LINES],
            'items.*.menu_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.SelfOrderService::MAX_QTY],
            'items.*.notes' => ['nullable', 'string', 'max:120'],
            'customer_name' => [$table ? 'nullable' : 'required', 'string', 'max:80'],
            'customer_phone' => ['nullable', 'string', 'regex:/^[0-9+ ]{6,20}$/'],
            'notes' => ['nullable', 'string', 'max:255'],
            // Honeypot: people never see this field, simple bots fill it in.
            'website' => ['nullable', 'string', 'max:0'],
        ]);
        $items = [];
        foreach ($data['items'] as $row) {
            $items[] = ['menu_item_id' => (int) $row['menu_item_id'], 'quantity' => (int) $row['quantity'], 'notes' => $row['notes'] ?? null];
        }
        $self = $this->selfOrders->place($restaurant, $table, $data, $items, $request->ip());

        return response()->json(['data' => $this->present($self)], 201);
    }

    /** @return array<string, mixed> */
    private function present(SelfOrder $self): array
    {
        return [
            'token' => $self->public_token,
            'code' => $self->code(),
            'status' => $self->status,
            'message' => SelfOrderService::statusText($self),
            'source' => $self->source,
            'queue_token' => $self->order?->token_number,
            'total' => (string) $self->itemTotal(),
            'items' => $self->items->map(fn ($i): array => ['name' => $i->name, 'quantity' => $i->qtyLabel()])->values()->all(),
        ];
    }
}
