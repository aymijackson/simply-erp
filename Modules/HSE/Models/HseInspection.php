<?php

namespace Modules\HSE\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Task;
use Modules\Projects\Models\Project;
use Modules\Production\Models\WorkOrder;

class HseInspection extends Model
{
    protected $table = 'hse_inspections';

    protected $fillable = [
        'company_id',
        'project_id',
        'work_order_id',
        'title',
        'inspection_type',
        'inspected_at',
        'inspector_id',
        'result',
        'status',
        'checklist_type',
        'pass_threshold_percent',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'inspected_at' => 'datetime',
        'pass_threshold_percent' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function items()
    {
        return $this->hasMany(HseInspectionChecklistItem::class, 'hse_inspection_id')->orderBy('sort_order');
    }

    /** Corrective-action Tasks raised against this inspection (taskable_type = self::class). */
    public function tasks()
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    public function getProgressPercentAttribute(): float
    {
        $items = $this->items;

        if ($items->isEmpty()) {
            return 0.0;
        }

        if ($this->checklist_type === 'graded') {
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

    public function getIsPassedAttribute(): bool
    {
        $items = $this->items;

        if ($items->isEmpty()) {
            return false;
        }

        if ($this->checklist_type === 'graded') {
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
