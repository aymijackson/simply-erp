<?php

namespace Modules\HSE\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\HSE\Models\HseIncident;
use Modules\HSE\Models\HseInspection;

class HseAnalyticsController extends BaseController
{
    public function index()
    {
        return view('hse.analytics');
    }

    private function applyFilters($q, Request $r): void
    {
        $q->whereIn('company_id', current_company_ids());
        if ($r->filled('date_from')) $q->whereDate('created_at', '>=', $r->date_from);
        if ($r->filled('date_to'))   $q->whereDate('created_at', '<=', $r->date_to);
    }

    public function kpis(Request $request)
    {
        $incidents = HseIncident::query();
        $this->applyFilters($incidents, $request);

        $inspections = HseInspection::query();
        $this->applyFilters($inspections, $request);

        $openIncidents = (clone $incidents)->whereNotIn('status', ['closed'])->count();
        $incidentsThisMonth = (clone $incidents)->whereMonth('occurred_at', now()->month)->whereYear('occurred_at', now()->year)->count();
        $inspectionsThisMonth = (clone $inspections)->where('status', 'completed')
            ->whereMonth('inspected_at', now()->month)->whereYear('inspected_at', now()->year)->count();

        $completedInspections = (clone $inspections)->where('status', 'completed')->whereNotNull('result');
        $totalCompleted = (clone $completedInspections)->count();
        $passed = (clone $completedInspections)->where('result', 'pass')->count();
        $passRate = $totalCompleted > 0 ? round(($passed / $totalCompleted) * 100, 1) : 0;

        $overdueCorrectiveActions = Task::query()
            ->whereIn('taskable_type', [HseIncident::class, HseInspection::class])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $this->audit('hse', 'analytics_viewed_kpis', 'Viewed HSE KPIs', null, ['filters' => $request->all()]);

        return response()->json([
            'open_incidents' => $openIncidents,
            'incidents_this_month' => $incidentsThisMonth,
            'inspections_this_month' => $inspectionsThisMonth,
            'inspection_pass_rate' => $passRate,
            'overdue_corrective_actions' => $overdueCorrectiveActions,
        ]);
    }

    public function charts(Request $request)
    {
        $incidents = HseIncident::query();
        $this->applyFilters($incidents, $request);

        $inspections = HseInspection::query();
        $this->applyFilters($inspections, $request);

        $bySeverity = (clone $incidents)
            ->select('severity', DB::raw('COUNT(*) as c'))
            ->groupBy('severity')
            ->orderByDesc('c')
            ->get();

        $byType = (clone $incidents)
            ->select('incident_type', DB::raw('COUNT(*) as c'))
            ->groupBy('incident_type')
            ->orderByDesc('c')
            ->get();

        $byResult = (clone $inspections)
            ->select(DB::raw("COALESCE(NULLIF(result,''),'Pending') as result"), DB::raw('COUNT(*) as c'))
            ->groupBy('result')
            ->orderByDesc('c')
            ->get();

        $since = now()->subMonths(5)->startOfMonth();
        $trend = (clone $incidents)
            ->where('occurred_at', '>=', $since)
            ->select(DB::raw("DATE_FORMAT(occurred_at, '%Y-%m') as m"), DB::raw('COUNT(*) as c'))
            ->groupBy('m')
            ->orderBy('m')
            ->get();

        $this->audit('hse', 'analytics_viewed_charts', 'Viewed HSE charts', null, ['filters' => $request->all()]);

        return response()->json([
            'by_severity' => $bySeverity,
            'by_type' => $byType,
            'by_result' => $byResult,
            'incident_trend' => $trend,
        ]);
    }
}
