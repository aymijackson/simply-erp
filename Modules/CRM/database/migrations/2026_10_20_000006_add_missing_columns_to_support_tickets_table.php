<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_07_27_000009_create_support_tickets_table.php defines ticket_no,
 * channel, category, created_by, and first_response_at - but none of those
 * columns exist on the live table, even though the migration is recorded
 * as already run. Same "edited after it already ran" drift as leads/
 * activities/notes earlier - SupportTicketsController::store() has been
 * writing ticket_no to a nonexistent column, breaking every ticket
 * creation. Found while verifying the new resolve() endpoint, unrelated to
 * anything added here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('support_tickets', 'ticket_no')) {
                $table->string('ticket_no')->nullable()->after('id');
            }
            if (!Schema::hasColumn('support_tickets', 'channel')) {
                $table->enum('channel', ['web', 'email', 'phone', 'whatsapp', 'other'])->nullable()->after('priority');
            }
            if (!Schema::hasColumn('support_tickets', 'category')) {
                $table->enum('category', ['billing', 'technical', 'account', 'sales', 'other'])->nullable()->after('channel');
            }
            if (!Schema::hasColumn('support_tickets', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('assigned_to')->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('support_tickets', 'first_response_at')) {
                $table->timestamp('first_response_at')->nullable()->after('resolved_at');
            }
        });

        // Backfill existing rows before enforcing uniqueness, same as the
        // leads/activities drift fixes.
        DB::table('support_tickets')->whereNull('ticket_no')->orderBy('id')->each(function ($row) {
            DB::table('support_tickets')->where('id', $row->id)->update([
                'ticket_no' => 'TCK-' . \Carbon\Carbon::parse($row->created_at ?? now())->format('ymd') . '-' . str_pad($row->id, 5, '0', STR_PAD_LEFT),
            ]);
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->string('ticket_no')->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropColumn('first_response_at');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('category');
            $table->dropColumn('channel');
            $table->dropColumn('ticket_no');
        });
    }
};
