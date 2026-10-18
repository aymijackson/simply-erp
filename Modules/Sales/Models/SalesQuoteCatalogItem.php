<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesQuoteCatalogItem extends Model
{
    protected $table = 'sales_quote_catalog_items';

    protected $fillable = [
        'company_id',
        'code',
        'description',
        'default_uom',
        'default_unit_price',
        'image_path',
        'is_active',
    ];

    protected $casts = [
        'default_unit_price' => 'decimal:4',
        'is_active'           => 'boolean',
    ];
}
