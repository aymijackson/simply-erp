<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\MeasurementTemplateType;
use Yajra\DataTables\Facades\DataTables;

class MeasurementTemplateTypeController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.measurement_templates.manage');
    }

    public function index()
    {
        return view('projects.measurement_templates.index');
    }

    public function datatable(Request $request)
    {
        $q = MeasurementTemplateType::whereIn('company_id', current_company_ids())
            ->with('company:id,name')
            ->withCount('schedules')
            ->orderBy('name');

        return DataTables::of($q)
            ->addColumn('company_name', fn ($t) => e($t->company->name ?? 'Not Available'))
            ->addColumn('columns_count', fn ($t) => count($t->columns ?? []))
            ->addColumn('schedules_count', fn ($t) => $t->schedules_count)
            ->addColumn('status_badge', fn ($t) => $t->is_active
                ? '<span class="badge bg-success">ACTIVE</span>'
                : '<span class="badge bg-secondary">INACTIVE</span>')
            ->addColumn('actions', function ($t) {
                $disabled = $t->schedules_count > 0 ? 'disabled title="In use by existing schedules"' : '';
                $json = json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT);
                return '
                    <button class="btn btn-sm btn-outline-primary btn-edit-template-type" data-json=\''.$json.'\'><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-outline-danger btn-del-template-type" data-id="'.$t->id.'" '.$disabled.'><i class="fas fa-trash"></i></button>
                ';
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $data = $this->validateType($request);

        $type = MeasurementTemplateType::create([
            'company_id'  => current_company_id(),
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'columns'     => $data['columns'],
            'default_uom' => $data['default_uom'] ?? null,
            'is_active'   => $data['is_active'] ?? true,
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
        ]);

        $this->audit('projects.measurement_templates', 'created', "Template type '{$type->name}' created.", $type);

        return response()->json(['message' => 'Template type created.', 'id' => $type->id]);
    }

    public function update(Request $request, MeasurementTemplateType $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);
        $data = $this->validateType($request);

        $type->update([
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'columns'     => $data['columns'],
            'default_uom' => $data['default_uom'] ?? null,
            'is_active'   => $data['is_active'] ?? true,
            'updated_by'  => auth()->id(),
        ]);

        $this->audit('projects.measurement_templates', 'updated', "Template type '{$type->name}' updated.", $type);

        return response()->json(['message' => 'Template type updated.']);
    }

    public function destroy(MeasurementTemplateType $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);
        abort_if($type->schedules()->exists(), 422, 'Cannot delete a template type that already has schedules built from it.');

        $this->audit('projects.measurement_templates', 'deleted', "Template type '{$type->name}' deleted.", $type);
        $type->delete();

        return response()->json(['message' => 'Template type deleted.']);
    }

    private function validateType(Request $request): array
    {
        $v = Validator::make($request->all(), [
            'name'                    => ['required', 'string', 'max:255'],
            'description'             => ['nullable', 'string'],
            'default_uom'             => ['nullable', 'string', 'max:20'],
            'is_active'               => ['nullable', 'boolean'],
            'columns'                 => ['required', 'array', 'min:1'],
            'columns.*.key'           => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'columns.*.label'         => ['required', 'string', 'max:255'],
            'columns.*.data_type'     => ['required', 'in:text,number,select,image'],
            'columns.*.unit'          => ['nullable', 'string', 'max:20'],
            'columns.*.options'       => ['nullable', 'string'],
            'columns.*.is_required'   => ['nullable', 'boolean'],
            'columns.*.is_qty_source' => ['nullable', 'boolean'],
        ])->validate();

        $keys = array_column($v['columns'], 'key');
        if (count($keys) !== count(array_unique($keys))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'columns' => 'Column keys must be unique within a template.',
            ]);
        }

        $qtySourceCount = count(array_filter($v['columns'], fn ($c) => !empty($c['is_qty_source']) && $c['data_type'] === 'number'));
        if ($qtySourceCount > 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'columns' => 'Only one column can be marked as the quantity source.',
            ]);
        }

        $columns = [];
        foreach (array_values($v['columns']) as $i => $c) {
            $columns[] = [
                'key'           => $c['key'],
                'label'         => $c['label'],
                'data_type'     => $c['data_type'],
                'unit'          => $c['unit'] ?? null,
                'options'       => $c['data_type'] === 'select' && !empty($c['options'])
                    ? array_values(array_filter(array_map('trim', explode(',', $c['options']))))
                    : null,
                'is_required'   => !empty($c['is_required']),
                'is_qty_source' => $c['data_type'] === 'number' && !empty($c['is_qty_source']),
                'sort_order'    => $i,
            ];
        }

        return [
            'name'        => $v['name'],
            'description' => $v['description'] ?? null,
            'default_uom' => $v['default_uom'] ?? null,
            'is_active'   => $v['is_active'] ?? true,
            'columns'     => $columns,
        ];
    }
}
