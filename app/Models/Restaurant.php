<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurant extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'legal_name', 'gstin', 'fssai', 'phone', 'email', 'address', 'city', 'state', 'pincode',
        'plan', 'status', 'invoice_prefix', 'prices_include_gst', 'default_gst_rate', 'service_charge_percent', 'bill_footer',
    ];

    protected function casts(): array
    {
        return [
            'prices_include_gst' => 'boolean',
            'default_gst_rate' => 'decimal:2',
            'service_charge_percent' => 'decimal:2',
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
}
