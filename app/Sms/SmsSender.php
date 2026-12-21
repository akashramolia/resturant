<?php

declare(strict_types=1);

namespace App\Sms;

/**
 * Sends one SMS. Provider-agnostic: pick the driver with SMS_DRIVER in .env.
 *
 * India: promotional and transactional SMS must use a DLT-registered sender ID (header) and a
 * DLT-approved template. Pass the template id when the provider needs it.
 */
interface SmsSender
{
    /** Short name shown in the panel, e.g. "log". */
    public function name(): string;

    /** False when messages are only written to the log (no provider connected). */
    public function isLive(): bool;

    /** @param  string  $phone  10-digit Indian mobile number */
    public function send(string $phone, string $message, ?string $dltTemplateId = null): SmsResult;
}
