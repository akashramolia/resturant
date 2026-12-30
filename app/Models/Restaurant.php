<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Restaurant extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'legal_name', 'gstin', 'fssai', 'phone', 'email', 'address', 'city', 'state', 'pincode',
        'plan', 'status', 'invoice_prefix', 'prices_include_gst', 'default_gst_rate', 'service_charge_percent', 'bill_footer',
        'self_order_enabled', 'kiosk_enabled', 'kiosk_token',
        'loyalty_enabled', 'loyalty_points_per_100', 'loyalty_point_value', 'loyalty_min_redeem', 'feedback_enabled',
        'token_enabled', 'token_order_types', 'queue_display_token',
    ];

    protected $hidden = ['kiosk_token', 'queue_display_token'];

    protected function casts(): array
    {
        return [
            'prices_include_gst' => 'boolean',
            'default_gst_rate' => 'decimal:2',
            'service_charge_percent' => 'decimal:2',
            'self_order_enabled' => 'boolean',
            'kiosk_enabled' => 'boolean',
            'loyalty_enabled' => 'boolean',
            'loyalty_points_per_100' => 'decimal:2',
            'loyalty_point_value' => 'decimal:2',
            'loyalty_min_redeem' => 'integer',
            'feedback_enabled' => 'boolean',
            'token_enabled' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<MenuItem, $this> */
    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->withoutGlobalScope('restaurant');
    }

    /** @return HasMany<DiningTable, $this> */
    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class)->withoutGlobalScope('restaurant');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->withoutGlobalScope('restaurant');
    }

    /** Kiosk link; creates the kiosk token the first time. */
    public function kioskUrl(): string
    {
        if (empty($this->kiosk_token)) {
            $this->forceFill(['kiosk_token' => Str::random(32)])->save();
        }

        return route('guest.kiosk', ['token' => $this->kiosk_token]);
    }

    /** @return HasMany<SelfOrder, $this> */
    public function selfOrders(): HasMany
    {
        return $this->hasMany(SelfOrder::class)->withoutGlobalScope('restaurant');
    }
}
