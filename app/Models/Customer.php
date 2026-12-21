<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest of one restaurant, found by mobile number. Created or updated when a bill carries a phone number.
 *
 * @property int $id
 * @property int $restaurant_id
 * @property string $phone
 * @property string|null $name
 * @property int $visits
 * @property string $total_spent
 * @property int $points_balance
 * @property bool $sms_opt_in
 * @property CarbonInterface|null $last_visit_at
 */
class Customer extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id', 'phone', 'name', 'email', 'birthday', 'anniversary', 'notes', 'sms_opt_in',
        'visits', 'total_spent', 'points_balance', 'first_visit_at', 'last_visit_at',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'anniversary' => 'date',
            'sms_opt_in' => 'boolean',
            'visits' => 'integer',
            'total_spent' => 'decimal:2',
            'points_balance' => 'integer',
            'first_visit_at' => 'datetime',
            'last_visit_at' => 'datetime',
        ];
    }

    /**
     * Normalises an Indian mobile number to its 10 digits ("+91 98765-43210" -> "9876543210").
     * Returns null when it is not a valid mobile number.
     */
    public static function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? $digits : null;
    }

    /** @return HasMany<LoyaltyTransaction, $this> */
    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Feedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function label(): string
    {
        return trim(($this->name ?: 'Guest').' · '.$this->phone);
    }
}
