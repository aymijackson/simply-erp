<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskNotifier;

/**
 * Shared by Modules\Projects\Http\Controllers\ProjectTaskController (the
 * Project tab's existing, proven CRUD/lifecycle) and App\Http\Controllers\
 * TaskController (the standalone, cross-module Tasks page) so both operate
 * on the same unified Task model with identical authorization, assignee/
 * supervisor syncing, and notification behavior - without duplicating it.
 */
trait ManagesTaskLifecycle
{
    /**
     * Registry of modules a task can be linked to via taskable_type/id,
     * keyed by the short value pickers send. Add an entry here to support
     * another module without touching anything else.
     */
    protected function taskableTypes(): array
    {
        return [
            'work_order' => [
                'class' => \Modules\Production\Models\WorkOrder::class,
                'label' => 'Work Order',
                'search' => ['work_order_number'],
                'display' => fn ($m) => $m->work_order_number,
            ],
            'lead' => [
                'class' => \Modules\CRM\Models\Lead::class,
                'label' => 'CRM Lead',
                'search' => ['lead_name', 'email'],
                'display' => fn ($m) => $m->lead_name,
            ],
            'opportunity' => [
                'class' => \Modules\CRM\Models\Opportunity::class,
                'label' => 'CRM Opportunity',
                'search' => ['title'],
                'display' => fn ($m) => $m->title,
            ],
            'customer' => [
                'class' => \Modules\CRM\Models\Customer::class,
                'label' => 'CRM Customer',
                'search' => ['name'],
                'display' => fn ($m) => $m->name,
            ],
            'purchase_requisition' => [
                'class' => \Modules\Procurement\Models\PurchaseRequisition::class,
                'label' => 'Purchase Requisition',
                'search' => ['requisition_no', 'reference'],
                'display' => fn ($m) => $m->requisition_no,
            ],
            'purchase_order' => [
                'class' => \Modules\Procurement\Models\PurchaseOrder::class,
                'label' => 'Purchase Order',
                'search' => ['po_no', 'reference'],
                'display' => fn ($m) => $m->po_no,
            ],
            'site_visit' => [
                'class' => \Modules\Projects\Models\ProjectSiteVisit::class,
                'label' => 'Project Site Visit',
                'search' => ['purpose'],
                'display' => fn ($m) => 'Site Visit — ' . optional($m->visit_date)->format('d M Y'),
            ],
            'incident' => [
                'class' => \Modules\HSE\Models\HseIncident::class,
                'label' => 'HSE Incident',
                'search' => ['title'],
                'display' => fn ($m) => $m->title,
            ],
            'inspection' => [
                'class' => \Modules\HSE\Models\HseInspection::class,
                'label' => 'HSE Inspection',
                'search' => ['title'],
                'display' => fn ($m) => $m->title,
            ],
        ];
    }

    /**
     * Companies a taskable subject belongs to, for authorization/validation.
     * Opportunity has no company_id of its own - it's scoped through its
     * Customer - every other registered type has a direct column.
     */
    protected function taskableCompanyIds($taskable): array
    {
        if ($taskable instanceof \Modules\CRM\Models\Opportunity) {
            $taskable->loadMissing('customer');

            return $taskable->customer?->company_id ? [$taskable->customer->company_id] : [];
        }

        return $taskable->company_id ? [$taskable->company_id] : [];
    }

