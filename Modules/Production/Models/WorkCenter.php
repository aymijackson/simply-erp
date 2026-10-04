<?php

namespace Modules\Production\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkCenter extends Model
{
    protected $fillable = [
        'company_id',
        'code',
        'name',
        'description',
        'default_labor_rate',
        'default_machine_rate',
        'is_active',
    ];

    protected $casts = [
        'default_labor_rate'   => 'decimal:2',
        'default_machine_rate' => 'decimal:2',
        'is_active'             => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class);
    }
}
