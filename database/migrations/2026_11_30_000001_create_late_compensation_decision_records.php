<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('late_compensation_policy_switches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->date('effective_on');
            $table->boolean('is_active');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');
        });
        Schema::create('late_compensation_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });
        Schema::create('late_compensation_enrollment_items', function (Blueprint $table) {
            $table->foreignId('enrollment_id')->constrained('late_compensation_enrollments', 'id', 'lc_enrollment_item_parent_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('due_id');
            $table->string('due_reference')->nullable();
            $table->decimal('opening_principal', 12, 2);
            $table->primary(['enrollment_id', 'due_id'], 'lc_enrollment_item_pk');
        });
        Schema::create('late_compensation_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('due_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('effective_on');
            $table->unsignedBigInteger('created_by');
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->index(['due_id', 'effective_on'], 'lc_waiver_due_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_compensation_waivers');
        Schema::dropIfExists('late_compensation_enrollment_items');
        Schema::dropIfExists('late_compensation_enrollments');
        Schema::dropIfExists('late_compensation_policy_switches');
    }
};
