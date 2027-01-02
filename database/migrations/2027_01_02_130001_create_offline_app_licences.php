<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Offline app (sold one time): the admin allows it per restaurant with a number of devices; each activated device is a row. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('offline_enabled')->default(false)->after('disabled_features');
            $table->unsignedSmallInteger('offline_max_devices')->default(1)->after('offline_enabled');
        });

        Schema::create('offline_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->uuid('licence_id')->unique();
            $table->string('fingerprint', 64);
            $table->string('platform', 20); // android | windows
            $table->string('role', 20); // main | terminal
            $table->string('name', 100)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_devices');
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['offline_enabled', 'offline_max_devices']);
        });
    }
};
