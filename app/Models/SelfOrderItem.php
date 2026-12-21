<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelfOrderItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = ['restaurant_id', 'self_order_id', 'menu_item_id', 'name', 'food_type', 'price', 'quantity', 'notes'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'quantity' => 'decimal:3'];
    }

    /** @return BelongsTo<SelfOrder, $this> */
    public function selfOrder(): BelongsTo
    {
        return $this->belongsTo(SelfOrder::class);
    }

    public function qtyLabel(): string
    {
        return rtrim(rtrim((string) $this->quantity, '0'), '.');
    }
}
