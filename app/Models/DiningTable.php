<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class DiningTable extends Model
{
    use BelongsToRestaurant;

    protected $fillable = ['restaurant_id', 'name', 'area', 'seats', 'sort', 'is_active', 'qr_token'];

    protected $hidden = ['qr_token'];

    protected static function booted(): void
    {
        // Every table gets its own hard-to-guess QR token.
        static::creating(function (DiningTable $t): void {
            if (empty($t->qr_token)) {
                $t->qr_token = self::newQrToken();
            }
        });
    }

    public static function newQrToken(): string
    {
        return Str::random(32);
    }

    /** Public link printed in the table's QR code. */
    public function orderUrl(): string
    {
        return route('guest.table', ['token' => $this->qr_token]);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasOne<Order, $this> */
    public function openOrder(): HasOne
    {
        return $this->hasOne(Order::class)->where('status', Order::STATUS_OPEN)->latestOfMany();
    }
}
