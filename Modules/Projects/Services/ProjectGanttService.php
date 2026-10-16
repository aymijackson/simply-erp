<?php

namespace Modules\Projects\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectTask;

/**
 * Backs the Project Gantt timeline: cascading finish-to-start rescheduling
 * of dependent tasks, and a project-level progress rollup. Dependencies are
 * finish-to-start only (the only kind proc_task_dependencies expresses) -
 * see Modules/Projects/Models/ProjectTask::getIsBlockedAttribute(), which
 * already assumes the same thing.
 */
class ProjectGanttService
{
    /**
     * Safety cap on how many tasks one reschedule can touch, in case a
     * cycle somehow bypassed ProjectTaskDependencyController::pathExists()'s
     * creation-time check. Real projects won't get anywhere near this.
     */
    private const MAX_CASCADE_TASKS = 1000;

    /**
     * $movedTask must already have its new start_date/due_date saved before
     * calling this - it only propagates the shift to downstream tasks.
     * Walks the dependents() graph breadth-first; each successor's
     * start_date is re-checked live against its predecessor's (possibly
     * just-shifted) due_date on every visit, so a task with multiple
     * predecessors naturally converges on the latest-required date
     * regardless of which predecessor is processed first - no topological
     * sort needed.
     *
     * Returns every task that actually moved (the moved task is NOT
     * included - callers already have it).
     */
    public function cascadeReschedule(ProjectTask $movedTask): array
    {
        $moved = [];
        $visitedCount = 0;

        return DB::transaction(function () use ($movedTask, &$moved, &$visitedCount) {
            $queue = [$movedTask];

            while (!empty($queue)) {
                $current = array_shift($queue);

                if (++$visitedCount > self::MAX_CASCADE_TASKS) {
                    break;
                }

                $dependentLinks = $current->dependents()->with('task')->get();

                foreach ($dependentLinks as $link) {
                    $successor = $link->task;

                    if (!$successor || !$successor->start_date || !$current->due_date) {
                        continue;
                    }

                    if ($successor->start_date->lt($current->due_date)) {
                        // Carbon 3's diffInDays() defaults to a *signed* result (unlike
                        // Carbon 2's always-positive default) - absolute: true is required
                        // here, otherwise the shift silently comes out negative and the
                        // successor gets pushed backward instead of forward.
                        $shiftDays = $current->due_date->diffInDays($successor->start_date, absolute: true);

                        $newStart = $successor->start_date->copy()->addDays($shiftDays);
                        $newDue = $successor->due_date
                            ? $successor->due_date->copy()->addDays($shiftDays)
                            : null;

                        $successor->start_date = $newStart;
                        $successor->due_date = $newDue;
                        $successor->save();

                        $moved[$successor->id] = $successor;
                        $queue[] = $successor;
                    }
                }
            }

            return array_values($moved);
        });
    }

    /**
     * Weighted milestone average (if weight_percent is set on any
     * milestone) > plain milestone average > plain task average (excluding
     * cancelled tasks) > null if the project has neither. weight_percent
     * has existed on project_milestones since the task-tracking work but
     * nothing has ever consumed it until now.
     */
    public function projectProgress(Project $project): ?float
    {
        $milestones = $project->milestones;

        if ($milestones->isNotEmpty()) {
            $weightSum = (float) $milestones->sum('weight_percent');

            if ($weightSum > 0) {
                $weighted = $milestones->sum(fn ($m) => (float) $m->progress_percent * (float) $m->weight_percent);

                return round($weighted / $weightSum, 2);
            }

            return round((float) $milestones->avg('progress_percent'), 2);
        }

        $tasks = $project->tasks()->where('status', '!=', 'cancelled')->get();

        if ($tasks->isNotEmpty()) {
            return round((float) $tasks->avg('progress_percent'), 2);
        }

        return null;
    }
}
