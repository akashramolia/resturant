<?php

declare(strict_types=1);

namespace App\Domain\Chain;

use App\Domain\DomainException;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shared menu across the outlets of a chain.
 *
 * Copying a menu from one outlet to another creates missing categories and items and updates
 * names, descriptions, GST and the rest on items copied before. Each outlet keeps its own price
 * and availability, unless prices are copied on purpose. Items the target outlet added itself are
 * never touched. Every copy remembers its root item (menu_items.source_item_id), so the same dish
 * can be found in every outlet to compare and set prices.
 */
final class MenuSync
{
    /** Item fields that follow the source outlet. Price and availability stay per outlet. */
    private const SHARED_FIELDS = ['name', 'short_code', 'description', 'food_type', 'gst_rate', 'hsn', 'station', 'sort'];

    /**
     * @return array{categories_created: int, items_created: int, items_updated: int, items_skipped: int}
     */
    public function copy(int $fromId, int $toId, bool $copyPrices = false): array
    {
        if ($fromId === $toId) {
            throw new DomainException('Pick a different outlet to copy the menu to.', 'SAME_OUTLET');
        }

        return DB::transaction(function () use ($fromId, $toId, $copyPrices): array {
            $out = ['categories_created' => 0, 'items_created' => 0, 'items_updated' => 0, 'items_skipped' => 0];

            $sourceCats = MenuCategory::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $fromId)->get()->keyBy('id');
            $targetCats = MenuCategory::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $toId)->get()
                ->keyBy(fn (MenuCategory $c): string => mb_strtolower(trim($c->name)));

            /** @var array<int, int> $catMap source category id => target category id */
            $catMap = [];
            foreach ($sourceCats as $c) {
                $key = mb_strtolower(trim($c->name));
                $t = $targetCats->get($key);
                if (! $t) {
                    $t = new MenuCategory(['name' => $c->name, 'sort' => $c->sort, 'is_active' => $c->is_active]);
                    $t->restaurant_id = $toId;
                    $t->save();
                    $targetCats->put($key, $t);
                    $out['categories_created']++;
                }
                $catMap[(int) $c->id] = (int) $t->id;
            }

            $targetItems = MenuItem::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $toId)->lockForUpdate()->get();
            // Every item belongs to a dish group: its root is the item it was copied from, or itself.
            $byRoot = $targetItems->keyBy(fn (MenuItem $i): int => (int) ($i->source_item_id ?? $i->id));
            $byName = $targetItems->keyBy(fn (MenuItem $i): string => mb_strtolower(trim($i->name)));
            $referenced = MenuItem::query()->withoutGlobalScope('restaurant')->whereIn('source_item_id', $targetItems->pluck('id'))
                ->pluck('source_item_id')->map(fn ($id): int => (int) $id)->flip();

            $sourceItems = MenuItem::query()->withoutGlobalScope('restaurant')->where('restaurant_id', $fromId)->orderBy('id')->get();
            foreach ($sourceItems as $s) {
                $root = (int) ($s->source_item_id ?? $s->id);
                /** @var MenuItem|null $t */
                $t = $byRoot->get($root);
                if (! $t) {
                    $candidate = $byName->get(mb_strtolower(trim($s->name)));
                    if ($candidate) {
                        // A same-named dish the outlet already has. Link it only if it is the outlet's own dish
                        // and no other outlet copied it; otherwise leave it alone rather than add a duplicate.
                        if ($candidate->source_item_id !== null || $referenced->has((int) $candidate->id)) {
                            $out['items_skipped']++;

                            continue;
                        }
                        $t = $candidate;
                    }
                }

                $shared = [];
                foreach (self::SHARED_FIELDS as $f) {
                    $shared[$f] = $s->getAttribute($f);
                }
                $shared['menu_category_id'] = $catMap[(int) $s->menu_category_id];

                if (! $t) {
                    $t = new MenuItem([...$shared, 'price' => $s->price, 'is_available' => $s->is_available]);
                    $t->restaurant_id = $toId;
                    $t->source_item_id = $root;
                    $t->save();
                    $out['items_created']++;
                } else {
                    $t->fill($shared);
                    if ($copyPrices) {
                        $t->price = $s->price;
                    }
                    if ((int) $t->id !== $root) {
                        $t->source_item_id = $root;
                    }
                    if ($t->isDirty()) {
                        $t->save();
                        $out['items_updated']++;
                    }
                }
                $byRoot->put($root, $t);
            }

            return $out;
        });
    }

    /**
     * The same dish in each of the given outlets, keyed by outlet id.
     *
     * @param  list<int>  $outletIds
     * @return Collection<int, MenuItem>
     */
    public function sameDish(MenuItem $item, array $outletIds): Collection
    {
        $root = (int) ($item->source_item_id ?? $item->id);

        return MenuItem::query()->withoutGlobalScope('restaurant')
            ->whereIn('restaurant_id', $outletIds)
            ->where(fn ($q) => $q->whereKey($root)->orWhere('source_item_id', $root))
            ->orderBy('id')->get()
            ->unique('restaurant_id')
            ->keyBy('restaurant_id');
    }

    /**
     * Set price and availability of one dish per outlet.
     *
     * @param  list<int>  $outletIds  outlets the user may change
     * @param  array<int|string, array{price?: mixed, is_available?: mixed}>  $changes  keyed by menu item id
     * @return int items changed
     */
    public function setPrices(MenuItem $item, array $outletIds, array $changes): int
    {
        $items = $this->sameDish($item, $outletIds)->keyBy('id');
        $count = 0;
        DB::transaction(function () use ($items, $changes, &$count): void {
            foreach ($changes as $id => $c) {
                $m = $items->get((int) $id);
                if (! $m) {
                    continue;
                }
                if (array_key_exists('price', $c)) {
                    $raw = is_scalar($c['price']) ? trim((string) $c['price']) : '';
                    if (! is_numeric($raw) || Money::of($raw)->isNegative()) {
                        throw new DomainException('Enter a valid price for every outlet.', 'INVALID_PRICE');
                    }
                    $m->price = Money::str($raw);
                }
                if (array_key_exists('is_available', $c)) {
                    $m->is_available = (bool) $c['is_available'];
                }
                if ($m->isDirty()) {
                    $m->save();
                    $count++;
                }
            }
        });

        return $count;
    }
}
