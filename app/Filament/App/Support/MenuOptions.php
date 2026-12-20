<?php

declare(strict_types=1);

namespace App\Filament\App\Support;

use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Support\Money;

final class MenuOptions
{
    /** Menu items grouped by category, labelled with price. @return array<string, array<int, string>> */
    public static function items(): array
    {
        $out = [];
        $items = MenuItem::query()->with('category')->where('is_available', true)->orderBy('sort')->orderBy('name')->get();
        foreach ($items as $m) {
            $out[$m->category->name ?? 'Other'][$m->id] = $m->name.($m->short_code ? ' ('.$m->short_code.')' : '').' · '.Money::format($m->price);
        }

        return $out;
    }

    /** Active tables, free ones first; busy ones marked. @return array<int, string> */
    public static function tables(?int $keep = null): array
    {
        $busy = Order::query()->where('status', Order::STATUS_OPEN)->whereNotNull('dining_table_id')->pluck('dining_table_id')->all();
        $out = [];
        foreach (DiningTable::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get() as $t) {
            if (in_array($t->id, $busy, true) && $t->id !== $keep) {
                continue;
            }
            $out[$t->id] = $t->name.($t->area ? ' · '.$t->area : '');
        }

        return $out;
    }
}
