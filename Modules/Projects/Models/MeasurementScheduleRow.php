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
        'converted_boq_line_id',
        'converted_quote_line_id',
    ];

    protected $casts = [
        'values' => 'array',
    ];

    public function schedule()
    {
        return $this->belongsTo(MeasurementSchedule::class, 'measurement_schedule_id');
    }

    public function convertedBoqLine()
    {
        return $this->belongsTo(\Modules\Sales\Models\BoqLine::class, 'converted_boq_line_id');
    }

    public function convertedQuoteLine()
    {
        return $this->belongsTo(\Modules\Sales\Models\SalesQuoteLine::class, 'converted_quote_line_id');
    }
}
