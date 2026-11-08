<?php
// Modules/Production/Http/Controllers/WorkOrderTaskWebController.php
namespace Modules\Production\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\TaskNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

use Modules\Production\Models\{
    WorkOrder,
    WorkOrderTask,
    WorkOrderTaskAssignment,
    WorkOrderTaskTimeLog,
    WorkOrderTaskChecklistItem
};
use Modules\HRM\Models\Employee;
use Modules\Production\Services\WorkOrderLabourCostingService;
use Modules\Production\Services\WorkOrderTaskMirrorService;

class WorkOrderTaskController extends BaseController
{
    public function __construct(private WorkOrderTaskMirrorService $mirror)
    {
    }

    public function workOrderTasksSelect2(WorkOrder $work_order, Request $r)
    {
        abort_unless(in_array((int) $work_order->company_id, current_company_ids(), true), 404);

        $q      = (string) $r->input('q', '');
        $except = (array) $r->input('except', []); // optional: exclude current task

        $tasks = \Modules\Production\Models\WorkOrderTask::query()
            ->where('work_order_id', $work_order->id)
            ->when($q, fn($qq) => $qq->where('title', 'like', "%{$q}%"))
            ->when($except, fn($qq) => $qq->whereNotIn('id', $except))
            ->orderBy('sequence_index')->orderBy('id')
            ->limit(20)
            ->get();

        // IMPORTANT: Select2 needs 'text'
        $results = $tasks->map(fn($t) => ['id' => $t->id, 'text' => $t->title]);

        return response()->json(['results' => $results, 'pagination' => ['more' => false]]);

    }

