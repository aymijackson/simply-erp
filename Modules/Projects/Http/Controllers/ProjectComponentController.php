<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectComponent;

class ProjectComponentController extends BaseController
{
    protected function authorizeCompany(ProjectComponent $component): void
    {
        abort_unless($component->project && $component->project->isVisibleToCurrentUser(), 404);
        $this->authorizeProjectVisibility($component->project_id);
    }

    protected function authorizeProjectVisibility(int $projectId): void
    {
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array($projectId, $visibleIds, true), 404);
    }

    public function datatable(Request $request)
    {
        $query = ProjectComponent::query()
            ->with('parent')
            ->withCount(['tasks', 'costs'])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->orderBy('sort_order')
            ->orderBy('id');

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 50);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->offset($start)->limit($length)->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'active'    => '<span class="badge bg-primary">ACTIVE</span>',
                'on_hold'   => '<span class="badge bg-warning text-dark">ON HOLD</span>',
                'completed' => '<span class="badge bg-success">COMPLETED</span>',
                'cancelled' => '<span class="badge bg-danger">CANCELLED</span>',
                default     => '<span class="badge bg-secondary">PLANNING</span>',
            };

            $json = [
                'id'                   => $row->id,
                'project_id'           => $row->project_id,
                'parent_component_id' => $row->parent_component_id,
                'parent_name'          => $row->parent?->name,
                'name'                 => $row->name,
                'code'                 => $row->code,
                'description'          => $row->description,
                'status'               => $row->status,
                'estimated_cost'       => (float) $row->estimated_cost,
                'actual_cost'          => (float) $row->actual_cost,
                'sort_order'           => (int) $row->sort_order,
            ];

            return [
                'id'             => $row->id,
                'name'           => e($row->parent ? $row->parent->name.' > '.$row->name : $row->name),
                'code'           => e($row->code ?: '—'),
                'tasks_count'    => (int) $row->tasks_count,
                'costs_count'    => (int) $row->costs_count,
                'estimated_cost' => number_format((float) $row->estimated_cost, 2),
                'actual_cost'    => number_format((float) $row->actual_cost, 2),
                'status'         => $statusBadge,
                'actions'        => view('projects.components.partials.actions', ['row' => $row, 'json' => $json])->render(),
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function select2(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $projectId = $request->get('project_id');

        $rows = ProjectComponent::query()
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->fullPath()]);

        return response()->json(['results' => $rows]);
    }

    /**
     * One entry per component, in the exact shape the quote/BoQ line-builder's
     * addSectionRow()/applySectionsAndLines() already consumes.
     */
    public function sectionsPrefill(Project $project)
    {
        abort_unless($project->isVisibleToCurrentUser(), 404);
        $this->authorizeProjectVisibility($project->id);

        $sections = $project->components()
            ->get()
            ->map(fn ($c) => ['code' => $c->code, 'title' => $c->name]);

        return response()->json(['sections' => $sections]);
    }

    public function store(Request $request)
    {
        $project = Project::findOrFail($request->input('project_id'));
        abort_unless($project->isVisibleToCurrentUser(), 404);
        $this->authorizeProjectVisibility($project->id);

        $data = $this->validateComponent($request, $project->id);

        $component = ProjectComponent::create([
            'company_id'           => $project->company_id,
            'project_id'           => $project->id,
            'parent_component_id' => $data['parent_component_id'] ?? null,
            'name'                 => $data['name'],
            'code'                 => $data['code'] ?? null,
            'description'          => $data['description'] ?? null,
            'status'               => $data['status'],
            'estimated_cost'       => $data['estimated_cost'] ?? 0,
            'sort_order'           => $data['sort_order'] ?? 0,
            'created_by'           => auth()->id(),
            'updated_by'           => auth()->id(),
        ]);

        $this->audit('projects.components', 'created', "Component '{$component->name}' created.", $component);

        return response()->json(['message' => 'Component created successfully.', 'id' => $component->id]);
    }

    public function update(Request $request, ProjectComponent $component)
    {
        $this->authorizeCompany($component);

        $data = $this->validateComponent($request, $component->project_id, $component);

        $component->update([
            'parent_component_id' => $data['parent_component_id'] ?? null,
            'name'                 => $data['name'],
            'code'                 => $data['code'] ?? null,
            'description'          => $data['description'] ?? null,
            'status'               => $data['status'],
            'estimated_cost'       => $data['estimated_cost'] ?? 0,
            'sort_order'           => $data['sort_order'] ?? 0,
            'updated_by'           => auth()->id(),
        ]);

        $this->audit('projects.components', 'updated', "Component '{$component->name}' updated.", $component);

        return response()->json(['message' => 'Component updated successfully.']);
    }

    public function destroy(ProjectComponent $component)
    {
        $this->authorizeCompany($component);
        $this->audit('projects.components', 'deleted', "Component '{$component->name}' deleted.", $component);
        $component->delete();

        return response()->json(['message' => 'Component deleted successfully.']);
    }

    protected function validateComponent(Request $request, int $projectId, ?ProjectComponent $component = null): array
    {
        $data = Validator::make($request->all(), [
            'name'                 => ['required', 'string', 'max:255'],
            'code'                 => ['nullable', 'string', 'max:50'],
            'description'          => ['nullable', 'string'],
            'status'               => ['required', 'in:planning,active,on_hold,completed,cancelled'],
            'estimated_cost'       => ['nullable', 'numeric', 'min:0'],
            'sort_order'           => ['nullable', 'integer', 'min:0'],
            'parent_component_id' => ['nullable', 'integer', 'exists:project_components,id'],
        ])->validate();

        if (! empty($data['parent_component_id'])) {
            $parent = ProjectComponent::find($data['parent_component_id']);

            abort_unless($parent && $parent->project_id === $projectId, 422, 'Parent component must belong to the same project.');

            if ($component) {
                abort_if($data['parent_component_id'] === $component->id, 422, 'A component cannot be its own parent.');

                $descendantIds = $this->descendantIds($component);
                abort_if(in_array((int) $data['parent_component_id'], $descendantIds, true), 422, 'A component cannot be nested under its own descendant.');
            }
        }

        return $data;
    }

    /**
     * Flattened ids of every descendant of $component, so update() can
     * reject a parent_component_id that would create a cycle.
     */
    protected function descendantIds(ProjectComponent $component): array
    {
        $ids = [];
        $queue = $component->children()->pluck('id')->all();

        while ($queue) {
            $id = array_shift($queue);
            $ids[] = $id;
            $queue = array_merge($queue, ProjectComponent::where('parent_component_id', $id)->pluck('id')->all());
        }

        return $ids;
    }
}
