<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Http\Controllers\Concerns\ManagesTaskLifecycle;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\User;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectMilestone;
use Modules\Projects\Models\ProjectPlan;
use Modules\Projects\Models\ProjectPlanItem;
use Modules\Projects\Models\ProjectPlanItemDependency;

/**
 * Pre-execution project planning: a work breakdown structure (WBS) of
 * ProjectPlanItem rows, gated by a draft -> approved -> converted
 * lifecycle (same shape as ProjectRequirement's state machine). Converting
 * an approved plan creates the real Task/ProjectMilestone/TaskDependency
 * rows the rest of the app (Gantt, timesheets, cost rollups) runs on - see
 * convert() below. Deliberately separate from ProjectGanttController,
 * which only reschedules tasks that already exist and has no approval gate.
 */
class ProjectPlanController extends BaseController
{
    use ManagesTaskLifecycle;

    public function __construct()
    {
        $this->middleware('permission:projects.projects.plans.view')->only(['datatable', 'show']);
        $this->middleware('permission:projects.projects.plans.create')->only(['create', 'store']);
        $this->middleware('permission:projects.projects.plans.edit')->only(['edit', 'update']);
        $this->middleware('permission:projects.projects.plans.delete')->only(['destroy']);
        $this->middleware('permission:projects.projects.plans.approve')->only(['approve', 'reopen']);
        $this->middleware('permission:projects.projects.plans.convert')->only(['convert']);
        $this->middleware('permission:projects.projects.plans.cancel')->only(['cancel']);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();

        $query = ProjectPlan::query()
            ->with('items')
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();
        $rows = $query->latest('id')->offset($start)->limit($length)->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'approved'  => '<span class="badge bg-info">APPROVED</span>',
                'converted' => '<span class="badge bg-success">CONVERTED</span>',
                'cancelled' => '<span class="badge bg-secondary">CANCELLED</span>',
                default     => '<span class="badge bg-light text-dark border">DRAFT</span>',
            };

            $editBtn = $row->status === 'draft'
                ? '<a href="'.route('admin.project_plans.edit', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>'
                : '';

            return [
                'id'             => $row->id,
                'title'          => e($row->title),
                'version'        => $row->version,
                'items_count'    => $row->items->count(),
                'estimated_cost' => number_format((float) $row->items->sum('estimated_cost'), 2),
                'status'         => $statusBadge,
                'actions'        => '
                    <a href="'.route('admin.project_plans.show', $row->id).'" class="btn btn-sm btn-outline-secondary"><i class="fas fa-eye"></i></a>
                    '.$editBtn.'
                ',
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function create(Request $request)
    {
        $project = $this->authorizedProject((int) $request->input('project_id'));

        return view('projects.project_plans.create', ['project' => $project]);
    }

    public function store(Request $request)
    {
        $project = $this->authorizedProject((int) $request->input('project_id'));
        $data = $this->validatePlan($request);

        $plan = DB::transaction(function () use ($data, $project) {
            $plan = ProjectPlan::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'title'      => $data['title'],
                'status'     => 'draft',
                'version'    => 1,
                'notes'      => $data['notes'],
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->saveItems($plan, $data['items']);

            return $plan;
        });

        $this->audit('projects.plans', 'created', "Plan '{$plan->title}' created.", $plan);

        return redirect()->route('admin.project_plans.edit', $plan->id)->with('success', 'Plan created.');
    }

    public function edit(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $plan->load(['items.dependencies', 'project:id,project_name']);

        return view('projects.project_plans.edit', ['plan' => $plan, 'project' => $plan->project]);
    }

    public function update(Request $request, ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        abort_unless($plan->status === 'draft', 422, 'Only a draft plan can be edited.');
        $data = $this->validatePlan($request);

        DB::transaction(function () use ($plan, $data) {
            $plan->update(['title' => $data['title'], 'notes' => $data['notes'], 'updated_by' => auth()->id()]);
            $plan->items()->delete();
            $this->saveItems($plan, $data['items']);
        });

        $this->audit('projects.plans', 'updated', "Plan '{$plan->title}' updated.", $plan);

        return redirect()->route('admin.project_plans.edit', $plan->id)->with('success', 'Plan updated.');
    }

    public function show(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $plan->load(['items.dependencies', 'items.component:id,name', 'project:id,project_name,budget', 'approvedBy:id,name', 'convertedBy:id,name']);

        return view('projects.project_plans.show', ['plan' => $plan, 'project' => $plan->project]);
    }

    public function destroy(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        abort_unless($plan->status === 'draft', 422, 'Only a draft plan can be deleted.');

        $this->audit('projects.plans', 'deleted', "Plan '{$plan->title}' deleted.", $plan);
        $plan->delete();

        return response()->json(['message' => 'Plan deleted.']);
    }

    public function approve(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $this->guardTransition($plan, 'approved');

        $plan->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now(), 'updated_by' => auth()->id()]);

        $this->audit('projects.plans', 'approved', "Plan '{$plan->title}' approved.", $plan);
        $this->notifyProjectManager($plan, 'Project plan approved', "Plan '{$plan->title}' was approved and is ready to convert into tasks.");

        return response()->json(['message' => 'Plan approved.']);
    }

