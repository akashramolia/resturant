<?php

declare(strict_types=1);

use App\Http\Controllers\Guest\GuestOrderPageController;
use App\Http\Controllers\Guest\QueueDisplayController;
use App\Http\Controllers\Web\FeedbackController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\PrintController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', HomeController::class)->name('home');

// Printable bill. Signed link (works from the app and the web panel without a session).
Route::get('print/invoice/{invoice}', [PrintController::class, 'invoice'])->middleware(['signed', 'throttle:60,1'])->whereNumber('invoice')->name('invoice.print');
Route::get('print/kot/{kot}', [PrintController::class, 'kot'])->middleware(['signed', 'throttle:60,1'])->whereNumber('kot')->name('kot.print');

// Customer ordering pages: table QR code and kiosk. No session or cookies for anonymous visitors.
Route::middleware('throttle:guest-page')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->group(function () {
        Route::get('order/t/{token}', [GuestOrderPageController::class, 'table'])->where('token', '[A-Za-z0-9]+')->name('guest.table');
        Route::get('order/k/{token}', [GuestOrderPageController::class, 'kiosk'])->where('token', '[A-Za-z0-9]+')->name('guest.kiosk');
        // Customer queue screen (token numbers) for a TV or tablet at the counter.
        Route::get('queue/{token}', [QueueDisplayController::class, 'show'])->where('token', '[A-Za-z0-9]+')->name('queue.display');
    });

// Printable QR codes for every table (signed link from the restaurant panel).
Route::get('print/table-qr/{restaurant}', [PrintController::class, 'tableQr'])->middleware(['signed', 'throttle:30,1'])->whereNumber('restaurant')->name('table-qr.print');

// Guest feedback after the meal (link printed on the bill). The random token is the access check.
Route::get('feedback/{token}', [FeedbackController::class, 'show'])->middleware('throttle:60,1')->name('feedback.show');
Route::post('feedback/{token}', [FeedbackController::class, 'store'])->middleware('throttle:10,1')->name('feedback.store');
