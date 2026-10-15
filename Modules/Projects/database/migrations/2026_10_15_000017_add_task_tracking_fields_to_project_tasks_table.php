<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->foreignId('supervisor_id')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
            $table->decimal('estimated_cost', 15, 2)->default(0)->after('actual_hours');
            $table->decimal('actual_cost', 15, 2)->default(0)->after('estimated_cost');
            $table->boolean('is_confirmation_required')->default(true)->after('actual_cost');
            $table->foreignId('confirmed_by')->nullable()->after('is_confirmation_required')->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable()->after('confirmed_by');
            $table->text('rejection_reason')->nullable()->after('confirmed_at');
        });

        // Migrate any existing single-assignee rows into the new multi-assignee pivot before dropping the column.
        if (Schema::hasColumn('project_tasks', 'assigned_to')) {
            $rows = DB::table('project_tasks')->whereNotNull('assigned_to')->get(['id', 'assigned_to', 'created_by']);

            foreach ($rows as $row) {
                DB::table('project_task_assignments')->insertOrIgnore([
                    'project_task_id' => $row->id,
                    'user_id'         => $row->assigned_to,
                    'role'            => 'assignee',
                    'assigned_by'     => $row->created_by,
                    'assigned_at'     => now(),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
            }

            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropForeign(['assigned_to']);
                $table->dropColumn('assigned_to');
            });
        }

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->index(['project_id', 'status'], 'idx_project_tasks_project_status');
            $table->index(['company_id'], 'idx_project_tasks_company');
        });
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropIndex('idx_project_tasks_project_status');
            $table->dropIndex('idx_project_tasks_company');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dropConstrainedForeignId('supervisor_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['estimated_cost', 'actual_cost', 'is_confirmation_required', 'confirmed_at', 'rejection_reason']);
        });
    }
};
