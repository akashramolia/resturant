<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;

class CouponController extends Controller
{
    /** Coupons that are switched on and valid today, for the bill screen. Usage limits are checked when applied. */
    public function index(): JsonResponse
    {
        $today = now()->toDateString();
        $coupons = Coupon::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->orderBy('code')->limit(100)->get();

        return response()->json(['data' => $coupons->map(fn (Coupon $c) => ApiPresenter::coupon($c))->values()->all()]);
    }
}
