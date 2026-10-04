<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Traceability for the new "Create Project from Quote" action: a Project
 * seeded from a won Sales Quote links back to it, and each seeded budget
 * line links back to the quote line it was copied from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'sales_quote_id')) {
                $table->foreignId('sales_quote_id')->nullable()->after('client_id')
                    ->constrained('sales_quotes')->nullOnDelete();
            }
        });

        Schema::table('project_budget_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('project_budget_lines', 'sales_quote_line_id')) {
                $table->foreignId('sales_quote_line_id')->nullable()->after('milestone_id')
                    ->constrained('sales_quote_lines')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('project_budget_lines', function (Blueprint $table) {
            if (Schema::hasColumn('project_budget_lines', 'sales_quote_line_id')) {
                $table->dropConstrainedForeignId('sales_quote_line_id');
            }
        });

        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'sales_quote_id')) {
                $table->dropConstrainedForeignId('sales_quote_id');
            }
        });
    }
};
