<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Kot;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\View\View;

/** Printable bill and KOT (80 mm thermal friendly). The signed link is the access check. */
class PrintController extends Controller
{
    public function invoice(int $invoice): View
    {
        $restaurantId = Invoice::query()->withoutGlobalScope('restaurant')->whereKey($invoice)->value('restaurant_id');
        abort_if($restaurantId === null, 404);
        app(CurrentRestaurant::class)->set((int) $restaurantId);
        $inv = Invoice::query()->with(['restaurant', 'payments', 'order.diningTable'])->findOrFail($invoice);
        $items = $inv->order->items()->where('status', '!=', 'cancelled')->orderBy('id')->get();

        return view('print.invoice', ['inv' => $inv, 'items' => $items, 'r' => $inv->restaurant]);
    }

    public function kot(int $kot): View
    {
        $restaurantId = Kot::query()->withoutGlobalScope('restaurant')->whereKey($kot)->value('restaurant_id');
        abort_if($restaurantId === null, 404);
        app(CurrentRestaurant::class)->set((int) $restaurantId);
        $k = Kot::query()->with(['order.diningTable'])->findOrFail($kot);
        $items = $k->items()->orderBy('id')->get();

        return view('print.kot', ['k' => $k, 'items' => $items]);
    }
}
