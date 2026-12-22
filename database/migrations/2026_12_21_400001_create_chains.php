<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-outlet chains. Additive only: every new column is nullable, so single-outlet
 * restaurants keep working exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chains', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::table('restaurants', function (Blueprint $table) {
            $table->foreignId('chain_id')->nullable()->constrained('chains')->nullOnDelete();
        });

        // A user with chain_id (owner or manager) can switch between every active outlet of that chain.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('chain_id')->nullable()->constrained('chains')->nullOnDelete();
        });

        // Menu shared across outlets: the item it was copied from (always the first, "root" item).
        Schema::table('menu_items', function (Blueprint $table) {
            $table->foreignId('source_item_id')->nullable()->constrained('menu_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_item_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('chain_id');
        });
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('chain_id');
        });
        Schema::dropIfExists('chains');
    }
};