    public function reopen(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $this->guardTransition($plan, 'draft');

        $plan->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'updated_by' => auth()->id()]);

        $this->audit('projects.plans', 'reopened', "Plan '{$plan->title}' reopened to draft.", $plan);

        return response()->json(['message' => 'Plan reopened to draft.']);
    }

    public function cancel(Request $request, ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $this->guardTransition($plan, 'cancelled');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        $plan->update(['status' => 'cancelled', 'cancellation_reason' => $reason, 'updated_by' => auth()->id()]);

        $this->audit('projects.plans', 'cancelled', "Plan '{$plan->title}' cancelled: {$reason}", $plan);
        $this->notifyProjectManager($plan, 'Project plan cancelled', "Plan '{$plan->title}' was cancelled: {$reason}");

        return response()->json(['message' => 'Plan cancelled.']);
    }

    /**
     * Converts an approved plan into real Task/ProjectMilestone rows
     * (TaskDependency for item-to-item links between two non-milestone
     * items - store-time validation already guarantees no dependency
     * touches a milestone item). Walks the WBS top-down from roots so a
     * child's mapped parent_task_id always exists before it's needed.
     * Deliberately leaves Project.status untouched - that's a separate,
     * manual decision for the project manager.
     */
    public function convert(ProjectPlan $plan)
    {
        $this->authorizedProject($plan->project_id);
        $this->guardTransition($plan, 'converted');

        $plan->load('items.dependencies');

        [$taskCount, $milestoneCount] = DB::transaction(function () use ($plan) {
            $idMap = []; // plan_item_id => ['type' => 'task'|'milestone', 'id' => ...]
            $byParent = $plan->items->groupBy('parent_item_id');
            $taskCount = 0;
            $milestoneCount = 0;

            $convertLevel = function (?int $parentItemId, ?int $parentTaskId) use (&$convertLevel, &$idMap, $byParent, $plan, &$taskCount, &$milestoneCount) {
                foreach ($byParent->get($parentItemId, collect()) as $item) {
                    if ($item->is_milestone) {
                        $milestone = ProjectMilestone::create([
                            'company_id'      => $plan->company_id,
                            'project_id'       => $plan->project_id,
                            'milestone_code'   => $this->generateMilestoneCode(),
                            'milestone_name'   => $item->title,
                            'description'      => $item->description,
                            'status'           => 'pending',
                            'priority'         => 'medium',
                            'target_date'      => $item->planned_end_date ?? $item->planned_start_date,
                            'sort_order'       => $item->sort_order,
                            'created_by'       => auth()->id(),
                            'updated_by'       => auth()->id(),
                        ]);
                        $item->update(['converted_milestone_id' => $milestone->id]);
                        $idMap[$item->id] = ['type' => 'milestone', 'id' => $milestone->id];
                        $milestoneCount++;

                        // a milestone has no Task to parent children under
                        $convertLevel($item->id, null);
                    } else {
                        $task = Task::create([
                            'company_id'                => $plan->company_id,
                            'project_id'                 => $plan->project_id,
                            'project_component_id'       => $item->project_component_id,
                            'parent_task_id'             => $parentTaskId,
                            'task_code'                  => $this->generateTaskCode(),
                            'task_name'                  => $item->title,
                            'description'                => $item->description,
                            'status'                     => 'pending',
                            'priority'                   => 'normal',
                            'start_date'                 => $item->planned_start_date,
                            'due_date'                   => $item->planned_end_date,
                            'estimated_hours'            => $item->estimated_hours ?? 0,
                            'actual_hours'               => 0,
                            'estimated_cost'              => $item->estimated_cost ?? 0,
                            'actual_cost'                 => 0,
                            'is_confirmation_required'   => true,
                            'sort_order'                 => $item->sort_order,
                            'created_by'                 => auth()->id(),
                            'updated_by'                 => auth()->id(),
                        ]);
                        $item->update(['converted_task_id' => $task->id]);
                        $idMap[$item->id] = ['type' => 'task', 'id' => $task->id];
                        $taskCount++;

                        $convertLevel($item->id, $task->id);
                    }
                }
            };

            $convertLevel(null, null);

            foreach ($plan->items as $item) {
                foreach ($item->dependencies as $dep) {
                    $from = $idMap[$item->id] ?? null;
                    $to = $idMap[$dep->depends_on_item_id] ?? null;

                    if ($from && $to && $from['type'] === 'task' && $to['type'] === 'task') {
                        TaskDependency::create([
                            'task_id'            => $from['id'],
                            'depends_on_task_id' => $to['id'],
                        ]);
                    }
                }
            }

            $plan->update([
                'status'       => 'converted',
                'converted_by' => auth()->id(),
                'converted_at' => now(),
            ]);

            return [$taskCount, $milestoneCount];
        });

        $this->audit('projects.plans', 'converted', "Plan '{$plan->title}' converted: {$taskCount} task(s), {$milestoneCount} milestone(s).", $plan);
        $this->notifyProjectManager($plan, 'Project plan converted', "Plan '{$plan->title}' was converted into {$taskCount} task(s) and {$milestoneCount} milestone(s).");

        return response()->json(['message' => "Plan converted: {$taskCount} task(s), {$milestoneCount} milestone(s) created."]);
    }

    /** ---------------- Helpers ---------------- */

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function guardTransition(ProjectPlan $plan, string $target): void
    {
        if (!$plan->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move a '{$plan->status}' plan to '{$target}'.",
            ]);
        }
    }

    private function generateMilestoneCode(): string
    {
        $nextId = (ProjectMilestone::max('id') ?? 0) + 1;

        return 'MS-' . now()->format('Ymd') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tells the Project's manager on every status change - skipped when
     * the actor is the manager themselves, or no manager is set. Mirrors
     * ProjectRequirementController::notifyProjectManager() exactly.
     */
    private function notifyProjectManager(ProjectPlan $plan, string $title, string $message): void
    {
        $plan->loadMissing('project');
        $managerId = $plan->project?->project_manager_id;

        if (empty($managerId) || (int) $managerId === (int) auth()->id()) {
            return;
        }

        $manager = User::find($managerId);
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
            'lines'          => ['Project' => $plan->project->project_name ?? null, 'Plan' => $plan->title],
            'view_url'       => url('/admin/projects/' . $plan->project_id),
            'view_label'     => 'View Project',
            'type'           => 'projects',
            'reference_type' => 'project_plan',
            'reference_id'   => $plan->id,
        ]);
    }

    /**
     * Validates the whole-document items[] payload (client-assigned
     * client_id strings stand in for real ids so parent/dependency links
     * can be expressed before anything is saved). ksort()s the wildcard-
     * validated array back into original submission order before
     * rebuilding it positionally - the documented fix for Laravel
     * Validator scrambling numeric-string array keys (see
     * MeasurementScheduleController::validateSchedule()).
     */
    private function validatePlan(Request $request): array
    {
        $v = Validator::make($request->all(), [
            'title'                           => ['required', 'string', 'max:255'],
            'notes'                           => ['nullable', 'string'],
            'items'                           => ['required', 'array', 'min:1'],
            'items.*.client_id'               => ['required', 'string', 'max:40'],
            'items.*.parent_client_id'        => ['nullable', 'string', 'max:40'],
            'items.*.project_component_id'    => ['nullable', 'integer', 'exists:project_components,id'],
            'items.*.title'                   => ['required', 'string', 'max:255'],
            'items.*.description'             => ['nullable', 'string'],
            'items.*.is_milestone'            => ['nullable'],
            'items.*.estimated_hours'         => ['nullable', 'numeric', 'min:0'],
            'items.*.estimated_cost'          => ['nullable', 'numeric', 'min:0'],
            'items.*.planned_start_date'      => ['nullable', 'date'],
            'items.*.planned_end_date'        => ['nullable', 'date'],
            'items.*.depends_on'              => ['nullable', 'array'],
            'items.*.depends_on.*'            => ['string', 'max:40'],
        ])->validate();

        ksort($v['items']);
        $items = [];
        foreach (array_values($v['items']) as $item) {
            $item['is_milestone'] = !empty($item['is_milestone']) && $item['is_milestone'] !== '0';
            $item['depends_on'] = array_values($item['depends_on'] ?? []);
            $items[] = $item;
        }

        $clientIds = array_column($items, 'client_id');
        if (count($clientIds) !== count(array_unique($clientIds))) {
            throw ValidationException::withMessages(['items' => 'Duplicate row identifiers - please reload and try again.']);
        }

        $milestoneClientIds = collect($items)->where('is_milestone', true)->pluck('client_id')->all();

        foreach ($items as $item) {
            if (!empty($item['parent_client_id']) && !in_array($item['parent_client_id'], $clientIds, true)) {
                throw ValidationException::withMessages(['items' => "Row '{$item['title']}': parent row not found."]);
            }

            if (!empty($item['planned_start_date']) && !empty($item['planned_end_date']) && $item['planned_end_date'] < $item['planned_start_date']) {
                throw ValidationException::withMessages(['items' => "Row '{$item['title']}': planned end date is before its planned start date."]);
            }

            foreach ($item['depends_on'] as $dep) {
                if ($dep === $item['client_id']) {
                    throw ValidationException::withMessages(['items' => "Row '{$item['title']}' cannot depend on itself."]);
                }
                if (!in_array($dep, $clientIds, true)) {
                    throw ValidationException::withMessages(['items' => "Row '{$item['title']}': a dependency row was not found."]);
                }
                // TaskDependency (what this becomes on convert) is task-to-task
                // only - reject at save time rather than silently dropping it
                // at convert time.
                if ($item['is_milestone'] || in_array($dep, $milestoneClientIds, true)) {
                    throw ValidationException::withMessages(['items' => "Row '{$item['title']}': a milestone row can't be part of a dependency link."]);
                }
            }
        }

        $this->assertNoCycles($items);

        return [
            'title' => $v['title'],
            'notes' => $v['notes'] ?? null,
            'items' => $items,
        ];
    }

    private function assertNoCycles(array $items): void
    {
        $parentOf = collect($items)->pluck('parent_client_id', 'client_id')->all();
        foreach ($items as $item) {
            $seen = [];
            $cur = $item['client_id'];
            while (!empty($parentOf[$cur] ?? null)) {
                $cur = $parentOf[$cur];
                if (isset($seen[$cur])) {
                    throw ValidationException::withMessages(['items' => "Row '{$item['title']}': circular parent/indent relationship."]);
                }
                $seen[$cur] = true;
            }
        }

        $depsOf = collect($items)->pluck('depends_on', 'client_id')->all();
        foreach ($items as $item) {
            $stack = [$item['client_id']];
            $visited = [];
            while ($stack) {
                $cur = array_pop($stack);
                foreach ($depsOf[$cur] ?? [] as $next) {
                    if ($next === $item['client_id']) {
                        throw ValidationException::withMessages(['items' => "Row '{$item['title']}': circular dependency."]);
                    }
                    if (!isset($visited[$next])) {
                        $visited[$next] = true;
                        $stack[] = $next;
                    }
                }
            }
        }
    }

    /**
     * Two passes: create every row first (so every client_id has a real
     * id), then resolve parent_item_id and create dependency rows - both
     * can reference a row that was created later in the submitted order.
     */
    private function saveItems(ProjectPlan $plan, array $items): void
    {
        $idMap = [];

        foreach ($items as $i => $item) {
            $row = $plan->items()->create([
                'project_component_id' => $item['project_component_id'] ?? null,
                'title'                => $item['title'],
                'description'          => $item['description'] ?? null,
                'is_milestone'         => $item['is_milestone'],
                'estimated_hours'      => $item['estimated_hours'] ?? null,
                'estimated_cost'       => $item['estimated_cost'] ?? null,
                'planned_start_date'   => $item['planned_start_date'] ?? null,
                'planned_end_date'     => $item['planned_end_date'] ?? null,
                'sort_order'           => $i,
            ]);
            $idMap[$item['client_id']] = $row->id;
        }

        foreach ($items as $item) {
            if (!empty($item['parent_client_id'])) {
                ProjectPlanItem::whereKey($idMap[$item['client_id']])
                    ->update(['parent_item_id' => $idMap[$item['parent_client_id']]]);
            }
        }

        foreach ($items as $item) {
            foreach ($item['depends_on'] as $dep) {
                ProjectPlanItemDependency::create([
                    'project_plan_item_id' => $idMap[$item['client_id']],
                    'depends_on_item_id'   => $idMap[$dep],
                ]);
            }
        }
    }
}
