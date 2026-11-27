<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\CustomerSite;

class Boq extends Model
{
    protected $table = 'boqs';

    protected $fillable = [
        'company_id',
        'customer_id',
        'customer_site_id',
        'project_id',
        'boq_no',
        'project_name',
        'boq_date',
        'status',
        'notes',
        'show_cost_breakdown',
        'show_item_segmentation',
        'show_markup_line',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'boq_date' => 'date',
        'show_cost_breakdown' => 'boolean',
        'show_item_segmentation' => 'boolean',
        'show_markup_line' => 'boolean',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function customerSite()
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function project()
    {
        return $this->belongsTo(\Modules\Projects\Models\Project::class, 'project_id');
    }

    public function sections()
    {
        return $this->hasMany(BoqSection::class, 'boq_id')->orderBy('sort_order');
    }

    public function lines()
    {
        return $this->hasMany(BoqLine::class, 'boq_id');
    }
}
