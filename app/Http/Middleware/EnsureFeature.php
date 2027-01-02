<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API: route group usable only while one of the named features is on for the restaurant (feature:inventory). */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        if (! Features::current(...$features)) {
            return response()->json([
                'message' => 'This feature is switched off for your restaurant.',
                'code' => 'FEATURE_OFF',
                'feature' => $features[0] ?? null,
            ], 403);
        }

        return $next($request);
    }
}
