<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('late_compensation_waivers', function (Blueprint $table) {
            $table->foreignId('settlement_payment_id')->nullable()
                ->constrained('payments', 'id', 'lc_waiver_settlement_fk')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('late_compensation_waivers', function (Blueprint $table) {
            $table->dropForeign('lc_waiver_settlement_fk');
            $table->dropColumn('settlement_payment_id');
        });
    }
};
