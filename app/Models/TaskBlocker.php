<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskBlocker extends Model
{
    protected $table = 'task_blockers';

    protected $fillable = [
        'task_id',
        'category',
        'reason',
        'severity',
        'status',
        'reported_by',
        'reported_at',
        'resolved_by',
        'resolved_at',
        'resolution_notes',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function reportedBy()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolvedBy()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
