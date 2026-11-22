<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectSiteVisit;

class ProjectSiteVisitController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.projects.site_visits.view')->only(['datatable']);
        $this->middleware('permission:projects.projects.site_visits.create')->only(['store']);
        $this->middleware('permission:projects.projects.site_visits.edit')->only(['update']);
        $this->middleware('permission:projects.projects.site_visits.delete')->only(['destroy']);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();

        $query = ProjectSiteVisit::query()
            ->with(['component:id,name', 'vehicle:id,registration_no', 'driver:id,first_name,last_name'])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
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

            $taskCount = $row->relatedTasks()->count();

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
            ];

            return [
                'id'           => $row->id,
                'visit_date'   => optional($row->visit_date)->format('d-m-Y'),
                'component'    => e($row->component->name ?? '—'),
                'purpose'      => e(\Illuminate\Support\Str::limit($row->purpose, 60)),
                'transport'    => e(str_replace('_', ' ', ucfirst($row->transport_mode))),
                'cost_amount'  => number_format((float) $row->cost_amount, 2),
                'tasks'        => $taskCount,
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
        $project = $this->authorizedProject($data['project_id']);

        $visit = ProjectSiteVisit::create([
            'company_id'            => $project->company_id,
            'project_id'            => $project->id,
            'project_component_id'  => $data['project_component_id'] ?? null,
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

        $this->audit('projects.site_visits', 'created', "Site visit on {$visit->visit_date->format('d-m-Y')} logged.", $visit);

        return response()->json(['message' => 'Site visit logged.', 'id' => $visit->id]);
    }

    public function update(Request $request, ProjectSiteVisit $visit)
    {
        $this->authorizedProject($visit->project_id);
        abort_unless($visit->status === 'draft', 422, 'Only draft site visits can be edited.');
        $data = $this->validateVisit($request, $visit->id);

        $visit->update([
            'project_component_id'  => $data['project_component_id'] ?? null,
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

        $this->audit('projects.site_visits', 'updated', "Site visit on {$visit->visit_date->format('d-m-Y')} updated.", $visit);

        return response()->json(['message' => 'Site visit updated.']);
    }

    public function destroy(ProjectSiteVisit $visit)
    {
        $this->authorizedProject($visit->project_id);
        abort_unless($visit->status === 'draft', 422, 'Only draft site visits can be deleted.');

        $this->audit('projects.site_visits', 'deleted', "Site visit on {$visit->visit_date->format('d-m-Y')} deleted.", $visit);
        $visit->delete();

        return response()->json(['message' => 'Site visit deleted.']);
    }

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function validateVisit(Request $request, ?int $id = null): array
    {
        return Validator::make($request->all(), [
            'project_id'            => ['required', 'integer', 'exists:projects,id'],
            'project_component_id'  => ['nullable', 'integer', 'exists:project_components,id'],
            'visit_date'            => ['required', 'date'],
            'purpose'               => ['required', 'string'],
            'transport_mode'        => ['required', 'in:company_vehicle,personal_vehicle,public_transport,flight,other'],
            'vehicle_id'            => ['nullable', 'integer', 'exists:vehicles,id'],
            'driver_id'             => ['nullable', 'integer', 'exists:drivers,id'],
            'distance_km'           => ['nullable', 'numeric', 'min:0'],
            'cost_amount'           => ['nullable', 'numeric', 'min:0'],
            'cost_notes'            => ['nullable', 'string'],
        ])->validate();
    }
}
