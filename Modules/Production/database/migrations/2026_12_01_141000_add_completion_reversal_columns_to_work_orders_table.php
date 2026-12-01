<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a completed Work Order be undone (back to in_progress) instead of
 * staying permanently frozen - WorkOrderService::cancel() explicitly
 * refuses once completed/closed/cancelled, with a comment noting GL/
 * stock/ProjectCost reversal was "a separate, larger piece of work."
 * These columns record the reversal as permanent history, same shape as
 * the BoQ reversal columns (reversed_at/reversed_by/reversal_reason) -
 * plus a pointer to the new reversing journal entry, since GL entries
 * are never deleted, only offset by a new linked entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->timestamp('completion_reversed_at')->nullable()->after('completion_journal_entry_id');
            $table->foreignId('completion_reversed_by')->nullable()->after('completion_reversed_at')->constrained('users')->nullOnDelete();
            $table->text('completion_reversal_reason')->nullable()->after('completion_reversed_by');
            $table->foreignId('completion_reversal_journal_entry_id')->nullable()->after('completion_reversal_reason')->constrained('finance_journal_entries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completion_reversed_by');
            $table->dropConstrainedForeignId('completion_reversal_journal_entry_id');
            $table->dropColumn(['completion_reversed_at', 'completion_reversal_reason']);
        });
    }
};
