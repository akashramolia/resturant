<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which outlets (restaurants) a user may work in.
 * Everyone works in their own restaurant. An owner or manager linked to a chain (users.chain_id)
 * may also work in every active restaurant of that chain, while the admin has the chain feature on for their own restaurant.
 */
final class Outlets
{
    public const SESSION_KEY = 'current_outlet_id';

    public const HEADER = 'X-Outlet-Id';

    /** @var array<int, list<int>> */
    private array $cache = [];

    /** @return list<int> */
    public function allowedIds(User $user): array
    {
        if ($user->restaurant_id === null) {
            return [];
        }
        $key = (int) $user->id;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $ids = [(int) $user->restaurant_id];
        $chainId = $user->getAttribute('chain_id');
        if ($chainId !== null && $user->hasRole([UserRole::Owner, UserRole::Manager])) {
            $home = Restaurant::query()->find($user->restaurant_id);
            // The login's own restaurant must belong to the same chain and have the chain feature on.
            if ($home !== null && (int) $home->chain_id === (int) $chainId && $home->hasFeature('chain')) {
                $more = Restaurant::query()->where('chain_id', $chainId)->where('status', Restaurant::STATUS_ACTIVE)
                    ->orderBy('name')->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $ids = array_values(array_unique([...$ids, ...$more]));
            }
        }

        return $this->cache[$key] = $ids;
    }

    public function allows(User $user, int $restaurantId): bool
    {
        return in_array($restaurantId, $this->allowedIds($user), true);
    }

    /** True when the user can switch between two or more outlets. */
    public function isChainUser(?User $user): bool
    {
        return $user !== null && count($this->allowedIds($user)) > 1;
    }

    /** @return Collection<int, Restaurant> */
    public function list(User $user): Collection
    {
        $ids = $this->allowedIds($user);
        $home = (int) $user->restaurant_id;

        return Restaurant::query()->whereIn('id', $ids)->orderBy('name')->get()
            ->sortBy(fn (Restaurant $r): string => ($r->id === $home ? '0' : '1').$r->name)->values();
    }

    public function forget(?User $user = null): void
    {
        if ($user === null) {
            $this->cache = [];
        } else {
            unset($this->cache[(int) $user->id]);
        }
    }
}
