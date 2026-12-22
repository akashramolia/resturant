<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LoyaltyTransaction;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->allow($request);
        $search = trim((string) $request->query('search', ''));
        $q = Customer::query()->orderByDesc('last_visit_at');
        if ($search !== '') {
            $q->where(fn ($w) => $w->where('phone', 'like', '%'.preg_replace('/\D+/', '', $search).'%')->orWhere('name', 'like', '%'.$search.'%'));
        }
        $restaurant = $this->restaurant();

        return response()->json(['data' => $q->limit(100)->get()->map(fn (Customer $c) => ApiPresenter::customer($c, $restaurant))->all()]);
    }

    /** Finds a customer by mobile number at billing time. 404 when the number is new. */
    public function lookup(Request $request): JsonResponse
    {
        $this->allow($request);
        $phone = Customer::normalisePhone((string) $request->query('phone'));
        if ($phone === null) {
            return response()->json(['message' => 'Enter a 10-digit mobile number.', 'code' => 'INVALID_PHONE'], 422);
        }
        $c = Customer::query()->where('phone', $phone)->first();
        if (! $c) {
            return response()->json(['message' => 'New customer.', 'code' => 'NOT_FOUND', 'phone' => $phone], 404);
        }

        return response()->json(['data' => ApiPresenter::customer($c, $this->restaurant())]);
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        $this->allow($request);
        $out = ApiPresenter::customer($customer, $this->restaurant());
        $out['history'] = $customer->loyaltyTransactions()->latest('id')->limit(50)->get()
            ->map(fn (LoyaltyTransaction $t) => [
                'type' => $t->type, 'points' => $t->points, 'balance_after' => $t->balance_after,
                'note' => $t->note, 'date' => $t->created_at?->toIso8601String(),
            ])->all();

        return response()->json(['data' => $out]);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:150'],
            'birthday' => ['nullable', 'date'],
            'anniversary' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sms_opt_in' => ['nullable', 'boolean'],
        ]);
        $customer->update($data);

        return response()->json(['data' => ApiPresenter::customer($customer->refresh(), $this->restaurant())]);
    }

    /** The outlet being worked in (own restaurant, or a chain outlet from X-Outlet-Id). */
    private function restaurant(): Restaurant
    {
        return app(CurrentRestaurant::class)->get() ?? abort(403);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }

    private function allow(Request $request): void
    {
        abort_unless($this->user($request)->canBill(), 403, 'Only owner, manager or cashier can see customers.');
    }
}
