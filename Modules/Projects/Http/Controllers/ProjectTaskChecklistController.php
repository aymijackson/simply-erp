<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Models\ProjectTaskChecklist;
use Modules\Projects\Models\ProjectTaskChecklistItem;

class ProjectTaskChecklistController extends BaseController
{
    protected function authorizeCompany(ProjectTask $task): void
    {
        abort_unless(in_array((int) $task->company_id, current_company_ids(), true), 404);
        $visibleIds = visible_project_ids();
        abort_unless($visibleIds === null || in_array((int) $task->project_id, $visibleIds, true), 404);
    }

    public function index(ProjectTask $task)
    {
        $this->authorizeCompany($task);

        $checklists = $task->checklists()->with('items', 'creator:id,name')->get();

        return response()->json(['data' => $checklists]);
    }

    public function store(Request $request, ProjectTask $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'name'                     => ['required', 'string', 'max:255'],
            'type'                     => ['required', 'in:plain,graded'],
            'pass_threshold_percent'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_required'              => ['nullable', 'boolean'],
            'items'                    => ['nullable', 'array'],
            'items.*.label'            => ['required_with:items', 'string', 'max:255'],
            'items.*.weight'           => ['nullable', 'numeric', 'min:0'],
            'items.*.max_score'        => ['nullable', 'numeric', 'min:0'],
        ]);

        $checklist = ProjectTaskChecklist::create([
            'project_task_id'          => $task->id,
            'name'                      => $data['name'],
            'type'                      => $data['type'],
            'pass_threshold_percent'   => $data['type'] === 'graded' ? ($data['pass_threshold_percent'] ?? null) : null,
            'is_required'               => $data['is_required'] ?? true,
            'created_by'                => auth()->id(),
        ]);

        foreach ($data['items'] ?? [] as $i => $item) {
            ProjectTaskChecklistItem::create([
                'project_task_checklist_id' => $checklist->id,
                'label'                      => $item['label'],
                'weight'                     => $item['weight'] ?? 1,
                'max_score'                  => $data['type'] === 'graded' ? ($item['max_score'] ?? 100) : null,
                'sort_order'                 => $i,
            ]);
        }

        $this->audit(module: 'projects.tasks', action: 'checklist_added', description: 'Added checklist to task: ' . $task->task_name, subject: $task, meta: ['checklist_id' => $checklist->id]);

        return response()->json(['message' => 'Checklist created.', 'data' => $checklist->load('items')]);
    }

    public function update(Request $request, ProjectTask $task, ProjectTaskChecklist $checklist)
    {
        $this->authorizeCompany($task);
        abort_unless($checklist->project_task_id === $task->id, 404);

        $data = $request->validate([
            'name'                     => ['required', 'string', 'max:255'],
            'pass_threshold_percent'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_required'              => ['nullable', 'boolean'],
        ]);

        $checklist->update([
            'name'                    => $data['name'],
            'pass_threshold_percent' => $checklist->type === 'graded' ? ($data['pass_threshold_percent'] ?? null) : null,
            'is_required'             => $data['is_required'] ?? $checklist->is_required,
        ]);

        $this->audit(module: 'projects.tasks', action: 'checklist_updated', description: 'Updated checklist on task: ' . $task->task_name, subject: $task, meta: ['checklist_id' => $checklist->id]);

        return response()->json(['message' => 'Checklist updated.']);
    }

    public function destroy(ProjectTask $task, ProjectTaskChecklist $checklist)
    {
        $this->authorizeCompany($task);
        abort_unless($checklist->project_task_id === $task->id, 404);

        $checklist->delete();
        $this->recomputeTaskProgress($task);

        $this->audit(module: 'projects.tasks', action: 'checklist_removed', description: 'Removed checklist from task: ' . $task->task_name, subject: $task);

        return response()->json(['message' => 'Checklist removed.']);
    }

    public function storeItem(Request $request, ProjectTask $task, ProjectTaskChecklist $checklist)
    {
        $this->authorizeCompany($task);
        abort_unless($checklist->project_task_id === $task->id, 404);

        $data = $request->validate([
            'label'     => ['required', 'string', 'max:255'],
            'weight'    => ['nullable', 'numeric', 'min:0'],
            'max_score' => ['nullable', 'numeric', 'min:0'],
        ]);

        $item = ProjectTaskChecklistItem::create([
            'project_task_checklist_id' => $checklist->id,
            'label'                      => $data['label'],
            'weight'                     => $data['weight'] ?? 1,
            'max_score'                  => $checklist->type === 'graded' ? ($data['max_score'] ?? 100) : null,
            'sort_order'                 => $checklist->items()->count(),
        ]);

        $this->audit(module: 'projects.tasks', action: 'checklist_item_added', description: 'Added checklist item to task: ' . $task->task_name, subject: $task, meta: ['checklist_id' => $checklist->id, 'item_id' => $item->id]);

        return response()->json(['message' => 'Item added.', 'data' => $item]);
    }

    public function updateItem(Request $request, ProjectTaskChecklistItem $item)
    {
        $checklist = $item->checklist;
        abort_unless($checklist, 404);
        $task = $checklist->task;
        abort_unless($task, 404);
        $this->authorizeCompany($task);

        if ($checklist->type === 'graded') {
            $data = $request->validate([
                'achieved_score' => ['required', 'numeric', 'min:0'],
                'notes'          => ['nullable', 'string'],
            ]);

            $item->update([
                'achieved_score' => $data['achieved_score'],
                'is_checked'     => true,
                'notes'          => $data['notes'] ?? $item->notes,
                'checked_by'     => auth()->id(),
                'checked_at'     => now(),
            ]);
        } else {
            $data = $request->validate([
                'is_checked' => ['required', 'boolean'],
                'notes'      => ['nullable', 'string'],
            ]);

            $item->update([
                'is_checked' => $data['is_checked'],
                'notes'      => $data['notes'] ?? $item->notes,
                'checked_by' => $data['is_checked'] ? auth()->id() : null,
                'checked_at' => $data['is_checked'] ? now() : null,
            ]);
        }

        $this->recomputeTaskProgress($task);

        $this->audit(module: 'projects.tasks', action: 'checklist_item_updated', description: 'Updated checklist item on task: ' . $task->task_name, subject: $task, meta: ['checklist_id' => $checklist->id, 'item_id' => $item->id]);

        return response()->json(['message' => 'Item updated.', 'data' => $item->fresh()]);
    }

    public function destroyItem(ProjectTaskChecklistItem $item)
    {
        $checklist = $item->checklist;
        abort_unless($checklist, 404);
        $task = $checklist->task;
        abort_unless($task, 404);
        $this->authorizeCompany($task);

        $itemId = $item->id;
        $item->delete();
        $this->recomputeTaskProgress($task);

        $this->audit(module: 'projects.tasks', action: 'checklist_item_removed', description: 'Removed checklist item from task: ' . $task->task_name, subject: $task, meta: ['checklist_id' => $checklist->id, 'item_id' => $itemId]);

        return response()->json(['message' => 'Item removed.']);
    }

    /**
     * Average progress across all checklists feeds the task's overall progress_percent,
     * unless the task has no checklists at all (progress then stays manually maintained).
     */
    protected function recomputeTaskProgress(ProjectTask $task): void
    {
        $checklists = $task->checklists()->with('items')->get();

        if ($checklists->isEmpty()) {
            return;
        }

        $avg = round($checklists->avg(fn ($c) => $c->progress_percent), 2);

        $task->update(['progress_percent' => $task->status === 'completed' ? 100 : $avg]);
    }
}
