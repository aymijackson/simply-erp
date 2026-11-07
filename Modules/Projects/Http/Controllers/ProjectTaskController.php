<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Models\User;
use App\Services\TaskNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\Task;
use App\Models\TaskConfirmation;
use Modules\Projects\Models\Project;

class ProjectTaskController extends BaseController
{
    /**
     * Project-scoped tasks (project_id set) keep the original project-
     * visibility check. Everything else - general tasks, or tasks tied to
     * a non-Project module via taskable_type/id - falls back to plain
     * company membership, since those modules don't have a richer
     * "visible companies" concept the way multi-company Projects do.
     */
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

    /**
     * Visibility clause reused by read-only search endpoints (select2,
     * parent-task lookup) that may be called either narrowed to one
     * project (the Project tab's pickers always pass project_id) or
     * unnarrowed (the standalone Tasks module's pickers) - in the latter
     * case this surfaces every task the user could see: project-visible
     * ones plus any non-project task owned by one of their companies.
     */
    protected function scopeVisible($query)
    {
        $visibleIds = visible_project_ids();
        $companyIds = current_company_ids();

        return $query->where(function ($q) use ($visibleIds, $companyIds) {
            $q->where(function ($qq) use ($visibleIds) {
                $qq->whereNotNull('project_id')
                    ->whereHas('project', fn ($p) => $p->visibleToCompanies(current_company_ids()))
                    ->when($visibleIds !== null, fn ($qqq) => $qqq->whereIn('project_id', $visibleIds));
            })->orWhere(function ($qq) use ($companyIds) {
                $qq->whereNull('project_id')->whereIn('company_id', $companyIds);
            });
        });
    }

    protected function taskContextLabel(Task $task): ?string
    {
        if ($task->project_id) {
            return $task->project->project_name ?? null;
        }

        if ($task->taskable_type) {
            $task->loadMissing('taskable');
            $subject = $task->taskable;

            return match (true) {
                $subject instanceof \Modules\Production\Models\WorkOrder => trim('Work Order ' . ($subject->work_order_number ?? '')),
                $subject instanceof \Modules\CRM\Models\Lead => trim('CRM Lead: ' . ($subject->lead_name ?? '')),
                $subject instanceof \Modules\CRM\Models\Opportunity => trim('CRM Opportunity: ' . ($subject->title ?? '')),
                $subject instanceof \Modules\CRM\Models\Customer => trim('Customer: ' . ($subject->name ?? '')),
                $subject instanceof \Modules\Procurement\Models\PurchaseRequisition => trim('Requisition ' . ($subject->requisition_no ?? '')),
                $subject instanceof \Modules\Procurement\Models\PurchaseOrder => trim('Purchase Order ' . ($subject->po_no ?? '')),
                default => class_basename($task->taskable_type),
            };
        }

        return null;
    }

    protected function taskViewUrl(Task $task): string
    {
        return $task->project_id
            ? url('/admin/projects/' . $task->project_id)
            : url('/admin/tasks?open=' . $task->id);
    }

    protected function canConfirm(Task $task): bool
    {
        $userId = auth()->id();

        return $userId === $task->created_by
            || $task->supervisors->contains('id', $userId);
    }

    public function index(Request $request)
    {
        $presetProject = null;
        if ($request->filled('project_id')) {
            $presetProject = Project::visibleToCompanies(current_company_ids())->find($request->project_id);
        }

        $presetAssignee = null;
        if ($request->filled('assigned_to')) {
            $presetAssignee = \App\Models\User::inCompanies(user_company_ids())->find($request->assigned_to);
        }

        return view('projects.tasks.index', [
            'presetProject' => $presetProject,
            'presetAssignee' => $presetAssignee,
            'documentCategories' => \Modules\Document\Models\DocumentCategory::active()->orderBy('name')->get(),
            'documentTypes' => \Modules\Document\Models\DocumentType::active()->orderBy('name')->get(),
        ]);
    }

