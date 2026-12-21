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
Schedule::command('restaurant:expire-self-orders')->everyFiveMinutes();

// Background jobs (SMS offers). Shared hosting has no long-running worker and no proc_open, so the
// schedule:run cron process drains the queue itself each minute (Schedule::command would need proc_open).
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))
    ->name('drain-queue')->everyMinute()->withoutOverlapping();
