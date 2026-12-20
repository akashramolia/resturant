<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'name']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_category_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('short_code', 20)->nullable();
            $table->text('description')->nullable();
            $table->string('food_type', 10)->default('veg'); // veg | non_veg | egg
            $table->decimal('price', 12, 2);
            $table->decimal('gst_rate', 5, 2)->default(5);
            $table->string('hsn', 10)->nullable();
            $table->string('station', 30)->default('kitchen'); // kitchen | bar | ...
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['restaurant_id', 'menu_category_id']);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('area', 40)->nullable();
            $table->unsignedSmallInteger('seats')->default(4);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'name']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->date('order_date');
            $table->unsignedInteger('number'); // per restaurant per day
            $table->string('type', 20)->default('dine_in'); // dine_in | takeaway | delivery
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open'); // open | billed | cancelled
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['restaurant_id', 'order_date', 'number']);
            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('kots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->date('kot_date');
            $table->unsignedInteger('number'); // per restaurant per day
            $table->string('status', 20)->default('pending'); // pending | preparing | ready | served | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['restaurant_id', 'kot_date', 'number']);
            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('kot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('food_type', 10)->default('veg');
            $table->string('station', 30)->default('kitchen');
            $table->decimal('quantity', 10, 3);
            $table->decimal('price', 12, 2);
            $table->decimal('gst_rate', 5, 2);
            $table->string('hsn', 10)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('status', 20)->default('new'); // new | pending | preparing | ready | served | cancelled
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->string('fy', 9);
            $table->unsignedInteger('seq');
            $table->dateTime('invoice_date');
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('customer_gstin', 15)->nullable();
            $table->boolean('prices_include_gst')->default(false);
            $table->decimal('item_total', 14, 2);
            $table->string('discount_type', 10)->nullable(); // percent | amount
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('service_charge_percent', 5, 2)->default(0);
            $table->decimal('service_charge', 14, 2)->default(0);
            $table->decimal('taxable_value', 14, 2);
            $table->decimal('cgst', 14, 2);
            $table->decimal('sgst', 14, 2);
            $table->decimal('round_off', 8, 2)->default(0);
            $table->decimal('grand_total', 14, 2);
            $table->json('tax_breakup')->nullable();
            $table->string('status', 20)->default('paid'); // paid | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['restaurant_id', 'fy', 'seq']);
            $table->index(['restaurant_id', 'invoice_date']);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 20); // cash | upi | card | other
            $table->decimal('amount', 14, 2);
            $table->string('reference', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('kots');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_categories');
    }
};
