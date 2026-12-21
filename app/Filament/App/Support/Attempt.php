<?php

declare(strict_types=1);

namespace App\Filament\App\Support;

use App\Domain\DomainException;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/** Runs a domain call from a Filament action: a business-rule error becomes a red notice and stops the action. */
final class Attempt
{
    /** @param  callable(): mixed  $fn */
    public static function run(callable $fn, ?string $success = null): mixed
    {
        try {
            $result = $fn();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            throw new Halt;
        }
        if ($success !== null) {
            Notification::make()->success()->title($success)->send();
        }

        return $result;
    }
}
