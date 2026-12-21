<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\ItemStatus;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\RecipeItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Inventory: raw materials, recipes, purchases and the stock ledger.
 * Every change to stock goes through apply(), so the ledger always adds up to current_stock.
 * Stock may go below zero: billing is never blocked by inventory.
 */
final class InventoryService
{
    /**
     * @param  array{name: string, unit?: string|null, low_stock_level?: string|int|float|null, cost_price?: string|int|float|null, opening_stock?: string|int|float|null}  $data
     */
    public function createItem(array $data, ?User $user = null): InventoryItem
    {
        $name = trim($data['name']);
        if ($name === '') {
            throw new DomainException('Enter a name for the raw material.', 'NAME_REQUIRED');
        }
        if (InventoryItem::query()->where('name', $name)->exists()) {
            throw new DomainException($name.' is already in your raw materials.', 'DUPLICATE_NAME');
        }
        $unit = $data['unit'] ?? 'kg';
        if (! array_key_exists((string) $unit, InventoryItem::UNITS)) {
            throw new DomainException('Choose a unit from the list.', 'INVALID_UNIT');
        }
        $opening = $this->nonNegative($data['opening_stock'] ?? '0', 'Opening stock');

        return DB::transaction(function () use ($name, $unit, $data, $opening, $user): InventoryItem {
            $item = InventoryItem::query()->create([
                'name' => $name,
                'unit' => $unit,
                'current_stock' => '0',
                'low_stock_level' => (string) $this->nonNegative($data['low_stock_level'] ?? '0', 'Low-stock level')->toScale(3),
                'cost_price' => Money::str($this->nonNegative($data['cost_price'] ?? '0', 'Cost price')),
            ]);
            if ($opening->isPositive()) {
                $this->apply($item, StockMovement::OPENING, $opening, now(), user: $user);
            }

            return $item->refresh();
        });
    }

    /**
     * Replaces the recipe of a menu item.
     *
     * @param  list<array{inventory_item_id: int|string, quantity: string|int|float}>  $lines
     */
    public function setRecipe(MenuItem $menuItem, array $lines): void
    {
        $clean = [];
        foreach ($lines as $line) {
            $id = (int) $line['inventory_item_id'];
            $qty = Money::of($line['quantity'] ?? '0');
            if (! $qty->isPositive()) {
                throw new DomainException('Each recipe line needs a quantity more than zero.', 'INVALID_QUANTITY');
            }
            if (isset($clean[$id])) {
                throw new DomainException('A raw material is listed twice in this recipe.', 'DUPLICATE_LINE');
            }
            if (! InventoryItem::query()->whereKey($id)->exists()) {
                throw new DomainException('That raw material does not exist.', 'ITEM_NOT_FOUND');
            }
            $clean[$id] = (string) $qty->toScale(3, RoundingMode::HalfUp);
        }

        DB::transaction(function () use ($menuItem, $clean): void {
            RecipeItem::query()->where('menu_item_id', $menuItem->id)->delete();
            foreach ($clean as $id => $qty) {
                RecipeItem::query()->create(['restaurant_id' => $menuItem->restaurant_id, 'menu_item_id' => $menuItem->id, 'inventory_item_id' => $id, 'quantity' => $qty]);
            }
        });
    }

    /** @return list<array{inventory_item_id: int, name: string, unit: string, quantity: string}> */
    public function recipe(MenuItem $menuItem): array
    {
        return RecipeItem::query()->with('inventoryItem')->where('menu_item_id', $menuItem->id)->orderBy('id')->get()
            ->map(fn (RecipeItem $r): array => [
                'inventory_item_id' => $r->inventory_item_id,
                'name' => (string) $r->inventoryItem?->name,
                'unit' => (string) $r->inventoryItem?->unit,
                'quantity' => InventoryItem::qty($r->quantity),
            ])->values()->all();
    }

    /** Raw material cost of one portion, at last purchase prices. */
    public function recipeCost(MenuItem $menuItem): string
    {
        $cost = BigDecimal::zero();
        foreach (RecipeItem::query()->with('inventoryItem')->where('menu_item_id', $menuItem->id)->get() as $r) {
            $cost = $cost->plus(Money::of($r->quantity)->multipliedBy(Money::of($r->inventoryItem?->cost_price)));
        }

        return Money::str($cost);
    }

