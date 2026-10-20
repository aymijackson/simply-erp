<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectTaskAssignment;
use Modules\Projects\Models\ProjectTaskContractor;

class ProjectTaskAssignmentController extends BaseController
{
    protected function authorizeCompany(ProjectTask $task): void
    {
        abort_unless(in_array((int) $task->company_id, current_company_ids(), true), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $task->project_id, $visibleIds, true), 404);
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

        $this->audit(module: 'projects.tasks', action: 'assignee_role_updated', description: 'Updated assignee role on task: ' . $task->task_name, subject: $task, meta: ['user_id' => $assignment->user_id, 'role' => $data['role']]);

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

    /* ------------------------------------------------------------------
     * Contractors: a parallel attachment to the User-only assignments
     * above - lets an external Contractor (company or individual) be
     * attached to a task/WBS item directly, without forcing a polymorphic
     * rework of project_task_assignments.
     * ------------------------------------------------------------------ */

    public function storeContractor(Request $request, ProjectTask $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'contractor_id' => ['required', Rule::exists('contractors', 'id')->whereIn('company_id', current_company_ids())],
            'role'          => ['nullable', 'string', 'max:100'],
        ]);

        $assignment = ProjectTaskContractor::updateOrCreate(
            ['project_task_id' => $task->id, 'contractor_id' => $data['contractor_id']],
            ['role' => $data['role'] ?? null, 'assigned_by' => auth()->id(), 'assigned_at' => now()],
        );

        $this->audit(module: 'projects.tasks', action: 'contractor_added', description: 'Added contractor to task: ' . $task->task_name, subject: $task, meta: ['contractor_id' => $data['contractor_id']]);

        return response()->json(['message' => 'Contractor added.', 'data' => $assignment]);
    }

    public function destroyContractor(ProjectTask $task, ProjectTaskContractor $contractorAssignment)
    {
        $this->authorizeCompany($task);
        abort_unless($contractorAssignment->project_task_id === $task->id, 404);

        $contractorAssignment->delete();

        $this->audit(module: 'projects.tasks', action: 'contractor_removed', description: 'Removed contractor from task: ' . $task->task_name, subject: $task, meta: ['contractor_id' => $contractorAssignment->contractor_id]);

        return response()->json(['message' => 'Contractor removed.']);
    }
}
