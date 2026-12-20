<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Old API tokens.
Schedule::command('sanctum:prune-expired --hours=720')->daily();

// Keep the admin logins in step with Aristo Billing (same email and password).
Schedule::command('restaurant:import-admins')->hourly()->when(fn (): bool => filled(config('database.connections.billing.database')));
