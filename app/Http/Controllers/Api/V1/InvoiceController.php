<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reports;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $date = CarbonImmutable::parse((string) $request->query('date', now()->toDateString()));
        $list = Invoice::query()->with(['payments', 'order.diningTable', 'order.activeItems'])
            ->whereBetween('invoice_date', [$date->startOfDay(), $date->endOfDay()])->latest('id')->get();

        return response()->json(['data' => $list->map(fn (Invoice $i) => ApiPresenter::invoice($i))->all()]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return response()->json(['data' => ApiPresenter::invoice($invoice)]);
    }

    public function summary(Request $request, Reports $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canBill(), 403, 'Only owner, manager or cashier can see reports.');
        $from = CarbonImmutable::parse((string) $request->query('from', now()->toDateString()));
        $to = CarbonImmutable::parse((string) $request->query('to', $from->toDateString()));

        return response()->json(['data' => $reports->summary($from, $to)]);
    }
}
