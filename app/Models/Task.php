<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Document\Models\DocumentLink;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectComponent;

/**
 * ERP-wide task: generalized from Projects' original project_tasks system
 * (still the richest of the two independent task implementations this app
 * had - see commit history around Modules/Production/.../WorkOrderTask for
 * the other, now migrated into this same table).
 *
 * A task's "subject" is one of:
 * - a Project, via the direct project_id/project_component_id columns
 *   (kept exactly as-is so every pre-existing Project-scoped call site
 *   needs no logic changes, only a namespace update);
 * - anything else, via the generic taskable_type/taskable_id polymorphic
 *   pair (a Work Order, a CRM Lead/Opportunity, a Procurement document,
 *   etc.) - mirrors Document\Traits\HasDocuments' linkable_type/id shape;
 * - or nothing at all (a general, standalone task) - project_id and
 *   taskable_type/id all null.
 *
 * Sanctioned exception: a Project Site Visit's auto-created task
 * (ProjectSiteVisitController::store()) sets BOTH project_id and
 * taskable_type/id together - project_id so it surfaces in the Project's
 * own Tasks tab/notifications like any other project task, taskable_type/
 * id so ManagesTaskLifecycle::taskableTypes()'s generic picker can still
 * find it by its ProjectSiteVisit subject. Nothing enforces the "one of
 * three" split above at the DB/model level; this is the one deliberate
 * case that uses two of them at once.
 */
class Task extends Model
{
    use SoftDeletes;

    protected $table = 'tasks';

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'parent_task_id',
        'taskable_type',
        'taskable_id',
        'task_code',
        'task_name',
        'description',
        'status',
        'priority',
        'start_date',
        'due_date',
        'completed_at',
        'estimated_hours',
        'actual_hours',
        'estimated_cost',
        'actual_cost',
        'is_confirmation_required',
        'confirmed_by',
        'confirmed_at',
        'rejection_reason',
        'progress_percent',
        'sort_order',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_date'                => 'date',
        'due_date'                  => 'date',
        'completed_at'               => 'datetime',
        'estimated_hours'            => 'decimal:2',
        'actual_hours'               => 'decimal:2',
        'estimated_cost'             => 'decimal:2',
        'actual_cost'                => 'decimal:2',
        'is_confirmation_required'  => 'boolean',
        'confirmed_at'               => 'datetime',
        'progress_percent'           => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function component()
    {
        return $this->belongsTo(ProjectComponent::class, 'project_component_id');
    }

    /**
     * The generic subject this task is about, when it isn't a Project
     * (a Work Order, a CRM Lead/Opportunity, a Procurement document, etc.).
     */
    public function taskable()
    {
        return $this->morphTo();
    }

    public function parentTask()
    {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    public function children()
    {
        return $this->hasMany(Task::class, 'parent_task_id');
    }

    public function supervisors()
    {
        return $this->belongsToMany(User::class, 'task_supervisors', 'task_id', 'user_id')
            ->withTimestamps();
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function assignees()
    {
        return $this->belongsToMany(User::class, 'task_assignments', 'task_id', 'user_id')
            ->withPivot(['id', 'role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function assignments()
    {
        return $this->hasMany(TaskAssignment::class, 'task_id');
    }

    public function scopeAssignedToUser($query, int $userId)
    {
        return $query->whereHas('assignees', fn ($q) => $q->where('users.id', $userId));
    }

    public function scopeSupervisedByUser($query, int $userId)
    {
        return $query->whereHas('supervisors', fn ($q) => $q->where('users.id', $userId));
    }

    public function contractors()
    {
        return $this->belongsToMany(Contractor::class, 'task_contractors', 'task_id', 'contractor_id')
            ->withPivot(['id', 'role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function contractorAssignments()
    {
        return $this->hasMany(TaskContractor::class, 'task_id');
    }

    /**
     * Dependencies where THIS task is the dependent (i.e. waiting on predecessors).
     */
    public function dependencies()
    {
        return $this->hasMany(TaskDependency::class, 'task_id');
    }

    /**
     * Reverse lookup: tasks that depend on THIS task (this task is their predecessor).
     */
    public function dependents()
    {
        return $this->hasMany(TaskDependency::class, 'depends_on_task_id');
    }

    public function checklists()
    {
        return $this->hasMany(TaskChecklist::class, 'task_id');
    }

    public function blockers()
    {
        return $this->hasMany(TaskBlocker::class, 'task_id');
    }

    public function timeLogs()
    {
        return $this->hasMany(TaskTimeLog::class, 'task_id');
    }

    public function confirmations()
    {
        return $this->hasMany(TaskConfirmation::class, 'task_id')->orderByDesc('created_at');
    }

    public function documentLinks()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }

    /**
     * True if blocked by an incomplete predecessor dependency OR an open blocker.
     */
    public function getIsBlockedAttribute(): bool
    {
        $hasIncompleteDependency = $this->dependencies
            ->contains(fn ($dep) => $dep->dependsOn && $dep->dependsOn->status !== 'completed');

        $hasOpenBlocker = $this->blockers->contains(fn ($b) => $b->status === 'open');

        return $hasIncompleteDependency || $hasOpenBlocker;
    }

    /**
     * True if every required checklist on this task is passed.
     */
    public function getChecklistsPassedAttribute(): bool
    {
        return $this->checklists->where('is_required', true)->every(fn ($c) => $c->is_passed);
    }
}
