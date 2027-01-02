<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Offline\LicenceSigner;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use App\Support\CurrentRestaurant;
use App\Support\Outlets;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentRestaurant::class);
        $this->app->bind(LicenceSigner::class, fn (): LicenceSigner => LicenceSigner::fromConfig());
        $this->app->bind(SmsSender::class, fn (): SmsSender => match (config('sms.driver')) {
            'log', null, '' => new LogSmsSender,
            default => throw new InvalidArgumentException('Unknown SMS_DRIVER "'.config('sms.driver').'".'),
        });
        $this->app->scoped(Outlets::class);
    }

    public function boot(): void
    {
        // Public QR / kiosk ordering. Many phones share one IP on mobile data and restaurant Wi-Fi,
        // so the per-IP limits are loose and the per-link limits are tight.
        RateLimiter::for('guest-page', fn (Request $request) => Limit::perMinute(60)->by('ip:'.$request->ip()));
        RateLimiter::for('guest-place', function (Request $request): array {
            $token = (string) $request->route('token');
            $perLink = $request->routeIs('guest.api.kiosk') ? 30 : 6;

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perMinute($perLink)->by('link:'.$token),
                Limit::perHour($perLink * 10)->by('link-hour:'.$token),
            ];
        });
        RateLimiter::for('guest-status', fn (Request $request) => Limit::perMinute(120)->by('ip:'.$request->ip()));
    }
}