    /** DataTable: tasks for a work order */
    public function datatable(Request $r, $workOrderId)
    {
        $workOrder = WorkOrder::findOrFail($workOrderId);
        abort_unless(in_array((int) $workOrder->company_id, current_company_ids(), true), 404);

        $employeeId = optional(optional(auth()->user())->employee)->id ?? 3; // if you map users->employee

        $q = WorkOrderTask::with(['step', 'assignees', 'supervisors', 'checklistItems'])
            ->where('work_order_id', $workOrderId)
            ->orderBy('sequence_index')
            ->orderBy('id');

        return DataTables::of($q)
            ->addIndexColumn()
            ->addColumn('title', fn($t) => e($t->title))
            ->addColumn('step_name', fn($t) => e(optional($t->step)->name ?: '—'))
            ->addColumn('assignees_html', function ($t) {
                if ($t->assignees->isEmpty()) return '—';
                return $t->assignees->map(fn($e) =>
                    '<span class="badge bg-secondary text-white me-1">'.e($e->first_name.' '.$e->last_name).'</span>'
                )->implode(' ');
            })
            ->addColumn('supervisors_html', function ($t) {
                if ($t->supervisors->isEmpty()) return '—';
                return $t->supervisors->map(fn($u) =>
                    '<span class="badge bg-info text-dark me-1">'.e($u->name).'</span>'
                )->implode(' ');
            })
            ->addColumn('status_badge', function ($t) {
                $map = [
                    'pending'     => 'secondary',
                    'in_progress' => 'warning',
                    'paused'      => 'info',
                    'blocked'     => 'dark',
                    'completed'   => 'success',
                    'cancelled'   => 'danger',
                ];
                $c = $map[$t->status] ?? 'secondary';
                return '<span class="badge bg-'.$c.'  text-white">'.e(Str::headline($t->status)).'</span>';
            })
            ->addColumn('est_fmt', fn($t) => $t->estimated_minutes !== null ? number_format($t->estimated_minutes) : '—')
            ->addColumn('act_fmt', fn($t) => number_format((int)$t->actual_minutes))
            ->addColumn('due_fmt', fn($t) => $t->due_at ? $t->due_at->format('d M Y H:i') : '—')
            ->addColumn('progress_html', function ($t) {
                $pct = method_exists($t, 'getProgressPercentAttribute') ? $t->progress_percent : 0;
                return <<<HTML
<div class="progress" style="height: 8px;">
  <div class="progress-bar" role="progressbar" style="width: {$pct}%;" aria-valuenow="{$pct}" aria-valuemin="0" aria-valuemax="100"></div>
</div>
<small class="text-muted">{$pct}%</small>
HTML;
            })
            ->addColumn('actions', function ($t) use ($employeeId) {
                // payload for edit modal
                $payload = [
                    'id'                 => $t->id,
                    'title'              => $t->title,
                    'priority'           => $t->priority,
                    'work_order_step_id'  => $t->work_order_step_id,
                    'step_name'          => optional($t->step)->name,
                    'estimated_minutes'  => $t->estimated_minutes,
                    'due_at_local'       => $t->due_at ? $t->due_at->format('Y-m-d\TH:i') : null,
                    'description'        => $t->description,
                    'assignees'          => $t->assignees->map(fn($e)=> ['id'=>$e->id,'text'=>$e->first_name.' '.$e->last_name])->values(),
                    'supervisors'        => $t->supervisors->map(fn($u)=> ['id'=>$u->id,'text'=>$u->name])->values(),
                    'checklist'          => $t->checklistItems->map(fn($c)=> ['label'=>$c->label])->values(),
                ];
                $json = e(json_encode($payload));

                // Buttons shown by status
                $buttons = [];
                if (in_array($t->status, ['pending','paused'])) {
                    $buttons[] = '<button class="btn btn-sm btn-primary task-start" data-id="'.$t->id.'" data-emp="'.(int)$employeeId.'"><i class="fas fa-play"></i></button>';
                }
                if ($t->status === 'in_progress') {
                    $buttons[] = '<button class="btn btn-sm btn-outline-secondary task-stop" data-id="'.$t->id.'" data-emp="'.(int)$employeeId.'"><i class="fas fa-stop"></i></button>';
                    $buttons[] = '<button class="btn btn-sm btn-success task-complete" data-id="'.$t->id.'" data-emp="'.(int)$employeeId.'"><i class="fas fa-check"></i></button>';
                }
                if ($t->status !== 'completed' && $t->status !== 'cancelled') {
                    $buttons[] = '<button class="btn btn-sm btn-warning edit-task" data-record=\''.$json.'\'><i class="fas fa-edit"></i></button>';
                }
                // Dependencies + Time Logs buttons
                $buttons[] = '<button class="btn btn-sm btn-outline-dark deps-btn" data-task="'.$t->id.'" title="Dependencies"><i class="fas fa-link"></i></button>';
                $buttons[] = '<button class="btn btn-sm btn-outline-dark logs-btn" data-task="'.$t->id.'" title="Time Logs"><i class="fas fa-clock"></i></button>';

                $buttons[] = '<button class="btn btn-sm btn-danger del-task" data-id="'.$t->id.'"><i class="fas fa-trash"></i></button>';

                return '<div class="btn-group btn-group-sm" role="group">'.implode('', $buttons).'</div>';
            })
            ->rawColumns(['assignees_html','supervisors_html','status_badge','progress_html','actions'])
            ->toJson();
    }

    /** Users (not Employees) lookup for the Supervisors field - supervisors need a login. */
    public function usersSelect2(Request $r)
    {
        $q = (string) $r->input('q', '');

        $rows = \App\Models\User::query()
            ->inCompanies(user_company_ids())
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($u) => ['id' => $u->id, 'text' => $u->name]);

