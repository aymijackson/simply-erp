<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteTemplateSection extends Model
{
    protected $table = 'sales_quote_template_sections';

    protected $fillable = [
        'template_id',
        'code',
        'title',
        'sort_order',
    ];

    public function template()
    {
        return $this->belongsTo(SalesQuoteTemplate::class, 'template_id');
    }

    public function lines()
    {
        return $this->hasMany(SalesQuoteTemplateLine::class, 'section_id');
    }
}
