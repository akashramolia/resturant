<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\PaymentMode;
use App\Models\Customer;
use App\Models\Feedback;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customers, loyalty wallet and the feedback link for each bill.
 *
 * Rules:
 * - A bill with a valid Indian mobile number creates or updates that customer (visits, total spent, last visit).
 * - Points are spent as a payment ("loyalty" mode), so the GST on the bill is unchanged.
 *   Points needed = amount / point value, rounded up. The balance must reach the minimum before any redeeming.
 * - Points earned = (bill total - amount paid with points) x points per Rs 100 / 100, rounded down.
 * - Cancelling a bill reverses its points and its visit. A balance can go below zero if the earned points were already spent.
 */
final class CustomerLoyalty
{
    /** Called by OrderService::bill inside its transaction, after the invoice and its payments are saved. */
    public function recordBill(Restaurant $restaurant, Invoice $invoice, ?User $user = null): void
    {
        $loyaltyPaid = $this->loyaltyPaid($invoice);
        $phone = Customer::normalisePhone($invoice->customer_phone);

        if ($phone === null && $loyaltyPaid->isPositive()) {
            throw new DomainException('Enter the customer\'s 10-digit mobile number to pay with loyalty points.', 'CUSTOMER_REQUIRED');
        }

        // With Customers switched off by the admin, the bill keeps the name and number but no customer record is kept.
        $crm = $restaurant->hasFeature('customers');
        if (! $crm && $loyaltyPaid->isPositive()) {
            throw new DomainException('Loyalty points are switched off for this restaurant.', 'LOYALTY_OFF');
        }

        $customer = null;
        if ($phone !== null && $crm) {
            $customer = Customer::query()->where('phone', $phone)->lockForUpdate()->first()
                ?? Customer::query()->create(['restaurant_id' => $restaurant->id, 'phone' => $phone, 'first_visit_at' => $invoice->invoice_date]);
            if (blank($customer->name) && filled($invoice->customer_name)) {
                $customer->name = $invoice->customer_name;
            }
            $customer->visits++;
            $customer->total_spent = Money::str(Money::of($customer->total_spent)->plus(Money::of($invoice->grand_total)));
            $customer->last_visit_at = $invoice->invoice_date;
            $customer->first_visit_at ??= $invoice->invoice_date;
            $customer->save();
            $invoice->update(['customer_id' => $customer->id]);

            if ($loyaltyPaid->isPositive()) {
                $this->redeem($restaurant, $customer, $invoice, $loyaltyPaid, $user);
            }
            if ($restaurant->loyalty_enabled) {
                $earn = $this->pointsEarned($restaurant, Money::of($invoice->grand_total)->minus($loyaltyPaid));
                if ($earn > 0) {
                    $this->move($customer, $invoice, LoyaltyTransaction::EARN, $earn, 'Bill '.$invoice->number, $user);
                }
            }
        }

        if ($restaurant->feedback_enabled) {
            Feedback::query()->create([
                'restaurant_id' => $restaurant->id,
                'invoice_id' => $invoice->id,
                'customer_id' => $customer?->id,
                'token' => Str::random(20),
            ]);
        }
    }

    /** Undoes a bill's points and visit when the bill is cancelled. Safe to call twice. */
    public function reverseBill(Invoice $invoice, ?User $user = null): void
    {
        if ($invoice->customer_id === null) {
            return;
        }
        DB::transaction(function () use ($invoice, $user): void {
            $customer = Customer::query()->whereKey($invoice->customer_id)->lockForUpdate()->first();
            if (! $customer) {
                return;
            }
            $rows = LoyaltyTransaction::query()->where('invoice_id', $invoice->id)->get();
            if ($rows->contains('type', LoyaltyTransaction::REVERSE)) {
                return;
            }
            $net = (int) $rows->sum('points');
            if ($net !== 0) {
                $this->move($customer, $invoice, LoyaltyTransaction::REVERSE, -$net, 'Bill '.$invoice->number.' cancelled', $user);
            } else {
                // Mark the bill as handled so a second call does nothing.
                LoyaltyTransaction::query()->create([
                    'restaurant_id' => $customer->restaurant_id, 'customer_id' => $customer->id, 'invoice_id' => $invoice->id,
                    'type' => LoyaltyTransaction::REVERSE, 'points' => 0, 'balance_after' => $customer->points_balance,
                    'note' => 'Bill '.$invoice->number.' cancelled', 'created_by' => $user?->id,
                ]);
            }
            $customer->visits = max(0, $customer->visits - 1);
            $spent = Money::of($customer->total_spent)->minus(Money::of($invoice->grand_total));
            $customer->total_spent = Money::str($spent->isNegative() ? BigDecimal::zero() : $spent);
            $customer->save();
        });
    }

