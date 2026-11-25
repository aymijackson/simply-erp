<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectPlanItemDependency extends Model
{
    protected $table = 'project_plan_item_dependencies';

    protected $fillable = [
        'project_plan_item_id',
        'depends_on_item_id',
        'notes',
    ];

    /** The dependent item (this dependency belongs to). */
    public function item()
    {
        return $this->belongsTo(ProjectPlanItem::class, 'project_plan_item_id');
    }

    /** The predecessor item that must complete first. */
    public function dependsOn()
    {
        return $this->belongsTo(ProjectPlanItem::class, 'depends_on_item_id');
    }
}
