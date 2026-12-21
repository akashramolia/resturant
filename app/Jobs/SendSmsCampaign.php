<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Sms\SmsSender;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends the queued messages of one campaign in batches; re-queues itself until none are left. */
class SendSmsCampaign implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $restaurantId, public int $campaignId) {}

    public function handle(SmsSender $sender, CurrentRestaurant $current): void
    {
        $current->set($this->restaurantId);
        $campaign = SmsCampaign::query()->find($this->campaignId);
        if (! $campaign || $campaign->status !== SmsCampaign::SENDING) {
            return;
        }
        $batch = SmsMessage::query()->where('sms_campaign_id', $campaign->id)->where('status', 'queued')
            ->orderBy('id')->limit(max(1, (int) config('sms.batch_size', 200)))->get();
        foreach ($batch as $msg) {
            $result = $sender->send($msg->phone, $msg->body, $campaign->dlt_template_id);
            $msg->update(['status' => $result->status, 'provider_id' => $result->providerId, 'error' => $result->error]);
        }

        $left = SmsMessage::query()->where('sms_campaign_id', $campaign->id)->where('status', 'queued')->exists();
        $failed = SmsMessage::query()->where('sms_campaign_id', $campaign->id)->where('status', 'failed')->count();
        $done = SmsMessage::query()->where('sms_campaign_id', $campaign->id)->whereIn('status', ['sent', 'logged'])->count();
        $campaign->update([
            'sent' => $done,
            'failed' => $failed,
            'status' => $left ? SmsCampaign::SENDING : ($done === 0 && $failed > 0 ? SmsCampaign::FAILED : SmsCampaign::SENT),
            'sent_at' => $left ? null : now(),
        ]);
        if ($left) {
            self::dispatch($this->restaurantId, $this->campaignId);
        }
    }
}
