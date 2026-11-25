<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectPlan extends Model
{
    use SoftDeletes;

    protected $table = 'project_plans';

    public const TERMINAL_STATUSES = ['converted', 'cancelled'];

    /**
     * draft -> approved -> converted, with an approved -> draft "reopen"
     * off-ramp for fixing mistakes before conversion, and cancel from
     * either non-terminal state. See ProjectRequirement for the precedent
     * this mirrors.
     */
    private const TRANSITIONS = [
        'draft'     => ['approved', 'cancelled'],
        'approved'  => ['draft', 'converted', 'cancelled'],
        'converted' => [],
        'cancelled' => [],
    ];

    protected $fillable = [
        'company_id',
        'project_id',
        'title',
        'status',
        'version',
        'notes',
        'approved_by',
        'approved_at',
        'converted_by',
        'converted_at',
        'cancellation_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'version'      => 'integer',
        'approved_at'  => 'datetime',
        'converted_at' => 'datetime',
    ];

    public function canTransitionTo(string $target): bool
    {
        return in_array($target, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function items()
    {
        return $this->hasMany(ProjectPlanItem::class, 'project_plan_id')->orderBy('sort_order');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function convertedBy()
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function totalEstimatedCost(): float
    {
        return (float) $this->items->sum('estimated_cost');
    }

    public function totalEstimatedHours(): float
    {
        return (float) $this->items->sum('estimated_hours');
    }
}
