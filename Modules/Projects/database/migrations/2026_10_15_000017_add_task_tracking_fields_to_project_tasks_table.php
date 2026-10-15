<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Every step below is written to be safely re-runnable from a partial-failure
     * state (each add/drop is guarded by a hasColumn/index-existence check), since
     * MySQL DDL commits immediately per-statement and Laravel only marks a migration
     * as applied once the whole up() completes without throwing.
     */
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('project_tasks', 'supervisor_id')) {
                $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('project_tasks', 'estimated_cost')) {
                $table->decimal('estimated_cost', 15, 2)->default(0);
            }
            if (!Schema::hasColumn('project_tasks', 'actual_cost')) {
                $table->decimal('actual_cost', 15, 2)->default(0);
            }
            if (!Schema::hasColumn('project_tasks', 'is_confirmation_required')) {
                $table->boolean('is_confirmation_required')->default(true);
            }
            if (!Schema::hasColumn('project_tasks', 'confirmed_by')) {
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('project_tasks', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable();
            }
            if (!Schema::hasColumn('project_tasks', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable();
            }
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

            // Drop whatever the assigned_to foreign key is actually named in this database
            // (it won't always match Laravel's naming convention - e.g. if the table was
            // created/altered outside a fresh run of these migrations), rather than assuming
            // the conventional `project_tasks_assigned_to_foreign` name.
            $fkNames = DB::select(
                "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'project_tasks'
                   AND COLUMN_NAME = 'assigned_to'
                   AND REFERENCED_TABLE_NAME IS NOT NULL"
            );

            foreach ($fkNames as $fk) {
                DB::statement("ALTER TABLE `project_tasks` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
            }

            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropColumn('assigned_to');
            });
        }

        if (!$this->indexExists('project_tasks', 'idx_project_tasks_project_status')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->index(['project_id', 'status'], 'idx_project_tasks_project_status');
            });
        }

        if (!$this->indexExists('project_tasks', 'idx_project_tasks_company')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->index(['company_id'], 'idx_project_tasks_company');
            });
        }
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            if ($this->indexExists('project_tasks', 'idx_project_tasks_project_status')) {
                $table->dropIndex('idx_project_tasks_project_status');
            }
            if ($this->indexExists('project_tasks', 'idx_project_tasks_company')) {
                $table->dropIndex('idx_project_tasks_company');
            }
            if (!Schema::hasColumn('project_tasks', 'assigned_to')) {
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            }
            if (Schema::hasColumn('project_tasks', 'supervisor_id')) {
                $table->dropConstrainedForeignId('supervisor_id');
            }
            if (Schema::hasColumn('project_tasks', 'confirmed_by')) {
                $table->dropConstrainedForeignId('confirmed_by');
            }

            $table->dropColumn(array_filter(
                ['estimated_cost', 'actual_cost', 'is_confirmation_required', 'confirmed_at', 'rejection_reason'],
                fn ($col) => Schema::hasColumn('project_tasks', $col)
            ));
        });
    }

    protected function indexExists(string $table, string $indexName): bool
    {
        $rows = DB::select(
            'SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
             LIMIT 1',
            [$table, $indexName]
        );

        return count($rows) > 0;
    }
};
