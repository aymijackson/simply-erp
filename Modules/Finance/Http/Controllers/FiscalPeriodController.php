<?php

namespace Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FiscalPeriodController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:finance.periods.view')->only(['index']);
        $this->middleware('permission:finance.periods.close')->only(['close']);
        $this->middleware('permission:finance.periods.reopen')->only(['reopen']);
    }

    public function index(Request $request)
    {
        $companyId = current_company_id();

        $years = DB::table('finance_fiscal_years')
            ->whereIn('company_id', current_company_ids())
            ->orderByDesc('start_date')
            ->get();

        $periodsQuery = DB::table('finance_fiscal_periods as p')
            ->leftJoin('finance_fiscal_years as y', 'y.id', '=', 'p.fiscal_year_id')
            ->whereIn('p.company_id', current_company_ids())
            ->select([
                'p.*',
                'y.name as fiscal_year_name'
            ])
            ->orderByDesc('p.start_date');
    
        if ($request->filled('fiscal_year_id')) {
            $periodsQuery->where('p.fiscal_year_id', $request->fiscal_year_id);
        }
    
        if ($request->status === 'open') {
            $periodsQuery->where('p.is_closed', 0);
        }
    
        if ($request->status === 'closed') {
            $periodsQuery->where('p.is_closed', 1);
        }
    
        $periods = $periodsQuery->get();
    
        return view('finance.periods.index', compact('years', 'periods', 'companyId'));
    }

    public function close(Request $request, $id)
    {
        $request->validate([
            'lock_note' => ['nullable','string','max:255'],
        ]);

        DB::transaction(function () use ($id, $request) {

            $period = DB::table('finance_fiscal_periods')
                ->whereIn('company_id', current_company_ids())
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_unless($period, 404);

            // Prevent closing while journals in this period are still drafts
            // (voided entries are final and don't block the close).
            $hasDrafts = DB::table('finance_journal_entries')
                ->whereIn('company_id', current_company_ids())
                ->whereBetween('entry_date', [$period->start_date, $period->end_date])
                ->where('status', 'draft')
                ->exists();

            if ($hasDrafts) {
                abort(422, 'Cannot close period: there are unposted/draft journal entries within this period.');
            }

            DB::table('finance_fiscal_periods')
                ->where('id', $id)
                ->update([
                    'is_closed' => 1,
                    'closed_at' => now(),
                    'closed_by' => auth()->id(),
                    'reopened_at' => null,
                    'reopened_by' => null,
                    'lock_note' => $request->lock_note,
                ]);
        });

        return back()->with('success', 'Fiscal period closed.');
    }

    public function reopen(Request $request, $id)
    {
        $request->validate([
            'lock_note' => ['nullable','string','max:255'],
        ]);

        DB::table('finance_fiscal_periods')
            ->whereIn('company_id', current_company_ids())
            ->where('id', $id)
            ->update([
                'is_closed' => 0,
                'reopened_at' => now(),
                'reopened_by' => auth()->id(),
                'lock_note' => $request->lock_note,
            ]);

        return back()->with('success', 'Fiscal period reopened.');
    }
}
