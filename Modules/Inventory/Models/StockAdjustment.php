<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Product\ProductVariant;
use App\Models\LocationStore;
use App\Models\User;

class StockAdjustment extends Model
{
    protected $fillable = [
        'product_variant_id',
        'location_store_id',
        'qty_before',
        'qty_delta',
        'qty_after',
        'unit_cost',
        'reason',
        'notes',
        'adjusted_by',
        'adjusted_at',
    ];

    protected $casts = [
        'qty_before'   => 'decimal:4',
        'qty_delta'    => 'decimal:4',
        'qty_after'    => 'decimal:4',
        'unit_cost'    => 'decimal:4',
        'adjusted_at'  => 'datetime',
    ];

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function store()
    {
        return $this->belongsTo(LocationStore::class, 'location_store_id');
    }

    public function adjustedBy()
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    public function transaction()
    {
        return $this->morphOne(StockTransaction::class, 'txable');
    }
}
