<?php

declare(strict_types=1);

use App\Domain\SelfOrderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Old API tokens.
Schedule::command('sanctum:prune-expired --hours=720')->daily();

// Keep the admin logins in step with Aristo Billing (same email and password).
Schedule::command('restaurant:import-admins')->hourly()->when(fn (): bool => filled(config('database.connections.billing.database')));

// QR / kiosk orders that nobody accepted within 30 minutes.
Artisan::command('restaurant:expire-self-orders', function (SelfOrderService $selfOrders): void {
    $this->info('Expired '.$selfOrders->expireStale().' customer orders.');
})->purpose('Expire QR and kiosk orders that staff did not handle');
// Runs inside the scheduler process: the hosting's PHP has no proc_open, so Schedule::command cannot start it.
Schedule::call(fn () => app(SelfOrderService::class)->expireStale())->everyFiveMinutes()->name('expire-self-orders')->withoutOverlapping();
