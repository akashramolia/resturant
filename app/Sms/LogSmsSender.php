<?php

declare(strict_types=1);

namespace App\Sms;

use Illuminate\Support\Facades\Log;

/** Default driver: nothing leaves the server, each message is written to the Laravel log. */
final class LogSmsSender implements SmsSender
{
    public function name(): string
    {
        return 'log';
    }

    public function isLive(): bool
    {
        return false;
    }

    public function send(string $phone, string $message, ?string $dltTemplateId = null): SmsResult
    {
        Log::info('SMS (log driver, not sent)', ['phone' => substr($phone, 0, 2).'******'.substr($phone, -2), 'template' => $dltTemplateId, 'length' => mb_strlen($message)]);

        return SmsResult::logged();
    }
}
