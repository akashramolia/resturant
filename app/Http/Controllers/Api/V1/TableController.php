<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DiningTable;
use Illuminate\Http\JsonResponse;

class TableController extends Controller
{
    public function index(): JsonResponse
    {
        $tables = DiningTable::query()->where('is_active', true)->orderBy('sort')->orderBy('name')
            ->with(['openOrder.activeItems'])->get();

        return response()->json(['data' => $tables->map(fn (DiningTable $t) => ApiPresenter::table($t))->values()->all()]);
    }
}
