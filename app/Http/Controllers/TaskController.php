<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesTaskLifecycle;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Projects\Models\Project;

/**
 * Standalone, cross-module Tasks page: general tasks, or tasks tied to any
 * module via Task's taskable_type/id, alongside the existing Project-
 * embedded path (which keeps using ProjectTaskController unchanged).
 *
 * show/update/destroy/start/submit/confirm/reject/cancel and every child-
 * resource action (assignments/blockers/checklists/dependencies/time logs)
 * are intentionally NOT duplicated here - the routes for this module point
 * straight at ProjectTaskController and its five sibling controllers
 * (Modules\Projects\Http\Controllers\ProjectTask{Assignment,Blocker,
 * Checklist,Dependency,TimeLog}Controller), which already work for any
 * task shape after their authorizeCompany() was generalized. This file
 * only adds what's genuinely new: the cross-module listing, lookups for
 * the taskable "subject" picker, and task creation/updating with an
 * optional project OR taskable link instead of a required Project.
 */
class TaskController extends BaseController
{
    use ManagesTaskLifecycle;

    /**
     * Registry of modules a general task can be linked to via taskable_type/
     * id, keyed by the short value the picker sends. Add an entry here to
     * support another module without touching anything else.
     */
    protected function taskableTypes(): array
    {
        return [
            'work_order' => [
                'class' => \Modules\Production\Models\WorkOrder::class,
                'label' => 'Work Order',
                'search' => ['work_order_number'],
                'display' => fn ($m) => $m->work_order_number,
            ],
            'lead' => [
                'class' => \Modules\CRM\Models\Lead::class,
                'label' => 'CRM Lead',
                'search' => ['lead_name', 'email'],
                'display' => fn ($m) => $m->lead_name,
            ],
            'opportunity' => [
                'class' => \Modules\CRM\Models\Opportunity::class,
                'label' => 'CRM Opportunity',
                'search' => ['title'],
                'display' => fn ($m) => $m->title,
            ],
            'customer' => [
                'class' => \Modules\CRM\Models\Customer::class,
                'label' => 'CRM Customer',
                'search' => ['name'],
                'display' => fn ($m) => $m->name,
            ],
            'purchase_requisition' => [
                'class' => \Modules\Procurement\Models\PurchaseRequisition::class,
                'label' => 'Purchase Requisition',
                'search' => ['requisition_no', 'reference'],
                'display' => fn ($m) => $m->requisition_no,
            ],
            'purchase_order' => [
                'class' => \Modules\Procurement\Models\PurchaseOrder::class,
                'label' => 'Purchase Order',
                'search' => ['po_no', 'reference'],
                'display' => fn ($m) => $m->po_no,
            ],
        ];
    }

    /**
     * Companies a taskable subject belongs to, for authorization/validation.
     * Opportunity has no company_id of its own - it's scoped through its
     * Customer - every other registered type has a direct column.
     */
    protected function taskableCompanyIds($taskable): array
    {
        if ($taskable instanceof \Modules\CRM\Models\Opportunity) {
            $taskable->loadMissing('customer');

            return $taskable->customer?->company_id ? [$taskable->customer->company_id] : [];
        }

        return $taskable->company_id ? [$taskable->company_id] : [];
    }

    protected function taskableTypeKey(?string $fqcn): ?string
    {
        if (!$fqcn) {
            return null;
        }

        foreach ($this->taskableTypes() as $key => $meta) {
            if ($meta['class'] === $fqcn) {
                return $key;
            }
        }

        return null;
    }

    public function index(Request $request)
    {
        return view('tasks.index', [
            'taskableTypes' => $this->taskableTypes(),
            'documentCategories' => \Modules\Document\Models\DocumentCategory::active()->orderBy('name')->get(),
            'documentTypes' => \Modules\Document\Models\DocumentType::active()->orderBy('name')->get(),
        ]);
    }

