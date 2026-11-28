<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Http\Controllers\Concerns\ManagesTaskLifecycle;
use App\Models\Task;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\CRM\Models\Customer;
use Modules\Projects\Models\MeasurementSchedule;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectCost;
use Modules\Projects\Models\ProjectSiteVisit;
use Modules\Projects\Services\ProjectCostRollupService;

class ProjectSiteVisitController extends BaseController
{
    use ManagesTaskLifecycle;

    public function __construct()
    {
        $this->middleware('permission:projects.projects.site_visits.view')->only(['datatable', 'schedulesLookup']);
        $this->middleware('permission:projects.projects.site_visits.create')->only(['store']);
        $this->middleware('permission:projects.projects.site_visits.edit')->only(['update']);
        $this->middleware('permission:projects.projects.site_visits.delete')->only(['destroy']);
        $this->middleware('permission:projects.projects.site_visits.post')->only(['post']);
        $this->middleware('permission:projects.projects.site_visits.cancel')->only(['cancel']);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();
        $companyIds = current_company_ids();

        $query = ProjectSiteVisit::query()
            ->with(['component:id,name', 'vehicle:id,registration_no', 'driver:id,first_name,last_name'])
            ->where(function ($q) use ($visibleIds, $companyIds) {
                $q->where(function ($qq) use ($visibleIds) {
                    $qq->whereNotNull('project_id')
                        ->whereHas('project', fn ($p) => $p->visibleToCompanies(current_company_ids()))
                        ->when($visibleIds !== null, fn ($qqq) => $qqq->whereIn('project_id', $visibleIds));
                })->orWhere(function ($qq) use ($companyIds) {
                    $qq->whereNull('project_id')->whereIn('company_id', $companyIds);
                });
            })
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->orderByDesc('visit_date')->orderByDesc('id')->offset($start)->limit($length)->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'posted'    => '<span class="badge bg-success">POSTED</span>',
                'cancelled' => '<span class="badge bg-danger">CANCELLED</span>',
                default     => '<span class="badge bg-secondary">DRAFT</span>',
            };

            $tasks = $row->relatedTasks()->with('assignees:id,name')->oldest('id')->get();
            $taskCount = $tasks->count();
            $assignees = $tasks->first()?->assignees ?? collect();
            $schedules = $row->measurementSchedules()->with('templateType:id,name')->get();

            $json = [
                'id'                    => $row->id,
                'project_component_id'  => $row->project_component_id,
                'visit_date'            => optional($row->visit_date)->format('Y-m-d'),
                'purpose'               => $row->purpose,
                'transport_mode'        => $row->transport_mode,
                'vehicle_id'            => $row->vehicle_id,
                'driver_id'             => $row->driver_id,
                'distance_km'           => $row->distance_km,
                'cost_amount'           => $row->cost_amount,
                'cost_notes'            => $row->cost_notes,
                'status'                => $row->status,
                'assignees'             => $assignees->map(fn ($u) => ['id' => $u->id, 'text' => $u->name])->values(),
                'measurement_schedules' => $schedules->map(fn ($s) => ['id' => $s->id, 'text' => $s->title.' ('.($s->templateType->name ?? '—').')'])->values(),
            ];

