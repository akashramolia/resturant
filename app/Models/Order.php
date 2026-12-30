<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\OrderType;
use App\Models\Concerns\BelongsToRestaurant;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use BelongsToRestaurant;

    public const STATUS_OPEN = 'open';

    public const STATUS_BILLED = 'billed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Items moved into another order by a table merge; see merged_into_order_id. */
    public const STATUS_MERGED = 'merged';

    protected $fillable = [
        'restaurant_id', 'order_date', 'number', 'type', 'dining_table_id', 'status', 'merged_into_order_id',
        'customer_name', 'customer_phone', 'guests', 'notes', 'created_by', 'closed_at',
        'token_number', 'token_status', 'token_ready_at', 'token_collected_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'closed_at' => 'datetime',
            'token_number' => 'integer',
            'token_ready_at' => 'datetime',
            'token_collected_at' => 'datetime',
            'type' => OrderType::class,
        ];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function activeItems(): HasMany
    {
        return $this->hasMany(OrderItem::class)->where('status', '!=', ItemStatus::Cancelled->value);
    }

    /** @return HasMany<Kot, $this> */
    public function kots(): HasMany
    {
        return $this->hasMany(Kot::class);
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('status', Invoice::STATUS_PAID);
    }

    /** @return BelongsTo<Order, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'merged_into_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function label(): string
    {
        $t = $this->type ?? OrderType::DineIn;
        $where = $t === OrderType::DineIn && $this->diningTable ? 'Table '.$this->diningTable->name : $t->label();

        return '#'.$this->number.' · '.$where.($this->token_number ? ' · Token '.$this->token_number : '');
    }

    /** Sum of active lines at menu price (before discount, tax handling as per restaurant). */
    public function itemTotal(): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($this->activeItems as $i) {
            $sum = $sum->plus(Money::of($i->price)->multipliedBy(Money::of($i->quantity)));
        }

        return Money::round2($sum);
    }
}
