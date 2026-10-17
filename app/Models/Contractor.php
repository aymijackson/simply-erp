<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Projects\Models\ProjectCost;
use Modules\Projects\Models\ProjectTask;

class Contractor extends Model
{
    protected $fillable = [
        'company_id', 'type', 'name', 'contact_name', 'email', 'phone',
        'registration_no', 'trade', 'status', 'notes', 'created_by', 'updated_by',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function employees()
    {
        return $this->hasMany(\Modules\HRM\Models\Employee::class, 'contractor_id');
    }

    public function tasks()
    {
        return $this->belongsToMany(ProjectTask::class, 'project_task_contractors', 'contractor_id', 'project_task_id')
            ->withPivot(['id', 'role', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function costs()
    {
        return $this->hasMany(ProjectCost::class, 'contractor_id');
    }
}
