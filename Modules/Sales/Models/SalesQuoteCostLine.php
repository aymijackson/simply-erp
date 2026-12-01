<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteCostLine extends Model
{
    protected $table = 'sales_quote_cost_lines';

    protected $fillable = [
        'sales_quote_id',
        'sales_quote_cost_type_id',
        'label',
        'amount',
        'sort_order',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function quote()
    {
        return $this->belongsTo(SalesQuote::class, 'sales_quote_id');
    }

    public function costType()
    {
        return $this->belongsTo(SalesQuoteCostType::class, 'sales_quote_cost_type_id');
    }
}
