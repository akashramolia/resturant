<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ItemStatus;
use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id', 'order_id', 'menu_item_id', 'kot_id', 'name', 'food_type', 'station',
        'quantity', 'price', 'gst_rate', 'hsn', 'notes', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'quantity' => 'decimal:3',
            'price' => 'decimal:2',
            'gst_rate' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Kot, $this> */
    public function kot(): BelongsTo
    {
        return $this->belongsTo(Kot::class);
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /** Quantity without trailing zeros, e.g. "2" or "1.5". */
    public function qtyLabel(): string
    {
        $q = rtrim(rtrim((string) $this->quantity, '0'), '.');

        return $q === '' ? '0' : $q;
    }
}
