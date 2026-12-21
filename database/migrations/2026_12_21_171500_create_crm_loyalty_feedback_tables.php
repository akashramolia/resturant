<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers, loyalty wallet, feedback after the meal and SMS offers.
 * Additive only: new tables, new nullable / defaulted columns. Existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('loyalty_enabled')->default(false);
            $table->decimal('loyalty_points_per_100', 8, 2)->default(5); // points earned per Rs 100 paid
            $table->decimal('loyalty_point_value', 8, 2)->default(1);    // Rs value of one point when redeemed
            $table->unsignedInteger('loyalty_min_redeem')->default(50);  // points needed before redeeming
            $table->boolean('feedback_enabled')->default(true);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 15); // 10-digit Indian mobile
            $table->string('name', 120)->nullable();
            $table->string('email', 150)->nullable();
            $table->date('birthday')->nullable();
            $table->date('anniversary')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('sms_opt_in')->default(true);
            $table->unsignedInteger('visits')->default(0);
            $table->decimal('total_spent', 14, 2)->default(0);
            $table->integer('points_balance')->default(0);
            $table->timestamp('first_visit_at')->nullable();
            $table->timestamp('last_visit_at')->nullable();
            $table->timestamps();
            $table->unique(['restaurant_id', 'phone']);
            $table->index(['restaurant_id', 'last_visit_at']);
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // earn | redeem | reverse | adjust
            $table->integer('points');  // + earned, - spent
            $table->integer('balance_after');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['restaurant_id', 'customer_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 40)->unique();
            $table->unsignedTinyInteger('overall')->nullable(); // 1-5
            $table->unsignedTinyInteger('food')->nullable();
            $table->unsignedTinyInteger('service')->nullable();
            $table->unsignedTinyInteger('ambience')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'submitted_at']);
        });

        Schema::create('sms_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('message');
            $table->string('dlt_template_id', 40)->nullable();
            $table->string('audience', 30)->default('all'); // all | recent | lapsed | top
            $table->unsignedInteger('audience_days')->nullable();
            $table->string('status', 20)->default('draft'); // draft | sending | sent | failed
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('driver', 30)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sms_campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 15);
            $table->text('body');
            $table->string('status', 20)->default('queued'); // queued | sent | logged | failed
            $table->string('provider_id', 100)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'sms_campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('sms_campaigns');
        Schema::dropIfExists('feedback');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('customers');
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['loyalty_enabled', 'loyalty_points_per_100', 'loyalty_point_value', 'loyalty_min_redeem', 'feedback_enabled']);
        });
    }
};
