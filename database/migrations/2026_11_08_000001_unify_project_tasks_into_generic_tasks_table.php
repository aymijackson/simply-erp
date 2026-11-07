<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generalizes Projects' project_tasks system (the richer of the app's two
 * independent task implementations - see Modules/Production/.../WorkOrderTask
 * for the other) into a single ERP-wide `tasks` table: a straight rename of
 * every project_task_* table/FK-column to task_*, plus new nullable
 * taskable_type/taskable_id columns (same shape as Document\Traits\HasDocuments'
 * linkable_type/linkable_id) so a task can optionally attach to a Project
 * (existing project_id/project_component_id columns, untouched), a Work
 * Order, a CRM record, a Procurement document, or nothing at all.
 *
 * Idempotent per-step (hasTable/hasColumn guards) since MySQL/MariaDB DDL
 * isn't transactional - a prior partial run (e.g. table renames that
 * succeeded before a later step failed) can safely be re-run.
 *
 * work_order_tasks itself is migrated by a separate data migration
 * (2026_11_08_000003) and is NOT dropped here or there - left as an
 * untouched rollback snapshot until the new system is confirmed solid.
 */
return new class extends Migration
{
    private array $tableRenames = [
        'project_tasks' => 'tasks',
        'project_task_assignments' => 'task_assignments',
        'project_task_contractors' => 'task_contractors',
        'project_task_blockers' => 'task_blockers',
        'project_task_checklists' => 'task_checklists',
        'project_task_checklist_items' => 'task_checklist_items',
        'project_task_dependencies' => 'task_dependencies',
        'project_task_time_logs' => 'task_time_logs',
        'project_task_confirmations' => 'task_confirmations',
        'project_task_supervisors' => 'task_supervisors',
    ];

    private array $columnRenames = [
        'task_assignments' => ['project_task_id' => 'task_id'],
        'task_contractors' => ['project_task_id' => 'task_id'],
        'task_blockers' => ['project_task_id' => 'task_id'],
        'task_checklists' => ['project_task_id' => 'task_id'],
        'task_checklist_items' => ['project_task_checklist_id' => 'task_checklist_id'],
        'task_dependencies' => ['project_task_id' => 'task_id'],
        'task_time_logs' => ['project_task_id' => 'task_id'],
        'task_confirmations' => ['project_task_id' => 'task_id'],
        'task_supervisors' => ['project_task_id' => 'task_id'],
    ];

    public function up(): void
    {
        foreach ($this->tableRenames as $from => $to) {
            if (Schema::hasTable($from) && !Schema::hasTable($to)) {
                Schema::rename($from, $to);
            }
        }

        foreach ($this->columnRenames as $table => $pair) {
            [$from, $to] = [array_key_first($pair), array_values($pair)[0]];
            if (Schema::hasTable($table) && Schema::hasColumn($table, $from) && !Schema::hasColumn($table, $to)) {
                Schema::table($table, function (Blueprint $t) use ($from, $to) {
                    $t->renameColumn($from, $to);
                });
            }
        }

        if (Schema::hasTable('tasks') && !Schema::hasColumn('tasks', 'taskable_type')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->string('taskable_type')->nullable()->after('parent_task_id');
                $table->unsignedBigInteger('taskable_id')->nullable()->after('taskable_type');
                $table->index(['taskable_type', 'taskable_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tasks') && Schema::hasColumn('tasks', 'taskable_type')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropIndex(['taskable_type', 'taskable_id']);
                $table->dropColumn(['taskable_type', 'taskable_id']);
            });
        }

        foreach (array_reverse($this->columnRenames) as $table => $pair) {
            [$from, $to] = [array_key_first($pair), array_values($pair)[0]];
            if (Schema::hasTable($table) && Schema::hasColumn($table, $to) && !Schema::hasColumn($table, $from)) {
                Schema::table($table, function (Blueprint $t) use ($from, $to) {
                    $t->renameColumn($to, $from);
                });
            }
        }

        foreach (array_reverse($this->tableRenames) as $from => $to) {
            if (Schema::hasTable($to) && !Schema::hasTable($from)) {
                Schema::rename($to, $from);
            }
        }
    }
};
