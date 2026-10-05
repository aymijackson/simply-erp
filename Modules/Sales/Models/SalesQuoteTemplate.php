<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteTemplate extends Model
{
    protected $table = 'sales_quote_templates';

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'default_vat_rate',
        'default_delivery_installation_amount',
        'default_upfront_percent',
        'default_lead_time',
        'default_other_comments',
    ];

    public function sections()
    {
        return $this->hasMany(SalesQuoteTemplateSection::class, 'template_id')->orderBy('sort_order');
    }

    public function lines()
    {
        return $this->hasMany(SalesQuoteTemplateLine::class, 'template_id');
    }
}
