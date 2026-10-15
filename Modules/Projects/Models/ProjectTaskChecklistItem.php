<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectTaskChecklistItem extends Model
{
    protected $table = 'project_task_checklist_items';

    protected $fillable = [
        'project_task_checklist_id',
        'label',
        'weight',
        'max_score',
        'achieved_score',
        'is_checked',
        'notes',
        'checked_by',
        'checked_at',
        'sort_order',
    ];

    protected $casts = [
        'weight'         => 'decimal:2',
        'max_score'      => 'decimal:2',
        'achieved_score' => 'decimal:2',
        'is_checked'     => 'boolean',
        'checked_at'     => 'datetime',
    ];

    public function checklist()
    {
        return $this->belongsTo(ProjectTaskChecklist::class, 'project_task_checklist_id');
    }

    public function checkedBy()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
