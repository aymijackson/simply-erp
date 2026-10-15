<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectTaskChecklist extends Model
{
    protected $table = 'project_task_checklists';

    protected $fillable = [
        'project_task_id',
        'name',
        'type',
        'pass_threshold_percent',
        'is_required',
        'created_by',
    ];

    protected $casts = [
        'pass_threshold_percent' => 'decimal:2',
        'is_required'            => 'boolean',
    ];

    public function task()
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function items()
    {
        return $this->hasMany(ProjectTaskChecklistItem::class, 'project_task_checklist_id')->orderBy('sort_order');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Completion/score percentage, computed per checklist type.
     * Plain: checked_count / total * 100. Graded: weighted score of scored items.
     */
    public function getProgressPercentAttribute(): float
    {
        $items = $this->items;

        if ($items->isEmpty()) {
            return 0.0;
        }

        if ($this->type === 'graded') {
            $totalWeightMax = $items->sum(fn ($i) => (float) $i->weight * (float) ($i->max_score ?? 100));
            if ($totalWeightMax <= 0) {
                return 0.0;
            }
            $totalWeightedAchieved = $items->sum(fn ($i) => (float) $i->weight * (float) ($i->achieved_score ?? 0));

            return round(($totalWeightedAchieved / $totalWeightMax) * 100, 2);
        }

        $total = $items->count();
        $checked = $items->where('is_checked', true)->count();

        return $total > 0 ? round(($checked / $total) * 100, 2) : 0.0;
    }

    /**
     * Whether the checklist is fully resolved and (for graded) meets its pass threshold.
     */
    public function getIsPassedAttribute(): bool
    {
        $items = $this->items;

        if ($items->isEmpty()) {
            return false;
        }

        if ($this->type === 'graded') {
            $allScored = $items->every(fn ($i) => $i->achieved_score !== null);
            if (!$allScored) {
                return false;
            }

            $threshold = $this->pass_threshold_percent !== null ? (float) $this->pass_threshold_percent : 0.0;

            return $this->progress_percent >= $threshold;
        }

        return $items->every(fn ($i) => (bool) $i->is_checked);
    }
}
