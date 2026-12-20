<?php

declare(strict_types=1);

namespace App\Enums;

/** Order line status. "new" = not yet sent to the kitchen. */
enum ItemStatus: string
{
    case New = 'new';
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Not sent',
            self::Pending => 'In queue',
            default => ucfirst($this->value),
        };
    }
}
