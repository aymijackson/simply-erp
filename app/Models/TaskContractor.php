<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskContractor extends Model
{
    protected $table = 'task_contractors';

    protected $fillable = [
        'task_id',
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
        return $this->belongsTo(Task::class, 'task_id');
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
