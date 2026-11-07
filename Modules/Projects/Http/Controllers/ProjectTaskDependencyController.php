<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Task;
use App\Models\TaskDependency;

class ProjectTaskDependencyController extends BaseController
{
    protected function authorizeCompany(Task $task): void
    {
        if ($task->project_id) {
            abort_unless($task->project && $task->project->isVisibleToCurrentUser(), 404);
            $visibleIds = visible_project_ids();
            abort_unless($visibleIds === null || in_array((int) $task->project_id, $visibleIds, true), 404);

            return;
        }

        abort_unless($task->company_id && in_array((int) $task->company_id, current_company_ids(), true), 404);
    }

    public function index(Task $task)
    {
        $this->authorizeCompany($task);

        return response()->json([
            'dependencies' => $task->dependencies()->with('dependsOn:id,task_name,status')->get(),
            'dependents'   => $task->dependents()->with('task:id,task_name,status')->get(),
        ]);
    }

    public function store(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'depends_on_task_id' => ['required', 'integer', Rule::exists('tasks', 'id')],
            'notes'              => ['nullable', 'string', 'max:255'],
        ]);

        $predecessorId = (int) $data['depends_on_task_id'];
        abort_if($predecessorId === $task->id, 422, 'A task cannot depend on itself.');

        $predecessor = Task::findOrFail($predecessorId);
        $this->authorizeCompany($predecessor);

        // Real transitive cycle check: would adding task -> predecessor create a path
        // from predecessor back to task through existing dependency edges?
        if ($this->pathExists($predecessorId, $task->id)) {
            abort(422, 'This dependency would create a circular reference.');
        }

        $dependency = TaskDependency::firstOrCreate([
            'task_id'            => $task->id,
            'depends_on_task_id' => $predecessorId,
        ], ['notes' => $data['notes'] ?? null]);

        $this->audit(module: 'projects.tasks', action: 'dependency_added', description: 'Added dependency to task: ' . $task->task_name, subject: $task, meta: ['depends_on_task_id' => $predecessorId]);

        return response()->json(['message' => 'Dependency added.', 'data' => $dependency]);
    }

    public function destroy(Task $task, TaskDependency $dependency)
    {
        $this->authorizeCompany($task);
        abort_unless($dependency->task_id === $task->id, 404);

        $dependency->delete();

        $this->audit(module: 'projects.tasks', action: 'dependency_removed', description: 'Removed dependency from task: ' . $task->task_name, subject: $task);

        return response()->json(['message' => 'Dependency removed.']);
    }

    /**
     * Walk the dependency graph forward from $fromTaskId, breadth-first, to see whether
     * $targetTaskId is reachable (i.e. $fromTaskId already, transitively, depends on $targetTaskId).
     * Used to reject edges that would introduce a cycle.
     */
    protected function pathExists(int $fromTaskId, int $targetTaskId): bool
    {
        $visited = [];
        $queue = [$fromTaskId];

        while (!empty($queue)) {
            $current = array_shift($queue);

            if ($current === $targetTaskId) {
                return true;
            }

            if (in_array($current, $visited, true)) {
                continue;
            }
            $visited[] = $current;

            $next = TaskDependency::where('task_id', $current)->pluck('depends_on_task_id')->all();
            foreach ($next as $n) {
                $queue[] = $n;
            }
        }

        return false;
    }
}
