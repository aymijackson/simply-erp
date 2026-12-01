<?php

namespace Modules\HSE\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Task;
use Modules\Projects\Models\Project;
use Modules\Production\Models\WorkOrder;

class HseInspection extends Model
{
    protected $table = 'hse_inspections';

    protected $fillable = [
        'company_id',
        'project_id',
        'work_order_id',
        'title',
        'inspection_type',
        'inspected_at',
        'inspector_id',
        'result',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'inspected_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function items()
    {
        return $this->hasMany(HseInspectionChecklistItem::class, 'hse_inspection_id')->orderBy('sort_order');
    }

    /** Corrective-action Tasks raised against this inspection (taskable_type = self::class). */
    public function tasks()
    {
        return $this->morphMany(Task::class, 'taskable');
    }
}
