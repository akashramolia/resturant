<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token numbers and a customer queue screen for quick-service counters (v2). Additive only:
 * the feature is off for every restaurant until the owner switches it on in Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('token_enabled')->default(false);
            $table->string('token_order_types', 40)->default('takeaway'); // comma list of order types that get a token
            $table->string('queue_display_token', 48)->nullable()->unique();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('token_number')->nullable(); // per restaurant per day
            $table->string('token_status', 12)->nullable(); // preparing | ready | collected
            $table->timestamp('token_ready_at')->nullable();
            $table->timestamp('token_collected_at')->nullable();
            $table->index(['restaurant_id', 'order_date', 'token_status']);
            $table->unique(['restaurant_id', 'order_date', 'token_number']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['restaurant_id', 'order_date', 'token_number']);
            $table->dropIndex(['restaurant_id', 'order_date', 'token_status']);
            $table->dropColumn(['token_number', 'token_status', 'token_ready_at', 'token_collected_at']);
        });
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropUnique(['queue_display_token']);
            $table->dropColumn(['token_enabled', 'token_order_types', 'queue_display_token']);
        });
    }
};
