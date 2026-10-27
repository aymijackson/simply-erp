<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Document\Models\DocumentLink;

class ProjectTask extends Model
{
    use SoftDeletes;

    protected $table = 'project_tasks';

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'parent_task_id',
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

    public function parentTask()
    {
        return $this->belongsTo(ProjectTask::class, 'parent_task_id');
    }

    public function children()
    {
        return $this->hasMany(ProjectTask::class, 'parent_task_id');
    }

    public function supervisors()
    {
        return $this->belongsToMany(User::class, 'project_task_supervisors', 'project_task_id', 'user_id')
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
        return $this->belongsToMany(User::class, 'project_task_assignments', 'project_task_id', 'user_id')
            ->withPivot(['id', 'role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function assignments()
    {
        return $this->hasMany(ProjectTaskAssignment::class, 'project_task_id');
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
        return $this->belongsToMany(\App\Models\Contractor::class, 'project_task_contractors', 'project_task_id', 'contractor_id')
            ->withPivot(['id', 'role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function contractorAssignments()
    {
        return $this->hasMany(ProjectTaskContractor::class, 'project_task_id');
    }

    /**
     * Dependencies where THIS task is the dependent (i.e. waiting on predecessors).
     */
    public function dependencies()
    {
        return $this->hasMany(ProjectTaskDependency::class, 'project_task_id');
    }

    /**
     * Reverse lookup: tasks that depend on THIS task (this task is their predecessor).
     */
    public function dependents()
    {
        return $this->hasMany(ProjectTaskDependency::class, 'depends_on_task_id');
    }

    public function checklists()
    {
        return $this->hasMany(ProjectTaskChecklist::class, 'project_task_id');
    }

    public function blockers()
    {
        return $this->hasMany(ProjectTaskBlocker::class, 'project_task_id');
    }

    public function timeLogs()
    {
        return $this->hasMany(ProjectTaskTimeLog::class, 'project_task_id');
    }

    public function confirmations()
    {
        return $this->hasMany(ProjectTaskConfirmation::class, 'project_task_id')->orderByDesc('created_at');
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
