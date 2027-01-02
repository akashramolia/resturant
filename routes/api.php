<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChainController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OfflineController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\SelfOrderController;
use App\Http\Controllers\Api\V1\TableController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Guest\GuestOrderApiController;
use App\Http\Controllers\Guest\QueueDisplayController;
use Illuminate\Support\Facades\Route;

// REST API for the Flutter app. Base: {APP_URL}/api/v1
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Separate offline app: activate a device once (owner/manager login), then check it when the app has internet.
Route::post('offline/activate', [OfflineController::class, 'activate'])->middleware('throttle:10,1');
Route::post('offline/status', [OfflineController::class, 'status'])->middleware('throttle:60,1');

// Public QR table ordering and kiosk (no sign-in; the token in the link is the access check).
Route::prefix('public')->group(function () {
    Route::post('tables/{token}/orders', [GuestOrderApiController::class, 'placeTable'])->middleware('throttle:guest-place')->where('token', '[A-Za-z0-9]+')->name('guest.api.table');
    Route::post('kiosk/{token}/orders', [GuestOrderApiController::class, 'placeKiosk'])->middleware('throttle:guest-place')->where('token', '[A-Za-z0-9]+')->name('guest.api.kiosk');
    Route::get('self-orders/{publicToken}', [GuestOrderApiController::class, 'status'])->middleware('throttle:guest-status')->where('publicToken', '[A-Za-z0-9_]+')->name('guest.api.status');
    Route::get('queue/{token}', [QueueDisplayController::class, 'data'])->middleware('throttle:guest-status')->where('token', '[A-Za-z0-9]+')->name('queue.api');
});

Route::middleware(['auth:sanctum', 'restaurant.user', 'throttle:240,1'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('menu', [MenuController::class, 'index']);
    Route::patch('menu/items/{item}/availability', [MenuController::class, 'availability'])->whereNumber('item');

    Route::get('tables', [TableController::class, 'index']);

    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::post('orders/{order}/items', [OrderController::class, 'addItems'])->whereNumber('order');
    Route::delete('orders/{order}/items/{item}', [OrderController::class, 'cancelItem'])->whereNumber(['order', 'item']);
    Route::post('orders/{order}/kot', [OrderController::class, 'kot'])->whereNumber('order');
    Route::post('orders/{order}/preview-bill', [OrderController::class, 'preview'])->whereNumber('order');
    Route::post('orders/{order}/bill', [OrderController::class, 'bill'])->whereNumber('order');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order');
    // Features the platform admin can switch off per restaurant answer 403 FEATURE_OFF (App\Support\Features).
    Route::middleware('feature:table_merge')->group(function () {
        Route::post('orders/{order}/merge', [OrderController::class, 'merge'])->whereNumber('order');
        Route::post('orders/{order}/move', [OrderController::class, 'move'])->whereNumber('order');
    });

    Route::get('coupons', [CouponController::class, 'index'])->middleware('feature:coupons');

    Route::middleware('feature:token_queue')->group(function () {
        Route::get('tokens', [TokenController::class, 'index']);
        Route::post('orders/{order}/token', [TokenController::class, 'update'])->whereNumber('order');
    });

    Route::middleware('feature:qr_ordering,kiosk')->group(function () {
        Route::get('self-orders', [SelfOrderController::class, 'index']);
        Route::post('self-orders/{selfOrder}/accept', [SelfOrderController::class, 'accept'])->whereNumber('selfOrder');
        Route::post('self-orders/{selfOrder}/reject', [SelfOrderController::class, 'reject'])->whereNumber('selfOrder');
    });

    Route::middleware('feature:kitchen')->group(function () {
        Route::get('kitchen/kots', [KitchenController::class, 'index']);
        Route::post('kitchen/items/{item}/status', [KitchenController::class, 'itemStatus'])->whereNumber('item');
        Route::post('kitchen/kots/{kot}/status', [KitchenController::class, 'kotStatus'])->whereNumber('kot');
    });

    Route::get('invoices', [InvoiceController::class, 'index']);
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice');
    Route::get('reports/summary', [InvoiceController::class, 'summary'])->middleware('feature:reports');

    // Inventory (owner and manager).
    Route::prefix('inventory')->middleware('feature:inventory')->group(function () {
        Route::get('items', [InventoryController::class, 'items']);
        Route::post('items', [InventoryController::class, 'storeItem']);
        Route::post('items/{item}/wastage', [InventoryController::class, 'wastage'])->whereNumber('item');
        Route::post('items/{item}/count', [InventoryController::class, 'count'])->whereNumber('item');
        Route::get('items/{item}/movements', [InventoryController::class, 'movements'])->whereNumber('item');
        Route::get('suppliers', [InventoryController::class, 'suppliers']);
        Route::get('purchases', [InventoryController::class, 'purchases']);
        Route::post('purchases', [InventoryController::class, 'storePurchase']);
        Route::post('purchases/{purchase}/cancel', [InventoryController::class, 'cancelPurchase'])->whereNumber('purchase');
        Route::get('report', [InventoryController::class, 'report']);
    });

    Route::middleware('feature:customers')->group(function () {
        Route::get('customers', [CustomerController::class, 'index']);
        Route::get('customers/lookup', [CustomerController::class, 'lookup']);
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->whereNumber('customer');
    });

    // Multi-outlet chains. Send X-Outlet-Id on any call to work in another outlet of the chain.
    Route::get('outlets', [ChainController::class, 'outlets']);
    Route::get('chain/reports/summary', [ChainController::class, 'summary']);
});
