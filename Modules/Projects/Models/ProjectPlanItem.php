<?php

namespace Modules\Projects\Models;

use App\Models\Task;
use Illuminate\Database\Eloquent\Model;

class ProjectPlanItem extends Model
{
    protected $table = 'project_plan_items';

    protected $fillable = [
        'project_plan_id',
        'project_component_id',
        'parent_item_id',
        'title',
        'description',
        'is_milestone',
        'estimated_hours',
        'estimated_cost',
        'planned_start_date',
        'planned_end_date',
        'sort_order',
        'converted_task_id',
        'converted_milestone_id',
    ];

    protected $casts = [
        'is_milestone'        => 'boolean',
        'estimated_hours'     => 'decimal:2',
        'estimated_cost'      => 'decimal:2',
        'planned_start_date'  => 'date',
        'planned_end_date'    => 'date',
    ];

    public function plan()
    {
        return $this->belongsTo(ProjectPlan::class, 'project_plan_id');
    }

    public function component()
    {
        return $this->belongsTo(ProjectComponent::class, 'project_component_id');
    }

    public function parent()
    {
        return $this->belongsTo(ProjectPlanItem::class, 'parent_item_id');
    }

    public function children()
    {
        return $this->hasMany(ProjectPlanItem::class, 'parent_item_id')->orderBy('sort_order');
    }

    public function dependencies()
    {
        return $this->hasMany(ProjectPlanItemDependency::class, 'project_plan_item_id');
    }

    public function dependents()
    {
        return $this->hasMany(ProjectPlanItemDependency::class, 'depends_on_item_id');
    }

    public function convertedTask()
    {
        return $this->belongsTo(Task::class, 'converted_task_id');
    }

    public function convertedMilestone()
    {
        return $this->belongsTo(ProjectMilestone::class, 'converted_milestone_id');
    }
}
