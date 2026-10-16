<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One allocated spend ceiling per company/department/fiscal year. Purchase
 * Order approval checks the sum of already-approved (non-draft,
 * non-cancelled) POs attributable to a department (via their originating
 * Purchase Requisition's department_id) against this allocation for the
 * PO date's year, before letting a PO that would exceed it proceed.
 * Departments with no budget row configured are not checked at all - this
 * is opt-in per department, not a retroactive blanket restriction.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('proc_department_budgets')) {
            return;
        }

        Schema::create('proc_department_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->decimal('amount', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'department_id', 'fiscal_year'], 'proc_dept_budgets_company_dept_year_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proc_department_budgets');
    }
};
