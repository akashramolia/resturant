<?php

declare(strict_types=1);

namespace App\Domain;

use App\Jobs\SendSmsCampaign;
use App\Models\Customer;
use App\Models\Restaurant;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Sms\SmsSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** SMS offers to customers who agreed to receive them. */
final class SmsOffers
{
    public const MAX_LENGTH = 480; // 3 SMS parts

    /** @return Builder<Customer> */
    public function audience(string $audience, ?int $days): Builder
    {
        $q = Customer::query()->where('sms_opt_in', true);
        $days = max(1, (int) ($days ?: 30));

        return match ($audience) {
            'recent' => $q->where('last_visit_at', '>=', now()->subDays($days)),
            'lapsed' => $q->where(fn (Builder $w) => $w->where('last_visit_at', '<', now()->subDays($days))->orWhereNull('last_visit_at')),
            'top' => $q->orderByDesc('total_spent')->limit(100),
            default => $q,
        };
    }

    public function count(string $audience, ?int $days): int
    {
        return $audience === 'top'
            ? $this->audience($audience, $days)->get(['id'])->count()
            : $this->audience($audience, $days)->count();
    }

    /** Fills {name} (first name, or "there") and {restaurant}. */
    public function render(string $message, ?Customer $customer, Restaurant $restaurant): string
    {
        $first = trim(explode(' ', trim((string) $customer?->name))[0] ?? '');

        return strtr($message, ['{name}' => $first !== '' ? $first : 'there', '{restaurant}' => $restaurant->name]);
    }

    /** Makes one queued message per recipient and starts sending in the background. */
    public function send(SmsCampaign $campaign): SmsCampaign
    {
        if ($campaign->status !== SmsCampaign::DRAFT) {
            throw new DomainException('This offer was already sent.', 'ALREADY_SENT');
        }
        if (mb_strlen($campaign->message) > self::MAX_LENGTH) {
            throw new DomainException('Keep the message under '.self::MAX_LENGTH.' characters.', 'TOO_LONG');
        }
        $restaurant = Restaurant::query()->findOrFail($campaign->restaurant_id);

        DB::transaction(function () use ($campaign, $restaurant): void {
            $recipients = $this->audience($campaign->audience, $campaign->audience_days)->get();
            if ($recipients->isEmpty()) {
                throw new DomainException('No customers match this audience yet.', 'NO_RECIPIENTS');
            }
            foreach ($recipients as $c) {
                SmsMessage::query()->create([
                    'restaurant_id' => $campaign->restaurant_id,
                    'sms_campaign_id' => $campaign->id,
                    'customer_id' => $c->id,
                    'phone' => $c->phone,
                    'body' => $this->render($campaign->message, $c, $restaurant),
                    'status' => 'queued',
                ]);
            }
            $campaign->update([
                'status' => SmsCampaign::SENDING,
                'recipients' => $recipients->count(),
                'driver' => app(SmsSender::class)->name(),
            ]);
        });
        SendSmsCampaign::dispatch($campaign->restaurant_id, $campaign->id);

        return $campaign->refresh();
    }
}
