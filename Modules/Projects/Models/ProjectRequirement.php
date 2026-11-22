<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Modules\Document\Traits\HasDocuments;

class ProjectRequirement extends Model
{
    use SoftDeletes;
    use HasDocuments;

    protected $table = 'project_requirements';

    public const TERMINAL_STATUSES = ['rejected', 'cancelled'];

    /**
     * draft -> approved -> confirmed -> implemented, with reject/cancel
     * off-ramps and a "changed" state re-entering approved/confirmed - see
     * ProjectRequirementController::update() for the auto-"changed" trigger.
     */
    private const TRANSITIONS = [
        'draft'       => ['approved', 'rejected', 'cancelled'],
        'approved'    => ['confirmed', 'rejected', 'cancelled'],
        'confirmed'   => ['implemented', 'cancelled'],
        'implemented' => ['cancelled'],
        'changed'     => ['approved', 'confirmed', 'rejected', 'cancelled'],
        'rejected'    => [],
        'cancelled'   => [],
    ];

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'title',
        'description',
        'category',
        'priority',
        'status',
        'version',
        'requested_by',
        'status_changed_at',
        'confirmed_at',
        'confirmed_by',
        'implemented_at',
        'implemented_by',
        'rejection_reason',
        'cancellation_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'version'           => 'integer',
        'status_changed_at' => 'datetime',
        'confirmed_at'      => 'datetime',
        'implemented_at'    => 'datetime',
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

    public function component()
    {
        return $this->belongsTo(ProjectComponent::class, 'project_component_id');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function implementedBy()
    {
        return $this->belongsTo(User::class, 'implemented_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
