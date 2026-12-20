<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kitchen order ticket: the lines sent to the kitchen together. */
class Kot extends Model
{
    use BelongsToRestaurant;

    protected $fillable = ['restaurant_id', 'order_id', 'kot_date', 'number', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['kot_date' => 'date'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
