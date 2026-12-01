<?php

namespace Modules\HSE\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Task;
use Modules\Projects\Models\Project;
use Modules\Production\Models\WorkOrder;

class HseIncident extends Model
{
    protected $table = 'hse_incidents';

    protected $fillable = [
        'company_id',
        'project_id',
        'work_order_id',
        'title',
        'incident_type',
        'severity',
        'occurred_at',
        'location',
        'description',
        'immediate_action_taken',
        'status',
        'reported_by',
        'closed_by',
        'closed_at',
        'closing_summary',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'closed_at'   => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Corrective-action Tasks raised against this incident (taskable_type = self::class). */
    public function tasks()
    {
        return $this->morphMany(Task::class, 'taskable');
    }
}
