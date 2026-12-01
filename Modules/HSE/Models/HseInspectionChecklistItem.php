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
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'is_checked' => 'boolean',
    ];

    public function inspection()
    {
        return $this->belongsTo(HseInspection::class, 'hse_inspection_id');
    }
}
