<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Model;

class DepartmentBudget extends Model
{
    protected $table = 'proc_department_budgets';

    protected $fillable = [
        'company_id',
        'department_id',
        'fiscal_year',
        'amount',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'amount'      => 'decimal:2',
    ];

    public function department()
    {
        return $this->belongsTo(\App\Models\Department::class, 'department_id');
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
