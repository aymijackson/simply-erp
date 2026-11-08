<?php

namespace Modules\Production\Services;

use Illuminate\Support\Facades\DB;
use Modules\HRM\Models\Employee;
use Modules\Production\Models\WorkOrder;
use Modules\Production\Models\WorkOrderTask;

/**
 * Mirrors a WorkOrderTask into the unified `tasks` table (taskable_type=
 * WorkOrder) purely so Production tasks show up in the cross-module My
 * Tasks page and TaskAnalyticsController - WorkOrderTaskController stays
 * the real, authoritative backend for Production task management.
 *
 * This is deliberately one-way (WorkOrderTask -> Task, never the other
 * direction) and never touches work_order_tasks or its child tables.
 * WorkOrderTask assignees are Employees (shop-floor workers who may have
 * no login account at all), while Task assignees are Users - an employee
 * with no linked `employees.user_id` simply isn't mirrored as an
 * assignee, the same call the one-off WOT->Task migration made, so an
 * employee without a login still never appears in anyone's My Tasks list.
 *
 * Keyed by task_code = 'WOT-{work_order_task_id}', the same marker that
 * one-off migration (2026_11_08_000003_migrate_work_order_tasks_into_tasks_table.php)
 * used, so this service and that migration never create duplicate rows
 * for the same WorkOrderTask.
 */
class WorkOrderTaskMirrorService
{
    private const PRIORITY_MAP = ['low' => 'low', 'normal' => 'medium', 'high' => 'high', 'urgent' => 'critical'];

    private const STATUS_MAP = [
        'pending' => 'pending',
        'in_progress' => 'in_progress',
        'paused' => 'blocked',
        'blocked' => 'blocked',
        'completed' => 'completed',
        'cancelled' => 'cancelled',
    ];

    public function sync(WorkOrderTask $task): void
    {
        // load() not loadMissing() - the caller may have just resynced
        // assignees/supervisors in this same request, and a stale cached
        // relation here would mirror the task's state before that change.
        $task->load(['workOrder:id,company_id', 'assignees:id,user_id', 'supervisors:id']);

        $companyId = $task->workOrder->company_id ?? null;
        if (!$companyId) {
            // No company to attribute the mirrored row to - skip rather
            // than write a row that would fail company-scoped queries.
            return;
        }

        $payload = [
            'company_id' => $companyId,
            'taskable_type' => WorkOrder::class,
            'taskable_id' => $task->work_order_id,
            'task_name' => $task->title,
            'description' => $task->description,
            'status' => self::STATUS_MAP[$task->status] ?? 'pending',
            'priority' => self::PRIORITY_MAP[$task->priority] ?? 'medium',
            'due_date' => $task->due_at?->format('Y-m-d'),
            'completed_at' => $task->completed_at,
            'estimated_hours' => $task->estimated_minutes !== null ? round($task->estimated_minutes / 60, 2) : null,
            'actual_hours' => round(((int) $task->actual_minutes) / 60, 2),
            'progress_percent' => $task->status === 'completed' ? 100 : 0,
            'sort_order' => $task->sequence_index ?? 0,
            'updated_by' => auth()->id(),
            'updated_at' => now(),
        ];

        $taskId = DB::table('tasks')->where('task_code', 'WOT-' . $task->id)->value('id');

        if ($taskId) {
            DB::table('tasks')->where('id', $taskId)->update($payload);
        } else {
            $taskId = DB::table('tasks')->insertGetId($payload + [
                'task_code' => 'WOT-' . $task->id,
                'is_confirmation_required' => false,
                'estimated_cost' => 0,
                'actual_cost' => 0,
                'created_by' => auth()->id(),
                'created_at' => now(),
            ]);
        }

        DB::table('task_supervisors')->where('task_id', $taskId)->delete();
        foreach ($task->supervisors->pluck('id')->unique() as $userId) {
            DB::table('task_supervisors')->insert([
                'task_id' => $taskId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $employeeIds = $task->assignees->pluck('id')->all();
        $userIds = Employee::whereIn('id', $employeeIds)->whereNotNull('user_id')->pluck('user_id')->unique();

        DB::table('task_assignments')->where('task_id', $taskId)->delete();
        foreach ($userIds as $userId) {
            DB::table('task_assignments')->insert([
                'task_id' => $taskId,
                'user_id' => $userId,
                'role' => 'assignee',
                'assigned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function delete(int $workOrderTaskId): void
    {
        // Every task_* child table FKs task_id -> tasks.id ON DELETE
        // CASCADE, so deleting the mirrored row is enough on its own.
        DB::table('tasks')->where('task_code', 'WOT-' . $workOrderTaskId)->delete();
    }
}
