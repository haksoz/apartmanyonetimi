<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apartments', fn (Blueprint $table) => $table->timestamp('plus_first_used_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('apartments', fn (Blueprint $table) => $table->dropColumn('plus_first_used_at'));
    }
};
