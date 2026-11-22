<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectComponent;
use Modules\Projects\Models\ProjectRequirement;

class ProjectRequirementController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.projects.requirements.view')->only(['datatable', 'lookupComponents']);
        $this->middleware('permission:projects.projects.requirements.create')->only(['store']);
        $this->middleware('permission:projects.projects.requirements.edit')->only(['update']);
        $this->middleware('permission:projects.projects.requirements.delete')->only(['destroy']);
        $this->middleware('permission:projects.projects.requirements.approve')->only(['approve', 'reject']);
        $this->middleware('permission:projects.projects.requirements.confirm')->only(['confirm']);
        $this->middleware('permission:projects.projects.requirements.implement')->only(['implement']);
        $this->middleware('permission:projects.projects.requirements.cancel')->only(['cancel']);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();

        $query = ProjectRequirement::query()
            ->with(['component:id,name'])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->latest('id')->offset($start)->limit($length)->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'approved'    => '<span class="badge bg-info">APPROVED</span>',
                'confirmed'   => '<span class="badge bg-primary">CONFIRMED</span>',
                'implemented' => '<span class="badge bg-success">IMPLEMENTED</span>',
                'changed'     => '<span class="badge bg-warning text-dark">CHANGED</span>',
                'rejected'    => '<span class="badge bg-danger">REJECTED</span>',
                'cancelled'   => '<span class="badge bg-secondary">CANCELLED</span>',
                default       => '<span class="badge bg-light text-dark border">DRAFT</span>',
            };

            $priorityBadge = match ($row->priority) {
                'low'      => '<span class="badge bg-light text-dark border">LOW</span>',
                'high'     => '<span class="badge bg-warning text-dark">HIGH</span>',
                'critical' => '<span class="badge bg-danger">CRITICAL</span>',
                default    => '<span class="badge bg-info">MEDIUM</span>',
            };

            $json = [
                'id'                    => $row->id,
                'project_component_id'  => $row->project_component_id,
                'title'                 => $row->title,
                'description'           => $row->description,
                'category'              => $row->category,
                'priority'              => $row->priority,
                'requested_by'          => $row->requested_by,
                'status'                => $row->status,
            ];

            return [
                'id'          => $row->id,
                'title'       => e($row->title),
                'component'   => e($row->component->name ?? '—'),
                'category'    => e($row->category ?: '—'),
                'version'     => $row->version,
                'priority'    => $priorityBadge,
                'status'      => $statusBadge,
                'actions'     => view('projects.requirements.partials.actions', [
                    'row'  => $row,
                    'json' => $json,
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
        $data = $this->validateRequirement($request);
        $project = $this->authorizedProject($data['project_id']);

        $requirement = ProjectRequirement::create([
            'company_id'            => $project->company_id,
            'project_id'            => $project->id,
            'project_component_id'  => $data['project_component_id'] ?? null,
            'title'                 => $data['title'],
            'description'           => $data['description'] ?? null,
            'category'              => $data['category'] ?? null,
            'priority'              => $data['priority'],
            'status'                => 'draft',
            'version'               => 1,
            'requested_by'          => $data['requested_by'] ?? null,
            'created_by'            => auth()->id(),
            'updated_by'            => auth()->id(),
        ]);

        $this->audit('projects.requirements', 'created', "Requirement '{$requirement->title}' created.", $requirement);

        return response()->json(['message' => 'Requirement added.', 'id' => $requirement->id]);
    }

    public function update(Request $request, ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $data = $this->validateRequirement($request, $requirement->id);

        $statusBeforeEdit = $requirement->status;
        $wasOutOfDraft = $statusBeforeEdit !== 'draft' && !$requirement->isTerminal();
        $contentChanged = $data['title'] !== $requirement->title
            || ($data['description'] ?? null) !== $requirement->description;

        $before = $requirement->only(['title', 'description', 'category', 'priority', 'requested_by', 'project_component_id']);

        $requirement->fill([
            'project_component_id' => $data['project_component_id'] ?? null,
            'title'                => $data['title'],
            'description'          => $data['description'] ?? null,
            'category'             => $data['category'] ?? null,
            'priority'             => $data['priority'],
            'requested_by'         => $data['requested_by'] ?? null,
            'updated_by'           => auth()->id(),
        ]);

        if ($wasOutOfDraft && $contentChanged) {
            $requirement->status = 'changed';
            $requirement->version += 1;
            $requirement->status_changed_at = now();
        }

        $requirement->save();

        $this->audit('projects.requirements', 'updated', "Requirement '{$requirement->title}' updated.", $requirement, [
            'before' => $before,
            'after'  => $requirement->only(['title', 'description', 'category', 'priority', 'requested_by', 'project_component_id']),
        ]);

        if ($wasOutOfDraft && $contentChanged) {
            $this->notifyProjectManager($requirement, 'Requirement changed', "Requirement '{$requirement->title}' was edited after being {$statusBeforeEdit} and now needs re-review.");
        }

        return response()->json(['message' => 'Requirement updated.']);
    }

    public function destroy(ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);

        $this->audit('projects.requirements', 'deleted', "Requirement '{$requirement->title}' deleted.", $requirement);
        $requirement->delete();

        return response()->json(['message' => 'Requirement deleted.']);
    }

    public function approve(ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $this->guardTransition($requirement, 'approved');

        $requirement->update(['status' => 'approved', 'status_changed_at' => now(), 'updated_by' => auth()->id()]);

        $this->audit('projects.requirements', 'approved', "Requirement '{$requirement->title}' approved.", $requirement);
        $this->notifyProjectManager($requirement, 'Requirement approved', "Requirement '{$requirement->title}' was approved.");

        return response()->json(['message' => 'Requirement approved.']);
    }

    public function reject(Request $request, ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $this->guardTransition($requirement, 'rejected');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        $requirement->update([
            'status'            => 'rejected',
            'rejection_reason'  => $reason,
            'status_changed_at' => now(),
            'updated_by'        => auth()->id(),
        ]);

        $this->audit('projects.requirements', 'rejected', "Requirement '{$requirement->title}' rejected: {$reason}", $requirement);
        $this->notifyProjectManager($requirement, 'Requirement rejected', "Requirement '{$requirement->title}' was rejected: {$reason}");

        return response()->json(['message' => 'Requirement rejected.']);
    }

    public function confirm(ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $this->guardTransition($requirement, 'confirmed');

        $requirement->update([
            'status'            => 'confirmed',
            'confirmed_at'      => now(),
            'confirmed_by'      => auth()->id(),
            'status_changed_at' => now(),
            'updated_by'        => auth()->id(),
        ]);

        $this->audit('projects.requirements', 'confirmed', "Requirement '{$requirement->title}' confirmed.", $requirement);
        $this->notifyProjectManager($requirement, 'Requirement confirmed', "Requirement '{$requirement->title}' was confirmed.");

        return response()->json(['message' => 'Requirement confirmed.']);
    }

    public function implement(ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $this->guardTransition($requirement, 'implemented');

        $requirement->update([
            'status'            => 'implemented',
            'implemented_at'    => now(),
            'implemented_by'    => auth()->id(),
            'status_changed_at' => now(),
            'updated_by'        => auth()->id(),
        ]);

        $this->audit('projects.requirements', 'implemented', "Requirement '{$requirement->title}' marked implemented.", $requirement);
        $this->notifyProjectManager($requirement, 'Requirement implemented', "Requirement '{$requirement->title}' was marked implemented.");

        return response()->json(['message' => 'Requirement marked implemented.']);
    }

    public function cancel(Request $request, ProjectRequirement $requirement)
    {
        $this->authorizedProject($requirement->project_id);
        $this->guardTransition($requirement, 'cancelled');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        $requirement->update([
            'status'               => 'cancelled',
            'cancellation_reason'  => $reason,
            'status_changed_at'    => now(),
            'updated_by'           => auth()->id(),
        ]);

        $this->audit('projects.requirements', 'cancelled', "Requirement '{$requirement->title}' cancelled: {$reason}", $requirement);
        $this->notifyProjectManager($requirement, 'Requirement cancelled', "Requirement '{$requirement->title}' was cancelled: {$reason}");

        return response()->json(['message' => 'Requirement cancelled.']);
    }

    public function lookupComponents(Request $request)
    {
        $projectId = (int) $request->get('project_id');
        $q = trim((string) $request->get('q', ''));

        $rows = ProjectComponent::query()
            ->where('project_id', $projectId)
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->name]);

        return response()->json(['results' => $rows]);
    }

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function guardTransition(ProjectRequirement $requirement, string $target): void
    {
        if (!$requirement->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move a '{$requirement->status}' requirement to '{$target}'.",
            ]);
        }
    }

    /**
     * Tells the Project's manager on every status change - skipped when the
     * actor is the manager themselves, or no manager is set.
     */
    private function notifyProjectManager(ProjectRequirement $requirement, string $title, string $message): void
    {
        $requirement->loadMissing('project');
        $managerId = $requirement->project?->project_manager_id;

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
            'lines'          => ['Project' => $requirement->project->project_name ?? null, 'Requirement' => $requirement->title],
            'view_url'       => url('/admin/projects/' . $requirement->project_id),
            'view_label'     => 'View Project',
            'type'           => 'projects',
            'reference_type' => 'project_requirement',
            'reference_id'   => $requirement->id,
        ]);
    }

    private function validateRequirement(Request $request, ?int $id = null): array
    {
        return Validator::make($request->all(), [
            'project_id'            => ['required', 'integer', 'exists:projects,id'],
            'project_component_id'  => ['nullable', 'integer', 'exists:project_components,id'],
            'title'                 => ['required', 'string', 'max:255'],
            'description'           => ['nullable', 'string'],
            'category'              => ['nullable', 'string', 'max:100'],
            'priority'              => ['required', 'in:low,medium,high,critical'],
            'requested_by'          => ['nullable', 'string', 'max:255'],
        ])->validate();
    }
}
