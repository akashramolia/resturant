<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * QR table ordering and kiosk (v2). Additive only: new columns default to "off" and new tables
 * hold customer orders until staff accept them, so existing restaurants see no change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('self_order_enabled')->default(false);
            $table->boolean('kiosk_enabled')->default(false);
            $table->string('kiosk_token', 48)->nullable()->unique();
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('qr_token', 48)->nullable()->unique();
        });

        // Give every existing table its own QR token.
        DB::table('dining_tables')->whereNull('qr_token')->orderBy('id')->select('id')->lazyById()
            ->each(function (object $row): void {
                DB::table('dining_tables')->where('id', $row->id)->update(['qr_token' => Str::random(32)]);
            });

        Schema::create('self_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10); // table | kiosk
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 48)->unique();
            $table->date('order_date');
            $table->unsignedInteger('number'); // per restaurant per day, shown to the customer
            $table->string('status', 20)->default('pending'); // pending | accepted | rejected | expired
            $table->string('customer_name', 80)->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('reject_reason', 160)->nullable();
            $table->timestamps();
            $table->unique(['restaurant_id', 'order_date', 'number']);
            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('self_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('self_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('food_type', 10)->default('veg');
            $table->decimal('price', 12, 2);
            $table->decimal('quantity', 10, 3);
            $table->string('notes', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('self_order_items');
        Schema::dropIfExists('self_orders');
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropUnique(['kiosk_token']);
            $table->dropColumn(['self_order_enabled', 'kiosk_enabled', 'kiosk_token']);
        });
    }
};
