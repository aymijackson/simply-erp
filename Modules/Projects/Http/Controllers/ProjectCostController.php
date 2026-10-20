<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectCost;
use Modules\Projects\Models\ProjectMilestone;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Services\ProjectCostRollupService;

class ProjectCostController extends BaseController
{
    public function __construct(protected ProjectCostRollupService $rollup)
    {
        $this->middleware('permission:projects.projects.costs.view')->only([
            'index', 'datatable', 'lookupProjects', 'lookupTasks', 'lookupMilestones', 'lookupComponents', 'lookupContractors',
        ]);
        $this->middleware('permission:projects.projects.costs.create')->only(['store']);
        $this->middleware('permission:projects.projects.costs.edit')->only(['update']);
        $this->middleware('permission:projects.projects.costs.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('projects.costs.index');
    }

    public function datatable(Request $request)
    {
        $query = ProjectCost::query()
            ->with([
                'project:id,project_code,project_name',
                'task:id,task_name',
                'milestone:id,milestone_name',
                'component:id,name',
                'contractor:id,name,type',
            ])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('task_id'), fn($q) => $q->where('task_id', $request->task_id))
            ->when($request->filled('milestone_id'), fn($q) => $q->where('milestone_id', $request->milestone_id))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('cost_category'), fn($q) => $q->where('cost_category', $request->cost_category))
            ->when($request->filled('source_type'), fn($q) => $q->where('source_type', $request->source_type))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('cost_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('cost_date', '<=', $request->date_to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('reference_no', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhere('notes', 'like', "%{$term}%")
                        ->orWhereHas('project', function ($p) use ($term) {
                            $p->where('project_code', 'like', "%{$term}%")
                              ->orWhere('project_name', 'like', "%{$term}%");
                        })
                        ->orWhereHas('task', fn($t) => $t->where('task_name', 'like', "%{$term}%"))
                        ->orWhereHas('milestone', fn($m) => $m->where('milestone_name', 'like', "%{$term}%"));
                });
            });

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);
    
        $recordsTotal = (clone $query)->count();
    
        $rows = (clone $query)
            ->orderByDesc('cost_date')
            ->orderByDesc('id')
            ->offset($start)
            ->limit($length)
            ->get();
    
        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'draft'     => '<span class="badge bg-secondary">DRAFT</span>',
                'cancelled' => '<span class="badge bg-danger">CANCELLED</span>',
                default     => '<span class="badge bg-success">POSTED</span>',
            };
    
            $json = [
                'id'              => $row->id,
                'project_id'      => $row->project_id,
                'project_label'   => ($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? ''),
                'task_id'         => $row->task_id,
                'task_label'      => $row->task->task_name ?? null,
                'milestone_id'    => $row->milestone_id,
                'milestone_label' => $row->milestone->milestone_name ?? null,
                'project_component_id'    => $row->project_component_id,
                'component_label' => $row->component->name ?? null,
                'contractor_id'   => $row->contractor_id,
                'contractor_label' => $row->contractor->name ?? null,
                'cost_date'       => optional($row->cost_date)->format('Y-m-d'),
                'cost_category'   => $row->cost_category,
                'source_type'     => $row->source_type,
                'source_id'       => $row->source_id,
                'reference_no'    => $row->reference_no,
                'description'     => $row->description,
                'quantity'        => (float) $row->quantity,
                'unit_cost'       => (float) $row->unit_cost,
                'amount'          => (float) $row->amount,
                'currency_code'   => $row->currency_code,
                'status'          => $row->status,
                'notes'           => $row->notes,
            ];
    
            $actions = view('projects.costs.partials.actions', [
                'row'  => $row,
                'json' => $json,
            ])->render();
    
            return [
                'id'           => $row->id,
                'cost_date'    => optional($row->cost_date)->format('d-m-Y') ?: '—',
                'project'      => e(($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? '')),
                'task'         => e($row->task->task_name ?? '—'),
                'milestone'    => e($row->milestone->milestone_name ?? '—'),
                'category'     => e(ucwords(str_replace('_', ' ', $row->cost_category))),
                'source_type'  => e(ucwords(str_replace('_', ' ', $row->source_type))),
                'reference_no' => e($row->reference_no ?? '—'),
                'description'  => e($row->description ?? '—'),
                'quantity'     => number_format((float) $row->quantity, 2),
                'unit_cost'    => number_format((float) $row->unit_cost, 2),
                'amount'       => number_format((float) $row->amount, 2),
                'status'       => $statusBadge,
                'actions'      => $actions,
            ];
        })->values();
    
        $totalAmount = ProjectCost::query()
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('task_id'), fn($q) => $q->where('task_id', $request->task_id))
            ->when($request->filled('milestone_id'), fn($q) => $q->where('milestone_id', $request->milestone_id))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('cost_category'), fn($q) => $q->where('cost_category', $request->cost_category))
            ->when($request->filled('source_type'), fn($q) => $q->where('source_type', $request->source_type))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('cost_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('cost_date', '<=', $request->date_to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('reference_no', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhere('notes', 'like', "%{$term}%")
                        ->orWhereHas('project', function ($p) use ($term) {
                            $p->where('project_code', 'like', "%{$term}%")
                              ->orWhere('project_name', 'like', "%{$term}%");
                        })
                        ->orWhereHas('task', fn($t) => $t->where('task_name', 'like', "%{$term}%"))
                        ->orWhereHas('milestone', fn($m) => $m->where('milestone_name', 'like', "%{$term}%"));
                });
            })
            ->sum('amount');
    
        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
            'meta' => [
                'total_amount' => round((float) $totalAmount, 2),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $companyId = current_company_id();
        $data = $this->validateCost($request);

        abort_unless(Project::visibleToCompanies(current_company_ids())->where('id', $data['project_id'])->exists(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $data['project_id'], $visibleIds, true), 404);

        $amount = $this->resolveAmount($data);

        $cost = ProjectCost::create([
            'company_id'    => $companyId,
            'project_id'    => $data['project_id'],
            'project_component_id' => $data['project_component_id'] ?? null,
            'contractor_id' => $data['contractor_id'] ?? null,
            'task_id'       => $data['task_id'] ?? null,
            'milestone_id'  => $data['milestone_id'] ?? null,
            'cost_date'     => $data['cost_date'],
            'cost_category' => $data['cost_category'],
            'source_type'   => $data['source_type'],
            'source_id'     => $data['source_id'] ?? null,
            'reference_no'  => $data['reference_no'] ?? null,
            'description'   => $data['description'] ?? null,
            'quantity'      => $data['quantity'] ?? 1,
            'unit_cost'     => $data['unit_cost'] ?? 0,
            'amount'        => $amount,
            'currency_code' => $data['currency_code'] ?? 'NGN',
            'status'        => $data['status'],
            'notes'         => $data['notes'] ?? null,
            'created_by'    => auth()->id(),
            'updated_by'    => auth()->id(),
        ]);

        $this->rollup->syncProjectActualCost($cost->project_id);
        if ($cost->project_component_id) {
            $this->rollup->syncComponentActualCost($cost->project_component_id);
        }

        $this->audit('projects.costs', 'created', "Cost of {$cost->amount} added to project #{$cost->project_id}.", $cost);

        return response()->json([
            'message' => 'Project cost created successfully.',
            'id'      => $cost->id,
        ]);
    }

    public function update(Request $request, $id)
    {
        $visibleIds = visible_project_ids();
        $cost = ProjectCost::whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->findOrFail($id);

        $data = $this->validateCost($request);
        abort_unless(Project::visibleToCompanies(current_company_ids())->where('id', $data['project_id'])->exists(), 404);
        abort_unless($visibleIds === null || in_array((int) $data['project_id'], $visibleIds, true), 404);
        $amount = $this->resolveAmount($data);

        $oldProjectId = $cost->project_id;
        $oldComponentId = $cost->project_component_id;

        $cost->update([
            'project_id'    => $data['project_id'],
            'project_component_id' => $data['project_component_id'] ?? null,
            'contractor_id' => $data['contractor_id'] ?? null,
            'task_id'       => $data['task_id'] ?? null,
            'milestone_id'  => $data['milestone_id'] ?? null,
            'cost_date'     => $data['cost_date'],
            'cost_category' => $data['cost_category'],
            'source_type'   => $data['source_type'],
            'source_id'     => $data['source_id'] ?? null,
            'reference_no'  => $data['reference_no'] ?? null,
            'description'   => $data['description'] ?? null,
            'quantity'      => $data['quantity'] ?? 1,
            'unit_cost'     => $data['unit_cost'] ?? 0,
            'amount'        => $amount,
            'currency_code' => $data['currency_code'] ?? 'NGN',
            'status'        => $data['status'],
            'notes'         => $data['notes'] ?? null,
            'updated_by'    => auth()->id(),
        ]);

        $this->rollup->syncProjectActualCost($oldProjectId);
        if ((int) $oldProjectId !== (int) $cost->project_id) {
            $this->rollup->syncProjectActualCost($cost->project_id);
        }

        foreach (array_filter(array_unique([$oldComponentId, $cost->project_component_id])) as $componentId) {
            $this->rollup->syncComponentActualCost($componentId);
        }

        $this->audit('projects.costs', 'updated', "Cost #{$cost->id} updated.", $cost);

        return response()->json([
            'message' => 'Project cost updated successfully.',
        ]);
    }

    public function destroy($id)
    {
        $visibleIds = visible_project_ids();
        $cost = ProjectCost::whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->findOrFail($id);

        $projectId = $cost->project_id;
        $componentId = $cost->project_component_id;
        $this->audit('projects.costs', 'deleted', "Cost #{$cost->id} deleted.", $cost);
        $cost->delete();

        $this->rollup->syncProjectActualCost($projectId);
        if ($componentId) {
            $this->rollup->syncComponentActualCost($componentId);
        }

        return response()->json([
            'message' => 'Project cost deleted successfully.',
        ]);
    }

    public function lookupProjects(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = Project::query()
            ->visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn($query) => $query->whereIn('id', $visibleIds))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('project_code', 'like', "%{$q}%")
                        ->orWhere('project_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('project_name')
            ->limit(30)
            ->get()
            ->map(fn($p) => [
                'id'   => $p->id,
                'text' => trim(($p->project_code ?? '') . ' - ' . ($p->project_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupTasks(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');

        $rows = ProjectTask::query()
            ->whereHas('project', fn ($qq) => $qq->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn($query) => $query->whereIn('project_id', $visibleIds))
            ->when($projectId, fn($query) => $query->where('project_id', $projectId))
            ->when($q !== '', fn($query) => $query->where('task_name', 'like', "%{$q}%"))
            ->orderBy('task_name')
            ->limit(30)
            ->get()
            ->map(fn($t) => [
                'id'   => $t->id,
                'text' => trim(($t->task_code ?? '') . ' - ' . ($t->task_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupMilestones(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');

        $rows = ProjectMilestone::query()
            ->whereHas('project', fn ($qq) => $qq->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn($query) => $query->whereIn('project_id', $visibleIds))
            ->when($projectId, fn($query) => $query->where('project_id', $projectId))
            ->when($q !== '', fn($query) => $query->where('milestone_name', 'like', "%{$q}%"))
            ->orderBy('milestone_name')
            ->limit(30)
            ->get()
            ->map(fn($m) => [
                'id'   => $m->id,
                'text' => trim(($m->milestone_code ?? '') . ' - ' . ($m->milestone_name ?? '')),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupComponents(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');

        // No project selected yet -> no components to offer, not "all of
        // them". when() treats '' the same as missing, so this must be an
        // explicit early return rather than a when() clause.
        if (!$projectId) {
            return response()->json(['results' => []]);
        }

        abort_unless(Project::visibleToCompanies(current_company_ids())->where('id', $projectId)->exists(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $projectId, $visibleIds, true), 404);

        $rows = \Modules\Projects\Models\ProjectComponent::query()
            ->where('project_id', $projectId)
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'text' => trim(($c->code ? $c->code.' - ' : '').$c->name)]);

        return response()->json(['results' => $rows]);
    }

    public function lookupContractors(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = \App\Models\Contractor::query()
            ->whereIn('company_id', current_company_ids())
            ->where('status', 'active')
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'type'])
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->name . ' (' . ucfirst($c->type) . ')']);

        return response()->json(['results' => $rows]);
    }

    protected function validateCost(Request $request): array
    {
        return Validator::make($request->all(), [
            'project_id'    => ['required', 'integer', 'exists:projects,id'],
            'project_component_id' => ['nullable', 'integer', 'exists:project_components,id'],
            'contractor_id' => ['nullable', 'integer', 'exists:contractors,id'],
            'task_id'       => ['nullable', 'integer', 'exists:project_tasks,id'],
            'milestone_id'  => ['nullable', 'integer', 'exists:project_milestones,id'],
            'cost_date'     => ['required', 'date'],
            'cost_category' => ['required', 'in:materials,labour,logistics,subcontract,overhead,expense,other'],
            'source_type'   => ['required', 'in:manual,purchase_order,goods_receipt,supplier_bill,expense,journal_entry,timesheet,stock_issue,work_order'],
            'source_id'     => ['nullable', 'integer'],
            'reference_no'  => ['nullable', 'string', 'max:100'],
            'description'   => ['nullable', 'string'],
            'quantity'      => ['nullable', 'numeric', 'min:0.01'],
            'unit_cost'     => ['nullable', 'numeric', 'min:0'],
            'amount'        => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'status'        => ['required', 'in:draft,posted,cancelled'],
            'notes'         => ['nullable', 'string'],
        ])->validate();
    }

    protected function resolveAmount(array $data): float
    {
        $qty = (float) ($data['quantity'] ?? 1);
        $unitCost = (float) ($data['unit_cost'] ?? 0);
        $amount = (float) ($data['amount'] ?? 0);

        if ($amount <= 0) {
            $amount = $qty * $unitCost;
        }

        return round($amount, 2);
    }

}