    /**
     * Records stock received from a supplier and updates each material's cost price.
     *
     * @param  array{supplier_id?: int|string|null, supplier_name?: string|null, purchase_date?: string|null, bill_number?: string|null, notes?: string|null}  $data
     * @param  list<array{inventory_item_id: int|string, quantity: string|int|float, unit_price?: string|int|float|null}>  $lines
     */
    public function recordPurchase(array $data, array $lines, ?User $user = null): Purchase
    {
        if ($lines === []) {
            throw new DomainException('Add at least one item to the purchase.', 'NO_ITEMS');
        }
        try {
            $date = CarbonImmutable::parse($data['purchase_date'] ?? now()->toDateString())->startOfDay();
        } catch (Throwable) {
            throw new DomainException('Enter a valid purchase date.', 'INVALID_DATE');
        }
        if ($date->greaterThan(CarbonImmutable::today())) {
            throw new DomainException('The purchase date cannot be in the future.', 'INVALID_DATE');
        }

        return DB::transaction(function () use ($data, $lines, $date, $user): Purchase {
            $supplierId = $this->supplierId($data);
            $purchase = Purchase::query()->create([
                'supplier_id' => $supplierId,
                'purchase_date' => $date->toDateString(),
                'bill_number' => $data['bill_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => Purchase::STATUS_RECEIVED,
                'total' => '0',
                'created_by' => $user?->id,
            ]);
            // Received today counts from now; a back-dated bill counts from that day's end.
            $movedAt = $date->isToday() ? now() : $date->endOfDay();
            $total = BigDecimal::zero();
            $ids = collect($lines)->pluck('inventory_item_id')->map(fn ($v): int => (int) $v)->unique()->sort()->values();
            $items = InventoryItem::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            foreach ($lines as $line) {
                $item = $items->get((int) $line['inventory_item_id']);
                if (! $item instanceof InventoryItem) {
                    throw new DomainException('That raw material does not exist.', 'ITEM_NOT_FOUND');
                }
                $qty = Money::of($line['quantity'] ?? '0');
                if (! $qty->isPositive()) {
                    throw new DomainException('Quantity must be more than zero.', 'INVALID_QUANTITY');
                }
                $price = $this->nonNegative($line['unit_price'] ?? '0', 'Price');
                $amount = Money::round2($qty->multipliedBy($price));
                PurchaseItem::query()->create([
                    'purchase_id' => $purchase->id,
                    'inventory_item_id' => $item->id,
                    'quantity' => (string) $qty->toScale(3, RoundingMode::HalfUp),
                    'unit_price' => Money::str($price),
                    'amount' => (string) $amount,
                ]);
                $total = $total->plus($amount);
                $this->apply($item, StockMovement::PURCHASE, $qty, $movedAt, purchaseId: $purchase->id, user: $user);
                if ($price->isPositive()) {
                    $item->update(['cost_price' => Money::str($price)]);
                }
            }
            $purchase->update(['total' => Money::str($total)]);

            return $purchase->refresh();
        });
    }

    /** Takes a purchase's quantities back out of stock. The purchase stays in the list as cancelled. */
    public function cancelPurchase(Purchase $purchase, ?User $user = null): void
    {
        DB::transaction(function () use ($purchase, $user): void {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                throw new DomainException('This purchase is already cancelled.', 'ALREADY_CANCELLED');
            }
            $lines = $purchase->items()->get();
            $items = InventoryItem::query()->whereIn('id', $lines->pluck('inventory_item_id')->unique()->sort()->values())
                ->lockForUpdate()->get()->keyBy('id');
            foreach ($lines as $line) {
                $item = $items->get($line->inventory_item_id);
                if ($item instanceof InventoryItem) {
                    $this->apply($item, StockMovement::PURCHASE_CANCEL, Money::of($line->quantity)->negated(), now(), purchaseId: $purchase->id, user: $user);
                }
            }
            $purchase->update(['status' => Purchase::STATUS_CANCELLED]);
        });
    }

    public function recordWastage(InventoryItem $item, string|int|float $quantity, ?string $note = null, ?User $user = null): InventoryItem
    {
        $qty = Money::of($quantity);
        if (! $qty->isPositive()) {
            throw new DomainException('Quantity must be more than zero.', 'INVALID_QUANTITY');
        }

        return DB::transaction(function () use ($item, $qty, $note, $user): InventoryItem {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $this->apply($locked, StockMovement::WASTAGE, $qty->negated(), now(), note: $note, user: $user);

            return $locked->refresh();
        });
    }