            return [
                'id'           => $row->id,
                'visit_date'   => optional($row->visit_date)->format('d-m-Y'),
                'component'    => e($row->component->name ?? '—'),
                'purpose'      => e(\Illuminate\Support\Str::limit($row->purpose, 60)),
                'transport'    => e(str_replace('_', ' ', ucfirst($row->transport_mode))),
                'cost_amount'  => number_format((float) $row->cost_amount, 2),
                'tasks'        => $taskCount,
                'schedules'    => $schedules->count(),
                'status'       => $statusBadge,
                'actions'      => view('projects.site_visits.partials.actions', [
                    'row'   => $row,
                    'json'  => $json,
                    'tasks' => $taskCount,
                ])->render(),
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateVisit($request);
        [$project, $customer] = $this->resolveSubject($data);
        $companyId = $project->company_id ?? $customer->company_id;
        $assigneeIds = array_values(array_unique(array_filter(array_map('intval', $data['assignee_ids'] ?? []))));
        $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $data['measurement_schedule_ids'] ?? []))));

        $visit = DB::transaction(function () use ($data, $project, $customer, $companyId, $assigneeIds, $scheduleIds) {
            $visit = ProjectSiteVisit::create([
                'company_id'            => $companyId,
                'project_id'            => $project?->id,
                'customer_id'           => $customer?->id,
                'project_component_id'  => $project ? ($data['project_component_id'] ?? null) : null,
                'visit_date'            => $data['visit_date'],
                'purpose'               => $data['purpose'],
                'transport_mode'        => $data['transport_mode'],
                'vehicle_id'            => $data['vehicle_id'] ?? null,
                'driver_id'             => $data['driver_id'] ?? null,
                'distance_km'           => $data['distance_km'] ?? null,
                'cost_amount'           => $data['cost_amount'] ?? 0,
                'cost_notes'            => $data['cost_notes'] ?? null,
                'status'                => 'draft',
                'created_by'            => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            $task = Task::create([
                'company_id'           => $companyId,
                'project_id'           => $project?->id,
                'project_component_id' => $project ? ($data['project_component_id'] ?? null) : null,
                'taskable_type'        => ProjectSiteVisit::class,
                'taskable_id'          => $visit->id,
                'task_code'            => $this->generateTaskCode(),
                'task_name'            => 'Site Visit on ' . \Illuminate\Support\Carbon::parse($data['visit_date'])->format('d M Y'),
                'description'          => $data['purpose'],
                'status'               => 'pending',
                'priority'             => 'medium',
                'due_date'             => $data['visit_date'],
                'created_by'           => auth()->id(),
                'updated_by'           => auth()->id(),
            ]);

            $newAssignees = $this->syncAssignees($task, $assigneeIds);
            $this->notifyTaskAssigned($task, $newAssignees, []);

            $this->syncMeasurementSchedules($visit, $scheduleIds, $project, $customer);

            return $visit;
        });

        $this->audit('projects.site_visits', 'created', "Site visit on {$visit->visit_date->format('d-m-Y')} logged.", $visit);

        return response()->json(['message' => 'Site visit logged.', 'id' => $visit->id]);
    }

    public function update(Request $request, ProjectSiteVisit $visit)
    {
        $this->authorize($visit);
        abort_unless($visit->status === 'draft', 422, 'Only draft site visits can be edited.');
        $data = $this->validateVisit($request, $visit->id);
        $assigneeIds = array_values(array_unique(array_filter(array_map('intval', $data['assignee_ids'] ?? []))));
        $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $data['measurement_schedule_ids'] ?? []))));

        DB::transaction(function () use ($data, $visit, $assigneeIds, $scheduleIds) {
            $componentId = $visit->project_id ? ($data['project_component_id'] ?? null) : null;

            $visit->update([
                'project_component_id'  => $componentId,
                'visit_date'            => $data['visit_date'],
                'purpose'               => $data['purpose'],
                'transport_mode'        => $data['transport_mode'],
                'vehicle_id'            => $data['vehicle_id'] ?? null,
                'driver_id'             => $data['driver_id'] ?? null,
                'distance_km'           => $data['distance_km'] ?? null,
                'cost_amount'           => $data['cost_amount'] ?? 0,
                'cost_notes'            => $data['cost_notes'] ?? null,
                'updated_by'            => auth()->id(),
            ]);

            // the auto-created attendance task is always the first one
            // created against this visit, before any ad-hoc follow-ups
            $task = $visit->relatedTasks()->oldest('id')->first();
            if ($task) {
                $task->update([
                    'project_component_id' => $componentId,
                    'description'          => $data['purpose'],
                    'due_date'             => $data['visit_date'],
                    'updated_by'           => auth()->id(),
                ]);
                $newAssignees = $this->syncAssignees($task, $assigneeIds);
                $this->notifyTaskAssigned($task, $newAssignees, []);
            }

            $this->syncMeasurementSchedules($visit, $scheduleIds, $visit->project, $visit->customer);
        });

        $this->audit('projects.site_visits', 'updated', "Site visit on {$visit->visit_date->format('d-m-Y')} updated.", $visit);

        return response()->json(['message' => 'Site visit updated.']);
    }

    public function destroy(ProjectSiteVisit $visit)
    {
        $this->authorize($visit);
        abort_unless($visit->status === 'draft', 422, 'Only draft site visits can be deleted.');

        $this->audit('projects.site_visits', 'deleted', "Site visit on {$visit->visit_date->format('d-m-Y')} deleted.", $visit);
        $visit->delete();

        return response()->json(['message' => 'Site visit deleted.']);
    }

    public function post(ProjectSiteVisit $visit)
    {
        $this->authorize($visit);
        abort_unless($visit->status === 'draft', 422, 'Only draft site visits can be posted.');

        DB::transaction(function () use ($visit) {
            $visit->update(['status' => 'posted', 'posted_at' => now(), 'updated_by' => auth()->id()]);

            // a customer-only visit (no Project yet) has nowhere to roll its
            // cost into - it's still recorded on the visit itself, just not
            // pushed into any actual_cost until a real Project exists
            if (! $visit->project_id) {
                return;
            }

            ProjectCost::create([
                'company_id'            => $visit->company_id,
                'project_id'            => $visit->project_id,
                'project_component_id'  => $visit->project_component_id,
                'cost_date'             => $visit->visit_date,
                'cost_category'         => 'logistics',
                'source_type'           => 'site_visit',
                'source_id'             => $visit->id,
                'description'           => "Site visit — {$visit->purpose}",
                'amount'                => $visit->cost_amount,
                'status'                => 'posted',
                'created_by'            => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            $rollup = app(ProjectCostRollupService::class);
            $rollup->syncProjectActualCost($visit->project_id);
            if ($visit->project_component_id) {
                $rollup->syncComponentActualCost($visit->project_component_id);
            }
        });

        $this->audit('projects.site_visits', 'posted', "Site visit on {$visit->visit_date->format('d-m-Y')} posted (cost {$visit->cost_amount}).", $visit);
        $this->notifyProjectManager($visit, 'Site visit posted', "A site visit on {$visit->visit_date->format('d-m-Y')} was posted, adding {$visit->cost_amount} to the project's cost.");

        return response()->json(['message' => 'Site visit posted.']);
    }

    public function cancel(Request $request, ProjectSiteVisit $visit)
    {
        $this->authorize($visit);
        abort_unless($visit->status !== 'cancelled', 422, 'This site visit is already cancelled.');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        DB::transaction(function () use ($visit, $reason) {
            $wasPosted = $visit->status === 'posted';

            $visit->update([
                'status'               => 'cancelled',
                'cancellation_reason'  => $reason,
                'updated_by'           => auth()->id(),
            ]);

            if ($wasPosted) {
                ProjectCost::where('source_type', 'site_visit')->where('source_id', $visit->id)->delete();

                $rollup = app(ProjectCostRollupService::class);
                $rollup->syncProjectActualCost($visit->project_id);
                if ($visit->project_component_id) {
                    $rollup->syncComponentActualCost($visit->project_component_id);
                }
            }
        });

        $this->audit('projects.site_visits', 'cancelled', "Site visit on {$visit->visit_date->format('d-m-Y')} cancelled: {$reason}", $visit);
        $this->notifyProjectManager($visit, 'Site visit cancelled', "A site visit on {$visit->visit_date->format('d-m-Y')} was cancelled: {$reason}");

        return response()->json(['message' => 'Site visit cancelled.']);
    }

    /**
     * Attaches exactly the given schedules to this visit, detaching any
     * currently-attached one not in the new list - a schedule belongs to
     * at most one visit (plain FK, not a pivot), but a visit can have
     * several. Scoped to the visit's own project/customer so a stray id
     * from elsewhere can never get silently re-pointed at this visit.
     */
    private function syncMeasurementSchedules(ProjectSiteVisit $visit, array $scheduleIds, ?Project $project, ?Customer $customer): void
    {
        MeasurementSchedule::where('project_site_visit_id', $visit->id)
            ->whereNotIn('id', $scheduleIds)
            ->update(['project_site_visit_id' => null]);

        if (empty($scheduleIds)) {
            return;
        }

        MeasurementSchedule::whereIn('id', $scheduleIds)
            ->when($project, fn ($q) => $q->where('project_id', $project->id))
            ->when(!$project && $customer, fn ($q) => $q->where('customer_id', $customer->id))
            ->update(['project_site_visit_id' => $visit->id]);
    }

    /** Search existing measurement schedules scoped to this visit's project/customer, for the "attach schedules" multi-select. */
    public function schedulesLookup(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');
        $customerId = $request->get('customer_id');

        $rows = MeasurementSchedule::query()
            ->where('is_latest', true)
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when(!$projectId && $customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->when($q !== '', fn ($query) => $query->where('title', 'like', "%{$q}%"))
            ->with('templateType:id,name')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn ($s) => ['id' => $s->id, 'text' => $s->title.' ('.($s->templateType->name ?? '—').')']);

        return response()->json(['results' => $rows]);
    }

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function authorizedCustomer(int $customerId): Customer
    {
        return Customer::whereIn('company_id', current_company_ids())->findOrFail($customerId);
    }

    /**
     * A visit is logged against a Project OR a Customer - the latter for a
     * pre-sales measurement/inspection visit before any Project exists yet.
     * @return array{0: ?Project, 1: ?Customer}
     */
    private function resolveSubject(array $data): array
    {
        if (empty($data['project_id']) && empty($data['customer_id'])) {
            throw ValidationException::withMessages(['project_id' => 'Pick a project or a customer for this visit.']);
        }

        $project = !empty($data['project_id']) ? $this->authorizedProject((int) $data['project_id']) : null;
        $customer = !empty($data['customer_id']) ? $this->authorizedCustomer((int) $data['customer_id']) : null;

        return [$project, $customer];
    }

    /** Authorizes an existing visit via whichever subject it was created against. */
    private function authorize(ProjectSiteVisit $visit): void
    {
        if ($visit->project_id) {
            $this->authorizedProject($visit->project_id);

            return;
        }

        if ($visit->customer_id) {
            $this->authorizedCustomer($visit->customer_id);

            return;
        }

        abort_unless(in_array((int) $visit->company_id, current_company_ids(), true), 404);
    }

    private function validateVisit(Request $request, ?int $id = null): array
    {
        return Validator::make($request->all(), [
            'project_id'            => ['nullable', 'integer', 'exists:projects,id'],
            'customer_id'           => ['nullable', 'integer', 'exists:customers,id'],
            'project_component_id'  => ['nullable', 'integer', 'exists:project_components,id'],
            'visit_date'            => ['required', 'date'],
            'purpose'               => ['required', 'string'],
            'transport_mode'        => ['required', 'in:company_vehicle,personal_vehicle,public_transport,flight,other'],
            'vehicle_id'            => ['nullable', 'integer', 'exists:vehicles,id'],
            'driver_id'             => ['nullable', 'integer', 'exists:drivers,id'],
            'distance_km'           => ['nullable', 'numeric', 'min:0'],
            'cost_amount'           => ['nullable', 'numeric', 'min:0'],
            'cost_notes'            => ['nullable', 'string'],
            'assignee_ids'          => ['required', 'array', 'min:1'],
            'assignee_ids.*'        => ['integer', 'exists:users,id'],
            'measurement_schedule_ids'   => ['nullable', 'array'],
            'measurement_schedule_ids.*' => ['integer', 'exists:measurement_schedules,id'],
        ])->validate();
    }

    /**
     * Tells the Project's manager when a visit is posted/cancelled - skipped
     * when the actor is the manager themselves, or no manager is set.
     */
    private function notifyProjectManager(ProjectSiteVisit $visit, string $title, string $message): void
    {
        $visit->loadMissing('project');
        $managerId = $visit->project?->project_manager_id;

        if (empty($managerId) || (int) $managerId === (int) auth()->id()) {
            return;
        }

        $manager = \App\Models\User::find($managerId);
        if (!$manager) {
            return;
        }

        EventNotifier::notify([[
            'email'   => $manager->email,
            'name'    => $manager->name,
            'user_id' => $manager->id,
        ]], [
            'subject'        => $title,
            'heading'        => $title,
            'title'          => $title,
            'message'        => $message,
            'lines'          => ['Project' => $visit->project->project_name ?? null, 'Visit date' => optional($visit->visit_date)->format('d-m-Y')],
            'view_url'       => url('/admin/projects/' . $visit->project_id),
            'view_label'     => 'View Project',
            'type'           => 'projects',
            'reference_type' => 'project_site_visit',
            'reference_id'   => $visit->id,
        ]);
    }
}
