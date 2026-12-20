<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** An expected business-rule error (shown to the user, 422 in the API). */
class DomainException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'RULE_VIOLATION')
    {
        parent::__construct($message);
    }
}
