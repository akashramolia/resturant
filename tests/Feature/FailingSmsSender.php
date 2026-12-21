<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Sms\SmsResult;
use App\Sms\SmsSender;

/** SMS driver for tests: every message fails like a rejected DLT template. */
final class FailingSmsSender implements SmsSender
{
    public function name(): string
    {
        return 'fake';
    }

    public function isLive(): bool
    {
        return true;
    }

    public function send(string $phone, string $message, ?string $dltTemplateId = null): SmsResult
    {
        return SmsResult::failed('Template not approved');
    }
}
