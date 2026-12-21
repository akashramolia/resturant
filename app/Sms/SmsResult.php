<?php

declare(strict_types=1);

namespace App\Sms;

final readonly class SmsResult
{
    public const SENT = 'sent';

    public const LOGGED = 'logged';

    public const FAILED = 'failed';

    public function __construct(public string $status, public ?string $providerId = null, public ?string $error = null) {}

    public static function sent(?string $providerId = null): self
    {
        return new self(self::SENT, $providerId);
    }

    public static function logged(): self
    {
        return new self(self::LOGGED);
    }

    public static function failed(string $error): self
    {
        return new self(self::FAILED, null, mb_substr($error, 0, 255));
    }

    public function ok(): bool
    {
        return $this->status !== self::FAILED;
    }
}