    protected function taskableTypeKey(?string $fqcn): ?string
    {
        if (!$fqcn) {
            return null;
        }

        foreach ($this->taskableTypes() as $key => $meta) {
            if ($meta['class'] === $fqcn) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Project-scoped tasks (project_id set) keep the original project-
     * visibility check. Everything else - general tasks, or tasks tied to
     * a non-Project module via taskable_type/id - falls back to plain
     * company membership, since those modules don't have a richer
     * "visible companies" concept the way multi-company Projects do.
     */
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

    /**
     * Visibility clause reused by read-only search endpoints (select2,
     * parent-task lookup, the cross-module datatable) that may be called
     * either narrowed to one project (the Project tab's pickers always
     * pass project_id) or unnarrowed (the standalone Tasks module) - in
     * the latter case this surfaces every task the user could see:
     * project-visible ones plus any non-project task owned by one of
     * their companies.
     */
    protected function scopeVisible($query)
    {
        $visibleIds = visible_project_ids();
        $companyIds = current_company_ids();

        return $query->where(function ($q) use ($visibleIds, $companyIds) {
            $q->where(function ($qq) use ($visibleIds) {
                $qq->whereNotNull('project_id')
                    ->whereHas('project', fn ($p) => $p->visibleToCompanies(current_company_ids()))
                    ->when($visibleIds !== null, fn ($qqq) => $qqq->whereIn('project_id', $visibleIds));
            })->orWhere(function ($qq) use ($companyIds) {
                $qq->whereNull('project_id')->whereIn('company_id', $companyIds);
            });
        });
    }

    protected function taskContextLabel(Task $task): ?string
    {
        if ($task->project_id) {
            return $task->project->project_name ?? null;
        }

        if ($task->taskable_type) {
            $task->loadMissing('taskable');
            $subject = $task->taskable;

            return match (true) {
                $subject instanceof \Modules\Production\Models\WorkOrder => trim('Work Order ' . ($subject->work_order_number ?? '')),
                $subject instanceof \Modules\CRM\Models\Lead => trim('CRM Lead: ' . ($subject->lead_name ?? '')),
                $subject instanceof \Modules\CRM\Models\Opportunity => trim('CRM Opportunity: ' . ($subject->title ?? '')),
                $subject instanceof \Modules\CRM\Models\Customer => trim('Customer: ' . ($subject->name ?? '')),
                $subject instanceof \Modules\Procurement\Models\PurchaseRequisition => trim('Requisition ' . ($subject->requisition_no ?? '')),
                $subject instanceof \Modules\Procurement\Models\PurchaseOrder => trim('Purchase Order ' . ($subject->po_no ?? '')),
                $subject instanceof \Modules\HSE\Models\HseIncident => trim('HSE Incident: ' . ($subject->title ?? '')),
                $subject instanceof \Modules\HSE\Models\HseInspection => trim('HSE Inspection: ' . ($subject->title ?? '')),
                default => class_basename($task->taskable_type),
            };
        }

        return null;
    }

    /**
     * The standalone Tasks page's detail modal works for any task shape
     * (Project-scoped or not - see TaskController's class docblock), so it
     * doubles as the universal "view this exact task" deep link for
     * notification emails and QR codes alike, rather than landing a
     * Project task's link on the Project page with no further context.
     */
    protected function taskViewUrl(Task $task): string
    {
        return url('/admin/tasks?open=' . $task->id);
    }

    /** @return array<int> newly-added user ids (weren't already assigned before this call) */
    protected function syncAssignees(Task $task, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $before = $task->assignees()->pluck('users.id')->all();

        $sync = [];
        foreach ($userIds as $userId) {
            $sync[$userId] = [
                'role' => 'assignee',
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ];
        }

        $task->assignees()->sync($sync);

        return array_values(array_diff($userIds, $before));
    }

    /** @return array<int> newly-added user ids */
    protected function syncSupervisors(Task $task, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $before = $task->supervisors()->pluck('users.id')->all();

        $task->supervisors()->sync($userIds);

        return array_values(array_diff($userIds, $before));
    }

    /**
     * Notifies newly-added assignees + newly-added supervisors that they've
     * been put on a task, and - when at least one new assignee joined -
     * every current supervisor too. A no-op if nothing actually changed.
     */
    protected function notifyTaskAssigned(Task $task, array $newAssigneeIds, array $newSupervisorIds): void
    {
        if (!$newAssigneeIds && !$newSupervisorIds) {
            return;
        }

        $task->loadMissing('project:id,project_name', 'supervisors:id,name,email');

        $recipientIds = $newAssigneeIds;
        if ($newAssigneeIds) {
            $recipientIds = array_unique(array_merge($recipientIds, $task->supervisors->pluck('id')->all()));
        }
        $recipientIds = array_unique(array_merge($recipientIds, $newSupervisorIds));

        $supervisorIds = array_unique(array_merge($newSupervisorIds, $newAssigneeIds ? $task->supervisors->pluck('id')->all() : []));

        $users = User::whereIn('id', $recipientIds)->get(['id', 'name', 'email']);

        $recipients = $users->map(fn ($u) => [
            'email' => $u->email,
            'name' => $u->name,
            'user_id' => $u->id,
            'role' => in_array($u->id, $supervisorIds, true) ? 'supervisor' : 'assignee',
        ])->all();

        TaskNotifier::notifyAssigned($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->task_name,
            'task_type' => $task->project_id ? 'project_task' : 'task',
            'parent_label' => $this->taskContextLabel($task),
            'due_label' => optional($task->due_date)->format('d M Y'),
            'actor_name' => auth()->user()?->name,
            'view_url' => $this->taskViewUrl($task),
            'company' => pdf_company_branding(),
        ]);
    }

    protected function notifyTaskCompleted(Task $task): void
    {
        $task->loadMissing('project:id,project_name', 'assignees:id,name,email', 'supervisors:id,name,email');

        $supervisorIds = $task->supervisors->pluck('id')->all();

        $recipients = $task->assignees->concat($task->supervisors)
            ->unique('id')
            ->map(fn ($u) => [
                'email' => $u->email,
                'name' => $u->name,
                'user_id' => $u->id,
                'role' => in_array($u->id, $supervisorIds, true) ? 'supervisor' : 'assignee',
            ])->all();

        if (!$recipients) {
            return;
        }

        TaskNotifier::notifyCompleted($recipients, [
            'task_id' => $task->id,
            'task_title' => $task->task_name,
            'task_type' => $task->project_id ? 'project_task' : 'task',
            'parent_label' => $this->taskContextLabel($task),
            'actor_name' => auth()->user()?->name,
            'view_url' => $this->taskViewUrl($task),
            'company' => pdf_company_branding(),
        ]);
    }

    protected function generateTaskCode(): string
    {
        $nextId = (Task::max('id') ?? 0) + 1;

        return 'TSK-' . now()->format('Ymd') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
    }

    protected function normalizeProgress(string $status, $progress): float
    {
        $progress = max(0, min(100, (float) $progress));

        if ($status === 'completed') {
            return 100;
        }

        return $progress;
    }
}
