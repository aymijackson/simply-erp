<?php

namespace Modules\HSE\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\HSE\Models\HseInspection;
use Modules\Projects\Models\Project;
use Modules\Production\Models\WorkOrder;

class InspectionController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:hse.inspections.view')->only(['index', 'datatable', 'show']);
        $this->middleware('permission:hse.inspections.create')->only(['create', 'store']);
        $this->middleware('permission:hse.inspections.edit')->only(['edit', 'update', 'complete']);
        $this->middleware('permission:hse.inspections.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('hse.inspections.index');
    }

    public function datatable(Request $request)
    {
        $query = HseInspection::query()
            ->with(['project:id,project_name', 'inspector:id,name'])
            ->whereIn('company_id', current_company_ids())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('result'), fn ($q) => $q->where('result', $request->result));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();
        $rows = $query->latest('inspected_at')->offset($start)->limit($length)->get();

        $data = $rows->map(fn ($row) => [
            'id'              => $row->id,
            'title'           => e($row->title),
            'inspection_type' => e($row->inspection_type),
            'inspected_at'    => $row->inspected_at->format('d-m-Y H:i'),
            'project'         => e($row->project->project_name ?? '—'),
            'inspector'       => e($row->inspector->name ?? '—'),
            'result'          => match ($row->result) {
                'pass' => '<span class="badge bg-success">PASS</span>',
                'fail' => '<span class="badge bg-danger">FAIL</span>',
                'pass_with_findings' => '<span class="badge bg-warning">PASS W/ FINDINGS</span>',
                default => '<span class="badge bg-secondary">—</span>',
            },
            'status'          => $row->status === 'completed'
                ? '<span class="badge bg-success">COMPLETED</span>'
                : '<span class="badge bg-secondary">DRAFT</span>',
            'actions'         => '<a href="'.route('admin.hse.inspections.show', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye"></i></a>',
        ])->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function create()
    {
        return view('hse.inspections.create');
    }

    public function store(Request $request)
    {
        $data = $this->validateInspection($request);

        $checklistType = $data['checklist_type'] ?? 'plain';
        $passThreshold = $checklistType === 'graded' ? ($data['pass_threshold_percent'] ?? null) : null;

        $inspection = DB::transaction(function () use ($data, $checklistType, $passThreshold) {
            $inspection = HseInspection::create([
                'company_id'              => $this->resolveCompanyId($data['project_id'] ?? null, $data['work_order_id'] ?? null),
                'project_id'              => $data['project_id'] ?? null,
                'work_order_id'           => $data['work_order_id'] ?? null,
                'title'                   => $data['title'],
                'inspection_type'         => $data['inspection_type'],
                'inspected_at'            => $data['inspected_at'],
                'inspector_id'            => $data['inspector_id'] ?? auth()->id(),
                'notes'                   => $data['notes'] ?? null,
                'status'                  => 'draft',
                'checklist_type'          => $checklistType,
                'pass_threshold_percent'  => $passThreshold,
                'created_by'              => auth()->id(),
                'updated_by'              => auth()->id(),
            ]);

            $this->saveItems($inspection, $data['items'] ?? []);

            return $inspection;
        });

        $this->audit('hse.inspections', 'created', "Inspection '{$inspection->title}' created.", $inspection);

        return redirect()->route('admin.hse.inspections.show', $inspection->id)->with('success', 'Inspection created.');
    }

    public function show(HseInspection $inspection)
    {
        $this->authorize($inspection);
        $inspection->load(['project:id,project_name', 'workOrder:id,work_order_number', 'inspector:id,name', 'items', 'tasks.assignees:id,name']);

        return view('hse.inspections.show', compact('inspection'));
    }

    public function edit(HseInspection $inspection)
    {
        $this->authorize($inspection);
        abort_unless($inspection->status === 'draft', 422, 'A completed inspection cannot be edited.');
        $inspection->load('items');

        return view('hse.inspections.edit', compact('inspection'));
    }

    public function update(Request $request, HseInspection $inspection)
    {
        $this->authorize($inspection);
        abort_unless($inspection->status === 'draft', 422, 'A completed inspection cannot be edited.');

        $data = $this->validateInspection($request);

        $checklistType = $data['checklist_type'] ?? 'plain';
        $passThreshold = $checklistType === 'graded' ? ($data['pass_threshold_percent'] ?? null) : null;

        DB::transaction(function () use ($data, $inspection, $checklistType, $passThreshold) {
            $inspection->update([
                'project_id'              => $data['project_id'] ?? null,
                'work_order_id'           => $data['work_order_id'] ?? null,
                'title'                   => $data['title'],
                'inspection_type'         => $data['inspection_type'],
                'inspected_at'            => $data['inspected_at'],
                'inspector_id'            => $data['inspector_id'] ?? $inspection->inspector_id,
                'notes'                   => $data['notes'] ?? null,
                'checklist_type'          => $checklistType,
                'pass_threshold_percent'  => $passThreshold,
                'updated_by'              => auth()->id(),
            ]);

            $inspection->items()->delete();
            $this->saveItems($inspection, $data['items'] ?? []);
        });

        $this->audit('hse.inspections', 'updated', "Inspection '{$inspection->title}' updated.", $inspection);

        return redirect()->route('admin.hse.inspections.show', $inspection->id)->with('success', 'Inspection updated.');
    }

    public function complete(Request $request, HseInspection $inspection)
    {
        $this->authorize($inspection);
        abort_unless($inspection->status === 'draft', 422, 'Inspection is already completed.');

        $data = $request->validate(['result' => ['required', Rule::in(['pass', 'pass_with_findings', 'fail'])]]);

        $inspection->update($data + ['status' => 'completed', 'updated_by' => auth()->id()]);

        $this->audit('hse.inspections', 'completed', "Inspection '{$inspection->title}' completed ({$data['result']}).", $inspection);

        if ($data['result'] !== 'pass') {
            $this->notifyProjectManager($inspection, 'Inspection flagged findings', "Inspection \"{$inspection->title}\" completed with result: ".str_replace('_', ' ', $data['result']).".");
        }

        return response()->json(['message' => 'Inspection completed.']);
    }

    public function destroy(HseInspection $inspection)
    {
        $this->authorize($inspection);
        abort_unless($inspection->status === 'draft', 422, 'A completed inspection cannot be deleted.');

        $this->audit('hse.inspections', 'deleted', "Inspection '{$inspection->title}' deleted.", $inspection);
        $inspection->delete();

        return response()->json(['message' => 'Inspection deleted.']);
    }

    /** ---------------- Helpers ---------------- */

    private function validateInspection(Request $request): array
    {
        return $request->validate([
            'project_id'      => ['nullable', 'integer', Rule::exists('projects', 'id')->whereIn('company_id', user_company_ids())],
            'work_order_id'   => ['nullable', 'integer', Rule::exists('work_orders', 'id')->whereIn('company_id', user_company_ids())],
            'title'           => ['required', 'string', 'max:255'],
            'inspection_type' => ['required', 'string', 'max:100'],
            'inspected_at'    => ['required', 'date'],
            'inspector_id'    => ['nullable', 'integer', Rule::exists('users', 'id')],
            'notes'           => ['nullable', 'string'],
            'checklist_type'            => ['nullable', Rule::in(['plain', 'graded'])],
            'pass_threshold_percent'    => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items'                     => ['nullable', 'array'],
            'items.*.label'             => ['required_with:items', 'string', 'max:255'],
            'items.*.is_checked'        => ['nullable', 'boolean'],
            'items.*.weight'            => ['nullable', 'numeric', 'min:0'],
            'items.*.max_score'         => ['nullable', 'numeric', 'min:0'],
            'items.*.achieved_score'    => ['nullable', 'numeric', 'min:0'],
            'items.*.notes'             => ['nullable', 'string'],
        ]);
    }

    private function saveItems(HseInspection $inspection, array $items): void
    {
        foreach (array_values($items) as $i => $item) {
            $inspection->items()->create([
                'label'          => $item['label'],
                'is_checked'     => !empty($item['is_checked']),
                'weight'         => $item['weight'] ?? 1,
                'max_score'      => $item['max_score'] ?? 100,
                'achieved_score' => $item['achieved_score'] ?? null,
                'notes'          => $item['notes'] ?? null,
                'sort_order'     => $i,
            ]);
        }
    }

    private function resolveCompanyId(?int $projectId, ?int $workOrderId = null): int
    {
        if ($projectId) {
            $project = Project::find($projectId);
            if ($project) {
                return $project->company_id;
            }
        }

        if ($workOrderId) {
            $workOrder = WorkOrder::find($workOrderId);
            if ($workOrder) {
                return $workOrder->company_id;
            }
        }

        return current_company_id();
    }

    private function authorize(HseInspection $inspection): void
    {
        abort_unless(in_array((int) $inspection->company_id, current_company_ids(), true), 404);
    }

    /** Only resolvable recipient for now is the linked Project's manager - see IncidentController. */
    private function notifyProjectManager(HseInspection $inspection, string $title, string $message): void
    {
        $inspection->loadMissing('project.projectManager');
        $manager = $inspection->project?->projectManager;

        if (!$manager || (int) $manager->id === (int) auth()->id()) {
            return;
        }

        EventNotifier::notify([[
            'email'   => $manager->email,
            'name'    => $manager->name,
            'user_id' => $manager->id,
        ]], [
            'subject'        => $title,
            'heading'        => $title,
            'title'          => $title,
            'message'        => $message,
            'lines'          => ['Project' => $inspection->project->project_name, 'Type' => $inspection->inspection_type],
            'type'           => 'hse',
            'reference_type' => 'hse_inspection',
            'reference_id'   => $inspection->id,
            'view_url'       => route('admin.hse.inspections.show', $inspection->id),
        ]);
    }
}
