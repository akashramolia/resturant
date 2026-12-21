<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Observers\InvoiceInventoryObserver;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy([InvoiceInventoryObserver::class])]
class Invoice extends Model
{
    use BelongsToRestaurant;

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'restaurant_id', 'order_id', 'customer_id', 'number', 'fy', 'seq', 'invoice_date', 'customer_name', 'customer_phone', 'customer_gstin',
        'prices_include_gst', 'item_total', 'discount_type', 'discount_value', 'discount_amount', 'coupon_id', 'coupon_code', 'coupon_discount', 'service_charge_percent',
        'service_charge', 'taxable_value', 'cgst', 'sgst', 'round_off', 'grand_total', 'tax_breakup', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'datetime',
            'prices_include_gst' => 'boolean',
            'tax_breakup' => 'array',
            'item_total' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'service_charge_percent' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'taxable_value' => 'decimal:2',
            'cgst' => 'decimal:2',
            'sgst' => 'decimal:2',
            'round_off' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** Discount typed in by staff, without the coupon. */
    public function manualDiscount(): string
    {
        return Money::str(Money::of($this->discount_amount)->minus(Money::of($this->coupon_discount)));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasOne<Feedback, $this> */
    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    /** @return HasMany<LoyaltyTransaction, $this> */
    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function paymentSummary(): string
    {
        return $this->payments->map(fn (InvoicePayment $p): string => strtoupper($p->mode))->unique()->implode(' + ');
    }
}
