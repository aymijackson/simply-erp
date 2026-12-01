<?php

namespace Modules\HSE\Models;

use Illuminate\Database\Eloquent\Model;

class HseInspectionChecklistItem extends Model
{
    protected $table = 'hse_inspection_checklist_items';

    protected $fillable = [
        'hse_inspection_id',
        'label',
        'is_checked',
        'weight',
        'max_score',
        'achieved_score',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'is_checked' => 'boolean',
        'weight' => 'decimal:2',
        'max_score' => 'decimal:2',
        'achieved_score' => 'decimal:2',
    ];

    public function inspection()
    {
        return $this->belongsTo(HseInspection::class, 'hse_inspection_id');
    }
}
