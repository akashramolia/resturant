<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Database\Seeder;

/** Local / test data only: one restaurant with a small menu, tables and an owner login. */
class DemoRestaurantSeeder extends Seeder
{
    public function run(): void
    {
        $r = Restaurant::query()->create([
            'name' => 'Demo Restaurant', 'gstin' => '24ABCDE1234F1Z5', 'city' => 'Ahmedabad', 'state' => 'Gujarat',
            'invoice_prefix' => 'DEMO', 'default_gst_rate' => 5, 'service_charge_percent' => 0,
        ]);
        app(CurrentRestaurant::class)->set($r->id);
        User::query()->create([
            'restaurant_id' => $r->id, 'name' => 'Demo Owner', 'email' => 'owner@demo.test',
            'password' => 'password', 'role' => UserRole::Owner, 'is_active' => true,
        ]);
        $menu = [
            'Starters' => [['Paneer Tikka', '220', 'veg'], ['Chicken 65', '260', 'non_veg'], ['Veg Spring Roll', '160', 'veg']],
            'Main course' => [['Paneer Butter Masala', '240', 'veg'], ['Dal Makhani', '200', 'veg'], ['Butter Chicken', '320', 'non_veg']],
            'Breads' => [['Butter Naan', '50', 'veg'], ['Tandoori Roti', '30', 'veg']],
            'Beverages' => [['Masala Chaas', '60', 'veg'], ['Fresh Lime Soda', '80', 'veg']],
        ];
        $sort = 0;
        foreach ($menu as $cat => $items) {
            $c = MenuCategory::query()->create(['name' => $cat, 'sort' => $sort++]);
            foreach ($items as [$name, $price, $type]) {
                MenuItem::query()->create(['menu_category_id' => $c->id, 'name' => $name, 'price' => $price, 'food_type' => $type, 'gst_rate' => 5, 'hsn' => '996331']);
            }
        }
        for ($i = 1; $i <= 8; $i++) {
            DiningTable::query()->create(['name' => 'T'.$i, 'seats' => 4, 'sort' => $i]);
        }
        app(CurrentRestaurant::class)->set(null);
    }
}
