<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A brand with several outlets (restaurants). Chain owners switch between its outlets with one login. */
class Chain extends Model
{
    protected $fillable = ['name'];

    /** @return HasMany<Restaurant, $this> */
    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
