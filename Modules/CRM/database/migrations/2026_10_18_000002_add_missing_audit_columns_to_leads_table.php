<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_07_27_000004_create_leads_table.php defines created_by, updated_by,
 * and status_changed_at - but those columns don't exist on the live table,
 * even though the migration is recorded as already run. They were evidently
 * added to that file after it had already executed here (editing an
 * already-run migration is a no-op on existing databases), so
 * LeadController::store()/Lead's booted() hook have been writing to
 * nonexistent columns, breaking every Lead creation. Found while verifying
 * the new LeadSource feature - store() threw "Column not found: created_by"
 * on the very first test insert, unrelated to anything added here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (!Schema::hasColumn('leads', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('leads', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('leads', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->after('updated_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('status_changed_at');
        });
    }
};
