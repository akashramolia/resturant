<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\TableController;
use Illuminate\Support\Facades\Route;

// REST API for the Flutter app. Base: {APP_URL}/api/v1
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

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

    Route::get('kitchen/kots', [KitchenController::class, 'index']);
    Route::post('kitchen/items/{item}/status', [KitchenController::class, 'itemStatus'])->whereNumber('item');
    Route::post('kitchen/kots/{kot}/status', [KitchenController::class, 'kotStatus'])->whereNumber('kot');

    Route::get('invoices', [InvoiceController::class, 'index']);
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice');
    Route::get('reports/summary', [InvoiceController::class, 'summary']);

    // Inventory (owner and manager).
    Route::prefix('inventory')->group(function () {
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
});
