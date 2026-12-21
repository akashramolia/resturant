<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feedback for one bill. The row (with its random token) is made when the bill is generated;
 * the guest fills it in from the link on the bill.
 *
 * @property string $token
 * @property int|null $overall
 * @property CarbonInterface|null $submitted_at
 */
class Feedback extends Model
{
    use BelongsToRestaurant;

    protected $table = 'feedback';

    protected $fillable = ['restaurant_id', 'invoice_id', 'customer_id', 'token', 'overall', 'food', 'service', 'ambience', 'comment', 'submitted_at'];

    protected function casts(): array
    {
        return [
            'overall' => 'integer', 'food' => 'integer', 'service' => 'integer', 'ambience' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function url(): string
    {
        return route('feedback.show', ['token' => $this->token]);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
