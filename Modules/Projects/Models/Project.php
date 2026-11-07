<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Modules\CRM\Models\Customer;
use Modules\Document\Traits\HasDocuments;

class Project extends Model
{
    use SoftDeletes;
    use HasDocuments;

    protected $table = 'projects';

    protected $fillable = [
        'company_id',
        'project_code',
        'project_name',
        'client_id',
        'location_id',
        'sales_quote_id',
        'project_manager_id',
        'status',
        'priority',
        'start_date',
        'end_date',
        'budget',
        'actual_cost',
        'description',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_date'  => 'date',
        'end_date'    => 'date',
        'budget'      => 'decimal:2',
        'actual_cost' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Customer::class, 'client_id');
    }

    public function company()
    {
        return $this->belongsTo(\App\Models\Company::class, 'company_id');
    }

    public function salesQuote()
    {
        return $this->belongsTo(\Modules\Sales\Models\SalesQuote::class, 'sales_quote_id');
    }

    public function boqs()
    {
        return $this->hasMany(\Modules\Sales\Models\Boq::class, 'project_id');
    }

    public function location()
    {
        return $this->belongsTo(\App\Models\Location::class, 'location_id');
    }

    public function budgets()
    {
        return $this->hasMany(ProjectBudget::class, 'project_id');
    }

    public function tasks()
    {
        return $this->hasMany(\App\Models\Task::class, 'project_id');
    }

    public function components()
    {
        return $this->hasMany(ProjectComponent::class, 'project_id')->orderBy('sort_order');
    }

    public function costs()
    {
        return $this->hasMany(ProjectCost::class, 'project_id');
    }

    public function milestones()
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id');
    }

    public function invoices()
    {
        return $this->hasMany(ProjectInvoice::class, 'project_id');
    }

    public function timesheets()
    {
        return $this->hasMany(ProjectTimesheet::class, 'project_id');
    }

    /**
     * Quotes raised against this (already-existing) project - distinct from
     * salesQuote()/the implicit reverse relation below, which is the ONE quote
     * that this project was auto-created FROM (Project.sales_quote_id).
     */
    public function quotes()
    {
        return $this->hasMany(\Modules\Sales\Models\SalesQuote::class, 'project_id');
    }

    public function projectManager()
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function members()
    {
        return $this->belongsToMany(User::class, 'project_members', 'project_id', 'user_id')->withTimestamps();
    }

    /** "Collaborating" companies, in addition to the owning company_id. */
    public function companies()
    {
        return $this->belongsToMany(\App\Models\Company::class, 'project_companies', 'project_id', 'company_id')->withTimestamps();
    }

    /**
     * Every company that can see/manage this project: the owning company_id
     * plus whatever is synced to project_companies. store()/update() always
     * sync the pivot to include company_id, so in practice this just reads
     * the pivot - but falling back to [company_id] keeps old rows (synced
     * before this feature existed) correct without a backfill migration.
     */
    public function companyIds(): array
    {
        $ids = $this->companies->pluck('id')->all();

        return array_values(array_unique(array_filter([$this->company_id, ...$ids])));
    }

    public function isVisibleToCurrentUser(): bool
    {
        return (bool) array_intersect($this->companyIds(), current_company_ids());
    }

    /**
     * Matches a project if ANY of its companies (owner or collaborator) is
     * in $companyIds - replaces the old plain whereIn('company_id', ...)
     * everywhere a project needs to be found visible to a set of companies.
     */
    public function scopeVisibleToCompanies($query, array $companyIds)
    {
        return $query->where(function ($q) use ($companyIds) {
            $q->whereIn('company_id', $companyIds)
              ->orWhereHas('companies', fn ($c) => $c->whereIn('companies.id', $companyIds));
        });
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
     * Not in $appends deliberately - computed on read rather than stored,
     * so it never needs an invalidation hook on the several independent
     * places task/milestone progress already gets mutated. Call explicitly
     * where it's needed (list/show pages), not via automatic serialization.
     */
    public function getProgressPercentAttribute(): ?float
    {
        return app(\Modules\Projects\Services\ProjectGanttService::class)->projectProgress($this);
    }
}