<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Chain\ChainReports;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\Outlets;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Multi-outlet chains: the outlets a login can work in, and combined sales across them. */
class ChainController extends Controller
{
    public function outlets(Request $request, Outlets $outlets, CurrentRestaurant $current): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $current->id();

        return response()->json([
            'data' => $outlets->list($user)->map(fn (Restaurant $r): array => [
                'id' => $r->id,
                'name' => $r->name,
                'city' => $r->city,
                'is_home' => $r->id === (int) $user->restaurant_id,
                'is_current' => $r->id === $currentId,
            ])->values(),
            'can_switch' => $outlets->isChainUser($user),
            'header' => Outlets::HEADER,
        ]);
    }

    public function summary(Request $request, Outlets $outlets, ChainReports $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canManage() && $outlets->isChainUser($user), 403, 'Only chain owners and managers can see chain reports.');
        try {
            $from = CarbonImmutable::parse((string) $request->query('from', now()->toDateString()));
            $to = CarbonImmutable::parse((string) $request->query('to', $from->toDateString()));
        } catch (Throwable) {
            abort(422, 'Enter valid dates.');
        }
        if ($to->lessThan($from)) {
            $to = $from;
        }
        abort_if($from->diffInDays($to) > 366, 422, 'Pick a period of one year or less.');

        return response()->json(['data' => $reports->summary($outlets->allowedIds($user), $from, $to)]);
    }
}
