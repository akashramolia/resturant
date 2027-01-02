<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature switches per restaurant, set by the platform admin. Additive only: the column starts empty,
 * which means every feature stays on for every existing restaurant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->json('disabled_features')->nullable(); // list of switched-off feature keys (App\Support\Features)
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn('disabled_features');
        });
    }
};
