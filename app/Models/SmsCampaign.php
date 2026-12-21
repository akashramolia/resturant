<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An SMS offer sent to a group of customers.
 *
 * @property string $status
 * @property string $audience
 * @property int|null $audience_days
 * @property string $message
 */
class SmsCampaign extends Model
{
    use BelongsToRestaurant;

    public const DRAFT = 'draft';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** @var array<string, string> */
    public const AUDIENCES = [
        'all' => 'All customers who agreed to offers',
        'recent' => 'Visited in the last N days',
        'lapsed' => 'Not visited in the last N days',
        'top' => 'Top 100 by total spent',
    ];

    protected $attributes = ['status' => self::DRAFT, 'audience' => 'all'];

    protected $fillable = [
        'restaurant_id', 'name', 'message', 'dlt_template_id', 'audience', 'audience_days', 'status',
        'recipients', 'sent', 'failed', 'driver', 'created_by', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'audience_days' => 'integer', 'recipients' => 'integer', 'sent' => 'integer', 'failed' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /** @return HasMany<SmsMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class);
    }
}
