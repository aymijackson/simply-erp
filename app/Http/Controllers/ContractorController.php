<?php

namespace App\Http\Controllers;

use App\Models\Contractor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class ContractorController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:core.master_data.contractors.view')->only(['index', 'datatable', 'select2']);
        $this->middleware('permission:core.master_data.contractors.create')->only(['store']);
        $this->middleware('permission:core.master_data.contractors.edit')->only(['update']);
        $this->middleware('permission:core.master_data.contractors.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('contractors.index');
    }

    public function datatable(Request $request)
    {
        $q = Contractor::query()
            ->whereIn('company_id', current_company_ids())
            ->when($request->filled('type'), fn ($qq) => $qq->where('type', $request->type))
            ->when($request->filled('status'), fn ($qq) => $qq->where('status', $request->status))
            ->when($request->filled('q'), function ($qq) use ($request) {
                $term = trim((string) $request->q);
                $qq->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('trade', 'like', "%{$term}%")
                        ->orWhere('contact_name', 'like', "%{$term}%");
                });
            });

        return DataTables::of($q)
            ->addColumn('type_label', fn ($c) => ucfirst($c->type))
            ->addColumn('status_badge', fn ($c) => $c->status === 'active'
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>')
            ->addColumn('created_at_fmt', fn ($c) => optional($c->created_at)->format('d-m-Y'))
            ->addColumn('actions', function ($c) {
                $data = e(json_encode($c));
                return '
                    <button class="btn btn-sm btn-info edit-contractor" data-record="' . $data . '"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-contractor" data-id="' . $c->id . '"><i class="fas fa-trash"></i></button>
                ';
            })
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    public function select2(Request $request)
    {
        $rows = Contractor::query()
            ->whereIn('company_id', current_company_ids())
            ->where('status', 'active')
            ->when($request->filled('q'), fn ($qq) => $qq->where('name', 'like', "%{$request->q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'type'])
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->name . ' (' . ucfirst($c->type) . ')']);

        return response()->json(['results' => $rows]);
    }

    protected function validateContractor(Request $request, ?Contractor $contractor = null): array
    {
        return $request->validate([
            'type'             => ['required', 'in:company,individual'],
            'name'             => ['required', 'string', 'max:255'],
            'contact_name'     => ['nullable', 'string', 'max:255'],
            'email'            => ['nullable', 'email', 'max:255'],
            'phone'            => ['nullable', 'string', 'max:50'],
            'registration_no'  => ['nullable', 'string', 'max:100'],
            'trade'            => ['nullable', 'string', 'max:100'],
            'status'           => ['required', 'in:active,inactive'],
            'notes'            => ['nullable', 'string'],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateContractor($request);

        $contractor = Contractor::create($data + [
            'company_id' => current_company_id(),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit(
            module: 'core.contractors',
            action: 'create',
            description: 'Created contractor: ' . $contractor->name,
            subject: $contractor,
            meta: $data
        );

        return response()->json(['message' => 'Contractor created successfully.', 'id' => $contractor->id]);
    }

    public function update(Request $request, Contractor $contractor)
    {
        abort_unless(in_array((int) $contractor->company_id, current_company_ids(), true), 404);

        $data = $this->validateContractor($request, $contractor);
        $before = $contractor->only(array_keys($data));

        $contractor->update($data + ['updated_by' => auth()->id()]);

        $this->audit(
            module: 'core.contractors',
            action: 'update',
            description: 'Updated contractor: ' . $contractor->name,
            subject: $contractor,
            meta: ['before' => $before, 'after' => $contractor->fresh()->only(array_keys($data))]
        );

        return response()->json(['message' => 'Contractor updated successfully.']);
    }

    public function destroy(Contractor $contractor)
    {
        abort_unless(in_array((int) $contractor->company_id, current_company_ids(), true), 404);

        $name = $contractor->name;
        $contractor->delete();

        $this->audit(
            module: 'core.contractors',
            action: 'delete',
            description: 'Deleted contractor: ' . $name,
            meta: ['contractor_id' => $contractor->id]
        );

        return response()->json(['message' => 'Contractor deleted successfully.']);
    }
}
