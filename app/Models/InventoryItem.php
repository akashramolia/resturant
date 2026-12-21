<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A raw material the kitchen keeps in stock (rice, batter, oil, paneer...). */
class InventoryItem extends Model
{
    use BelongsToRestaurant;

    public const UNITS = ['kg' => 'kg', 'g' => 'g', 'l' => 'litre', 'ml' => 'ml', 'pcs' => 'pcs', 'pack' => 'pack', 'dozen' => 'dozen'];

    protected $fillable = ['restaurant_id', 'name', 'unit', 'current_stock', 'low_stock_level', 'cost_price', 'is_active'];

    protected $attributes = ['current_stock' => '0', 'low_stock_level' => '0', 'cost_price' => '0', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'current_stock' => 'decimal:3',
            'low_stock_level' => 'decimal:3',
            'cost_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<RecipeItem, $this> */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function isLow(): bool
    {
        $level = Money::of($this->low_stock_level);

        return $level->isPositive() && Money::of($this->current_stock)->isLessThanOrEqualTo($level);
    }

    /** Stock value at cost (2 decimals). */
    public function stockValue(): string
    {
        $stock = Money::of($this->current_stock);

        return Money::str(($stock->isNegative() ? Money::of(0) : $stock)->multipliedBy(Money::of($this->cost_price)));
    }

    /** "12.5 kg" — quantity without trailing zeros. */
    public static function qty(string|int|float|null $value, ?string $unit = null): string
    {
        $s = (string) Money::of($value)->toScale(3);
        $s = str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;

        return $unit ? $s.' '.$unit : $s;
    }
}
