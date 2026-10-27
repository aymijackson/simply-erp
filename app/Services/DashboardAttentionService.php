<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Production\Models\WorkOrderTask;
use Modules\Projects\Models\ProjectTask;

/**
 * Builds the per-module "needs your attention" widgets on the main
 * dashboard: what's pending/blocked/recently completed for tasks assigned
 * to the viewer, and separately for tasks they supervise. Each public
 * method returns null when the viewer has no access to that module/
 * permission at all, so the dashboard can simply skip rendering the card -
 * callers should never show an empty "0 of everything" card for a module
 * the viewer can't see into.
 *
 * One service method per module is added wave-by-wave (Projects/Production
 * first); later waves (Procurement, Finance, HRM, CRM, Sales, Inventory)
 * add their own methods here rather than scattering this logic across
 * controllers, since every widget needs the same company/permission-aware
 * shape and will be polled from the same JSON endpoint.
 */
class DashboardAttentionService
{
    private const RECENT_COMPLETION_DAYS = 7;
    private const OPEN_ITEMS_LIMIT = 8;
    private const RECENT_ITEMS_LIMIT = 5;

    public function projects(User $user): ?array
    {
        if (! canAccessModule('projects') || ! $user->can('projects.tasks.view')) {
            return null;
        }

        $companyScope = fn ($q) => $q->whereIn('company_id', user_company_ids($user));

        $mine = $this->summarizeProjectTasks(
            ProjectTask::query()->assignedToUser($user->id)->tap($companyScope)
        );

        $supervisedBase = ProjectTask::query()->supervisedByUser($user->id)->tap($companyScope);
        $supervised = $supervisedBase->exists()
            ? $this->summarizeProjectTasks(ProjectTask::query()->supervisedByUser($user->id)->tap($companyScope))
            : null;

        return [
            'module' => 'projects',
            'label' => 'Projects',
            'mine' => $mine,
            'supervised' => $supervised,
        ];
    }

    public function production(User $user): ?array
    {
        if (! canAccessModule('production') || ! $user->can('production.work_orders.view')) {
            return null;
        }

        $companyScope = fn ($q) => $q->whereHas('workOrder', fn ($w) => $w->whereIn('company_id', user_company_ids($user)));

        $employee = current_employee();

        $mine = null;
        if ($employee) {
            $mine = $this->summarizeWorkOrderTasks(
                WorkOrderTask::query()->assignedToEmployee($employee->id)->tap($companyScope)
            );
        }

        $supervisedBase = WorkOrderTask::query()->supervisedByUser($user->id)->tap($companyScope);
        $supervised = $supervisedBase->exists()
            ? $this->summarizeWorkOrderTasks(WorkOrderTask::query()->supervisedByUser($user->id)->tap($companyScope))
            : null;

        if ($mine === null && $supervised === null) {
            return null;
        }

        return [
            'module' => 'production',
            'label' => 'Production',
            'mine' => $mine,
            'supervised' => $supervised,
        ];
    }

    private function summarizeProjectTasks($base): array
    {
        $openStatuses = ['pending', 'in_progress', 'blocked'];

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->where('status', 'in_progress')->count();
        $blocked = (clone $base)->where('status', 'blocked')->count();
        $overdue = (clone $base)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $openItems = (clone $base)
            ->with('project:id,project_name')
            ->whereIn('status', $openStatuses)
            ->orderBy('due_date')
            ->limit(self::OPEN_ITEMS_LIMIT)
            ->get();

        $recentlyCompleted = (clone $base)
            ->with('project:id,project_name')
            ->where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(self::RECENT_COMPLETION_DAYS))
            ->orderByDesc('completed_at')
            ->limit(self::RECENT_ITEMS_LIMIT)
            ->get();

        $mapTask = fn (ProjectTask $task) => [
            'id' => $task->id,
            'title' => $task->task_name,
            'status' => $task->status,
            'due' => optional($task->due_date)->toDateString(),
            'completed_at' => optional($task->completed_at)->toDateTimeString(),
            'context' => $task->project->project_name ?? null,
            'url' => route('admin.project_tasks.index'),
        ];

        return $this->shape(
            $pending, $inProgress, $blocked, $overdue,
            $openItems->map($mapTask)->values(),
            $recentlyCompleted->map($mapTask)->values()
        );
    }

    private function summarizeWorkOrderTasks($base): array
    {
        $openStatuses = ['pending', 'in_progress', 'blocked', 'paused'];

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->whereIn('status', ['in_progress', 'paused'])->count();
        $blocked = (clone $base)->where('status', 'blocked')->count();
        $overdue = (clone $base)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $openItems = (clone $base)
            ->with('workOrder:id,work_order_number')
            ->whereIn('status', $openStatuses)
            ->orderBy('due_at')
            ->limit(self::OPEN_ITEMS_LIMIT)
            ->get();

        $recentlyCompleted = (clone $base)
            ->with('workOrder:id,work_order_number')
            ->where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(self::RECENT_COMPLETION_DAYS))
            ->orderByDesc('completed_at')
            ->limit(self::RECENT_ITEMS_LIMIT)
            ->get();

        $mapTask = fn (WorkOrderTask $task) => [
            'id' => $task->id,
            'title' => $task->title,
            'status' => $task->status,
            'due' => optional($task->due_at)->toDateTimeString(),
            'completed_at' => optional($task->completed_at)->toDateTimeString(),
            'context' => $task->workOrder->work_order_number ?? null,
            'url' => $task->workOrder ? route('admin.production.work-orders.show', $task->workOrder->id) : null,
        ];

        return $this->shape(
            $pending, $inProgress, $blocked, $overdue,
            $openItems->map($mapTask)->values(),
            $recentlyCompleted->map($mapTask)->values()
        );
    }

    private function shape(int $pending, int $inProgress, int $blocked, int $overdue, Collection $openItems, Collection $recentlyCompleted): array
    {
        return [
            'pending' => $pending,
            'in_progress' => $inProgress,
            'blocked' => $blocked,
            'overdue' => $overdue,
            'open_items' => $openItems,
            'recently_completed' => $recentlyCompleted,
        ];
    }
}
