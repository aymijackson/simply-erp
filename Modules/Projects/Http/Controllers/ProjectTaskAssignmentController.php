<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskContractor;

class ProjectTaskAssignmentController extends BaseController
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

        return response()->json(['data' => $task->assignments()->with('user:id,name', 'assignedBy:id,name')->get()]);
    }

    public function store(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'user_id' => ['required', user_in_companies_rule($task->project->companyIds())],
            'role'    => ['nullable', 'in:assignee,reviewer'],
        ]);

        $assignment = TaskAssignment::updateOrCreate(
            ['task_id' => $task->id, 'user_id' => $data['user_id']],
            ['role' => $data['role'] ?? 'assignee', 'assigned_by' => auth()->id(), 'assigned_at' => now()],
        );

        $this->audit(module: 'projects.tasks', action: 'assignee_added', description: 'Added assignee to task: ' . $task->task_name, subject: $task, meta: ['user_id' => $data['user_id']]);

        return response()->json(['message' => 'Assignee added.', 'data' => $assignment]);
    }

    public function update(Request $request, Task $task, TaskAssignment $assignment)
    {
        $this->authorizeCompany($task);
        abort_unless($assignment->task_id === $task->id, 404);

        $data = $request->validate(['role' => ['required', 'in:assignee,reviewer']]);

        $assignment->update(['role' => $data['role']]);

        $this->audit(module: 'projects.tasks', action: 'assignee_role_updated', description: 'Updated assignee role on task: ' . $task->task_name, subject: $task, meta: ['user_id' => $assignment->user_id, 'role' => $data['role']]);

        return response()->json(['message' => 'Assignment updated.']);
    }

    public function destroy(Task $task, TaskAssignment $assignment)
    {
        $this->authorizeCompany($task);
        abort_unless($assignment->task_id === $task->id, 404);

        $assignment->delete();

        $this->audit(module: 'projects.tasks', action: 'assignee_removed', description: 'Removed assignee from task: ' . $task->task_name, subject: $task, meta: ['user_id' => $assignment->user_id]);

        return response()->json(['message' => 'Assignee removed.']);
    }

    /* ------------------------------------------------------------------
     * Contractors: a parallel attachment to the User-only assignments
     * above - lets an external Contractor (company or individual) be
     * attached to a task/WBS item directly, without forcing a polymorphic
     * rework of task_assignments.
     * ------------------------------------------------------------------ */

    public function storeContractor(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'contractor_id' => ['required', Rule::exists('contractors', 'id')->whereIn('company_id', current_company_ids())],
            'role'          => ['nullable', 'string', 'max:100'],
        ]);

        $assignment = TaskContractor::updateOrCreate(
            ['task_id' => $task->id, 'contractor_id' => $data['contractor_id']],
            ['role' => $data['role'] ?? null, 'assigned_by' => auth()->id(), 'assigned_at' => now()],
        );

        $this->audit(module: 'projects.tasks', action: 'contractor_added', description: 'Added contractor to task: ' . $task->task_name, subject: $task, meta: ['contractor_id' => $data['contractor_id']]);

        return response()->json(['message' => 'Contractor added.', 'data' => $assignment]);
    }

    public function destroyContractor(Task $task, TaskContractor $contractorAssignment)
    {
        $this->authorizeCompany($task);
        abort_unless($contractorAssignment->task_id === $task->id, 404);

        $contractorAssignment->delete();

        $this->audit(module: 'projects.tasks', action: 'contractor_removed', description: 'Removed contractor from task: ' . $task->task_name, subject: $task, meta: ['contractor_id' => $contractorAssignment->contractor_id]);

        return response()->json(['message' => 'Contractor removed.']);
    }
}
