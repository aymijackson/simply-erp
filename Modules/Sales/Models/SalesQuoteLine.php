<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Sales\Models\Concerns\HasResolvedLineImage;

class SalesQuoteLine extends Model
{
    use HasResolvedLineImage;

    protected $table = 'sales_quote_lines';

    protected $fillable = [
        'sales_quote_id',
        'section_id',
        'product_variant_id',
        'catalog_item_id',
        'description',
        'uom',
        'qty',
        'unit_price',
        'discount_percent',
        'discount_amount',
        'tax_code_id',
        'tax_rate',
        'tax_amount',
        'line_total',
        'image_path',
        'cost_breakdown',
        'cost_breakdown_visible',
        'is_markup_line',
    ];

    protected $casts = [
        'qty'              => 'decimal:4',
        'unit_price'       => 'decimal:4',
        'discount_percent' => 'decimal:4',
        'discount_amount'  => 'decimal:2',
        'tax_rate'         => 'decimal:4',
        'tax_amount'       => 'decimal:2',
        'line_total'       => 'decimal:2',
        'cost_breakdown'         => 'array',
        'cost_breakdown_visible' => 'boolean',
        'is_markup_line'         => 'boolean',
    ];

    public function quote()
    {
        return $this->belongsTo(SalesQuote::class, 'sales_quote_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function taxCode()
    {
        return $this->belongsTo(\Modules\Finance\Models\Tax\TaxCode::class, 'tax_code_id');
    }

    public function section()
    {
        return $this->belongsTo(SalesQuoteSection::class, 'section_id');
    }

    public function catalogItem()
    {
        return $this->belongsTo(SalesQuoteCatalogItem::class, 'catalog_item_id');
    }

    /**
     * What to show as the line's item label - the variant/product name
     * when it's an Inventory-linked line, the catalog item's description
     * when it's catalog-sourced, or just its own typed description for a
     * fully freeform line.
     */
    public function getDisplayDescriptionAttribute(): string
    {
        return $this->description
            ?: optional($this->catalogItem)->description
            ?: trim(($this->variant?->product?->product_name ?? '').' '.($this->variant?->sku ? '— '.$this->variant->sku : ''))
            ?: '—';
    }
}
