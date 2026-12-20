<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Restaurants\Pages;

use App\Enums\UserRole;
use App\Filament\Admin\Resources\Restaurants\RestaurantResource;
use App\Models\Restaurant;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateRestaurant extends CreateRecord
{
    protected static string $resource = RestaurantResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Restaurant {
            $owner = [
                'name' => $data['owner_name'], 'email' => $data['owner_email'],
                'mobile' => $data['owner_mobile'] ?? null, 'password' => $data['owner_password'],
            ];
            unset($data['owner_name'], $data['owner_email'], $data['owner_mobile'], $data['owner_password']);
            $restaurant = Restaurant::query()->create($data);
            $user = new User([...$owner, 'restaurant_id' => $restaurant->id, 'role' => UserRole::Owner, 'is_active' => true]);
            $user->email_verified_at = now();
            $user->save();

            return $restaurant;
        });
    }
}
