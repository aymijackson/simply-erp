<?php

namespace Modules\CRM\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\CRM\Models\LeadSource;
use Yajra\DataTables\Facades\DataTables;

class LeadSourceController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:crm.lead_sources.view')->only(['index']);
        $this->middleware('permission:crm.lead_sources.create')->only(['store']);
        $this->middleware('permission:crm.lead_sources.edit')->only(['update']);
        $this->middleware('permission:crm.lead_sources.delete')->only(['destroy']);
    }

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = LeadSource::query()
                ->whereIn('company_id', current_company_ids())
                ->orderByDesc('id');

            return DataTables::of($query)
                ->addColumn('actions', function ($row) {
                    $buttons = '';

                    if (Auth::user()->can('crm.lead_sources.edit')) {
                        $buttons .= '
                            <button class="btn btn-sm btn-outline-warning editSourceBtn"
                                data-id="'.$row->id.'"
                                data-name="'.e($row->name).'"
                                data-active="'.$row->is_active.'">
                                <i class="fas fa-edit"></i>
                            </button>
                        ';
                    }

                    if (Auth::user()->can('crm.lead_sources.delete')) {
                        $buttons .= '
                            <button class="btn btn-sm btn-outline-danger deleteSourceBtn"
                                data-id="'.$row->id.'">
                                <i class="fas fa-trash"></i>
                            </button>
                        ';
                    }

                    return $buttons;
                })
                ->rawColumns(['actions'])
                ->make(true);
        }

        return view('crm.lead_sources.index');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'      => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        LeadSource::create([
            'company_id' => current_company_id(),
            'name'       => $request->name,
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return response()->json(['status' => 'success']);
    }

    public function update(Request $request, $id)
    {
        $source = LeadSource::whereIn('company_id', current_company_ids())->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name'      => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $source->update([
            'name'       => $request->name,
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => Auth::id(),
        ]);

        return response()->json(['status' => 'success']);
    }

    public function destroy($id)
    {
        $source = LeadSource::whereIn('company_id', current_company_ids())->findOrFail($id);
        $source->delete();

        return response()->json(['status' => 'success']);
    }
}
