<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use App\Models\Task;
use App\Models\TaskBlocker;

class ProjectTaskBlockerController extends BaseController
{
    protected function authorizeCompany(Task $task): void
    {
        if ($task->project_id) {
            abort_unless($task->project && $task->project->isVisibleToCurrentUser(), 404);
            $visibleIds = visible_project_ids();
            abort_unless($visibleIds === null || in_array((int) $task->project_id, $visibleIds, true), 404);

            return;
        }

        abort_unless($task->company_id && in_array((int) $task->company_id, current_company_ids(), true), 404);
    }

    public function index(Task $task)
    {
        $this->authorizeCompany($task);

        return response()->json([
            'data' => $task->blockers()->with('reportedBy:id,name', 'resolvedBy:id,name')->latest('reported_at')->get(),
        ]);
    }

    public function store(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'category' => ['nullable', 'in:material,approval,access,weather,resource,other'],
            'reason'   => ['required', 'string'],
            'severity' => ['required', 'in:low,medium,high,critical'],
        ]);

        $blocker = TaskBlocker::create([
            'task_id'         => $task->id,
            'category'        => $data['category'] ?? null,
            'reason'          => $data['reason'],
            'severity'        => $data['severity'],
            'status'          => 'open',
            'reported_by'     => auth()->id(),
            'reported_at'     => now(),
        ]);

        $this->audit(module: 'projects.tasks', action: 'blocker_reported', description: 'Reported blocker on task: ' . $task->task_name, subject: $task, meta: ['blocker_id' => $blocker->id, 'reason' => $data['reason']]);

        return response()->json(['message' => 'Blocker recorded.', 'data' => $blocker]);
    }

    public function resolve(Request $request, Task $task, TaskBlocker $blocker)
    {
        $this->authorizeCompany($task);
        abort_unless($blocker->task_id === $task->id, 404);

        $data = $request->validate(['resolution_notes' => ['nullable', 'string']]);

        $blocker->update([
            'status'           => 'resolved',
            'resolved_by'      => auth()->id(),
            'resolved_at'      => now(),
            'resolution_notes' => $data['resolution_notes'] ?? null,
        ]);

        $this->audit(module: 'projects.tasks', action: 'blocker_resolved', description: 'Resolved blocker on task: ' . $task->task_name, subject: $task, meta: ['blocker_id' => $blocker->id]);

        return response()->json(['message' => 'Blocker resolved.']);
    }

    public function destroy(Task $task, TaskBlocker $blocker)
    {
        $this->authorizeCompany($task);
        abort_unless($blocker->task_id === $task->id, 404);

        $blockerId = $blocker->id;
        $blocker->delete();

        $this->audit(module: 'projects.tasks', action: 'blocker_removed', description: 'Removed blocker from task: ' . $task->task_name, subject: $task, meta: ['blocker_id' => $blockerId]);

        return response()->json(['message' => 'Blocker removed.']);
    }
}
