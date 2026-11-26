<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Company;
use App\Models\User;

class MeasurementTemplateType extends Model
{
    use SoftDeletes;

    protected $table = 'measurement_template_types';

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'columns',
        'default_uom',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'columns'   => 'array',
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function schedules()
    {
        return $this->hasMany(MeasurementSchedule::class, 'template_type_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
