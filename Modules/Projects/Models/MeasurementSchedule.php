<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Modules\Document\Traits\HasDocuments;
use Modules\CRM\Models\Customer;

class MeasurementSchedule extends Model
{
    use SoftDeletes;
    use HasDocuments;

    protected $table = 'measurement_schedules';

    protected $fillable = [
        'company_id',
        'project_id',
        'project_component_id',
        'customer_id',
        'project_site_visit_id',
        'template_type_id',
        'parent_schedule_id',
        'title',
        'drawing_no',
        'client_name',
        'location',
        'version',
        'is_latest',
        'status',
        'visit_date',
        'prepared_by_name',
        'checked_by_name',
        'approved_by_name',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'version'    => 'integer',
        'is_latest'  => 'boolean',
        'visit_date' => 'date',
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

    public function siteVisit()
    {
        return $this->belongsTo(ProjectSiteVisit::class, 'project_site_visit_id');
    }

    public function templateType()
    {
        return $this->belongsTo(MeasurementTemplateType::class, 'template_type_id');
    }

    public function parent()
    {
        return $this->belongsTo(MeasurementSchedule::class, 'parent_schedule_id');
    }

    /**
     * Every version of this schedule (itself plus all siblings sharing the
     * same root), oldest first - not a true Eloquent relation since "the
     * root OR any of its children" isn't expressible as a single FK match.
     */
    public function versions()
    {
        $rootId = $this->rootId();

        return static::query()
            ->where('id', $rootId)
            ->orWhere('parent_schedule_id', $rootId)
            ->orderBy('version')
            ->get();
    }

    public function rows()
    {
        return $this->hasMany(MeasurementScheduleRow::class, 'measurement_schedule_id')->orderBy('sort_order');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function rootId(): int
    {
        return $this->parent_schedule_id ?? $this->id;
    }
}
