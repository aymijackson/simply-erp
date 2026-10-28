<?php

// app/Models/StockLevel.php
namespace Modules\Inventory\Models;
use Modules\Inventory\Models\Product\ProductVariant;
use App\Models\LocationStore;

use Illuminate\Database\Eloquent\Model;

class StockIssueLine extends Model
{
    protected $fillable = ['product_variant_id','qty','unit_cost', 'value', 'expected_return_date', 'returned_at'];

    protected $casts = [
        'expected_return_date' => 'date',
        'returned_at' => 'datetime',
    ];

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class,'product_variant_id');
    }

    public function issue()
    {
        return $this->belongsTo(StockIssue::class, 'stock_issue_id');
    }

    public function isLoan(): bool
    {
        return $this->expected_return_date !== null;
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->isLoan() && !$this->isReturned() && $this->expected_return_date->isPast();
    }
}
