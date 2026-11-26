<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Sales\Models\ComputationTemplate;
use Yajra\DataTables\Facades\DataTables;

class ComputationTemplateController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:sales.computation_templates.manage');
    }

    public function index()
    {
        return view('sales.computation_templates.index');
    }

    public function datatable(Request $request)
    {
        $q = ComputationTemplate::whereIn('company_id', current_company_ids())
            ->with('company:id,name')
            ->withCount('computations')
            ->orderBy('name');

        return DataTables::of($q)
            ->addColumn('company_name', fn ($t) => e($t->company->name ?? 'Not Available'))
            ->addColumn('elements_count', fn ($t) => count($t->elements ?? []))
            ->addColumn('computations_count', fn ($t) => $t->computations_count)
            ->addColumn('status_badge', fn ($t) => $t->is_active
                ? '<span class="badge bg-success">ACTIVE</span>'
                : '<span class="badge bg-secondary">INACTIVE</span>')
            ->addColumn('actions', function ($t) {
                $disabled = $t->computations_count > 0 ? 'disabled title="In use by existing computations"' : '';
                $json = json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT);
                return '
                    <button class="btn btn-sm btn-outline-primary btn-edit-computation-template" data-json=\''.$json.'\'><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-outline-danger btn-del-computation-template" data-id="'.$t->id.'" '.$disabled.'><i class="fas fa-trash"></i></button>
                ';
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $data = $this->validateType($request);

        $type = ComputationTemplate::create([
            'company_id'  => current_company_id(),
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'elements'    => $data['elements'],
            'is_active'   => $data['is_active'] ?? true,
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
        ]);

        $this->audit('sales.computation_templates', 'created', "Computation template '{$type->name}' created.", $type);

        return response()->json(['message' => 'Computation template created.', 'id' => $type->id]);
    }

    public function update(Request $request, ComputationTemplate $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);
        $data = $this->validateType($request);

        $type->update([
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'elements'    => $data['elements'],
            'is_active'   => $data['is_active'] ?? true,
            'updated_by'  => auth()->id(),
        ]);

        $this->audit('sales.computation_templates', 'updated', "Computation template '{$type->name}' updated.", $type);

        return response()->json(['message' => 'Computation template updated.']);
    }

    public function destroy(ComputationTemplate $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);
        abort_if($type->computations()->exists(), 422, 'Cannot delete a template that already has computations built from it.');

        $this->audit('sales.computation_templates', 'deleted', "Computation template '{$type->name}' deleted.", $type);
        $type->delete();

        return response()->json(['message' => 'Computation template deleted.']);
    }

    private function validateType(Request $request): array
    {
        $v = Validator::make($request->all(), [
            'name'                           => ['required', 'string', 'max:255'],
            'description'                    => ['nullable', 'string'],
            'is_active'                      => ['nullable', 'boolean'],
            'elements'                       => ['required', 'array', 'min:1'],
            'elements.*.key'                 => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'elements.*.label'               => ['required', 'string', 'max:255'],
            'elements.*.type'                => ['required', 'in:percent,fixed'],
            'elements.*.default_value'       => ['required', 'numeric', 'min:0'],
            'elements.*.default_applicable'  => ['nullable', 'boolean'],
            'elements.*.is_visible_on_document' => ['nullable', 'boolean'],
        ], [
            'elements.*.key.regex' => 'Element key must be lowercase letters, numbers, and underscores only (e.g. "labour") - no spaces or capitals.',
        ])->validate();

        $keys = array_column($v['elements'], 'key');
        if (count($keys) !== count(array_unique($keys))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'elements' => 'Element keys must be unique within a template.',
            ]);
        }

        $elements = [];
        foreach (array_values($v['elements']) as $i => $el) {
            $elements[] = [
                'key'                   => $el['key'],
                'label'                 => $el['label'],
                'type'                  => $el['type'],
                'default_value'         => (float) $el['default_value'],
                'default_applicable'    => !empty($el['default_applicable']),
                'is_visible_on_document' => !empty($el['is_visible_on_document']),
                'sort_order'            => $i,
            ];
        }

        return [
            'name'        => $v['name'],
            'description' => $v['description'] ?? null,
            'is_active'   => $v['is_active'] ?? true,
            'elements'    => $elements,
        ];
    }
}