    public function datatable(Request $request)
    {
        $query = Task::query()
            ->with([
                'project:id,project_code,project_name',
                'component:id,name',
                'parentTask:id,task_name',
                'assignees:id,name',
                'supervisors:id,name',
            ])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->priority))
            ->when($request->filled('assigned_to'), fn ($q) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', $request->assigned_to)))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('start_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('due_date', '<=', $request->date_to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('task_code', 'like', "%{$term}%")
                        ->orWhere('task_name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereHas('project', function ($p) use ($term) {
                            $p->where('project_code', 'like', "%{$term}%")
                              ->orWhere('project_name', 'like', "%{$term}%");
                        })
                        ->orWhereHas('assignees', fn ($a) => $a->where('name', 'like', "%{$term}%"));
                });
            });

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query
            ->orderByRaw("FIELD(status, 'in_progress', 'submitted_for_review', 'pending', 'blocked', 'completed', 'cancelled')")
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'in_progress'          => '<span class="badge bg-primary">IN PROGRESS</span>',
                'submitted_for_review' => '<span class="badge bg-info text-dark">SUBMITTED</span>',
                'blocked'               => '<span class="badge bg-warning text-dark">BLOCKED</span>',
                'completed'             => '<span class="badge bg-success">COMPLETED</span>',
                'cancelled'             => '<span class="badge bg-danger">CANCELLED</span>',
                default                 => '<span class="badge bg-secondary">PENDING</span>',
            };

            $priorityBadge = match ($row->priority) {
                'low'      => '<span class="badge bg-light text-dark border">LOW</span>',
                'high'     => '<span class="badge bg-warning text-dark">HIGH</span>',
                'critical' => '<span class="badge bg-danger">CRITICAL</span>',
                default    => '<span class="badge bg-info">MEDIUM</span>',
            };

            $progress = (float) ($row->progress_percent ?? 0);
            $progressBar = '
                <div class="progress" style="height: 16px;">
                    <div class="progress-bar" role="progressbar" style="width: ' . $progress . '%;">
                        ' . number_format($progress, 0) . '%
                    </div>
                </div>
            ';

            $assigneeNames = $row->assignees->pluck('name')->implode(', ');

            $json = [
                'id'                        => $row->id,
                'project_id'                => $row->project_id,
                'project_label'             => trim(($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? '')),
                'project_component_id'      => $row->project_component_id,
                'component_label'           => $row->component->name ?? null,
                'parent_task_id'            => $row->parent_task_id,
                'parent_task_label'         => $row->parentTask->task_name ?? null,
                'task_code'                 => $row->task_code,
                'task_name'                 => $row->task_name,
                'description'               => $row->description,
                'supervisor_ids'            => $row->supervisors->pluck('id'),
                'supervisor_labels'         => $row->supervisors->pluck('name'),
                'assignee_ids'              => $row->assignees->pluck('id'),
                'status'                    => $row->status,
                'priority'                  => $row->priority,
                'start_date'                => optional($row->start_date)->format('Y-m-d'),
                'due_date'                  => optional($row->due_date)->format('Y-m-d'),
                'estimated_hours'           => (float) $row->estimated_hours,
                'actual_hours'              => (float) $row->actual_hours,
                'estimated_cost'            => (float) $row->estimated_cost,
                'actual_cost'               => (float) $row->actual_cost,
                'is_confirmation_required'  => (bool) $row->is_confirmation_required,
                'progress_percent'          => (float) $row->progress_percent,
                'sort_order'                => (int) $row->sort_order,
                'notes'                     => $row->notes,
                'is_blocked'                => $row->is_blocked,
            ];

            $actions = view('projects.tasks.partials.actions', [
                'row'  => $row,
                'json' => $json,
            ])->render();

            return [
                'id'            => $row->id,
                'task_code'     => e($row->task_code ?: '—'),
                'task_name'     => e($row->task_name) . ($row->is_blocked ? ' <i class="fas fa-ban text-danger" title="Blocked"></i>' : ''),
                'project'       => e(trim(($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? ''))),
                'assignees'     => e($assigneeNames ?: '—'),
                'start_date'    => optional($row->start_date)->format('d-m-Y') ?: '—',
                'due_date'      => optional($row->due_date)->format('d-m-Y') ?: '—',
                'estimated_cost' => number_format((float) $row->estimated_cost, 2),
                'actual_cost'   => number_format((float) $row->actual_cost, 2),
                'progress'      => $progressBar,
                'priority'      => $priorityBadge,
                'status'        => $statusBadge,
                'actions'       => $actions,
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function select2(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');
        $excludeId = $request->get('exclude_id');

        $rows = $this->scopeVisible(Task::query())
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('task_code', 'like', "%{$q}%")
                        ->orWhere('task_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('task_name')
            ->limit(30)
            ->get()
            ->map(fn ($t) => [
                'id'   => $t->id,
                'text' => trim(($t->task_code ?? '') . ' - ' . ($t->task_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function show(Task $task)
    {
        $this->authorizeCompany($task);

        $task->load([
            'project:id,project_code,project_name,project_manager_id',
            'component:id,name',
            'parentTask:id,task_name',
            'supervisors:id,name',
            'confirmedBy:id,name',
            'assignees:id,name',
            'assignments.assignedBy:id,name',
            'contractors:id,name,type',
            'checklists.items',
            'blockers' => fn ($q) => $q->latest('reported_at')->with(['reportedBy:id,name', 'resolvedBy:id,name']),
            'timeLogs' => fn ($q) => $q->latest('started_at')->with('user:id,name'),
            'dependencies.dependsOn:id,task_name,status',
            'dependents.task:id,task_name,status',
            'confirmations.actor:id,name',
            'documentLinks.document',
        ]);

        return response()->json(['task' => $task]);
    }

    public function store(Request $request)
    {
        $project = Project::findOrFail($request->input('project_id'));
        abort_unless($project->isVisibleToCurrentUser(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $project->id, $visibleIds, true), 404);

        $data = $this->validateTask($request, $project);

        $task = Task::create([
            'company_id'                => $project->company_id,
            'project_id'                 => $project->id,
            'project_component_id'       => $data['project_component_id'] ?? null,
            'parent_task_id'             => $data['parent_task_id'] ?? null,
            'task_code'                  => ($data['task_code'] ?? null) ?: $this->generateTaskCode(),
            'task_name'                  => $data['task_name'],
            'description'                => $data['description'] ?? null,
            'status'                     => $data['status'],
            'priority'                   => $data['priority'],
            'start_date'                 => $data['start_date'] ?? null,
            'due_date'                   => $data['due_date'] ?? null,
            'completed_at'               => $data['status'] === 'completed' ? now() : null,
            'estimated_hours'            => $data['estimated_hours'] ?? 0,
            'actual_hours'               => 0,
            'estimated_cost'             => $data['estimated_cost'] ?? 0,
            'actual_cost'                => $data['actual_cost'] ?? 0,
            'is_confirmation_required'   => $data['is_confirmation_required'] ?? true,
            'progress_percent'           => $this->normalizeProgress($data['status'], $data['progress_percent'] ?? 0),
            'sort_order'                 => $data['sort_order'] ?? 0,
            'notes'                      => $data['notes'] ?? null,
            'created_by'                 => auth()->id(),
            'updated_by'                 => auth()->id(),
        ]);

        $newAssignees = $this->syncAssignees($task, $data['assignee_ids'] ?? []);
        $newSupervisors = $this->syncSupervisors($task, $data['supervisor_ids'] ?? [$project->project_manager_id]);
        $this->notifyTaskAssigned($task, $newAssignees, $newSupervisors);

        $this->audit(
            module: 'projects.tasks',
            action: 'created',
            description: 'Created task: ' . $task->task_name,
            subject: $task,
            meta: ['id' => $task->id, 'project_id' => $task->project_id, 'status' => $task->status],
        );

        return response()->json(['message' => 'Task created successfully.', 'id' => $task->id]);
    }

    public function update(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $this->validateTask($request, $task->project, $task->id);

        $status = $data['status'];
        $completedAt = $status === 'completed' ? ($task->completed_at ?: now()) : null;

        $task->update([
            'project_component_id'      => $data['project_component_id'] ?? null,
            'parent_task_id'            => $data['parent_task_id'] ?? null,
            'task_code'                 => $data['task_code'] ?? $task->task_code,
            'task_name'                 => $data['task_name'],
            'description'               => $data['description'] ?? null,
            'status'                    => $status,
            'priority'                  => $data['priority'],
            'start_date'                => $data['start_date'] ?? null,
            'due_date'                  => $data['due_date'] ?? null,
            'completed_at'              => $completedAt,
            'estimated_hours'           => $data['estimated_hours'] ?? 0,
            'estimated_cost'            => $data['estimated_cost'] ?? 0,
            'actual_cost'               => $data['actual_cost'] ?? $task->actual_cost,
            'is_confirmation_required' => $data['is_confirmation_required'] ?? $task->is_confirmation_required,
            'progress_percent'          => $this->normalizeProgress($status, $data['progress_percent'] ?? $task->progress_percent),
            'sort_order'                => $data['sort_order'] ?? 0,
            'notes'                     => $data['notes'] ?? null,
            'updated_by'                => auth()->id(),
        ]);

        $newAssignees = [];
        if (array_key_exists('assignee_ids', $data)) {
            $newAssignees = $this->syncAssignees($task, $data['assignee_ids'] ?? []);
        }
        // Always synced (not array_key_exists-gated like assignees above) -
        // the Task modal's Supervisors field always submits the full
        // current selection, even when empty, and empty-array can't be
        // distinguished from "key absent" over form encoding anyway.
        $newSupervisors = $this->syncSupervisors($task, $data['supervisor_ids'] ?? []);
        $this->notifyTaskAssigned($task, $newAssignees, $newSupervisors);

        $this->audit(
            module: 'projects.tasks',
            action: 'updated',
            description: 'Updated task: ' . $task->task_name,
            subject: $task,
            meta: ['id' => $task->id, 'status' => $task->status],
        );

        return response()->json(['message' => 'Task updated successfully.']);
    }

    public function destroy(Task $task)
    {
        $this->authorizeCompany($task);

        $name = $task->task_name;
        $task->delete();

        $this->audit(
            module: 'projects.tasks',
            action: 'deleted',
            description: 'Deleted task: ' . $name,
            subject: null,
            meta: ['id' => $task->id],
        );

        return response()->json(['message' => 'Task deleted successfully.']);
    }

    public function start(Task $task)
    {
        $this->authorizeCompany($task);
        abort_unless(in_array($task->status, ['pending', 'blocked'], true), 422, 'Only pending or blocked tasks can be started.');

        $task->update(['status' => 'in_progress', 'updated_by' => auth()->id()]);

        $this->audit(module: 'projects.tasks', action: 'started', description: 'Started task: ' . $task->task_name, subject: $task);

        return response()->json(['message' => 'Task started.']);
    }

    public function submit(Task $task)
    {
        $this->authorizeCompany($task);
        abort_unless($task->status === 'in_progress', 422, 'Only in-progress tasks can be submitted.');

        $task->load('checklists.items');
        foreach ($task->checklists->where('is_required', true) as $checklist) {
            abort_unless($checklist->is_passed, 422, "Checklist \"{$checklist->name}\" is not complete.");
        }

        if (!$task->is_confirmation_required) {
            $task->update([
                'status' => 'completed',
                'completed_at' => now(),
                'confirmed_by' => auth()->id(),
                'confirmed_at' => now(),
                'updated_by' => auth()->id(),
            ]);

            TaskConfirmation::create([
                'task_id' => $task->id,
                'action' => 'confirmed',
                'actor_id' => auth()->id(),
                'notes' => 'Auto-confirmed (confirmation not required).',
            ]);

            $this->audit(module: 'projects.tasks', action: 'completed', description: 'Completed task (no confirmation required): ' . $task->task_name, subject: $task);
            $this->notifyTaskCompleted($task);

            return response()->json(['message' => 'Task completed.']);
        }

        $task->update(['status' => 'submitted_for_review', 'updated_by' => auth()->id()]);

        TaskConfirmation::create([
            'task_id' => $task->id,
            'action' => 'submitted',
            'actor_id' => auth()->id(),
        ]);

        $this->audit(module: 'projects.tasks', action: 'submitted', description: 'Submitted task for review: ' . $task->task_name, subject: $task);

        return response()->json(['message' => 'Task submitted for review.']);
    }

    public function confirm(Request $request, Task $task)
    {
        $this->authorizeCompany($task);
        abort_unless($task->status === 'submitted_for_review', 422, 'Only tasks submitted for review can be confirmed.');
        abort_unless($this->canConfirm($task), 403, 'Only the task creator or supervisor can confirm this task.');

        $task->update([
            'status' => 'completed',
            'completed_at' => now(),
            'confirmed_by' => auth()->id(),
            'confirmed_at' => now(),
            'rejection_reason' => null,
            'updated_by' => auth()->id(),
        ]);

        TaskConfirmation::create([
            'task_id' => $task->id,
            'action' => 'confirmed',
            'actor_id' => auth()->id(),
            'notes' => $request->input('notes'),
        ]);

        $this->audit(module: 'projects.tasks', action: 'confirmed', description: 'Confirmed task: ' . $task->task_name, subject: $task);
        $this->notifyTaskCompleted($task);

        return response()->json(['message' => 'Task confirmed and completed.']);
    }

    public function reject(Request $request, Task $task)
    {
        $this->authorizeCompany($task);
        abort_unless($task->status === 'submitted_for_review', 422, 'Only tasks submitted for review can be rejected.');
        abort_unless($this->canConfirm($task), 403, 'Only the task creator or supervisor can reject this task.');

        $data = $request->validate(['reason' => ['required', 'string']]);

        $task->update([
            'status' => 'in_progress',
            'confirmed_by' => null,
            'confirmed_at' => null,
            'rejection_reason' => $data['reason'],
            'updated_by' => auth()->id(),
        ]);

        TaskConfirmation::create([
            'task_id' => $task->id,
            'action' => 'rejected',
            'actor_id' => auth()->id(),
            'notes' => $data['reason'],
        ]);

        $this->audit(module: 'projects.tasks', action: 'rejected', description: 'Rejected task: ' . $task->task_name, subject: $task, meta: ['reason' => $data['reason']]);

        return response()->json(['message' => 'Task rejected and sent back to in progress.']);
    }

    public function cancel(Task $task)
    {
        $this->authorizeCompany($task);
        abort_unless(!in_array($task->status, ['completed', 'cancelled'], true), 422, 'Task is already finalized.');
        abort_unless($this->canConfirm($task), 403, 'Only the task creator or supervisor can cancel this task.');

        $task->update(['status' => 'cancelled', 'updated_by' => auth()->id()]);

        $this->audit(module: 'projects.tasks', action: 'cancelled', description: 'Cancelled task: ' . $task->task_name, subject: $task);

        return response()->json(['message' => 'Task cancelled.']);
    }

    public function lookupProjects(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = Project::query()
            ->visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($query) => $query->whereIn('id', $visibleIds))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('project_code', 'like', "%{$q}%")
                        ->orWhere('project_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('project_name')
            ->limit(30)
            ->get()
            ->map(fn ($p) => [
                'id'   => $p->id,
                'text' => trim(($p->project_code ?? '') . ' - ' . ($p->project_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupParentTasks(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');

        $rows = $this->scopeVisible(Task::query())
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('task_code', 'like', "%{$q}%")
                        ->orWhere('task_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('task_name')
            ->limit(30)
            ->get()
            ->map(fn ($t) => [
                'id'   => $t->id,
                'text' => trim(($t->task_code ?? '') . ' - ' . ($t->task_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    /**
     * When project_id is given, candidates are anyone belonging to ANY
     * company that project is visible to (owner + collaborators) - not
     * just the viewer's own companies, since a project handled by a
     * company the viewer doesn't personally belong to should still let
     * that company's people be assigned. Falls back to the viewer's own
     * companies when no project context is given (e.g. the plain filter
     * bar's "Assignee" field).
     */
    public function lookupUsers(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $companyIds = user_company_ids();
        if ($request->filled('project_id')) {
            $project = Project::visibleToCompanies(current_company_ids())->find($request->project_id);
            if ($project) {
                $companyIds = $project->companyIds();
            }
        }

        $rows = User::query()
            ->inCompanies($companyIds)
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($u) => ['id' => $u->id, 'text' => $u->name]);

        return response()->json(['results' => $rows]);
    }

    /** @return array<int> newly-added user ids (weren't already assigned before this call) */
    protected function syncAssignees(Task $task, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $before = $task->assignees()->pluck('users.id')->all();

        $sync = [];
        foreach ($userIds as $userId) {
            $sync[$userId] = [
                'role' => 'assignee',
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ];
        }

        $task->assignees()->sync($sync);

        return array_values(array_diff($userIds, $before));
    }

    /** @return array<int> newly-added user ids */
    protected function syncSupervisors(Task $task, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $before = $task->supervisors()->pluck('users.id')->all();

        $task->supervisors()->sync($userIds);

        return array_values(array_diff($userIds, $before));
    }

    /**
     * Notifies newly-added assignees + newly-added supervisors that they've
     * been put on a task, and - when at least one new assignee joined -
     * every current supervisor too (a supervisor should know when someone
     * new is working on a task they oversee, not just when they themselves
     * are newly added). Called after both syncs so the task's final state
     * is settled; a no-op if nothing actually changed, so routine edits
     * that don't touch people never fire a notification.
     */
    protected function notifyTaskAssigned(Task $task, array $newAssigneeIds, array $newSupervisorIds): void
    {
        if (!$newAssigneeIds && !$newSupervisorIds) {
            return;
        }

        $task->loadMissing('project:id,project_name', 'supervisors:id,name,email');

        $recipientIds = $newAssigneeIds;
        if ($newAssigneeIds) {
            $recipientIds = array_unique(array_merge($recipientIds, $task->supervisors->pluck('id')->all()));
        }
        $recipientIds = array_unique(array_merge($recipientIds, $newSupervisorIds));

        $supervisorIds = array_unique(array_merge($newSupervisorIds, $newAssigneeIds ? $task->supervisors->pluck('id')->all() : []));

        $users = User::whereIn('id', $recipientIds)->get(['id', 'name', 'email']);

        $recipients = $users->map(fn ($u) => [
            'email' => $u->email,
            'name' => $u->name,
            'user_id' => $u->id,
            'role' => in_array($u->id, $supervisorIds, true) ? 'supervisor' : 'assignee',
        ])->all();

        TaskNotifier::notifyAssigned($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->task_name,
            'task_type' => $task->project_id ? 'project_task' : 'task',
            'parent_label' => $this->taskContextLabel($task),
            'due_label' => optional($task->due_date)->format('d M Y'),
            'actor_name' => auth()->user()?->name,
            'view_url' => $this->taskViewUrl($task),
            'company' => pdf_company_branding(),
        ]);
    }

    protected function notifyTaskCompleted(Task $task): void
    {
        $task->loadMissing('project:id,project_name', 'assignees:id,name,email', 'supervisors:id,name,email');

        $supervisorIds = $task->supervisors->pluck('id')->all();

        $recipients = $task->assignees->concat($task->supervisors)
            ->unique('id')
            ->map(fn ($u) => [
                'email' => $u->email,
                'name' => $u->name,
                'user_id' => $u->id,
                'role' => in_array($u->id, $supervisorIds, true) ? 'supervisor' : 'assignee',
            ])->all();

        if (!$recipients) {
            return;
        }

        TaskNotifier::notifyCompleted($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->task_name,
            'task_type' => $task->project_id ? 'project_task' : 'task',
            'parent_label' => $this->taskContextLabel($task),
            'actor_name' => auth()->user()?->name,
            'view_url' => $this->taskViewUrl($task),
            'company' => pdf_company_branding(),
        ]);
    }

    protected function validateTask(Request $request, ?Project $project, ?int $id = null): array
    {
        // Validated against the TASK'S PROJECT's full company set (owner +
        // collaborators), not just the viewer's own companies - a project
        // handled by a company the viewer doesn't belong to should still
        // accept that company's people as assignees/supervisors.
        $companyIds = $project ? $project->companyIds() : user_company_ids();

        $data = Validator::make($request->all(), [
            'project_component_id'      => ['nullable', 'integer', Rule::exists('project_components', 'id')->where('project_id', $project?->id)],
            'parent_task_id'            => ['nullable', 'integer', 'exists:tasks,id'],
            'task_code'                 => ['nullable', 'string', 'max:50', 'unique:tasks,task_code,' . ($id ?: 'NULL') . ',id,deleted_at,NULL'],
            'task_name'                 => ['required', 'string', 'max:255'],
            'description'                => ['nullable', 'string'],
            'supervisor_ids'             => ['nullable', 'array'],
            'supervisor_ids.*'           => ['integer', user_in_companies_rule($companyIds)],
            'assignee_ids'               => ['nullable', 'array'],
            'assignee_ids.*'             => ['integer', user_in_companies_rule($companyIds)],
            'status'                     => ['required', 'in:pending,in_progress,blocked,submitted_for_review,completed,cancelled'],
            'priority'                   => ['required', 'in:low,medium,high,critical'],
            'start_date'                 => ['nullable', 'date'],
            'due_date'                   => ['nullable', 'date'],
            'estimated_hours'            => ['nullable', 'numeric', 'min:0'],
            'estimated_cost'             => ['nullable', 'numeric', 'min:0'],
            'actual_cost'                => ['nullable', 'numeric', 'min:0'],
            'is_confirmation_required'  => ['nullable', 'boolean'],
            'progress_percent'           => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sort_order'                 => ['nullable', 'integer', 'min:0'],
            'notes'                      => ['nullable', 'string'],
        ])->validate();

        if (!empty($data['parent_task_id']) && $id && (int) $data['parent_task_id'] === (int) $id) {
            abort(response()->json(['message' => 'A task cannot be its own parent task.'], 422));
        }

        return $data;
    }

    protected function generateTaskCode(): string
    {
        $nextId = (Task::max('id') ?? 0) + 1;

        return 'TSK-' . now()->format('Ymd') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
    }

    protected function normalizeProgress(string $status, $progress): float
    {
        $progress = max(0, min(100, (float) $progress));

        if ($status === 'completed') {
            return 100;
        }

        return $progress;
    }
}
