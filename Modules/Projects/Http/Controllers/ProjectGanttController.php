<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectMilestone;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Services\ProjectGanttService;

class ProjectGanttController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.tasks.view')->only(['data']);
        $this->middleware('permission:projects.tasks.reschedule')->only(['reschedule']);
        $this->middleware('permission:projects.projects.milestones.edit')->only(['rescheduleMilestone']);
    }

    protected function authorizeTaskCompany(ProjectTask $task): void
    {
        abort_unless($task->project && $task->project->isVisibleToCurrentUser(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $task->project_id, $visibleIds, true), 404);
    }

    protected function authorizeMilestoneCompany(ProjectMilestone $milestone): void
    {
        abort_unless($milestone->project && $milestone->project->isVisibleToCurrentUser(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $milestone->project_id, $visibleIds, true), 404);
    }

    /**
     * Gantt data for one project: scheduled tasks (with their predecessor
     * ids, in the comma-joined shape Frappe Gantt consumes natively),
     * milestones as separate date markers, and tasks missing start_date or
     * due_date listed separately so they're surfaced rather than silently
     * dropped from the chart.
     */
    public function data(Request $request, $projectId)
    {
        $project = Project::visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);

        $tasks = $project->tasks()
            ->with(['dependencies:id,project_task_id,depends_on_task_id'])
            ->orderBy('start_date')
            ->get();

        $scheduled = $tasks->filter(fn (ProjectTask $t) => $t->start_date && $t->due_date)->values();
        $unscheduled = $tasks->filter(fn (ProjectTask $t) => !$t->start_date || !$t->due_date)->values();

        $ganttTasks = $scheduled->map(function (ProjectTask $t) {
            return [
                'id'            => (string) $t->id,
                'name'          => $t->task_name,
                'start'         => $t->start_date->toDateString(),
                'end'           => $t->due_date->toDateString(),
                'progress'      => (float) $t->progress_percent,
                'dependencies'  => $t->dependencies->pluck('depends_on_task_id')->implode(','),
                'custom_class'  => 'gantt-status-' . $t->status,
                'status'        => $t->status,
            ];
        })->values();

        $milestones = $project->milestones()
            ->whereNotNull('target_date')
            ->orderBy('target_date')
            ->get()
            ->map(fn (ProjectMilestone $m) => [
                'id'       => $m->id,
                'name'     => $m->milestone_name,
                'date'     => $m->target_date->toDateString(),
                'progress' => (float) $m->progress_percent,
                'status'   => $m->status,
            ])
            ->values();

        return response()->json([
            'tasks'       => $ganttTasks,
            'milestones'  => $milestones,
            'unscheduled' => $unscheduled->map(fn (ProjectTask $t) => [
                'id'   => $t->id,
                'name' => $t->task_name,
            ])->values(),
            'can_reschedule' => auth()->user()?->can('projects.tasks.reschedule') ?? false,
        ]);
    }

    /**
     * Drag-reschedule a task, cascading the shift to any dependent
     * (successor) tasks that would otherwise start before this task's new
     * finish date. Returns every task that moved so the frontend can patch
     * bars in place instead of reloading the whole chart.
     */
    public function reschedule(Request $request, ProjectTask $task, ProjectGanttService $gantt)
    {
        $this->authorizeTaskCompany($task);

        $data = Validator::make($request->all(), [
            'start_date' => ['required', 'date'],
            'due_date'   => ['required', 'date', 'after_or_equal:start_date'],
        ])->validate();

        $task->start_date = $data['start_date'];
        $task->due_date = $data['due_date'];
        $task->updated_by = auth()->id();
        $task->save();

        $moved = $gantt->cascadeReschedule($task);

        $this->audit(
            module: 'projects.tasks',
            action: 'reschedule',
            description: "Rescheduled task {$task->task_name}" . (count($moved) ? ' (cascaded to ' . count($moved) . ' dependent task(s))' : ''),
            subject: $task,
            meta: [
                'start_date' => $task->start_date->toDateString(),
                'due_date'   => $task->due_date->toDateString(),
                'moved_task_ids' => array_map(fn ($t) => $t->id, $moved),
            ]
        );

        $payload = array_map(fn (ProjectTask $t) => [
            'id'        => $t->id,
            'name'      => $t->task_name,
            'start_date'=> $t->start_date->toDateString(),
            'due_date'  => $t->due_date?->toDateString(),
        ], $moved);

        return response()->json([
            'message' => 'Task rescheduled.',
            'task'    => [
                'id'         => $task->id,
                'start_date' => $task->start_date->toDateString(),
                'due_date'   => $task->due_date->toDateString(),
            ],
            'moved' => $payload,
        ]);
    }

    /**
     * Milestones aren't part of the task dependency graph, so moving one
     * never cascades - just updates its own target_date.
     */
    public function rescheduleMilestone(Request $request, ProjectMilestone $milestone)
    {
        $this->authorizeMilestoneCompany($milestone);

        $data = Validator::make($request->all(), [
            'target_date' => ['required', 'date'],
        ])->validate();

        $milestone->update([
            'target_date' => $data['target_date'],
            'updated_by'  => auth()->id(),
        ]);

        $this->audit(
            module: 'projects.milestones',
            action: 'reschedule',
            description: "Rescheduled milestone {$milestone->milestone_name} to {$milestone->target_date->toDateString()}.",
            subject: $milestone,
            meta: ['target_date' => $milestone->target_date->toDateString()]
        );

        return response()->json([
            'message' => 'Milestone rescheduled.',
            'milestone' => [
                'id'          => $milestone->id,
                'target_date' => $milestone->target_date->toDateString(),
            ],
        ]);
    }
}
