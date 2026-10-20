<?php

namespace Modules\Procurement\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Procurement\Services\BudgetService;

class DepartmentBudgetController extends BaseController
{
    public function index()
    {
        $departments = DB::table('departments')
            ->whereIn('company_id', current_company_ids())
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('procurement.department_budgets.index', compact('departments'));
    }

    public function datatable(Request $request)
    {
        $q = DB::table('proc_department_budgets as b')
            ->join('departments as d', 'd.id', '=', 'b.department_id')
            ->whereIn('b.company_id', current_company_ids());

        if ($request->filled('department_id')) {
            $q->where('b.department_id', (int) $request->department_id);
        }

        if ($request->filled('fiscal_year')) {
            $q->where('b.fiscal_year', (int) $request->fiscal_year);
        }

        $rows = $q->orderByDesc('b.fiscal_year')
            ->orderBy('d.name')
            ->get(['b.*', 'd.name as department_name']);

        $budgetService = app(BudgetService::class);

        $data = $rows->map(function ($r) use ($budgetService) {
            $used = $budgetService->used((int) $r->company_id, (int) $r->department_id, (int) $r->fiscal_year);
            $remaining = round((float) $r->amount - $used, 2);

            return [
                'id' => $r->id,
                'department' => e($r->department_name),
                'fiscal_year' => $r->fiscal_year,
                'amount' => number_format((float) $r->amount, 2),
                'used' => number_format($used, 2),
                'remaining' => number_format($remaining, 2),
                'remaining_badge' => $remaining < 0
                    ? '<span class="badge bg-danger">'.number_format($remaining, 2).' OVER</span>'
                    : '<span class="badge bg-success">'.number_format($remaining, 2).'</span>',
                'notes' => e($r->notes ?? '—'),
                'actions' => view('procurement.department_budgets.partials.actions', [
                    'json' => [
                        'id' => $r->id,
                        'department_id' => $r->department_id,
                        'fiscal_year' => $r->fiscal_year,
                        'amount' => $r->amount,
                        'notes' => $r->notes,
                    ],
                ])->render(),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function status(Request $request, BudgetService $budgetService)
    {
        $v = Validator::make($request->all(), [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ])->validate();

        return response()->json(
            $budgetService->statusFor(current_company_id(), (int) $v['department_id'], (int) $v['fiscal_year'])
        );
    }

    public function store(Request $request)
    {
        $data = $this->validateBudget($request);
        $companyId = current_company_id();

        $exists = DB::table('proc_department_budgets')
            ->where('company_id', $companyId)
            ->where('department_id', $data['department_id'])
            ->where('fiscal_year', $data['fiscal_year'])
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'A budget for this department and year already exists. Edit it instead.'], 422);
        }

        $id = DB::table('proc_department_budgets')->insertGetId([
            'company_id' => $companyId,
            'department_id' => $data['department_id'],
            'fiscal_year' => $data['fiscal_year'],
            'amount' => $data['amount'],
            'notes' => $data['notes'],
            'created_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit('procurement.department_budgets', 'created', "Department budget created for department #{$data['department_id']} FY{$data['fiscal_year']}.", null, ['budget_id' => $id]);

        return response()->json(['message' => 'Department budget created.', 'id' => $id]);
    }

    public function update(Request $request, $id)
    {
        $row = DB::table('proc_department_budgets')
            ->whereIn('company_id', current_company_ids())
            ->where('id', (int) $id)
            ->first();

        if (!$row) {
            return response()->json(['message' => 'Budget not found.'], 404);
        }

        $data = $this->validateBudget($request);

        $duplicate = DB::table('proc_department_budgets')
            ->where('company_id', $row->company_id)
            ->where('department_id', $data['department_id'])
            ->where('fiscal_year', $data['fiscal_year'])
            ->where('id', '!=', (int) $id)
            ->exists();

        if ($duplicate) {
            return response()->json(['message' => 'A budget for this department and year already exists.'], 422);
        }

        DB::table('proc_department_budgets')
            ->where('id', (int) $id)
            ->update([
                'department_id' => $data['department_id'],
                'fiscal_year' => $data['fiscal_year'],
                'amount' => $data['amount'],
                'notes' => $data['notes'],
                'updated_at' => now(),
            ]);

        $this->audit('procurement.department_budgets', 'updated', "Department budget #{$id} updated.", null, ['budget_id' => (int) $id]);

        return response()->json(['message' => 'Department budget updated.']);
    }

    public function destroy($id)
    {
        $row = DB::table('proc_department_budgets')
            ->whereIn('company_id', current_company_ids())
            ->where('id', (int) $id)
            ->first();

        if (!$row) {
            return response()->json(['message' => 'Budget not found.'], 404);
        }

        DB::table('proc_department_budgets')->where('id', (int) $id)->delete();

        $this->audit('procurement.department_budgets', 'deleted', "Department budget #{$id} deleted.", null, ['budget_id' => (int) $id]);

        return response()->json(['message' => 'Department budget deleted.']);
    }

    private function validateBudget(Request $request): array
    {
        $v = Validator::make($request->all(), [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ])->validate();

        return [
            'department_id' => (int) $v['department_id'],
            'fiscal_year' => (int) $v['fiscal_year'],
            'amount' => (float) $v['amount'],
            'notes' => $v['notes'] ?? null,
        ];
    }
}
