<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use BelongsToRestaurant;

    public const TYPE_FLAT = 'flat';

    public const TYPE_PERCENT = 'percent';

    protected $fillable = [
        'restaurant_id', 'code', 'description', 'type', 'value', 'max_discount', 'min_bill',
        'valid_from', 'valid_until', 'usage_limit', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_bill' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'usage_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Codes are stored and matched in upper case without spaces. */
    public static function normalise(?string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $code));
    }

    protected static function booted(): void
    {
        static::saving(function (Coupon $c): void {
            $c->code = self::normalise($c->code);
        });
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Bills that used this coupon and were not cancelled. */
    public function timesUsed(): int
    {
        return $this->invoices()->where('status', Invoice::STATUS_PAID)->count();
    }

    public function isValidOn(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return ($this->valid_from === null || $this->valid_from->toDateString() <= $day)
            && ($this->valid_until === null || $this->valid_until->toDateString() >= $day);
    }

    /** Short text for lists and the app, e.g. "10% off, up to ₹100, on bills of ₹500+". */
    public function summary(): string
    {
        $off = $this->type === self::TYPE_PERCENT
            ? rtrim(rtrim((string) $this->value, '0'), '.').'% off'
            : Money::format($this->value).' off';
        if ($this->type === self::TYPE_PERCENT && $this->max_discount !== null) {
            $off .= ', up to '.Money::format($this->max_discount);
        }
        if (Money::of($this->min_bill)->isPositive()) {
            $off .= ', on bills of '.Money::format($this->min_bill).'+';
        }

        return $off;
    }
}
