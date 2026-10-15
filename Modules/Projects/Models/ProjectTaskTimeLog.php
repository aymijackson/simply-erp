<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectTaskTimeLog extends Model
{
    protected $table = 'project_task_time_logs';

    protected $fillable = [
        'project_task_id',
        'user_id',
        'started_at',
        'ended_at',
        'minutes',
        'note',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at'   => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
