<?php

namespace Modules\Production\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ProductionAnalyticsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:production.analytics.view')->only(['index', 'data']);
    }

    public function index()
    {
        $stores = DB::table('location_stores')->orderBy('name')->get(['id', 'name']);

        return view('production.analytics.index', compact('stores'));
    }

    public function data(Request $request)
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
            'store_id'  => ['nullable', 'integer', 'exists:location_stores,id'],
        ]);

        $companyIds = current_company_ids();
        $dateFrom = $request->date_from ?: null;
        $dateTo   = $request->date_to ?: null;
        $storeId  = $request->store_id ?: null;

        $base = fn () => DB::table('work_orders')
            ->whereIn('company_id', $companyIds)
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId));

        // 1) Status funnel
        $funnel = (clone $base())
            ->select('status', DB::raw('count(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $statuses = ['draft', 'released', 'in_progress', 'completed', 'closed'];
        $funnelOut = [];
        foreach ($statuses as $s) {
            $funnelOut[] = ['status' => $s, 'count' => (int) ($funnel[$s] ?? 0)];
        }

        // 2) Cost by category - materials comes from work_orders.material_cost
        // (tracked via work_order_materials, not a cost line); everything
        // else comes from work_order_cost_lines joined to its type's category.
        $materialTotal = (float) (clone $base())->sum('material_cost');

        $workOrderIds = (clone $base())->pluck('id');

        $extraByCategory = DB::table('work_order_cost_lines as l')
            ->join('work_order_cost_types as t', 't.id', '=', 'l.work_order_cost_type_id')
            ->whereIn('l.work_order_id', $workOrderIds)
            ->selectRaw('t.category, SUM(l.qty * l.rate) as total')
            ->groupBy('t.category')
            ->pluck('total', 'category');

        $costByCategory = [['category' => 'materials', 'amount' => round($materialTotal, 2)]];
        foreach ($extraByCategory as $category => $total) {
            $costByCategory[] = ['category' => $category, 'amount' => round((float) $total, 2)];
        }

        // 3) Labour cost split: auto (from logged task time) vs manual entry -
        // both already live under the same LABOUR category, split by the
        // ref_type the labour-costing service tags its own rows with.
        $labourTypeId = DB::table('work_order_cost_types')->where('code', 'LABOUR')->value('id');
        $autoLabour = 0.0;
        $manualLabour = 0.0;
        if ($labourTypeId) {
            $autoLabour = (float) DB::table('work_order_cost_lines')
                ->whereIn('work_order_id', $workOrderIds)
                ->where('work_order_cost_type_id', $labourTypeId)
                ->where('ref_type', \Modules\Production\Models\WorkOrderTask::class)
                ->sum(DB::raw('qty * rate'));
            $manualLabour = (float) DB::table('work_order_cost_lines')
                ->whereIn('work_order_id', $workOrderIds)
                ->where('work_order_cost_type_id', $labourTypeId)
                ->whereNull('ref_type')
                ->sum(DB::raw('qty * rate'));
        }

        // 4) Average cycle time (released -> end) for completed/closed WOs
        $cycleRows = (clone $base())
            ->whereIn('status', ['completed', 'closed'])
            ->whereNotNull('released_at')
            ->whereNotNull('end_date')
            ->select('released_at', 'end_date')
            ->get();

        $avgCycleDays = null;
        if ($cycleRows->isNotEmpty()) {
            $totalDays = $cycleRows->sum(fn ($r) => max(0, \Carbon\Carbon::parse($r->released_at)->diffInHours(\Carbon\Carbon::parse($r->end_date), false)) / 24);
            $avgCycleDays = round($totalDays / $cycleRows->count(), 2);
        }

        // 5) Yield - only meaningful for WOs that have actually completed with a recorded split
        $yieldRows = (clone $base())->whereNotNull('yield_percent');
        $avgYield = $yieldRows->exists() ? round((float) $yieldRows->avg('yield_percent'), 2) : null;
        $totalGood = (float) (clone $base())->sum('good_qty');
        $totalScrap = (float) (clone $base())->sum('scrap_qty');

        return response()->json([
            'funnel' => $funnelOut,
            'cost_by_category' => $costByCategory,
            'labour_split' => [
                'auto' => round($autoLabour, 2),
                'manual' => round($manualLabour, 2),
            ],
            'avg_cycle_days' => $avgCycleDays,
            'avg_yield_percent' => $avgYield,
            'total_good_qty' => round($totalGood, 4),
            'total_scrap_qty' => round($totalScrap, 4),
            'total_cost' => round($materialTotal + $extraByCategory->sum(), 2),
            'work_order_count' => (clone $base())->count(),
        ]);
    }
}
