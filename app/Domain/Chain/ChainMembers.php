<?php

declare(strict_types=1);

namespace App\Domain\Chain;

use App\Enums\UserRole;
use App\Models\Chain;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Outlets;
use Illuminate\Support\Facades\DB;

/** Admin: which restaurants are outlets of a chain, and which owner/manager logins can switch between them. */
final class ChainMembers
{
    /**
     * @param  list<int>  $outletIds
     * @param  list<int>  $userIds
     */
    public function sync(Chain $chain, array $outletIds, array $userIds): void
    {
        DB::transaction(function () use ($chain, $outletIds, $userIds): void {
            // An outlet already in another chain is not moved silently.
            $outletIds = Restaurant::query()->whereIn('id', $outletIds)
                ->where(fn ($q) => $q->whereNull('chain_id')->orWhere('chain_id', $chain->id))
                ->pluck('id')->map(fn ($id): int => (int) $id)->all();

            Restaurant::query()->where('chain_id', $chain->id)->whereNotIn('id', $outletIds)->update(['chain_id' => null]);
            Restaurant::query()->whereIn('id', $outletIds)->update(['chain_id' => $chain->id]);

            // Only owners and managers of the chain's own outlets.
            $userIds = User::query()->whereIn('id', $userIds)->whereIn('restaurant_id', $outletIds)
                ->whereIn('role', [UserRole::Owner->value, UserRole::Manager->value])
                ->pluck('id')->map(fn ($id): int => (int) $id)->all();

            User::query()->where('chain_id', $chain->id)->whereNotIn('id', $userIds)->update(['chain_id' => null]);
            User::query()->whereIn('id', $userIds)->update(['chain_id' => $chain->id]);
        });
        app(Outlets::class)->forget();
    }

    /** @return array<int, string> restaurants that can be added to this chain */
    public static function outletOptions(?Chain $chain): array
    {
        return Restaurant::query()
            ->where(fn ($q) => $q->whereNull('chain_id')->when($chain?->id, fn ($q2, $id) => $q2->orWhere('chain_id', $id)))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (Restaurant $r): array => [$r->id => $r->name.($r->city ? ' ('.$r->city.')' : '')])->all();
    }

    /**
     * @param  list<int>  $outletIds
     * @return array<int, string> owner and manager logins of those outlets
     */
    public static function userOptions(array $outletIds): array
    {
        if ($outletIds === []) {
            return [];
        }
        $names = Restaurant::query()->whereIn('id', $outletIds)->pluck('name', 'id');

        return User::query()->whereIn('restaurant_id', $outletIds)
            ->whereIn('role', [UserRole::Owner->value, UserRole::Manager->value])->orderBy('name')->get()
            ->mapWithKeys(fn (User $u): array => [$u->id => $u->name.' · '.$u->email.' · '.($u->role?->label() ?? '').' at '.($names[$u->restaurant_id] ?? '')])->all();
    }
}
