<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CRM\Models\Customer;

class SalesQuote extends Model
{
    use SoftDeletes;

    protected $table = 'sales_quotes';

    protected $fillable = [
        'company_id',
        'customer_id',
        'customer_site_id',
        'project_id',
        'site_location',
        'site_state',
        'quote_no',
        'quote_date',
        'valid_until',
        'currency_code',
        'reference',
        'notes',
        'show_cost_breakdown',
        'show_item_segmentation',
        'show_markup_line',
        'subtotal',
        'tax_total',
        'vat_rate',
        'delivery_installation_amount',
        'upfront_percent',
        'lead_time',
        'other_comments',
        'discount_total',
        'total_amount',
        'status',
        'sent_at',
        'sent_by',
        'won_at',
        'won_by',
        'rejected_at',
        'rejected_by',
        'expired_at',
        'reviewed_at',
        'reviewed_by',
        'review_comments',
        'converted_at',
        'converted_by',
        'sales_order_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'quote_date'   => 'date',
        'valid_until'  => 'date',
        'sent_at'      => 'datetime',
        'won_at'       => 'datetime',
        'rejected_at'  => 'datetime',
        'expired_at'   => 'datetime',
        'reviewed_at'  => 'datetime',
        'converted_at' => 'datetime',
        'subtotal'       => 'decimal:2',
        'tax_total'      => 'decimal:2',
        'discount_total' => 'decimal:2',
        'total_amount'   => 'decimal:2',
        'show_cost_breakdown'    => 'boolean',
        'show_item_segmentation' => 'boolean',
        'show_markup_line'       => 'boolean',
        'vat_rate'                      => 'decimal:2',
        'delivery_installation_amount'  => 'decimal:2',
        'upfront_percent'               => 'decimal:2',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function customerSite()
    {
        return $this->belongsTo(\Modules\CRM\Models\CustomerSite::class, 'customer_site_id');
    }

    public function lines()
    {
        return $this->hasMany(SalesQuoteLine::class, 'sales_quote_id');
    }

    public function sections()
    {
        return $this->hasMany(SalesQuoteSection::class, 'sales_quote_id')->orderBy('sort_order');
    }

    public function costLines()
    {
        return $this->hasMany(SalesQuoteCostLine::class, 'sales_quote_id')->orderBy('sort_order');
    }

    /**
     * The project this quote auto-created (reverse link via Project.sales_quote_id) -
     * NOT the project this quote was raised against (see linkedProject() for that).
     */
    public function project()
    {
        return $this->hasOne(\Modules\Projects\Models\Project::class, 'sales_quote_id');
    }

    /**
     * The existing project this quote was raised against (forward FK,
     * sales_quotes.project_id) - mirrors Boq::project() exactly. Named
     * differently from project() above to avoid colliding with that
     * already-established reverse relation.
     */
    public function linkedProject()
    {
        return $this->belongsTo(\Modules\Projects\Models\Project::class, 'project_id');
    }

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(\App\Models\User::class, 'reviewed_by');
    }
}
