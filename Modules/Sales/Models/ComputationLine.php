<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;

class ComputationLine extends Model
{
    protected $table = 'computation_lines';

    protected $fillable = [
        'computation_id',
        'product_variant_id',
        'catalog_item_id',
        'description',
        'uom',
        'qty',
        'unit_price',
        'elements',
        'computed_unit_price',
        'line_total',
        'sort_order',
        'source_line_type',
        'source_line_id',
    ];

    protected $casts = [
        'qty'                 => 'decimal:4',
        'unit_price'          => 'decimal:4',
        'computed_unit_price' => 'decimal:4',
        'line_total'          => 'decimal:2',
        'elements'            => 'array',
    ];

    public function computation()
    {
        return $this->belongsTo(Computation::class, 'computation_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function catalogItem()
    {
        return $this->belongsTo(SalesQuoteCatalogItem::class, 'catalog_item_id');
    }

    /**
     * The confirmed build-up formula: every applicable percent element is
     * computed against the BASE unit price independently (not cascading),
     * every applicable fixed element is a flat per-unit add-on - both are
     * summed together with the base price. Never trust a client-posted
     * computed_amount/computed_unit_price/line_total - this is always
     * recomputed server-side before save.
     */
    public function recompute(): void
    {
        $unitPrice = (float) $this->unit_price;
        $elements = $this->elements ?? [];

        $addOn = 0.0;
        foreach ($elements as &$el) {
            if (empty($el['is_applicable'])) {
                $el['computed_amount'] = 0;
                continue;
            }

            $value = (float) ($el['value'] ?? 0);
            $amount = $el['type'] === 'fixed' ? $value : round($unitPrice * $value / 100, 4);
            $el['computed_amount'] = $amount;
            $addOn += $amount;
        }
        unset($el);

        $this->elements = $elements;
        $this->computed_unit_price = round($unitPrice + $addOn, 4);
        $this->line_total = round($this->computed_unit_price * (float) $this->qty, 2);
    }
}
