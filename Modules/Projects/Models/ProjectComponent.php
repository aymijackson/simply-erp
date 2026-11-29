<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectComponent extends Model
{
    use SoftDeletes;

    protected $table = 'project_components';

    protected $fillable = [
        'company_id',
        'project_id',
        'parent_component_id',
        'name',
        'code',
        'description',
        'status',
        'estimated_cost',
        'actual_cost',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'estimated_cost' => 'decimal:2',
        'actual_cost'    => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function parent()
    {
        return $this->belongsTo(ProjectComponent::class, 'parent_component_id');
    }

    public function children()
    {
        return $this->hasMany(ProjectComponent::class, 'parent_component_id');
    }

    /**
     * "First Floor > Kitchen" - used by select2() and other component
     * pickers so the hierarchy is visible without a tree widget.
     */
    public function fullPath(): string
    {
        $names = [$this->name];
        $node = $this;
        while ($node->parent_component_id && ($node = $node->parent)) {
            $names[] = $node->name;
        }

        return implode(' > ', array_reverse($names));
    }

    public function tasks()
    {
        return $this->hasMany(\App\Models\Task::class, 'project_component_id');
    }

    public function costs()
    {
        return $this->hasMany(ProjectCost::class, 'project_component_id');
    }

    public function budgetLines()
    {
        return $this->hasMany(ProjectBudgetLine::class, 'project_component_id');
    }

    public function cuttingLists()
    {
        return $this->hasMany(CuttingList::class, 'project_component_id');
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
