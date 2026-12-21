<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One SMS to one phone (part of a campaign, or a single message). */
class SmsMessage extends Model
{
    use BelongsToRestaurant;

    protected $fillable = ['restaurant_id', 'sms_campaign_id', 'customer_id', 'phone', 'body', 'status', 'provider_id', 'error'];

    /** @return BelongsTo<SmsCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
