<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\InventoryService;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Inventory for the app: stock, purchases, wastage, stock counts and the stock report. Owner and manager only. */
class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function items(Request $request): JsonResponse
    {
        $this->authorizeManage($request);
        $q = InventoryItem::query()->orderBy('name');
        if (! $request->boolean('include_inactive')) {
            $q->where('is_active', true);
        }
        if ($request->boolean('low')) {
            $q->where('low_stock_level', '>', 0)->whereColumn('current_stock', '<=', 'low_stock_level');
        }

        return response()->json([
            'data' => $q->get()->map(fn (InventoryItem $i) => self::item($i))->values()->all(),
            'meta' => ['low_count' => $this->inventory->lowStock()->count(), 'units' => InventoryItem::UNITS],
        ]);
    }

    public function storeItem(Request $request): JsonResponse
    {
        $user = $this->authorizeManage($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'in:'.implode(',', array_keys(InventoryItem::UNITS))],
            'opening_stock' => ['nullable', 'numeric', 'min:0'],
            'low_stock_level' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $item = $this->inventory->createItem([
            'name' => (string) $data['name'],
            'unit' => (string) $data['unit'],
            'opening_stock' => (string) ($data['opening_stock'] ?? '0'),
            'low_stock_level' => (string) ($data['low_stock_level'] ?? '0'),
            'cost_price' => (string) ($data['cost_price'] ?? '0'),
        ], $user);

        return response()->json(['data' => self::item($item)], 201);
    }

    public function wastage(Request $request, InventoryItem $item): JsonResponse
    {
        $user = $this->authorizeManage($request);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0'], 'note' => ['nullable', 'string', 'max:255']]);
        $item = $this->inventory->recordWastage($item, (string) $data['quantity'], $data['note'] ?? null, $user);

        return response()->json(['data' => self::item($item)]);
    }

    public function count(Request $request, InventoryItem $item): JsonResponse
    {
        $user = $this->authorizeManage($request);
        $data = $request->validate(['counted' => ['required', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:255']]);
        $item = $this->inventory->recordCount($item, (string) $data['counted'], $data['note'] ?? null, $user);

        return response()->json(['data' => self::item($item)]);
    }

    public function movements(Request $request, InventoryItem $item): JsonResponse
    {
        $this->authorizeManage($request);
        $list = StockMovement::query()->with(['invoice', 'purchase.supplier'])->where('inventory_item_id', $item->id)
            ->latest('id')->limit(100)->get();

        return response()->json(['data' => $list->map(fn (StockMovement $m) => [
            'id' => $m->id, 'at' => $m->moved_at->toIso8601String(), 'type' => $m->type,
            'type_label' => StockMovement::TYPES[$m->type] ?? $m->type,
            'quantity' => InventoryItem::qty($m->quantity), 'balance_after' => InventoryItem::qty($m->balance_after),
            'reference' => $m->invoice?->number ?? $m->purchase?->supplier?->name, 'note' => $m->note,
        ])->all()]);
    }

    public function suppliers(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        return response()->json(['data' => Supplier::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Supplier $s) => ['id' => $s->id, 'name' => $s->name, 'phone' => $s->phone])->all()]);
    }

    public function purchases(Request $request): JsonResponse
    {
        $this->authorizeManage($request);
        [$from, $to] = $this->range($request, 30);
        $list = Purchase::query()->with(['supplier', 'items.inventoryItem'])
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])->latest('purchase_date')->latest('id')->get();

        return response()->json(['data' => $list->map(fn (Purchase $p) => self::purchase($p))->all()]);
    }

    public function storePurchase(Request $request): JsonResponse
    {
        $user = $this->authorizeManage($request);
        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'supplier_name' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date'],
            'bill_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.inventory_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $purchase = $this->inventory->recordPurchase(
            [
                'supplier_id' => $data['supplier_id'] ?? null,
                'supplier_name' => $data['supplier_name'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? null,
                'bill_number' => $data['bill_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            array_values(array_map(fn (array $l): array => [
                'inventory_item_id' => (int) $l['inventory_item_id'],
                'quantity' => (string) $l['quantity'],
                'unit_price' => (string) ($l['unit_price'] ?? '0'),
            ], $data['items'])),
            $user,
        );

        return response()->json(['data' => self::purchase($purchase)], 201);
    }

    public function cancelPurchase(Request $request, Purchase $purchase): JsonResponse
    {
        $user = $this->authorizeManage($request);
        $this->inventory->cancelPurchase($purchase, $user);

        return response()->json(['data' => self::purchase($purchase->refresh())]);
    }

    public function report(Request $request): JsonResponse
    {
        $this->authorizeManage($request);
        [$from, $to] = $this->range($request, 0);

        return response()->json(['data' => $this->inventory->report($from, $to)]);
    }

    /** @return array<string, mixed> */
    public static function item(InventoryItem $i): array
    {
        return [
            'id' => $i->id, 'name' => $i->name, 'unit' => $i->unit,
            'current_stock' => InventoryItem::qty($i->current_stock), 'low_stock_level' => InventoryItem::qty($i->low_stock_level),
            'cost_price' => Money::str($i->cost_price), 'stock_value' => $i->stockValue(),
            'is_low' => $i->isLow(), 'is_active' => $i->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public static function purchase(Purchase $p): array
    {
        $p->loadMissing(['supplier', 'items.inventoryItem']);

        return [
            'id' => $p->id, 'date' => $p->purchase_date->toDateString(), 'supplier' => $p->supplier?->name,
            'bill_number' => $p->bill_number, 'notes' => $p->notes, 'total' => Money::str($p->total), 'status' => $p->status,
            'items' => $p->items->map(fn (PurchaseItem $i) => [
                'inventory_item_id' => $i->inventory_item_id, 'name' => $i->inventoryItem?->name, 'unit' => $i->inventoryItem?->unit,
                'quantity' => InventoryItem::qty($i->quantity), 'unit_price' => Money::str($i->unit_price), 'amount' => Money::str($i->amount),
            ])->all(),
        ];
    }

    private function authorizeManage(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canManage(), 403, 'Only owner or manager can use inventory.');

        return $user;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(Request $request, int $defaultDays): array
    {
        try {
            $to = CarbonImmutable::parse((string) $request->query('to', now()->toDateString()));
            $from = CarbonImmutable::parse((string) $request->query('from', $to->subDays($defaultDays)->toDateString()));
        } catch (Throwable) {
            $to = CarbonImmutable::today();
            $from = $to->subDays($defaultDays);
        }

        return $to->lessThan($from) ? [$from, $from] : [$from, $to];
    }
}
