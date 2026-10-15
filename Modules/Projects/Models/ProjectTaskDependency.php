<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectTaskDependency extends Model
{
    protected $table = 'project_task_dependencies';

    protected $fillable = [
        'project_task_id',
        'depends_on_task_id',
        'notes',
    ];

    /**
     * The dependent task (this dependency belongs to).
     */
    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    /**
     * The predecessor task that must complete first.
     */
    public function dependsOn()
    {
        return $this->belongsTo(ProjectTask::class, 'depends_on_task_id');
    }
}
