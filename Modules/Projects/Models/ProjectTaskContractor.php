<?php

namespace Modules\Projects\Models;

use App\Models\Contractor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectTaskContractor extends Model
{
    protected $table = 'project_task_contractors';

    protected $fillable = [
        'project_task_id',
        'contractor_id',
        'role',
        'assigned_by',
        'assigned_at',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function contractor()
    {
        return $this->belongsTo(Contractor::class, 'contractor_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
