<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index(): JsonResponse
    {
        $cats = MenuCategory::query()->where('is_active', true)->orderBy('sort')->orderBy('name')
            ->with(['items' => fn ($q) => $q->orderBy('sort')->orderBy('name')])->get();

        return response()->json(['data' => $cats->map(fn (MenuCategory $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'items' => $c->items->map(fn (MenuItem $m) => ApiPresenter::menuItem($m))->values()->all(),
        ])->values()->all()]);
    }

    public function availability(Request $request, MenuItem $item): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canManage() || $user->canUseKitchen(), 403, 'Only owner, manager or kitchen can change stock.');
        $data = $request->validate(['is_available' => ['required', 'boolean']]);
        $item->update(['is_available' => $data['is_available']]);

        return response()->json(['data' => ApiPresenter::menuItem($item)]);
    }
}
