<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Restaurant;
use App\Models\User;
use Closure;

/**
 * The restaurant (outlet) the current request works in. Every tenant model is scoped to it.
 * Set from the signed-in user (web panel and API); never trusted from request input as is.
 * Chain owners may pick another outlet of their chain: the web panel keeps the pick in the session,
 * the API sends it in the X-Outlet-Id header (checked in EnsureRestaurantUser).
 */
final class CurrentRestaurant
{
    private ?int $id = null;

    /** @var array{0: int, 1: mixed, 2: int}|null */
    private ?array $resolved = null;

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
        if (! $user instanceof User || $user->restaurant_id === null) {
            return null;
        }
        $home = (int) $user->restaurant_id;
        $picked = request()->hasSession() ? request()->session()->get(Outlets::SESSION_KEY) : null;
        if ($picked === null || (int) $picked === $home) {
            return $home;
        }
        if ($this->resolved !== null && $this->resolved[0] === (int) $user->id && $this->resolved[1] === $picked) {
            return $this->resolved[2];
        }
        $id = app(Outlets::class)->allows($user, (int) $picked) ? (int) $picked : $home;
        $this->resolved = [(int) $user->id, $picked, $id];

        return $id;
    }

    public function get(): ?Restaurant
    {
        $id = $this->id();

        return $id ? Restaurant::query()->find($id) : null;
    }

    /**
     * Run a callback as another restaurant, then go back (chain reports and menu copy).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(int $id, Closure $callback): mixed
    {
        $before = $this->id;
        $this->id = $id;
        try {
            return $callback();
        } finally {
            $this->id = $before;
        }
    }
}
