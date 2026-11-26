<?php

namespace Modules\Sales\Models;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ComputationTemplate extends Model
{
    use SoftDeletes;

    protected $table = 'computation_templates';

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'elements',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'elements'  => 'array',
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function computations()
    {
        return $this->hasMany(Computation::class, 'computation_template_id');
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
