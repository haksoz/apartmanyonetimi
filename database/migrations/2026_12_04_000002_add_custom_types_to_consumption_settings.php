<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumption_settings', function (Blueprint $table) {
            $table->string('name', 80)->nullable();
            $table->char('name_key', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unique(['apartment_id', 'name_key'], 'consumption_settings_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('consumption_settings', function (Blueprint $table) {
            $table->dropUnique('consumption_settings_name_unique');
            $table->dropColumn(['name', 'name_key', 'is_active']);
        });
    }
};