    public function datatable(Request $request)
    {
        $query = $this->scopeVisible(Task::query())
            ->with([
                'project:id,project_code,project_name',
                'assignees:id,name',
                'supervisors:id,name',
                'taskable',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->priority))
            ->when($request->filled('assigned_to'), fn ($q) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', $request->assigned_to)))
            ->when($request->boolean('mine'), fn ($q) => $q->assignedToUser(auth()->id()))
            ->when($request->boolean('supervising'), fn ($q) => $q->supervisedByUser(auth()->id()))
            ->when($request->boolean('overdue'), fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', now()->toDateString()))
            ->when($request->filled('subject'), function ($q) use ($request) {
                $subject = $request->subject;
                if ($subject === 'general') {
                    $q->whereNull('project_id')->whereNull('taskable_type');
                } elseif ($subject === 'project') {
                    $q->whereNotNull('project_id');
                } elseif (isset($this->taskableTypes()[$subject])) {
                    $q->where('taskable_type', $this->taskableTypes()[$subject]['class']);
                }
            })
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('task_code', 'like', "%{$term}%")
                        ->orWhere('task_name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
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
            $subjectLabel = $this->taskContextLabel($row) ?? 'General';

            $json = [
                'id'                        => $row->id,
                'project_id'                => $row->project_id,
                'taskable_type_key'         => $this->taskableTypeKey($row->taskable_type),
                'taskable_id'               => $row->taskable_id,
                'subject_label'             => $subjectLabel,
                'parent_task_id'            => $row->parent_task_id,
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

            $actions = view('tasks.partials.actions', [
                'row'  => $row,
                'json' => $json,
            ])->render();

            return [
                'id'            => $row->id,
                'task_code'     => e($row->task_code ?: '—'),
                'task_name'     => e($row->task_name) . ($row->is_blocked ? ' <i class="fas fa-ban text-danger" title="Blocked"></i>' : ''),
                'subject'       => e($subjectLabel),
                'assignees'     => e($assigneeNames ?: '—'),
                'due_date'      => optional($row->due_date)->format('d-m-Y') ?: '—',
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

    /**
     * Generic subject search for the "link to" picker - ?type=one of
     * taskableTypes() keys, ?q=search term. Scoped to the subject's own
     * companies (not visible_project_ids(), since none of these types are
     * Projects).
     */
    public function lookupTaskables(Request $request)
    {
        $type = (string) $request->get('type');
        $types = $this->taskableTypes();
        abort_unless(isset($types[$type]), 422, 'Unknown subject type.');

        $meta = $types[$type];
        $q = trim((string) $request->get('q', ''));
        $companyIds = current_company_ids();
        $class = $meta['class'];

        $query = $class::query();

        if ($type === 'opportunity') {
            $query->whereHas('customer', fn ($c) => $c->whereIn('company_id', $companyIds));
        } else {
            $query->whereIn('company_id', $companyIds);
        }

        if ($q !== '') {
            $query->where(function ($qq) use ($meta, $q) {
                foreach ($meta['search'] as $i => $field) {
                    $i === 0 ? $qq->where($field, 'like', "%{$q}%") : $qq->orWhere($field, 'like', "%{$q}%");
                }
            });
        }

        $rows = $query->orderByDesc('id')->limit(30)->get()->map(fn ($m) => [
            'id' => $m->id,
            'text' => trim((string) ($meta['display'])($m)) ?: ('#' . $m->id),
        ]);

        return response()->json(['results' => $rows]);
    }

    public function store(Request $request)
    {
        [$project, $taskableType, $taskable] = $this->resolveSubject($request);
        $companyIds = $project
            ? $project->companyIds()
            : ($taskable ? $this->taskableCompanyIds($taskable) : user_company_ids());

        $data = $this->validateTask($request, $project, $companyIds);

        $companyId = $project?->company_id
            ?? ($taskable ? ($this->taskableCompanyIds($taskable)[0] ?? current_company_id()) : current_company_id());

        $task = Task::create([
            'company_id'                => $companyId,
            'project_id'                => $project?->id,
            'project_component_id'      => $project ? ($data['project_component_id'] ?? null) : null,
            'parent_task_id'            => $data['parent_task_id'] ?? null,
            'taskable_type'             => $taskableType,
            'taskable_id'               => $taskable?->id,
            'task_code'                 => ($data['task_code'] ?? null) ?: $this->generateTaskCode(),
            'task_name'                 => $data['task_name'],
            'description'               => $data['description'] ?? null,
            'status'                    => $data['status'],
            'priority'                  => $data['priority'],
            'start_date'                => $data['start_date'] ?? null,
            'due_date'                  => $data['due_date'] ?? null,
            'completed_at'              => $data['status'] === 'completed' ? now() : null,
            'estimated_hours'           => $data['estimated_hours'] ?? 0,
            'actual_hours'              => 0,
            'estimated_cost'            => $data['estimated_cost'] ?? 0,
            'actual_cost'               => $data['actual_cost'] ?? 0,
            'is_confirmation_required'  => $data['is_confirmation_required'] ?? true,
            'progress_percent'          => $this->normalizeProgress($data['status'], $data['progress_percent'] ?? 0),
            'sort_order'                => $data['sort_order'] ?? 0,
            'notes'                     => $data['notes'] ?? null,
            'created_by'                => auth()->id(),
            'updated_by'                => auth()->id(),
        ]);

        $newAssignees = $this->syncAssignees($task, $data['assignee_ids'] ?? []);
        $newSupervisors = $this->syncSupervisors($task, $data['supervisor_ids'] ?? []);
        $this->notifyTaskAssigned($task, $newAssignees, $newSupervisors);

        $this->audit(
            module: 'tasks',
            action: 'created',
            description: 'Created task: ' . $task->task_name,
            subject: $task,
            meta: ['id' => $task->id, 'project_id' => $task->project_id, 'taskable_type' => $task->taskable_type, 'taskable_id' => $task->taskable_id, 'status' => $task->status],
        );

        return response()->json(['message' => 'Task created successfully.', 'id' => $task->id]);
    }

    /**
     * Resolves the project_id/taskable_type_key+taskable_id fields of the
     * create request into a Project model (or null) and a taskable model
     * (or null), checking visibility/company membership along the way.
     * Only used by store() - the subject is fixed at creation and never
     * changed by update(), which (like destroy/show/start/submit/confirm/
     * reject/cancel) is intentionally handled by the already-generalized
     * ProjectTaskController rather than a duplicate here.
     */
    protected function resolveSubject(Request $request): array
    {
        $types = $this->taskableTypes();

        $basic = Validator::make($request->all(), [
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'taskable_type_key' => ['nullable', Rule::in(array_keys($types))],
            'taskable_id' => ['nullable', 'integer', 'required_with:taskable_type_key'],
        ])->validate();

        $project = null;
        if (!empty($basic['project_id'])) {
            $project = Project::findOrFail($basic['project_id']);
            abort_unless($project->isVisibleToCurrentUser(), 404);
            $visibleIds = visible_project_ids();
            abort_unless($visibleIds === null || in_array((int) $project->id, $visibleIds, true), 404);
        }

        $taskableType = null;
        $taskable = null;
        if (!$project && !empty($basic['taskable_type_key'])) {
            $meta = $types[$basic['taskable_type_key']];
            $taskableType = $meta['class'];
            $taskable = $taskableType::find($basic['taskable_id']);
            abort_unless($taskable, 404, 'Selected subject not found.');

            $companyIds = $this->taskableCompanyIds($taskable);
            abort_unless($companyIds && array_intersect($companyIds, current_company_ids()), 404);
        }

        return [$project, $taskableType, $taskable];
    }

    protected function validateTask(Request $request, ?Project $project, array $companyIds, ?int $id = null): array
    {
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
}
