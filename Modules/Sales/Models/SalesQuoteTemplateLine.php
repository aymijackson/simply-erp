<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;

class SalesQuoteTemplateLine extends Model
{
    protected $table = 'sales_quote_template_lines';

    protected $fillable = [
        'template_id',
        'section_id',
        'product_variant_id',
        'catalog_item_id',
        'description',
        'uom',
        'qty',
        'unit_price',
        'discount_percent',
        'tax_code_id',
        'tax_rate',
    ];

    public function template()
    {
        return $this->belongsTo(SalesQuoteTemplate::class, 'template_id');
    }

    public function section()
    {
        return $this->belongsTo(SalesQuoteTemplateSection::class, 'section_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function catalogItem()
    {
        return $this->belongsTo(SalesQuoteCatalogItem::class, 'catalog_item_id');
    }

    public function getDisplayDescriptionAttribute(): string
    {
        return $this->description
            ?: optional($this->catalogItem)->description
            ?: trim(($this->variant?->product?->product_name ?? '').' '.($this->variant?->sku ? '— '.$this->variant->sku : ''))
            ?: '—';
    }
}
