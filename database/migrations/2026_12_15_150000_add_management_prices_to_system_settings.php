<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->decimal('multi_management_monthly_price', 10, 2)->default(500);
            $table->decimal('multi_management_yearly_price', 10, 2)->default(5000);
            $table->decimal('additional_apartment_monthly_price', 10, 2)->nullable();
            $table->decimal('additional_apartment_yearly_price', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn(['multi_management_monthly_price', 'multi_management_yearly_price',
                'additional_apartment_monthly_price', 'additional_apartment_yearly_price']);
        });
    }
};
