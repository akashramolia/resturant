<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone, tablet or Windows PC activated for the offline app. Not tenant-scoped: activation runs before any sign-in,
 * and the admin panel lists them per restaurant.
 */
class OfflineDevice extends Model
{
    public const ROLE_MAIN = 'main';

    public const ROLE_TERMINAL = 'terminal';

    protected $fillable = [
        'restaurant_id', 'licence_id', 'fingerprint', 'platform', 'role', 'name', 'app_version',
        'activated_by', 'activated_at', 'last_seen_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /** @return BelongsTo<Restaurant, $this> */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }
}
