<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Modules\Production\Models\WorkOrder;

class CuttingList extends Model
{
    protected $table = 'cutting_lists';

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'measurement_schedule_id',
        'title',
        'status',
        'work_order_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function component()
    {
        return $this->belongsTo(ProjectComponent::class, 'project_component_id');
    }

    public function measurementSchedule()
    {
        return $this->belongsTo(MeasurementSchedule::class, 'measurement_schedule_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function items()
    {
        return $this->hasMany(CuttingListItem::class, 'cutting_list_id')->orderBy('sort_order');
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
