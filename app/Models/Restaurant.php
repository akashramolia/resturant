<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Features;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'disabled_features', 'enabled_features', 'offline_enabled', 'offline_max_devices',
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
            'disabled_features' => 'array',
            'offline_enabled' => 'boolean',
            'offline_max_devices' => 'integer',
        ];
    }

    /** Is this feature switched on by the platform admin (and the feature it needs, if any)? */
    public function hasFeature(string $key): bool
    {
        $off = $this->disabled_features ?? [];
        if (in_array($key, $off, true)) {
            return false;
        }
        $needs = Features::REQUIRES[$key] ?? null;

        return $needs === null || ! in_array($needs, $off, true);
    }

    /**
     * The admin's switches as the list of features that are on (admin form). Setting it stores the ones that are off,
     * so a feature that is added later starts on.
     *
     * @return Attribute<list<string>, list<string>|null>
     */
    protected function enabledFeatures(): Attribute
    {
        return Attribute::make(
            get: fn (): array => array_values(array_diff(Features::keys(), $this->disabled_features ?? [])),
            set: fn (?array $value): array => [
                'disabled_features' => json_encode(array_values(array_diff(Features::keys(), $value ?? []))),
            ],
        );
    }

    // The restaurant's own switches in Settings count only while the admin has the feature on.

    /** @return Attribute<bool, never> */
    protected function selfOrderEnabled(): Attribute
    {
        return Attribute::get(fn (mixed $value): bool => (bool) $value && $this->hasFeature('qr_ordering'));
    }

    /** @return Attribute<bool, never> */
    protected function kioskEnabled(): Attribute
    {
        return Attribute::get(fn (mixed $value): bool => (bool) $value && $this->hasFeature('kiosk'));
    }

    /** @return Attribute<bool, never> */
    protected function loyaltyEnabled(): Attribute
    {
        return Attribute::get(fn (mixed $value): bool => (bool) $value && $this->hasFeature('loyalty'));
    }

    /** @return Attribute<bool, never> */
    protected function feedbackEnabled(): Attribute
    {
        return Attribute::get(fn (mixed $value): bool => (bool) $value && $this->hasFeature('feedback'));
    }

    /** @return Attribute<bool, never> */
    protected function tokenEnabled(): Attribute
    {
        return Attribute::get(fn (mixed $value): bool => (bool) $value && $this->hasFeature('token_queue'));
    }

    protected static function booted(): void
    {
        // Features::current() reads a restaurant once per request; a save in the same request must not read stale switches.
        static::saved(fn (Restaurant $r) => Features::forget((int) $r->id));
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return HasMany<OfflineDevice, $this> */
    public function offlineDevices(): HasMany
    {
        return $this->hasMany(OfflineDevice::class);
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
