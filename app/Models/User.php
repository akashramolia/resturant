<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['restaurant_id', 'name', 'email', 'mobile', 'role', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'is_platform_admin' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'is_active' => 'boolean',
            'role' => UserRole::class,
        ];
    }

    /** @return BelongsTo<Restaurant, $this> */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function isAdmin(): bool
    {
        return $this->is_platform_admin && $this->is_active;
    }

    /** Active staff of an active restaurant. */
    public function canUseRestaurant(): bool
    {
        return $this->is_active && $this->restaurant_id !== null && $this->restaurant?->isActive() === true;
    }

    /** @param  list<UserRole>  $roles */
    public function hasRole(array $roles): bool
    {
        return $this->role !== null && in_array($this->role, $roles, true);
    }

    public function canManage(): bool
    {
        return $this->hasRole([UserRole::Owner, UserRole::Manager]);
    }

    public function canBill(): bool
    {
        return $this->hasRole([UserRole::Owner, UserRole::Manager, UserRole::Cashier]);
    }

    public function canTakeOrders(): bool
    {
        return $this->hasRole([UserRole::Owner, UserRole::Manager, UserRole::Cashier, UserRole::Waiter]);
    }

    public function canUseKitchen(): bool
    {
        return $this->hasRole([UserRole::Owner, UserRole::Manager, UserRole::Kitchen]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isAdmin(),
            'app' => $this->canUseRestaurant(),
            default => false,
        };
    }
}
