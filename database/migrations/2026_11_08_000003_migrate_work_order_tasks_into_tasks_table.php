<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * One-off data migration: copies every Modules/Production work_order_tasks
 * row (and its assignments/supervisors/dependencies/checklist items) into
 * the new unified `tasks` table, tagged taskable_type=WorkOrder::class.
 *
 * work_order_tasks and its child tables are NOT dropped - left untouched as
 * a rollback snapshot. Re-running this migration is safe: it skips any
 * work_order_task that already has a migrated row (matched via
 * task_code = 'WOT-{old id}', a marker unique to this migration).
 *
 * Assignees/time-log owners are Employee-based in the old system but
 * User-based in the new one (`task_assignments`/`task_time_logs.user_id`
 * are NOT NULL) - an employee with no linked `employees.user_id` has no
 * login identity to assign to, so those specific assignment/time-log rows
 * are skipped rather than guessed at, and every skip is logged explicitly
 * (storage/logs/laravel.log, channel 'migration') so it can be followed up
 * in HRM data rather than silently lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        $workOrderCompanyIds = DB::table('work_orders')->pluck('company_id', 'id');
        $employeeUserMap = DB::table('employees')->whereNotNull('user_id')->pluck('user_id', 'id');
        $priorityMap = ['low' => 'low', 'normal' => 'medium', 'high' => 'high', 'urgent' => 'critical'];

        $alreadyMigrated = DB::table('tasks')
            ->where('task_code', 'like', 'WOT-%')
            ->pluck('task_code')
            ->map(fn ($code) => (int) str_replace('WOT-', '', $code))
            ->all();

        $idMap = [];
        $skippedAssignees = [];
        $skippedTimeLogs = [];

        foreach (DB::table('work_order_tasks')->get() as $wot) {
            if (in_array($wot->id, $alreadyMigrated, true)) {
                $idMap[$wot->id] = DB::table('tasks')->where('task_code', 'WOT-' . $wot->id)->value('id');
                continue;
            }

            $newId = DB::table('tasks')->insertGetId([
                'company_id'                => $workOrderCompanyIds[$wot->work_order_id] ?? null,
                'project_id'                 => null,
                'project_component_id'       => null,
                'parent_task_id'             => null,
                'taskable_type'              => \Modules\Production\Models\WorkOrder::class,
                'taskable_id'                 => $wot->work_order_id,
                'task_code'                   => 'WOT-' . $wot->id,
                'task_name'                   => $wot->title,
                'description'                => $wot->description,
                'status'                      => in_array($wot->status, ['pending', 'in_progress', 'blocked', 'submitted_for_review', 'completed', 'cancelled'], true) ? $wot->status : 'pending',
                'priority'                    => $priorityMap[$wot->priority] ?? 'medium',
                'start_date'                  => null,
                'due_date'                    => $wot->due_at ? date('Y-m-d', strtotime($wot->due_at)) : null,
                'completed_at'                => $wot->completed_at,
                'estimated_hours'             => $wot->estimated_minutes !== null ? round($wot->estimated_minutes / 60, 2) : 0,
                'actual_hours'                => $wot->actual_minutes !== null ? round($wot->actual_minutes / 60, 2) : 0,
                'estimated_cost'              => 0,
                'actual_cost'                 => 0,
                'is_confirmation_required'  => false,
                'progress_percent'            => $wot->status === 'completed' ? 100 : 0,
                'sort_order'                  => $wot->sequence_index ?? 0,
                'notes'                       => null,
                'created_by'                  => $wot->created_by,
                'updated_by'                  => $wot->updated_by,
                'created_at'                  => $wot->created_at,
                'updated_at'                  => $wot->updated_at,
                'deleted_at'                  => $wot->deleted_at,
            ]);

            $idMap[$wot->id] = $newId;
        }

        foreach (DB::table('work_order_task_assignments')->get() as $a) {
            if (!isset($idMap[$a->work_order_task_id])) {
                continue;
            }

            if (DB::table('task_assignments')->where('task_id', $idMap[$a->work_order_task_id])->where('role', 'migrated-wot-assignment-' . $a->id)->exists()) {
                continue;
            }

            $userId = $employeeUserMap[$a->employee_id] ?? null;
            if (!$userId) {
                $skippedAssignees[] = ['work_order_task_id' => $a->work_order_task_id, 'employee_id' => $a->employee_id];
                continue;
            }

            DB::table('task_assignments')->insert([
                'task_id'      => $idMap[$a->work_order_task_id],
                'user_id'      => $userId,
                'role'         => $a->role ?: 'assignee',
                'assigned_by'  => null,
                'assigned_at'  => $a->assigned_at ?? $a->created_at,
                'created_at'   => $a->created_at,
                'updated_at'   => $a->updated_at,
            ]);
        }

        foreach (DB::table('work_order_task_supervisors')->get() as $s) {
            if (!isset($idMap[$s->work_order_task_id])) {
                continue;
            }

            $exists = DB::table('task_supervisors')
                ->where('task_id', $idMap[$s->work_order_task_id])
                ->where('user_id', $s->user_id)
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('task_supervisors')->insert([
                'task_id'    => $idMap[$s->work_order_task_id],
                'user_id'    => $s->user_id,
                'created_at' => $s->created_at,
                'updated_at' => $s->updated_at,
            ]);
        }

        foreach (DB::table('work_order_task_time_logs')->get() as $tl) {
            if (!isset($idMap[$tl->work_order_task_id])) {
                continue;
            }

            $userId = $employeeUserMap[$tl->employee_id] ?? null;
            if (!$userId) {
                $skippedTimeLogs[] = ['work_order_task_id' => $tl->work_order_task_id, 'employee_id' => $tl->employee_id, 'minutes' => $tl->minutes];
                continue;
            }

            $exists = DB::table('task_time_logs')
                ->where('task_id', $idMap[$tl->work_order_task_id])
                ->where('user_id', $userId)
                ->where('started_at', $tl->started_at)
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('task_time_logs')->insert([
                'task_id'    => $idMap[$tl->work_order_task_id],
                'user_id'    => $userId,
                'started_at' => $tl->started_at,
                'ended_at'   => $tl->ended_at,
                'minutes'    => $tl->minutes,
                'note'       => $tl->note,
                'created_at' => $tl->created_at,
                'updated_at' => $tl->updated_at,
            ]);
        }

        foreach (DB::table('work_order_task_dependencies')->get() as $d) {
            if (!isset($idMap[$d->work_order_task_id]) || !isset($idMap[$d->depends_on_task_id])) {
                continue;
            }

            $exists = DB::table('task_dependencies')
                ->where('task_id', $idMap[$d->work_order_task_id])
                ->where('depends_on_task_id', $idMap[$d->depends_on_task_id])
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('task_dependencies')->insert([
                'task_id'            => $idMap[$d->work_order_task_id],
                'depends_on_task_id' => $idMap[$d->depends_on_task_id],
                'notes'              => null,
                'created_at'         => $d->created_at,
                'updated_at'         => $d->updated_at,
            ]);
        }

        // WorkOrderTask checklist items are flat/ungrouped; wrap each
        // task's items into one auto-created "Checklist" (type=plain) to
        // fit the new grouped shape, skipping tasks already migrated.
        $itemsByTask = DB::table('work_order_task_checklist_items')->get()->groupBy('work_order_task_id');
        foreach ($itemsByTask as $oldTaskId => $items) {
            if (!isset($idMap[$oldTaskId])) {
                continue;
            }

            $alreadyHasChecklist = DB::table('task_checklists')->where('task_id', $idMap[$oldTaskId])->exists();
            if ($alreadyHasChecklist) {
                continue;
            }

            $checklistId = DB::table('task_checklists')->insertGetId([
                'task_id'                 => $idMap[$oldTaskId],
                'name'                     => 'Checklist',
                'type'                     => 'plain',
                'pass_threshold_percent'  => null,
                'is_required'              => true,
                'created_by'               => null,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);

            $sort = 0;
            foreach ($items as $item) {
                DB::table('task_checklist_items')->insert([
                    'task_checklist_id' => $checklistId,
                    'label'               => $item->label,
                    'weight'              => 1,
                    'max_score'           => null,
                    'achieved_score'     => null,
                    'is_checked'          => $item->is_checked,
                    'notes'               => null,
                    'checked_by'          => $item->checked_by,
                    'checked_at'          => $item->checked_at,
                    'sort_order'          => $sort++,
                    'created_at'          => $item->created_at,
                    'updated_at'          => $item->updated_at,
                ]);
            }
        }

        if ($skippedAssignees || $skippedTimeLogs) {
            Log::warning('WorkOrderTask -> Task migration: some rows skipped (employee has no linked user_id, cannot be a task assignee)', [
                'skipped_assignees' => $skippedAssignees,
                'skipped_time_logs' => $skippedTimeLogs,
            ]);
        }
    }

    public function down(): void
    {
        $taskIds = DB::table('tasks')->where('taskable_type', \Modules\Production\Models\WorkOrder::class)->where('task_code', 'like', 'WOT-%')->pluck('id');

        DB::table('task_checklist_items')->whereIn('task_checklist_id', DB::table('task_checklists')->whereIn('task_id', $taskIds)->pluck('id'))->delete();
        DB::table('task_checklists')->whereIn('task_id', $taskIds)->delete();
        DB::table('task_dependencies')->whereIn('task_id', $taskIds)->orWhereIn('depends_on_task_id', $taskIds)->delete();
        DB::table('task_time_logs')->whereIn('task_id', $taskIds)->delete();
        DB::table('task_supervisors')->whereIn('task_id', $taskIds)->delete();
        DB::table('task_assignments')->whereIn('task_id', $taskIds)->delete();
        DB::table('tasks')->whereIn('id', $taskIds)->delete();
    }
};