    /** Manual change by an owner or manager (e.g. a goodwill gesture). */
    public function adjust(Customer $customer, int $points, string $note, User $user): Customer
    {
        if ($points === 0) {
            throw new DomainException('Enter the points to add or remove.', 'INVALID_POINTS');
        }

        return DB::transaction(function () use ($customer, $points, $note, $user): Customer {
            $c = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($c->points_balance + $points < 0) {
                throw new DomainException('The customer has only '.$c->points_balance.' points.', 'INSUFFICIENT_POINTS');
            }
            $this->move($c, null, LoyaltyTransaction::ADJUST, $points, $note, $user);

            return $c->refresh();
        });
    }

    public function pointsEarned(Restaurant $restaurant, BigDecimal $amount): int
    {
        if (! $amount->isPositive()) {
            return 0;
        }

        return $amount->multipliedBy(Money::of($restaurant->loyalty_points_per_100))
            ->dividedBy(100, 0, RoundingMode::Down)->toInt();
    }

    /** Points needed to pay this amount. */
    public function pointsFor(Restaurant $restaurant, BigDecimal $amount): int
    {
        $value = Money::of($restaurant->loyalty_point_value);
        if (! $value->isPositive()) {
            throw new DomainException('Set the value of one point in Loyalty settings first.', 'LOYALTY_NOT_SET');
        }

        return $amount->dividedBy($value, 0, RoundingMode::Up)->toInt();
    }

    /** Rupee value of a points balance (what the customer can pay with), "0.00" below the minimum. */
    public function redeemableValue(Restaurant $restaurant, Customer $customer): string
    {
        if (! $restaurant->loyalty_enabled || $customer->points_balance < max(1, $restaurant->loyalty_min_redeem)) {
            return '0.00';
        }

        return Money::str(BigDecimal::of($customer->points_balance)->multipliedBy(Money::of($restaurant->loyalty_point_value)));
    }

    private function redeem(Restaurant $restaurant, Customer $customer, Invoice $invoice, BigDecimal $amount, ?User $user): void
    {
        if (! $restaurant->loyalty_enabled) {
            throw new DomainException('Loyalty points are switched off for this restaurant.', 'LOYALTY_OFF');
        }
        $points = $this->pointsFor($restaurant, $amount);
        if ($customer->points_balance < $restaurant->loyalty_min_redeem) {
            throw new DomainException('Points can be used once the balance reaches '.$restaurant->loyalty_min_redeem.' (now '.$customer->points_balance.').', 'BELOW_MIN_REDEEM');
        }
        if ($points > $customer->points_balance) {
            throw new DomainException('Not enough points: '.$points.' needed, '.$customer->points_balance.' available.', 'INSUFFICIENT_POINTS');
        }
        $this->move($customer, $invoice, LoyaltyTransaction::REDEEM, -$points, 'Paid '.Money::format($amount).' on bill '.$invoice->number, $user);
    }

    private function move(Customer $customer, ?Invoice $invoice, string $type, int $points, string $note, ?User $user): void
    {
        $customer->points_balance += $points;
        $customer->save();
        LoyaltyTransaction::query()->create([
            'restaurant_id' => $customer->restaurant_id,
            'customer_id' => $customer->id,
            'invoice_id' => $invoice?->id,
            'type' => $type,
            'points' => $points,
            'balance_after' => $customer->points_balance,
            'note' => $note,
            'created_by' => $user?->id,
        ]);
    }

    private function loyaltyPaid(Invoice $invoice): BigDecimal
    {
        return $invoice->payments()->where('mode', PaymentMode::Loyalty->value)->get()
            ->reduce(fn (BigDecimal $c, $p) => $c->plus(Money::of($p->amount)), BigDecimal::zero());
    }
}
