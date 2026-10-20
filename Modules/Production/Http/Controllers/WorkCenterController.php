<?php

namespace Modules\Production\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Production\Models\WorkCenter;
use Yajra\DataTables\Facades\DataTables;

class WorkCenterController extends BaseController
{
    public function index()
    {
        return view('production.work_centers.index');
    }

    public function datatable(Request $request)
    {
        return DataTables::of(WorkCenter::whereIn('company_id', current_company_ids()))
            ->addColumn('active_badge', fn ($w) => $w->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>')
            ->addColumn('actions', function ($row) {
                $data = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                return '
                    <button class="btn btn-sm btn-info edit-work-center" data-record="'.$data.'"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-work-center" data-id="'.$row->id.'"><i class="fas fa-trash-alt"></i></button>
                ';
            })
            ->rawColumns(['active_badge', 'actions'])
            ->make(true);
    }

    public function select2(Request $r)
    {
        $term = trim((string) $r->get('q', ''));

        $rows = WorkCenter::whereIn('company_id', current_company_ids())
            ->where('is_active', true)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'code', 'name']);

        return response()->json($rows->map(fn ($w) => [
            'id' => $w->id,
            'text' => "{$w->code} — {$w->name}",
        ]));
    }

    public function store(Request $request)
    {
        $companyId = current_company_id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40',
                Rule::unique('work_centers', 'code')->where(fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name'                  => 'required|string|max:255',
            'description'           => 'nullable|string',
            'default_labor_rate'    => 'nullable|numeric|min:0',
            'default_machine_rate'  => 'nullable|numeric|min:0',
            'is_active'             => 'nullable|boolean',
        ]);

        $data['company_id'] = $companyId;
        $data['is_active'] = $data['is_active'] ?? true;

        $workCenter = WorkCenter::create($data);

        $this->audit('production.work_centers', 'created', "Work center '{$workCenter->name}' created.", $workCenter);

        return response()->json(['message' => 'Work Center added']);
    }

    public function update(Request $request, WorkCenter $work_center)
    {
        abort_unless(in_array((int) $work_center->company_id, current_company_ids(), true), 404);

        $companyId = (int) $work_center->company_id;

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40',
                Rule::unique('work_centers', 'code')->where(fn ($q) => $q->where('company_id', $companyId))->ignore($work_center->id),
            ],
            'name'                  => 'required|string|max:255',
            'description'           => 'nullable|string',
            'default_labor_rate'    => 'nullable|numeric|min:0',
            'default_machine_rate'  => 'nullable|numeric|min:0',
            'is_active'             => 'nullable|boolean',
        ]);

        $data['is_active'] = $data['is_active'] ?? false;

        $work_center->update($data);

        $this->audit('production.work_centers', 'updated', "Work center '{$work_center->name}' updated.", $work_center);

        return response()->json(['message' => 'Work Center updated']);
    }

    public function destroy(Request $request, WorkCenter $work_center)
    {
        abort_unless(in_array((int) $work_center->company_id, current_company_ids(), true), 404);

        $this->audit('production.work_centers', 'deleted', "Work center '{$work_center->name}' deleted.", $work_center);

        $work_center->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
