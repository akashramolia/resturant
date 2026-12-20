<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Restaurant;
use App\Models\User;

/**
 * The restaurant the current request works in. Every tenant model is scoped to it.
 * Set from the signed-in user (web panel and API); never from request input.
 */
final class CurrentRestaurant
{
    private ?int $id = null;

    public function set(?int $id): void
    {
        $this->id = $id;
    }

    public function id(): ?int
    {
        if ($this->id !== null) {
            return $this->id;
        }
        $user = auth()->user();

        return $user instanceof User ? $user->restaurant_id : null;
    }

    public function get(): ?Restaurant
    {
        $id = $this->id();

        return $id ? Restaurant::query()->find($id) : null;
    }
}
