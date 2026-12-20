<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant scope: rows are filtered to the current restaurant and new rows get its id.
 * Platform admins (no restaurant) see nothing through this scope unless they bypass it on purpose.
 *
 * @mixin Model
 */
trait BelongsToRestaurant
{
    public static function bootBelongsToRestaurant(): void
    {
        static::addGlobalScope('restaurant', function (Builder $q): void {
            $id = app(CurrentRestaurant::class)->id();
            if ($id !== null) {
                $q->where($q->getModel()->getTable().'.restaurant_id', $id);
            } elseif (! app()->runningInConsole() || app()->runningUnitTests()) {
                $q->whereRaw('1 = 0');
            }
        });

        static::creating(function (Model $m): void {
            if (empty($m->getAttribute('restaurant_id'))) {
                $m->setAttribute('restaurant_id', app(CurrentRestaurant::class)->id());
            }
        });
    }

    /** @return BelongsTo<Restaurant, $this> */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
