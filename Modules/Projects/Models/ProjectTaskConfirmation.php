<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectTaskConfirmation extends Model
{
    protected $table = 'project_task_confirmations';

    const UPDATED_AT = null;

    protected $fillable = [
        'project_task_id',
        'action',
        'actor_id',
        'notes',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