    /** Sets stock to what was physically counted and records the difference. */
    public function recordCount(InventoryItem $item, string|int|float $counted, ?string $note = null, ?User $user = null): InventoryItem
    {
        $actual = $this->nonNegative($counted, 'Counted stock');

        return DB::transaction(function () use ($item, $actual, $note, $user): InventoryItem {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $diff = $actual->minus(Money::of($locked->current_stock));
            if (! $diff->isZero()) {
                $this->apply($locked, StockMovement::ADJUSTMENT, $diff, now(), note: $note, user: $user);
            }

            return $locked->refresh();
        });
    }

    /** Takes each dish's recipe out of stock for a new bill. Safe to call twice. */
    public function deductForInvoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            if (StockMovement::query()->where('invoice_id', $invoice->id)->where('type', StockMovement::SALE)->exists()) {
                return;
            }
            $sold = [];
            $lines = OrderItem::query()->where('order_id', $invoice->order_id)
                ->where('status', '!=', ItemStatus::Cancelled->value)->whereNotNull('menu_item_id')->get();
            foreach ($lines as $line) {
                $id = (int) $line->menu_item_id;
                $sold[$id] = ($sold[$id] ?? BigDecimal::zero())->plus(Money::of($line->quantity));
            }
            if ($sold === []) {
                return;
            }
            $use = [];
            foreach (RecipeItem::query()->whereIn('menu_item_id', array_keys($sold))->get() as $r) {
                $id = $r->inventory_item_id;
                $use[$id] = ($use[$id] ?? BigDecimal::zero())->plus(Money::of($r->quantity)->multipliedBy($sold[$r->menu_item_id]));
            }
            if ($use === []) {
                return;
            }
            ksort($use);
            $items = InventoryItem::query()->whereIn('id', array_keys($use))->lockForUpdate()->get()->keyBy('id');
            foreach ($use as $id => $qty) {
                $item = $items->get($id);
                if ($item instanceof InventoryItem && $qty->isPositive()) {
                    $this->apply($item, StockMovement::SALE, $qty->negated(), $invoice->invoice_date ?? now(), invoiceId: $invoice->id, user: null, note: $invoice->number);
                }
            }
        });
    }

    /** Puts a cancelled bill's raw materials back into stock. Safe to call twice. */
    public function restoreForInvoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            if (StockMovement::query()->where('invoice_id', $invoice->id)->where('type', StockMovement::SALE_REVERSAL)->exists()) {
                return;
            }
            $sales = StockMovement::query()->where('invoice_id', $invoice->id)->where('type', StockMovement::SALE)->get();
            if ($sales->isEmpty()) {
                return;
            }
            $items = InventoryItem::query()->whereIn('id', $sales->pluck('inventory_item_id')->unique()->sort()->values())
                ->lockForUpdate()->get()->keyBy('id');
            foreach ($sales as $m) {
                $item = $items->get($m->inventory_item_id);
                if ($item instanceof InventoryItem) {
                    $this->apply($item, StockMovement::SALE_REVERSAL, Money::of($m->quantity)->negated(), now(), invoiceId: $invoice->id, note: $invoice->number);
                }
            }
        });
    }

    /** @return Collection<int, InventoryItem> Active materials at or below their low-stock level, lowest first. */
    public function lowStock(): Collection
    {
        return InventoryItem::query()->where('is_active', true)->where('low_stock_level', '>', 0)
            ->whereColumn('current_stock', '<=', 'low_stock_level')->orderBy('name')->get();
    }

    /**
     * Stock report for a date range: opening, purchased, used in sales, wasted, counted difference and closing.
     *
     * @return array{from: string, to: string, rows: list<array{id: int, name: string, unit: string, opening: string, purchased: string, used: string, wasted: string, adjusted: string, closing: string, low_stock_level: string, is_low: bool, cost_price: string, used_value: string, closing_value: string}>, used_value: string, closing_value: string, purchases_total: string, low_count: int}
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();
        $items = InventoryItem::query()->orderBy('name')->get();

        $before = StockMovement::query()->where('moved_at', '<', $start)
            ->selectRaw('inventory_item_id, SUM(quantity) as qty')->groupBy('inventory_item_id')->pluck('qty', 'inventory_item_id');
        $during = StockMovement::query()->whereBetween('moved_at', [$start, $end])
            ->selectRaw('inventory_item_id, type, SUM(quantity) as qty')->groupBy('inventory_item_id', 'type')->get()
            ->groupBy('inventory_item_id');

        $rows = [];
        $usedValue = BigDecimal::zero();
        $closingValue = BigDecimal::zero();
        $low = 0;
        foreach ($items as $item) {
            $sum = function (array $types) use ($during, $item): BigDecimal {
                return collect($during->get($item->id, []))->whereIn('type', $types)
                    ->reduce(fn (BigDecimal $c, $r) => $c->plus(Money::of((string) $r->getAttribute('qty'))), BigDecimal::zero());
            };
            $opening = Money::of((string) ($before[$item->id] ?? '0'));
            $purchased = $sum([StockMovement::PURCHASE, StockMovement::PURCHASE_CANCEL, StockMovement::OPENING]);
            $used = $sum([StockMovement::SALE, StockMovement::SALE_REVERSAL])->negated();
            $wasted = $sum([StockMovement::WASTAGE])->negated();
            $adjusted = $sum([StockMovement::ADJUSTMENT]);
            $closing = $opening->plus($purchased)->minus($used)->minus($wasted)->plus($adjusted);
            $cost = Money::of($item->cost_price);
            $uv = Money::round2($used->multipliedBy($cost));
            $cv = Money::round2(($closing->isNegative() ? BigDecimal::zero() : $closing)->multipliedBy($cost));
            $usedValue = $usedValue->plus($uv);
            $closingValue = $closingValue->plus($cv);
            $level = Money::of($item->low_stock_level);
            $isLow = $level->isPositive() && $closing->isLessThanOrEqualTo($level);
            $low += $isLow ? 1 : 0;
            if (! $item->is_active && $opening->isZero() && $closing->isZero()) {
                continue;
            }
            $rows[] = [
                'id' => $item->id, 'name' => $item->name, 'unit' => $item->unit,
                'opening' => InventoryItem::qty((string) $opening), 'purchased' => InventoryItem::qty((string) $purchased),
                'used' => InventoryItem::qty((string) $used), 'wasted' => InventoryItem::qty((string) $wasted),
                'adjusted' => InventoryItem::qty((string) $adjusted), 'closing' => InventoryItem::qty((string) $closing),
                'low_stock_level' => InventoryItem::qty($item->low_stock_level), 'is_low' => $isLow,
                'cost_price' => Money::str($cost), 'used_value' => (string) $uv, 'closing_value' => (string) $cv,
            ];
        }
        $purchases = Purchase::query()->where('status', Purchase::STATUS_RECEIVED)
            ->whereBetween('purchase_date', [$start->toDateString(), $end->toDateString()])->sum('total');

        return [
            'from' => $start->toDateString(), 'to' => $end->toDateString(), 'rows' => $rows,
            'used_value' => Money::str($usedValue), 'closing_value' => Money::str($closingValue),
            'purchases_total' => Money::str((string) $purchases), 'low_count' => $low,
        ];
    }

    /** Caller must hold the row lock on $item. */
    private function apply(
        InventoryItem $item,
        string $type,
        BigDecimal $qty,
        CarbonInterface $at,
        ?int $purchaseId = null,
        ?int $invoiceId = null,
        ?string $note = null,
        ?User $user = null,
    ): void {
        $qty = $qty->toScale(3, RoundingMode::HalfUp);
        $balance = Money::of($item->current_stock)->plus($qty)->toScale(3);
        $item->update(['current_stock' => (string) $balance]);
        StockMovement::query()->create([
            'restaurant_id' => $item->restaurant_id,
            'inventory_item_id' => $item->id,
            'moved_at' => $at,
            'type' => $type,
            'quantity' => (string) $qty,
            'balance_after' => (string) $balance,
            'purchase_id' => $purchaseId,
            'invoice_id' => $invoiceId,
            'note' => $note,
            'created_by' => $user?->id,
        ]);
    }

    /** @param  array{supplier_id?: int|string|null, supplier_name?: string|null}  $data */
    private function supplierId(array $data): ?int
    {
        if (! empty($data['supplier_id'])) {
            $s = Supplier::query()->find((int) $data['supplier_id']);
            if (! $s) {
                throw new DomainException('That supplier does not exist.', 'SUPPLIER_NOT_FOUND');
            }

            return $s->id;
        }
        $name = trim((string) ($data['supplier_name'] ?? ''));
        if ($name === '') {
            return null;
        }

        return Supplier::query()->firstOrCreate(['name' => $name])->id;
    }

    private function nonNegative(string|int|float|null $v, string $label): BigDecimal
    {
        try {
            $d = Money::of($v);
        } catch (Throwable) {
            throw new DomainException($label.' must be a number.', 'INVALID_NUMBER');
        }
        if ($d->isNegative()) {
            throw new DomainException($label.' cannot be negative.', 'INVALID_NUMBER');
        }

        return $d;
    }
}
