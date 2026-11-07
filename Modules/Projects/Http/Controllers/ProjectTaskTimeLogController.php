<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\Task;
use App\Models\TaskTimeLog;

class ProjectTaskTimeLogController extends BaseController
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

    protected function parseDt(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value) : null;
    }

    public function index(Task $task)
    {
        $this->authorizeCompany($task);

        return response()->json(['data' => $task->timeLogs()->with('user:id,name')->latest('started_at')->get()]);
    }

    public function store(Request $request, Task $task)
    {
        $this->authorizeCompany($task);

        $data = $request->validate([
            'started_at' => ['required', 'date'],
            'ended_at'   => ['nullable', 'date', 'after_or_equal:started_at'],
            'minutes'    => ['nullable', 'integer', 'min:0'],
            'note'       => ['nullable', 'string', 'max:255'],
        ]);

        $started = $this->parseDt($data['started_at']);
        $ended = $this->parseDt($data['ended_at'] ?? null);
        $minutes = $ended ? $started->diffInMinutes($ended) : (int) ($data['minutes'] ?? 0);

        if ($ended && !empty($data['minutes']) && (int) $data['minutes'] !== $minutes) {
            abort(422, 'Minutes does not match the start/end time difference.');
        }

        $log = TaskTimeLog::create([
            'task_id'         => $task->id,
            'user_id'         => auth()->id(),
            'started_at'      => $started,
            'ended_at'        => $ended,
            'minutes'         => $minutes,
            'note'            => $data['note'] ?? null,
        ]);

        $this->recomputeActualHours($task);

        $this->audit(module: 'projects.tasks', action: 'time_logged', description: 'Logged time on task: ' . $task->task_name, subject: $task, meta: ['minutes' => $minutes]);

        return response()->json(['message' => 'Time logged.', 'data' => $log]);
    }

    public function update(Request $request, Task $task, TaskTimeLog $log)
    {
        $this->authorizeCompany($task);
        abort_unless($log->task_id === $task->id, 404);

        $data = $request->validate([
            'started_at' => ['required', 'date'],
            'ended_at'   => ['nullable', 'date', 'after_or_equal:started_at'],
            'minutes'    => ['nullable', 'integer', 'min:0'],
            'note'       => ['nullable', 'string', 'max:255'],
        ]);

        $started = $this->parseDt($data['started_at']);
        $ended = $this->parseDt($data['ended_at'] ?? null);
        $minutes = $ended ? $started->diffInMinutes($ended) : (int) ($data['minutes'] ?? 0);

        $log->update([
            'started_at' => $started,
            'ended_at'   => $ended,
            'minutes'    => $minutes,
            'note'       => $data['note'] ?? null,
        ]);

        $this->recomputeActualHours($task);

        $this->audit(module: 'projects.tasks', action: 'time_log_updated', description: 'Updated time log on task: ' . $task->task_name, subject: $task, meta: ['log_id' => $log->id, 'minutes' => $minutes]);

        return response()->json(['message' => 'Time log updated.']);
    }

    public function destroy(Task $task, TaskTimeLog $log)
    {
        $this->authorizeCompany($task);
        abort_unless($log->task_id === $task->id, 404);

        $logId = $log->id;
        $log->delete();
        $this->recomputeActualHours($task);

        $this->audit(module: 'projects.tasks', action: 'time_log_removed', description: 'Removed time log from task: ' . $task->task_name, subject: $task, meta: ['log_id' => $logId]);

        return response()->json(['message' => 'Time log removed.']);
    }

    protected function recomputeActualHours(Task $task): void
    {
        $totalMinutes = $task->timeLogs()->sum('minutes');
        $task->update(['actual_hours' => round($totalMinutes / 60, 2)]);
    }
}
