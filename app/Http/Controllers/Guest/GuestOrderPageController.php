<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guest;

use App\Domain\SelfOrderService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Public ordering pages opened from a table QR code or on the kiosk tablet.
 * No sign-in and no session: the hard-to-guess token in the link is the access check.
 */
class GuestOrderPageController extends Controller
{
    public function __construct(private readonly SelfOrderService $selfOrders) {}

    public function table(string $token): Response
    {
        $table = $this->selfOrders->tableForToken($token);
        if (! $table) {
            return response()->view('guest.unavailable', [], 404);
        }
        $restaurant = $table->restaurant;

        return response()->view('guest.order', [
            'mode' => 'table',
            'restaurantName' => $restaurant->name,
            'tableName' => $table->name,
            'menu' => $this->selfOrders->menu(),
            'placeUrl' => route('guest.api.table', ['token' => $token]),
            'statusUrl' => route('guest.api.status', ['publicToken' => '__TOKEN__']),
            'pricesIncludeGst' => $restaurant->prices_include_gst,
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function kiosk(string $token): Response
    {
        $restaurant = $this->selfOrders->restaurantForKiosk($token);
        if (! $restaurant) {
            return response()->view('guest.unavailable', [], 404);
        }

        return response()->view('guest.order', [
            'mode' => 'kiosk',
            'restaurantName' => $restaurant->name,
            'tableName' => null,
            'menu' => $this->selfOrders->menu(),
            'placeUrl' => route('guest.api.kiosk', ['token' => $token]),
            'statusUrl' => route('guest.api.status', ['publicToken' => '__TOKEN__']),
            'pricesIncludeGst' => $restaurant->prices_include_gst,
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
