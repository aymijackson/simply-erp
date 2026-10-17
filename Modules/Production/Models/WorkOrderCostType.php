<?php

namespace Modules\Production\Models;
use Modules\Inventory\Models\Product\Unit;

use Illuminate\Database\Eloquent\Model;

class WorkOrderCostType extends Model
{
    protected $table = 'work_order_cost_types';
    protected $fillable = ['code','name','category','default_unit_id','is_active'];

    public function unit() { return $this->belongsTo(Unit::class, 'default_unit_id'); }
}
