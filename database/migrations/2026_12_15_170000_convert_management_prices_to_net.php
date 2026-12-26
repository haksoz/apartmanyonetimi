<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['multi_management_monthly_price', 'multi_management_yearly_price',
        'additional_apartment_monthly_price', 'additional_apartment_yearly_price'];

    public function up(): void
    {
        // Only catalog settings change; historical orders and invoice snapshots stay untouched.
        DB::table('system_settings')->update(collect(self::COLUMNS)->mapWithKeys(fn ($column) =>
            [$column => DB::raw('ROUND('.$column.' / (1 + COALESCE(subscription_tax_rate, 20) / 100), 2)')])->all());
        Schema::table('system_settings', function (Blueprint $table) {
            $table->decimal('multi_management_monthly_price', 10, 2)->default(416.67)->change();
            $table->decimal('multi_management_yearly_price', 10, 2)->default(4166.67)->change();
        });
    }

    public function down(): void
    {
        DB::table('system_settings')->update(collect(self::COLUMNS)->mapWithKeys(fn ($column) =>
            [$column => DB::raw('ROUND('.$column.' * (1 + COALESCE(subscription_tax_rate, 20) / 100), 2)')])->all());
        Schema::table('system_settings', function (Blueprint $table) {
            $table->decimal('multi_management_monthly_price', 10, 2)->default(500)->change();
            $table->decimal('multi_management_yearly_price', 10, 2)->default(5000)->change();
        });
    }
};
