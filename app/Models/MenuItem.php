<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use BelongsToRestaurant;

    public const FOOD_TYPES = ['veg' => 'Veg', 'non_veg' => 'Non-veg', 'egg' => 'Egg'];

    protected $fillable = [
        'restaurant_id', 'menu_category_id', 'name', 'short_code', 'description', 'food_type',
        'price', 'gst_rate', 'hsn', 'station', 'is_available', 'sort',
    ];

    protected function casts(): array
    {
        return ['is_available' => 'boolean', 'price' => 'decimal:2', 'gst_rate' => 'decimal:2'];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }
}
