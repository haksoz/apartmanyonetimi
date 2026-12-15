<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->whereIn('key', ['auto_dues', 'expense_plans', 'assessment_plans',
            'expense_distribution', 'distribution_advanced', 'documents', 'report_pdf', 'report_excel'])->update(['access' => 'paid']);
        DB::table('features')->whereIn('key', ['report_monthly_board', 'report_due_matrix',
            'report_overdue', 'report_annual', 'report_budget'])->update(['access' => 'free']);
    }

    public function down(): void
    {
        // Configurable policy data has no universal prior value. Restore the pre-migration backup if required.
    }
};
