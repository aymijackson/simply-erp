<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;
use Modules\Sales\Models\SalesQuoteCostType;

class SalesQuoteCostTypeController extends BaseController
{
    public function index()
    {
        return view('sales.quotes.cost_types.index');
    }

    public function datatable(Request $r)
    {
        $q = SalesQuoteCostType::query()->whereIn('company_id', current_company_ids());

        return DataTables::of($q)
            ->addIndexColumn()
            ->addColumn('is_default_included_badge', fn ($t) => $t->is_default_included
                ? '<span class="badge bg-info">Shown by default</span>'
                : '<span class="badge bg-secondary">Optional, off by default</span>')
            ->addColumn('is_active_badge', fn ($t) => $t->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Disabled</span>')
            ->addColumn('actions', function ($t) {
                $data = e(json_encode([
                    'id' => $t->id, 'name' => $t->name,
                    'is_default_included' => $t->is_default_included, 'is_active' => $t->is_active,
                ]));

                return <<<HTML
                    <button class="btn btn-sm btn-info edit-type" data-record="{$data}">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-danger del-type" data-id="{$t->id}">
                        <i class="fas fa-trash"></i>
                    </button>
                HTML;
            })
            ->rawColumns(['is_default_included_badge', 'is_active_badge', 'actions'])
            ->make(true);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => ['required', 'max:120', Rule::unique('sales_quote_cost_types', 'name')->where('company_id', current_company_id())],
            'is_default_included' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $type = SalesQuoteCostType::create($data + [
            'company_id' => current_company_id(),
            'is_default_included' => (bool) ($data['is_default_included'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) SalesQuoteCostType::whereIn('company_id', current_company_ids())->max('sort_order') + 1,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit('sales.quote_cost_types', 'created', "Quote cost type '{$type->name}' created.", $type);

        return response()->json(['message' => 'Cost type created.', 'id' => $type->id]);
    }

    public function update(Request $r, SalesQuoteCostType $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);

        $data = $r->validate([
            'name' => ['required', 'max:120', Rule::unique('sales_quote_cost_types', 'name')->where('company_id', $type->company_id)->ignore($type->id)],
            'is_default_included' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $type->update($data + [
            'is_default_included' => (bool) ($data['is_default_included'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? false),
            'updated_by' => auth()->id(),
        ]);

        $this->audit('sales.quote_cost_types', 'updated', "Quote cost type '{$type->name}' updated.", $type);

        return response()->json(['message' => 'Cost type updated.']);
    }

    public function destroy(SalesQuoteCostType $type)
    {
        abort_unless(in_array((int) $type->company_id, current_company_ids(), true), 404);

        $this->audit('sales.quote_cost_types', 'deleted', "Quote cost type '{$type->name}' deleted.", $type);

        $type->delete();

        return response()->json(['message' => 'Cost type deleted.']);
    }
}
