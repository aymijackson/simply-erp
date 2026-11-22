<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectMilestone;

class ProjectMilestoneController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.projects.milestones.view')
            ->only(['index', 'datatable', 'lookupProjects', 'lookupOwners']);
        $this->middleware('permission:projects.projects.milestones.create')->only(['store']);
        $this->middleware('permission:projects.projects.milestones.edit')->only(['update']);
        $this->middleware('permission:projects.projects.milestones.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('projects.milestones.index');
    }

    public function datatable(Request $request)
    {
        $query = ProjectMilestone::query()
            ->with([
                'project:id,project_code,project_name',
                'owner:id,name',
            ])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', $request->priority))
            ->when($request->filled('owner_id'), fn($q) => $q->where('owner_id', $request->owner_id))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('target_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('target_date', '<=', $request->date_to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('milestone_code', 'like', "%{$term}%")
                        ->orWhere('milestone_name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereHas('project', function ($p) use ($term) {
                            $p->where('project_code', 'like', "%{$term}%")
                              ->orWhere('project_name', 'like', "%{$term}%");
                        })
                        ->orWhereHas('owner', fn($o) => $o->where('name', 'like', "%{$term}%"));
                });
            });

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query
            ->orderByRaw("FIELD(status, 'in_progress', 'pending', 'completed', 'cancelled')")
            ->orderBy('target_date')
            ->orderByDesc('id')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'in_progress' => '<span class="badge bg-primary">IN PROGRESS</span>',
                'completed'   => '<span class="badge bg-success">COMPLETED</span>',
                'cancelled'   => '<span class="badge bg-danger">CANCELLED</span>',
                default       => '<span class="badge bg-secondary">PENDING</span>',
            };

            $priorityBadge = match ($row->priority) {
                'low'      => '<span class="badge bg-light text-dark border">LOW</span>',
                'high'     => '<span class="badge bg-warning text-dark">HIGH</span>',
                'critical' => '<span class="badge bg-danger">CRITICAL</span>',
                default    => '<span class="badge bg-info">MEDIUM</span>',
            };

            $progress = (float) ($row->progress_percent ?? 0);
            $progressBar = '
                <div class="progress" style="height: 16px;">
                    <div class="progress-bar" role="progressbar" style="width: ' . $progress . '%;">
                        ' . number_format($progress, 0) . '%
                    </div>
                </div>
            ';

            $json = [
                'id'               => $row->id,
                'project_id'       => $row->project_id,
                'project_label'    => ($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? ''),
                'milestone_code'   => $row->milestone_code,
                'milestone_name'   => $row->milestone_name,
                'description'      => $row->description,
                'owner_id'         => $row->owner_id,
                'owner_label'      => $row->owner->name ?? null,
                'status'           => $row->status,
                'priority'         => $row->priority,
                'target_date'      => optional($row->target_date)->format('Y-m-d'),
                'progress_percent' => (float) $row->progress_percent,
                'weight_percent'   => (float) $row->weight_percent,
                'sort_order'       => (int) $row->sort_order,
                'notes'            => $row->notes,
            ];

            $actions = view('projects.milestones.partials.actions', [
                'row'  => $row,
                'json' => $json,
            ])->render();

            return [
                'id'              => $row->id,
                'milestone_code'  => e($row->milestone_code ?: '—'),
                'milestone_name'  => e($row->milestone_name),
                'project'         => e(($row->project->project_code ?? '') . ' - ' . ($row->project->project_name ?? '')),
                'owner'           => e($row->owner->name ?? '—'),
                'target_date'     => optional($row->target_date)->format('d-m-Y') ?: '—',
                'weight_percent'  => number_format((float) $row->weight_percent, 2),
                'progress'        => $progressBar,
                'priority'        => $priorityBadge,
                'status'          => $statusBadge,
                'actions'         => $actions,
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
        $companyId = current_company_id();
        $data = $this->validateMilestone($request);

        abort_unless(Project::visibleToCompanies(current_company_ids())->where('id', $data['project_id'])->exists(), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $data['project_id'], $visibleIds, true), 404);

        $milestone = ProjectMilestone::create([
            'company_id'       => $companyId,
            'project_id'       => $data['project_id'],
            'milestone_code'   => $data['milestone_code'] ?: $this->generateMilestoneCode(),
            'milestone_name'   => $data['milestone_name'],
            'description'      => $data['description'] ?? null,
            'owner_id'         => $data['owner_id'] ?? null,
            'status'           => $data['status'],
            'priority'         => $data['priority'],
            'target_date'      => $data['target_date'] ?? null,
            'completed_at'     => $data['status'] === 'completed' ? now() : null,
            'progress_percent' => $this->normalizeProgress($data['status'], $data['progress_percent'] ?? 0),
            'weight_percent'   => $data['weight_percent'] ?? 0,
            'sort_order'       => $data['sort_order'] ?? 0,
            'notes'            => $data['notes'] ?? null,
            'created_by'       => auth()->id(),
            'updated_by'       => auth()->id(),
        ]);

        $this->audit('projects.milestones', 'created', "Milestone '{$milestone->milestone_name}' created.", $milestone);

        return response()->json([
            'message' => 'Milestone created successfully.',
            'id' => $milestone->id,
        ]);
    }

    public function update(Request $request, $id)
    {
        $visibleIds = visible_project_ids();
        $milestone = ProjectMilestone::whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->findOrFail($id);
        $data = $this->validateMilestone($request, $milestone->id);
        abort_unless(Project::visibleToCompanies(current_company_ids())->where('id', $data['project_id'])->exists(), 404);
        abort_unless($visibleIds === null || in_array((int) $data['project_id'], $visibleIds, true), 404);

        $oldStatus = $milestone->status;
        $status = $data['status'];
        $completedAt = $status === 'completed'
            ? ($milestone->completed_at ?: now())
            : null;

        $milestone->update([
            'project_id'       => $data['project_id'],
            'milestone_code'   => $data['milestone_code'],
            'milestone_name'   => $data['milestone_name'],
            'description'      => $data['description'] ?? null,
            'owner_id'         => $data['owner_id'] ?? null,
            'status'           => $status,
            'priority'         => $data['priority'],
            'target_date'      => $data['target_date'] ?? null,
            'completed_at'     => $completedAt,
            'progress_percent' => $this->normalizeProgress($status, $data['progress_percent'] ?? 0),
            'weight_percent'   => $data['weight_percent'] ?? 0,
            'sort_order'       => $data['sort_order'] ?? 0,
            'notes'            => $data['notes'] ?? null,
            'updated_by'       => auth()->id(),
        ]);

        $this->audit('projects.milestones', 'updated', "Milestone '{$milestone->milestone_name}' updated (status: {$status}).", $milestone);

        if ($oldStatus !== 'completed' && $status === 'completed') {
            $this->audit('projects.milestones', 'completed', "Milestone '{$milestone->milestone_name}' reached.", $milestone);
            $this->notifyOwner($milestone, 'Milestone reached', "Milestone '{$milestone->milestone_name}' has been marked complete.");
        }

        return response()->json([
            'message' => 'Milestone updated successfully.',
        ]);
    }

    public function destroy($id)
    {
        $visibleIds = visible_project_ids();
        $milestone = ProjectMilestone::whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn($q) => $q->whereIn('project_id', $visibleIds))
            ->findOrFail($id);
        $this->audit('projects.milestones', 'deleted', "Milestone '{$milestone->milestone_name}' deleted.", $milestone);
        $milestone->delete();

        return response()->json([
            'message' => 'Milestone deleted successfully.',
        ]);
    }

    /**
     * Tells the milestone's owner when it's marked complete - skipped when
     * the actor is the owner themselves, or no owner is set.
     */
    private function notifyOwner(ProjectMilestone $milestone, string $title, string $message): void
    {
        if (empty($milestone->owner_id) || (int) $milestone->owner_id === (int) auth()->id()) {
            return;
        }

        $owner = User::find($milestone->owner_id);
        if (!$owner) {
            return;
        }

        \App\Services\EventNotifier::notify([[
            'email' => $owner->email,
            'name' => $owner->name,
            'user_id' => $owner->id,
        ]], [
            'subject' => $title,
            'heading' => $title,
            'title' => $title,
            'message' => $message,
            'lines' => ['Milestone' => $milestone->milestone_name],
            'view_url' => url('/admin/projects/milestones'),
            'view_label' => 'View Milestone',
            'type' => 'projects',
            'reference_type' => 'project_milestone',
            'reference_id' => $milestone->id,
        ]);
    }

    public function lookupProjects(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = Project::query()
            ->visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn($query) => $query->whereIn('id', $visibleIds))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('project_code', 'like', "%{$q}%")
                        ->orWhere('project_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('project_name')
            ->limit(30)
            ->get()
            ->map(fn($p) => [
                'id'         => $p->id,
                'text'       => trim(($p->project_code ?? '') . ' - ' . ($p->project_name ?? '')),
                'company_id' => $p->company_id,
            ]);

        return response()->json(['results' => $rows]);
    }

    /**
     * Had NO company filter at all before this fix - any user from any
     * company was selectable as a milestone owner.
     */
    public function lookupOwners(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = User::query()
            ->inCompanies(user_company_ids())
            ->when($q !== '', fn($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn($u) => [
                'id'   => $u->id,
                'text' => $u->name,
            ]);

        return response()->json(['results' => $rows]);
    }

    protected function validateMilestone(Request $request, ?int $id = null): array
    {
        return Validator::make($request->all(), [
            'project_id'       => ['required', 'integer', 'exists:projects,id'],
            'milestone_code'   => ['nullable', 'string', 'max:50', 'unique:project_milestones,milestone_code,' . ($id ?: 'NULL') . ',id,deleted_at,NULL'],
            'milestone_name'   => ['required', 'string', 'max:255'],
            'description'      => ['nullable', 'string'],
            'owner_id'         => ['nullable', 'integer', 'exists:users,id'],
            'status'           => ['required', 'in:pending,in_progress,completed,cancelled'],
            'priority'         => ['required', 'in:low,medium,high,critical'],
            'target_date'      => ['nullable', 'date'],
            'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'weight_percent'   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sort_order'       => ['nullable', 'integer', 'min:0'],
            'notes'            => ['nullable', 'string'],
        ])->validate();
    }

    protected function generateMilestoneCode(): string
    {
        $nextId = (ProjectMilestone::max('id') ?? 0) + 1;
        return 'MS-' . now()->format('Ymd') . '-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    }

    protected function normalizeProgress(string $status, $progress): float
    {
        $progress = max(0, min(100, (float) $progress));

        if ($status === 'completed') return 100;
        return $progress;
    }
}