        return response()->json(['results' => $rows]);
    }

    /** Create task under a work order */
    public function store(Request $r, $workOrderId)
    {
        $workOrder = WorkOrder::findOrFail($workOrderId);
        abort_unless(in_array((int) $workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate([
            'title'             => 'required|string|max:255',
            'priority'          => 'nullable|in:low,normal,high,urgent',
            'work_order_step_id' => 'nullable|exists:work_order_steps,id',
            'estimated_minutes' => 'nullable|integer|min:0',
            'due_at'            => 'nullable|date',
            'description'       => 'nullable|string',
            'assignees'         => 'array',
            'assignees.*'       => 'integer|exists:employees,id',
            'supervisor_ids'    => 'array',
            'supervisor_ids.*'  => ['integer', user_in_companies_rule(user_company_ids())],
            'checklist'         => 'array',
            'checklist.*'       => 'string|max:255',
        ]);

        return DB::transaction(function () use ($data, $workOrderId) {
            $task = WorkOrderTask::create([
                'work_order_id'      => $workOrderId,
                'work_order_step_id' => $data['work_order_step_id'] ?? null,
                'title'             => $data['title'],
                'priority'          => $data['priority'] ?? 'normal',
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
                'due_at'            => $data['due_at'] ?? null,
                'description'       => $data['description'] ?? null,
                'status'            => 'pending',
                'sequence_index'    => (int) (WorkOrderTask::where('work_order_id',$workOrderId)->max('sequence_index') + 1),
            ]);

            // assignments
            $newAssigneeIds = array_values(array_unique(array_map('intval', $data['assignees'] ?? [])));
            foreach ($newAssigneeIds as $empId) {
                WorkOrderTaskAssignment::create([
                    'work_order_task_id'     => $task->id,
                    'employee_id' => $empId,
                    'role'        => 'worker',
                ]);
            }

            $newSupervisorIds = $this->syncSupervisors($task, $data['supervisor_ids'] ?? []);
            $this->notifyTaskAssigned($task, $newAssigneeIds, $newSupervisorIds);

            // checklist
            if (!empty($data['checklist'])) {
                foreach ($data['checklist'] as $label) {
                    WorkOrderTaskChecklistItem::create(['work_order_task_id' => $task->id, 'label' => $label]);
                }
            }

            $this->audit(
                module: 'production.work_order_tasks',
                action: 'created',
                description: 'Created work order task: ' . $task->title,
                subject: $task,
                meta: ['id' => $task->id, 'work_order_id' => $task->work_order_id],
            );

            $this->mirror->sync($task);

            return response()->json(['success'=>true,'message'=>'Task created','id'=>$task->id]);
        });
    }

    /** Update a task */
    public function update(Request $r, WorkOrderTask $task)
    {
        abort_unless(in_array((int) $task->workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate([
            'title'             => 'required|string|max:255',
            'priority'          => 'nullable|in:low,normal,high,urgent',
            'work_order_step_id' => 'nullable|exists:work_order_steps,id',
            'estimated_minutes' => 'nullable|integer|min:0',
            'due_at'            => 'nullable|date',
            'description'       => 'nullable|string',
            'assignees'         => 'array',
            'assignees.*'       => 'integer|exists:employees,id',
            'supervisor_ids'    => 'array',
            'supervisor_ids.*'  => ['integer', user_in_companies_rule(user_company_ids())],
            'checklist'         => 'array',
            'checklist.*'       => 'string|max:255',
        ]);

        return DB::transaction(function () use ($data, $task) {
            $task->update([
                'title'             => $data['title'],
                'priority'          => $data['priority'] ?? $task->priority,
                'work_order_step_id' => $data['work_order_step_id'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
                'due_at'            => $data['due_at'] ?? null,
                'description'       => $data['description'] ?? null,
            ]);

            // resync assignments
            $beforeAssigneeIds = $task->assignees()->pluck('employees.id')->all();
            WorkOrderTaskAssignment::where('work_order_task_id', $task->id)->delete();
            $afterAssigneeIds = array_values(array_unique(array_map('intval', $data['assignees'] ?? [])));
            foreach ($afterAssigneeIds as $empId) {
                WorkOrderTaskAssignment::create([
                    'work_order_task_id'     => $task->id,
                    'employee_id' => $empId,
                    'role'        => 'worker',
                ]);
            }
            $newAssigneeIds = array_values(array_diff($afterAssigneeIds, $beforeAssigneeIds));

            $newSupervisorIds = $this->syncSupervisors($task, $data['supervisor_ids'] ?? []);
            $this->notifyTaskAssigned($task, $newAssigneeIds, $newSupervisorIds);

            // reset checklist (simple approach)
            WorkOrderTaskChecklistItem::where('work_order_task_id', $task->id)->delete();
            if (!empty($data['checklist'])) {
                foreach ($data['checklist'] as $label) {
                    WorkOrderTaskChecklistItem::create(['work_order_task_id' => $task->id, 'label' => $label]);
                }
            }

            $this->audit(
                module: 'production.work_order_tasks',
                action: 'updated',
                description: 'Updated work order task: ' . $task->title,
                subject: $task,
                meta: ['id' => $task->id],
            );

            $this->mirror->sync($task);

            return response()->json(['success'=>true,'message'=>'Task updated']);
        });
    }

    /** Delete a task */
    public function destroy(Request $r, WorkOrderTask $task)
    {
        abort_unless(in_array((int) $task->workOrder->company_id, current_company_ids(), true), 404);

        $id = $task->id;
        $title = $task->title;
        $task->delete();
        $this->mirror->delete($id);

        $this->audit(
            module: 'production.work_order_tasks',
            action: 'deleted',
            description: 'Deleted work order task: ' . $title,
            subject: null,
            meta: ['id' => $id],
        );

        return response()->json(['success'=>true,'message'=>'Task deleted']);
    }

    /** Start timer on a task for an employee */
    public function start(Request $r, WorkOrderTask $task)
    {
        abort_unless(in_array((int) $task->workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate(['employee_id' => 'required|exists:employees,id']);

        // Close any running timer for this employee on this task
        WorkOrderTaskTimeLog::where('work_order_task_id',$task->id)
            ->where('employee_id',$data['employee_id'])
            ->whereNull('ended_at')
            ->update([
                'ended_at' => now(),
                'minutes'  => DB::raw('TIMESTAMPDIFF(MINUTE, started_at, NOW())'),
            ]);

        WorkOrderTaskTimeLog::create([
            'work_order_task_id'     => $task->id,
            'employee_id' => $data['employee_id'],
            'started_at'  => now(),
        ]);

        if ($task->status === 'pending') {
            $task->update(['status'=>'in_progress', 'started_at'=>now()]);
        }

        $this->audit(
            module: 'production.work_order_tasks',
            action: 'timer_started',
            description: 'Started timer on task: ' . $task->title,
            subject: $task,
            meta: ['id' => $task->id, 'employee_id' => $data['employee_id']],
        );

        $this->mirror->sync($task);

        return response()->json(['success'=>true,'message'=>'Timer started']);
    }

    /** Stop timer and recompute actual minutes */
    public function stop(Request $r, WorkOrderTask $task, WorkOrderLabourCostingService $labourCosting)
    {
        abort_unless(in_array((int) $task->workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate(['employee_id' => 'required|exists:employees,id']);

        $log = WorkOrderTaskTimeLog::where('work_order_task_id',$task->id)
            ->where('employee_id',$data['employee_id'])
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();

        if (!$log) {
            return response()->json(['success'=>false,'message'=>'No running timer'], 422);
        }

        $log->update([
            'ended_at' => now(),
            'minutes'  => $log->started_at->diffInMinutes(now()),
        ]);

        $task->update(['actual_minutes' => $task->timeLogs()->sum('minutes')]);
        $labourCosting->syncTaskLabourCost($task);

        $this->audit(
            module: 'production.work_order_tasks',
            action: 'timer_stopped',
            description: 'Stopped timer on task: ' . $task->title,
            subject: $task,
            meta: ['id' => $task->id, 'employee_id' => $data['employee_id'], 'minutes' => $log->minutes],
        );

        $this->mirror->sync($task);

        return response()->json(['success'=>true,'message'=>'Timer stopped']);
    }

    /** Complete task (requires all required checklist items checked) */
    public function complete(Request $r, WorkOrderTask $task)
    {
        abort_unless(in_array((int) $task->workOrder->company_id, current_company_ids(), true), 404);

        $openRequired = $task->checklistItems()->where('is_required', true)->where('is_checked', false)->count();
        if ($openRequired > 0) {
            return response()->json(['success'=>false,'message'=>'Complete required checklist items first.'], 422);
        }

        $task->update(['status'=>'completed', 'completed_at'=>now()]);
        $this->notifyTaskCompleted($task);

        $this->audit(
            module: 'production.work_order_tasks',
            action: 'completed',
            description: 'Completed work order task: ' . $task->title,
            subject: $task,
            meta: ['id' => $task->id],
        );

        $this->mirror->sync($task);

        return response()->json(['success'=>true,'message'=>'Task completed']);
    }

    /** @return array<int> newly-added user ids */
    protected function syncSupervisors(WorkOrderTask $task, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $before = $task->supervisors()->pluck('users.id')->all();

        $task->supervisors()->sync($userIds);

        return array_values(array_diff($userIds, $before));
    }

    /**
     * Same diff-and-notify-only-new shape as ProjectTaskController -
     * newly-added assignees (Employees, resolved to their own email/
     * linked user_id) + newly-added supervisors, plus all current
     * supervisors when at least one new assignee joined.
     */
    protected function notifyTaskAssigned(WorkOrderTask $task, array $newAssigneeEmployeeIds, array $newSupervisorUserIds): void
    {
        if (!$newAssigneeEmployeeIds && !$newSupervisorUserIds) {
            return;
        }

        $task->loadMissing('workOrder:id,work_order_number', 'supervisors:id,name,email');

        $recipients = [];

        if ($newAssigneeEmployeeIds) {
            $employees = Employee::whereIn('id', $newAssigneeEmployeeIds)->get(['id', 'first_name', 'last_name', 'email', 'user_id']);
            foreach ($employees as $e) {
                $recipients[] = [
                    'email' => $e->email,
                    'name' => trim($e->first_name . ' ' . $e->last_name),
                    'user_id' => $e->user_id,
                    'role' => 'assignee',
                ];
            }
        }

        $supervisorPool = $newAssigneeEmployeeIds ? $task->supervisors : $task->supervisors->whereIn('id', $newSupervisorUserIds);
        foreach ($supervisorPool as $u) {
            $recipients[] = ['email' => $u->email, 'name' => $u->name, 'user_id' => $u->id, 'role' => 'supervisor'];
        }

        TaskNotifier::notifyAssigned($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->title,
            'task_type' => 'work_order_task',
            'parent_label' => $task->workOrder->work_order_number ?? null,
            'due_label' => optional($task->due_at)->format('d M Y H:i'),
            'actor_name' => auth()->user()?->name,
            'view_url' => url('/admin/production/work-orders/' . $task->work_order_id),
            'company' => pdf_company_branding(),
        ]);
    }

    protected function notifyTaskCompleted(WorkOrderTask $task): void
    {
        $task->loadMissing('workOrder:id,work_order_number', 'assignees:id,first_name,last_name,email,user_id', 'supervisors:id,name,email');

        $recipients = [];
        foreach ($task->assignees as $e) {
            $recipients[] = ['email' => $e->email, 'name' => trim($e->first_name . ' ' . $e->last_name), 'user_id' => $e->user_id, 'role' => 'assignee'];
        }
        foreach ($task->supervisors as $u) {
            $recipients[] = ['email' => $u->email, 'name' => $u->name, 'user_id' => $u->id, 'role' => 'supervisor'];
        }

        if (!$recipients) {
            return;
        }

        TaskNotifier::notifyCompleted($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->title,
            'task_type' => 'work_order_task',
            'parent_label' => $task->workOrder->work_order_number ?? null,
            'actor_name' => auth()->user()?->name,
            'view_url' => url('/admin/production/work-orders/' . $task->work_order_id),
            'company' => pdf_company_branding(),
        ]);
    }
}
