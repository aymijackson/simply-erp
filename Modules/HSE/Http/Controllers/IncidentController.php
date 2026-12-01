<?php

namespace Modules\HSE\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\HSE\Models\HseIncident;
use Modules\Projects\Models\Project;
use Modules\Production\Models\WorkOrder;

class IncidentController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:hse.incidents.view')->only(['index', 'datatable', 'show']);
        $this->middleware('permission:hse.incidents.create')->only(['create', 'store']);
        $this->middleware('permission:hse.incidents.edit')->only(['edit', 'update', 'investigate', 'close']);
        $this->middleware('permission:hse.incidents.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('hse.incidents.index');
    }

    public function datatable(Request $request)
    {
        $query = HseIncident::query()
            ->with(['project:id,project_name', 'reporter:id,name'])
            ->whereIn('company_id', current_company_ids())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->severity));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();
        $rows = $query->latest('occurred_at')->offset($start)->limit($length)->get();

        $data = $rows->map(fn ($row) => [
            'id'          => $row->id,
            'title'       => e($row->title),
            'incident_type' => e(ucwords(str_replace('_', ' ', $row->incident_type))),
            'severity'    => e(ucfirst($row->severity)),
            'occurred_at' => $row->occurred_at->format('d-m-Y H:i'),
            'project'     => e($row->project->project_name ?? '—'),
            'status'      => match ($row->status) {
                'closed' => '<span class="badge bg-success">CLOSED</span>',
                'investigating' => '<span class="badge bg-warning">INVESTIGATING</span>',
                default => '<span class="badge bg-secondary">REPORTED</span>',
            },
            'actions'     => '<a href="'.route('admin.hse.incidents.show', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye"></i></a>',
        ])->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function create()
    {
        return view('hse.incidents.create');
    }

    public function store(Request $request)
    {
        $data = $this->validateIncident($request);

        $incident = HseIncident::create($data + [
            'company_id'  => $this->resolveCompanyId($data['project_id'] ?? null, $data['work_order_id'] ?? null),
            'status'      => 'reported',
            'reported_by' => auth()->id(),
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
        ]);

        $this->audit('hse.incidents', 'created', "Incident '{$incident->title}' reported.", $incident, ['severity' => $incident->severity, 'incident_type' => $incident->incident_type]);
        $this->notifyProjectManager($incident, 'Incident reported', "A {$incident->severity} {$incident->incident_type} incident was reported: \"{$incident->title}\".");

        return redirect()->route('admin.hse.incidents.show', $incident->id)->with('success', 'Incident reported.');
    }

    public function show(HseIncident $incident)
    {
        $this->authorize($incident);
        $incident->load(['project:id,project_name', 'workOrder:id,work_order_number', 'reporter:id,name', 'closer:id,name', 'tasks.assignees:id,name']);

        return view('hse.incidents.show', compact('incident'));
    }

    public function edit(HseIncident $incident)
    {
        $this->authorize($incident);
        abort_unless($incident->status !== 'closed', 422, 'A closed incident cannot be edited.');

        return view('hse.incidents.edit', compact('incident'));
    }

    public function update(Request $request, HseIncident $incident)
    {
        $this->authorize($incident);
        abort_unless($incident->status !== 'closed', 422, 'A closed incident cannot be edited.');

        $data = $this->validateIncident($request);
        $incident->update($data + ['updated_by' => auth()->id()]);

        $this->audit('hse.incidents', 'updated', "Incident '{$incident->title}' updated.", $incident);

        return redirect()->route('admin.hse.incidents.show', $incident->id)->with('success', 'Incident updated.');
    }

    public function investigate(HseIncident $incident)
    {
        $this->authorize($incident);
        abort_unless($incident->status === 'reported', 422, 'Only a reported incident can move to investigating.');

        $incident->update(['status' => 'investigating', 'updated_by' => auth()->id()]);
        $this->audit('hse.incidents', 'investigating', "Incident '{$incident->title}' moved to investigating.", $incident);

        return response()->json(['message' => 'Incident is now under investigation.']);
    }

    public function close(Request $request, HseIncident $incident)
    {
        $this->authorize($incident);
        abort_unless($incident->status !== 'closed', 422, 'Incident is already closed.');

        $data = $request->validate(['closing_summary' => ['required', 'string']]);

        $incident->update($data + [
            'status'    => 'closed',
            'closed_by' => auth()->id(),
            'closed_at' => now(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit('hse.incidents', 'closed', "Incident '{$incident->title}' closed.", $incident, ['closing_summary' => $data['closing_summary']]);
        $this->notifyProjectManager($incident, 'Incident closed', "Incident \"{$incident->title}\" has been closed.");

        return response()->json(['message' => 'Incident closed.']);
    }

    public function destroy(HseIncident $incident)
    {
        $this->authorize($incident);
        abort_unless($incident->status === 'reported', 422, 'Only a newly reported incident can be deleted.');

        $this->audit('hse.incidents', 'deleted', "Incident '{$incident->title}' deleted.", $incident);
        $incident->delete();

        return response()->json(['message' => 'Incident deleted.']);
    }

    /** ---------------- Helpers ---------------- */

    private function validateIncident(Request $request): array
    {
        return $request->validate([
            'project_id'   => ['nullable', 'integer', Rule::exists('projects', 'id')->whereIn('company_id', user_company_ids())],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')->whereIn('company_id', user_company_ids())],
            'title'        => ['required', 'string', 'max:255'],
            'incident_type' => ['required', Rule::in(['accident', 'near_miss', 'unsafe_condition', 'property_damage', 'environmental'])],
            'severity'     => ['required', Rule::in(['minor', 'moderate', 'major', 'fatal'])],
            'occurred_at'  => ['required', 'date'],
            'location'     => ['nullable', 'string', 'max:255'],
            'description'  => ['required', 'string'],
            'immediate_action_taken' => ['nullable', 'string'],
        ]);
    }

    private function resolveCompanyId(?int $projectId, ?int $workOrderId = null): int
    {
        if ($projectId) {
            $project = Project::find($projectId);
            if ($project) {
                return $project->company_id;
            }
        }

        if ($workOrderId) {
            $workOrder = WorkOrder::find($workOrderId);
            if ($workOrder) {
                return $workOrder->company_id;
            }
        }

        return current_company_id();
    }

    private function authorize(HseIncident $incident): void
    {
        abort_unless(in_array((int) $incident->company_id, current_company_ids(), true), 404);
    }

    /**
     * Only resolvable recipient for now is the linked Project's manager -
     * there's no "Safety Officer" role/field anywhere in this app yet, so
     * an unlinked incident is skipped rather than inventing a broadcast.
     */
    private function notifyProjectManager(HseIncident $incident, string $title, string $message): void
    {
        $incident->loadMissing('project.projectManager');
        $manager = $incident->project?->projectManager;

        if (!$manager || (int) $manager->id === (int) auth()->id()) {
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
            'lines'          => ['Project' => $incident->project->project_name, 'Severity' => ucfirst($incident->severity)],
            'type'           => 'hse',
            'reference_type' => 'hse_incident',
            'reference_id'   => $incident->id,
            'view_url'       => route('admin.hse.incidents.show', $incident->id),
        ]);
    }
}
