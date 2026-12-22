<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\Outlets;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API: the token's user must be active staff of an active restaurant. Sets the tenant scope (own outlet, or a chain outlet from X-Outlet-Id). */
class EnsureRestaurantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->canUseRestaurant()) {
            return response()->json(['message' => 'Your account or restaurant is not active.', 'code' => 'ACCOUNT_INACTIVE'], 403);
        }
        $restaurantId = (int) $user->restaurant_id;
        // Chain owners work in another outlet of their chain by sending its id in the X-Outlet-Id header.
        $outlet = trim((string) $request->header(Outlets::HEADER, ''));
        if ($outlet !== '') {
            if (! ctype_digit($outlet) || ! app(Outlets::class)->allows($user, (int) $outlet)) {
                return response()->json(['message' => 'You cannot work in this outlet.', 'code' => 'OUTLET_NOT_ALLOWED'], 403);
            }
            $restaurantId = (int) $outlet;
        }
        app(CurrentRestaurant::class)->set($restaurantId);

        return $next($request);
    }
}
