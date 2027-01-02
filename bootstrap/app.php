<?php

declare(strict_types=1);

use App\Domain\DomainException;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureRestaurantUser;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['restaurant.user' => EnsureRestaurantUser::class, 'feature' => EnsureFeature::class]);
        $middleware->append(SecurityHeaders::class);
        // Restaurant must be set (tenant scope) before route-model binding.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureRestaurantUser::class);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();
        $exceptions->shouldRenderJsonWhen($isApi);
        $exceptions->dontReport(DomainException::class);

        $exceptions->render(function (DomainException $e, Request $request) use ($isApi) {
            return $isApi($request) ? response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 422) : null;
        });
        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? response()->json(['message' => $e->getMessage(), 'code' => 'VALIDATION_FAILED', 'errors' => $e->errors()], 422) : null;
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? response()->json(['message' => 'Unauthenticated.', 'code' => 'UNAUTHENTICATED'], 401) : null;
        });
        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException $e, Request $request) use ($isApi) {
            return $isApi($request) ? response()->json(['message' => 'Not found.', 'code' => 'NOT_FOUND'], 404) : null;
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }
            $code = match ($e->getStatusCode()) {
                403 => 'FORBIDDEN', 409 => 'CONFLICT', 429 => 'RATE_LIMITED', default => 'ERROR',
            };

            return response()->json(['message' => $e->getMessage() ?: 'Error.', 'code' => $code], $e->getStatusCode(), $e->getHeaders());
        });
    })->create();
