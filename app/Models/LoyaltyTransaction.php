<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement in a customer's loyalty wallet. Rows are never edited; a cancelled bill adds a "reverse" row.
 *
 * @property int $points
 * @property int $balance_after
 * @property string $type
 */
class LoyaltyTransaction extends Model
{
    use BelongsToRestaurant;

    public const EARN = 'earn';

    public const REDEEM = 'redeem';

    public const REVERSE = 'reverse';

    public const ADJUST = 'adjust';

    protected $fillable = ['restaurant_id', 'customer_id', 'invoice_id', 'type', 'points', 'balance_after', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'balance_after' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
