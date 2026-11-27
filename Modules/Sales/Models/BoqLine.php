<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Sales\Models\Concerns\HasResolvedLineImage;

class BoqLine extends Model
{
    use HasResolvedLineImage;

    protected $table = 'boq_lines';

    protected $fillable = [
        'boq_id',
        'section_id',
        'product_variant_id',
        'catalog_item_id',
        'description',
        'uom',
        'qty',
        'unit_price',
        'is_lump_sum',
        'amount',
        'cost_breakdown',
        'cost_breakdown_visible',
        'is_markup_line',
    ];

    protected $casts = [
        'is_lump_sum'            => 'boolean',
        'qty'                    => 'decimal:4',
        'unit_price'             => 'decimal:4',
        'amount'                 => 'decimal:2',
        'cost_breakdown'         => 'array',
        'cost_breakdown_visible' => 'boolean',
        'is_markup_line'         => 'boolean',
    ];

    public function boq()
    {
        return $this->belongsTo(Boq::class, 'boq_id');
    }

    public function section()
    {
        return $this->belongsTo(BoqSection::class, 'section_id');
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
