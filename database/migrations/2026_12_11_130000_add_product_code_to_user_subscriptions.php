<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->string('product_code', 40)->default('apartment_subscription');
            $table->index(['user_id', 'product_code', 'status'], 'user_subscriptions_user_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropIndex('user_subscriptions_user_product_status_index');
            $table->dropColumn('product_code');
        });
    }
};
