<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * leads.assigned_to pointed at employees.id, but this app's real "who can
 * this be assigned to" pool is Users (logins), not HRM Employee records -
 * production has 6 Users and only 1 Employee row, so the assignee picker
 * only ever had one person to offer. Repoints the FK at users and remaps
 * any already-assigned lead to that employee's linked user_id (dropped to
 * null if the employee had no linked login).
 */
return new class extends Migration
{
    private function existingForeignKey(): ?string
    {
        $row = DB::selectOne("
            SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'leads'
              AND COLUMN_NAME = 'assigned_to' AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        return $row?->CONSTRAINT_NAME;
    }

    public function up(): void
    {
        // Live schema diverged from this module's own create-table migration
        // (that one no-ops via hasTable() since "leads" predates it) - the
        // assigned_to column exists but was never actually FK-constrained,
        // so only drop one if it's really there.
        if ($fk = $this->existingForeignKey()) {
            Schema::table('leads', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        DB::table('leads')->whereNotNull('assigned_to')->get(['id', 'assigned_to'])->each(function ($lead) {
            $userId = DB::table('employees')->where('id', $lead->assigned_to)->value('user_id');
            DB::table('leads')->where('id', $lead->id)->update(['assigned_to' => $userId]);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if ($fk = $this->existingForeignKey()) {
            Schema::table('leads', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        // Data is not remapped back to employee ids - not reversible
        // (a user may not have a corresponding employee row at all).
        DB::table('leads')->update(['assigned_to' => null]);
    }
};
