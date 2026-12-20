<?php

declare(strict_types=1);

use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\PrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Printable bill. Signed link (works from the app and the web panel without a session).
Route::get('print/invoice/{invoice}', [PrintController::class, 'invoice'])->middleware(['signed', 'throttle:60,1'])->whereNumber('invoice')->name('invoice.print');
Route::get('print/kot/{kot}', [PrintController::class, 'kot'])->middleware(['signed', 'throttle:60,1'])->whereNumber('kot')->name('kot.print');
