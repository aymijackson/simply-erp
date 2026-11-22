<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;

class MeasurementScheduleRow extends Model
{
    protected $table = 'measurement_schedule_rows';

    protected $fillable = [
        'measurement_schedule_id',
        'values',
        'sort_order',
    ];

    protected $casts = [
        'values' => 'array',
    ];

    public function schedule()
    {
        return $this->belongsTo(MeasurementSchedule::class, 'measurement_schedule_id');
    }
}
