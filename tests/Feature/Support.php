<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;

final class Support
{
    /** @return array{restaurant: Restaurant, owner: User, items: list<MenuItem>, tables: list<DiningTable>} */
    public static function restaurant(string $name = 'Test Diner', array $attrs = []): array
    {
        $r = Restaurant::query()->create(['name' => $name, 'invoice_prefix' => 'TD', ...$attrs]);
        app(CurrentRestaurant::class)->set($r->id);
        $owner = User::query()->create([
            'restaurant_id' => $r->id, 'name' => 'Owner '.$name, 'email' => strtolower(str_replace(' ', '', $name)).'@test.local',
            'password' => 'password', 'role' => UserRole::Owner, 'is_active' => true,
        ]);
        $cat = MenuCategory::query()->create(['name' => 'Main']);
        $items = [
            MenuItem::query()->create(['menu_category_id' => $cat->id, 'name' => 'Paneer Tikka', 'price' => '200', 'gst_rate' => '5']),
            MenuItem::query()->create(['menu_category_id' => $cat->id, 'name' => 'Naan', 'price' => '150', 'gst_rate' => '5']),
        ];
        $tables = [DiningTable::query()->create(['name' => 'T1']), DiningTable::query()->create(['name' => 'T2'])];
        app(CurrentRestaurant::class)->set(null);

        return ['restaurant' => $r, 'owner' => $owner, 'items' => $items, 'tables' => $tables];
    }

    public static function staff(Restaurant $r, UserRole $role, string $email): User
    {
        return User::query()->create([
            'restaurant_id' => $r->id, 'name' => ucfirst($role->value), 'email' => $email,
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
    }
}
