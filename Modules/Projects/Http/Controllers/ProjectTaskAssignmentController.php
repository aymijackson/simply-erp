<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectTaskAssignment;

class ProjectTaskAssignmentController extends BaseController
{
    protected function authorizeCompany(ProjectTask $task): void
    {
        abort_unless(in_array((int) $task->company_id, current_company_ids(), true), 404);
    }

    public function index(ProjectTask $task)
    {
        $this->authorizeCompany($task);

        return response()->json(['data' => $task->assignments()->with('user:id,name', 'assignedBy:id,name')->get()]);
    }

    public function store(Request $request, ProjectTask $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->whereIn('company_id', user_company_ids())],
            'role'    => ['nullable', 'in:assignee,reviewer'],
        ]);

        $assignment = ProjectTaskAssignment::updateOrCreate(
            ['project_task_id' => $task->id, 'user_id' => $data['user_id']],
            ['role' => $data['role'] ?? 'assignee', 'assigned_by' => auth()->id(), 'assigned_at' => now()],
        );

        $this->audit(module: 'projects.tasks', action: 'assignee_added', description: 'Added assignee to task: ' . $task->task_name, subject: $task, meta: ['user_id' => $data['user_id']]);

        return response()->json(['message' => 'Assignee added.', 'data' => $assignment]);
    }

    public function update(Request $request, ProjectTask $task, ProjectTaskAssignment $assignment)
    {
        $this->authorizeCompany($task);
        abort_unless($assignment->project_task_id === $task->id, 404);

        $data = $request->validate(['role' => ['required', 'in:assignee,reviewer']]);

        $assignment->update(['role' => $data['role']]);

        return response()->json(['message' => 'Assignment updated.']);
    }

    public function destroy(ProjectTask $task, ProjectTaskAssignment $assignment)
    {
        $this->authorizeCompany($task);
        abort_unless($assignment->project_task_id === $task->id, 404);

        $assignment->delete();

        $this->audit(module: 'projects.tasks', action: 'assignee_removed', description: 'Removed assignee from task: ' . $task->task_name, subject: $task, meta: ['user_id' => $assignment->user_id]);

        return response()->json(['message' => 'Assignee removed.']);
    }
}
