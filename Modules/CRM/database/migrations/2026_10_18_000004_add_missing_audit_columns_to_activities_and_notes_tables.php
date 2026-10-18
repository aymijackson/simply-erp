<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Same bug class as 2026_10_18_000002_add_missing_audit_columns_to_leads_table.php
 * in the Sales module: the original 2026_07_27_* CRM migrations define
 * created_by/updated_by/status_changed_at/deleted_by on several tables, but
 * those columns don't exist on the live tables - added to the migration
 * files after they'd already run here. Activity::booted() and
 * Note::booted() both unconditionally write to these columns, so creating
 * either has been throwing a SQL error. Found while building the Activity
 * "Related" dropdown - the very first live store() test hit it.
 *
 * Checked every other table from that same 2026_07_27_* batch empirically
 * (actually attempting Model::create()): customers, opportunities, and
 * interactions are NOT broken - those models never reference the columns
 * their migrations declare, so nothing needs fixing there. support_tickets
 * IS broken too, but for an unrelated reason (missing ticket_no generation)
 * - out of scope for this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (!Schema::hasColumn('activities', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('owner_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('activities', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('activities', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->after('updated_by');
            }
        });

        Schema::table('notes', function (Blueprint $table) {
            if (!Schema::hasColumn('notes', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('author_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('notes', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('notes', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('updated_by')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('status_changed_at');
        });

        Schema::table('notes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
