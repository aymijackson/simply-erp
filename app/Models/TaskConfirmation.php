<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskConfirmation extends Model
{
    protected $table = 'task_confirmations';

    const UPDATED_AT = null;

    protected $fillable = [
        'task_id',
        'action',
        'actor_id',
        'notes',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
