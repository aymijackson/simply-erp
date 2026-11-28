<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Driver;
use App\Models\Task;
use Modules\CRM\Models\Customer;

class ProjectSiteVisit extends Model
{
    use SoftDeletes;

    protected $table = 'project_site_visits';

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'customer_id',
        'visit_date',
        'purpose',
        'transport_mode',
        'vehicle_id',
        'driver_id',
        'distance_km',
        'cost_amount',
        'cost_notes',
        'status',
        'posted_at',
        'cancellation_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'visit_date'   => 'date',
        'posted_at'    => 'datetime',
        'distance_km'  => 'decimal:2',
        'cost_amount'  => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function component()
    {
        return $this->belongsTo(ProjectComponent::class, 'project_component_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Every Task pointed at this visit - the one auto-created on store()
     * (its assignees ARE "who visited") plus any ad-hoc follow-up task
     * someone creates later against the same visit, for free.
     */
    public function relatedTasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    /** Measurement schedules attached to this visit - a visit can have several (door + window + floor measured on the same trip). */
    public function measurementSchedules()
    {
        return $this->hasMany(MeasurementSchedule::class, 'project_site_visit_id');
    }
}
