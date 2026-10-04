<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteSection extends Model
{
    protected $table = 'sales_quote_sections';

    protected $fillable = [
        'sales_quote_id',
        'code',
        'title',
        'sort_order',
    ];

    public function quote()
    {
        return $this->belongsTo(SalesQuote::class, 'sales_quote_id');
    }

    public function lines()
    {
        return $this->hasMany(SalesQuoteLine::class, 'section_id');
    }
}
