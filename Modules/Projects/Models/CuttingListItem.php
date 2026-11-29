<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Production\Models\BomItem;

class CuttingListItem extends Model
{
    protected $table = 'cutting_list_items';

    protected $fillable = [
        'cutting_list_id',
        'product_variant_id',
        'part_name',
        'length_mm',
        'width_mm',
        'thickness_mm',
        'qty',
        'edge_banding',
        'grain_direction',
        'notes',
        'sort_order',
        'bom_item_id',
    ];

    protected $casts = [
        'length_mm'    => 'decimal:2',
        'width_mm'     => 'decimal:2',
        'thickness_mm' => 'decimal:2',
        'qty'          => 'decimal:2',
    ];

    public function cuttingList()
    {
        return $this->belongsTo(CuttingList::class, 'cutting_list_id');
    }

    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function bomItem()
    {
        return $this->belongsTo(BomItem::class, 'bom_item_id');
    }
}
