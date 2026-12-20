<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentRestaurant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API: the token's user must be active staff of an active restaurant. Sets the tenant scope. */
class EnsureRestaurantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->canUseRestaurant()) {
            return response()->json(['message' => 'Your account or restaurant is not active.', 'code' => 'ACCOUNT_INACTIVE'], 403);
        }
        app(CurrentRestaurant::class)->set($user->restaurant_id);

        return $next($request);
    }
}
