<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Task;

class ProjectTaskAnalyticsController extends BaseController
{
    public function index()
    {
        return view('projects.tasks.analytics');
    }

    protected function baseQuery(Request $r)
    {
        return Task::query()
            ->whereNotNull('project_id')
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($r->filled('project_id'), fn ($q) => $q->where('project_id', $r->project_id))
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->when($r->filled('assignee_id'), fn ($q) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', $r->assignee_id)))
            ->when($r->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $r->date_from))
            ->when($r->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $r->date_to));
    }

    public function kpis(Request $request)
    {
        $q = $this->baseQuery($request);

        $total     = (clone $q)->count();
        $pending   = (clone $q)->where('status', 'pending')->count();
        $inProgress = (clone $q)->where('status', 'in_progress')->count();
        $submitted  = (clone $q)->where('status', 'submitted_for_review')->count();
        $completed = (clone $q)->where('status', 'completed')->count();
        $cancelled = (clone $q)->where('status', 'cancelled')->count();

        $overdue = (clone $q)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $onTimeCompleted = (clone $q)
            ->where('status', 'completed')
            ->whereNotNull('due_date')
            ->whereColumn('completed_at', '<=', 'due_date')
            ->count();

        $completionRate = $total > 0 ? round(($completed / $total) * 100, 2) : 0;
        $onTimeRate = $completed > 0 ? round(($onTimeCompleted / $completed) * 100, 2) : 0;

        $avgCycleDays = (clone $q)
            ->where('status', 'completed')
            ->whereNotNull('start_date')
            ->whereNotNull('completed_at')
            ->selectRaw('AVG(DATEDIFF(completed_at, start_date)) as v')
            ->value('v');

        $costTotals = (clone $q)->selectRaw('COALESCE(SUM(estimated_cost),0) as est, COALESCE(SUM(actual_cost),0) as act')->first();
        $hoursTotals = (clone $q)->selectRaw('COALESCE(SUM(estimated_hours),0) as est, COALESCE(SUM(actual_hours),0) as act')->first();

        $openBlockers = (clone $q)->withCount(['blockers' => fn ($b) => $b->where('status', 'open')])->get()->sum('blockers_count');

        $this->audit(module: 'projects.tasks', action: 'analytics_viewed_kpis', description: 'Viewed task analytics KPIs', meta: ['filters' => $request->all()]);

        return response()->json([
            'total' => $total,
            'pending' => $pending,
            'in_progress' => $inProgress,
            'submitted_for_review' => $submitted,
            'completed' => $completed,
            'cancelled' => $cancelled,
            'overdue' => $overdue,
            'completion_rate' => $completionRate,
            'on_time_rate' => $onTimeRate,
            'avg_cycle_days' => $avgCycleDays ? round((float) $avgCycleDays, 2) : null,
            'estimated_cost' => (float) $costTotals->est,
            'actual_cost' => (float) $costTotals->act,
            'cost_variance' => (float) $costTotals->act - (float) $costTotals->est,
            'estimated_hours' => (float) $hoursTotals->est,
            'actual_hours' => (float) $hoursTotals->act,
            'hours_variance' => (float) $hoursTotals->act - (float) $hoursTotals->est,
            'open_blockers' => (int) $openBlockers,
        ]);
    }

    public function charts(Request $request)
    {
        $q = $this->baseQuery($request);

        $byStatus = (clone $q)
            ->select('status', DB::raw('COUNT(*) as c'))
            ->groupBy('status')
            ->get();

        $trend = (clone $q)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->selectRaw('DATE(completed_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->orderBy('d')
            ->get();

        $byAssignee = (clone $q)
            ->join('task_assignments', 'task_assignments.task_id', '=', 'tasks.id')
            ->join('users', 'users.id', '=', 'task_assignments.user_id')
            ->select('users.id as user_id', 'users.name', DB::raw('COUNT(*) as total'), DB::raw("SUM(CASE WHEN tasks.status = 'completed' THEN 1 ELSE 0 END) as completed"))
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->limit(15)
            ->get();

        $visibleIds = visible_project_ids();

        $checklistPassRate = \App\Models\TaskChecklist::query()
            ->whereHas('task', fn ($t) => $t->whereNotNull('project_id')
                ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
                ->when($visibleIds !== null, fn ($tq) => $tq->whereIn('project_id', $visibleIds)))
            ->with('items')
            ->get()
            ->groupBy(fn ($c) => $c->is_passed ? 'passed' : 'not_passed')
            ->map->count();

        $blockerAvgResolutionHours = \App\Models\TaskBlocker::query()
            ->whereHas('task', fn ($t) => $t->whereNotNull('project_id')
                ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
                ->when($visibleIds !== null, fn ($tq) => $tq->whereIn('project_id', $visibleIds)))
            ->whereNotNull('resolved_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, reported_at, resolved_at)) as v')
            ->value('v');

        $this->audit(module: 'projects.tasks', action: 'analytics_viewed_charts', description: 'Viewed task analytics charts', meta: ['filters' => $request->all()]);

        return response()->json([
            'by_status' => $byStatus,
            'completed_trend' => $trend,
            'by_assignee' => $byAssignee,
            'checklist_pass_rate' => [
                'passed' => (int) ($checklistPassRate['passed'] ?? 0),
                'not_passed' => (int) ($checklistPassRate['not_passed'] ?? 0),
            ],
            'blocker_avg_resolution_hours' => $blockerAvgResolutionHours ? round((float) $blockerAvgResolutionHours, 2) : null,
        ]);
    }
}
