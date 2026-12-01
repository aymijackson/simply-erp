<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteCostType extends Model
{
    protected $table = 'sales_quote_cost_types';

    protected $fillable = [
        'company_id',
        'name',
        'is_default_included',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_default_included' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
