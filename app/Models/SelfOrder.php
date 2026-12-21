<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An order a customer placed by scanning a table QR code or at the kiosk.
 * It waits as "pending" until staff accept it (it then becomes a normal order) or reject it.
 */
class SelfOrder extends Model
{
    use BelongsToRestaurant;

    public const SOURCE_TABLE = 'table';

    public const SOURCE_KIOSK = 'kiosk';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'restaurant_id', 'source', 'dining_table_id', 'order_id', 'public_token', 'order_date', 'number', 'status',
        'customer_name', 'customer_phone', 'notes', 'ip_hash', 'handled_by', 'handled_at', 'reject_reason',
    ];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<SelfOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SelfOrderItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Number the customer sees, e.g. "Q12". */
    public function code(): string
    {
        return 'Q'.$this->number;
    }

    public function label(): string
    {
        if ($this->source === self::SOURCE_TABLE) {
            return $this->code().' · Table '.($this->diningTable->name ?? '?');
        }

        return $this->code().' · Kiosk'.($this->customer_name ? ' · '.$this->customer_name : '');
    }

    /** Sum at the prices the customer saw. The bill uses the menu price at the time staff accept. */
    public function itemTotal(): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($this->items as $i) {
            $sum = $sum->plus(Money::of($i->price)->multipliedBy(Money::of($i->quantity)));
        }

        return Money::round2($sum);
    }
}
