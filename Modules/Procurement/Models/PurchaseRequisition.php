<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseRequisition extends Model
{
    use SoftDeletes;

    protected $table = 'proc_purchase_requisitions';

    protected $fillable = [
        'company_id',
        'requisition_no',
        'requisition_date',
        'needed_by_date',
        'department_id',
        'requested_by',
        'approved_by',
        'approved_at',
        'priority',
        'status',
        'reference',
        'notes',
        'subtotal',
        'tax_total',
        'total_amount',
        'fulfillment_type',
        'from_store_id',
        'stock_issue_id',
    ];

    protected $casts = [
        'requisition_date' => 'date',
        'needed_by_date'   => 'date',
        'approved_at'      => 'datetime',
        'subtotal'         => 'decimal:2',
        'tax_total'        => 'decimal:2',
        'total_amount'     => 'decimal:2',
    ];

    public function lines()
    {
        return $this->hasMany(PurchaseRequisitionLine::class, 'purchase_requisition_id');
    }

    public function department()
    {
        return $this->belongsTo(\App\Models\Department::class, 'department_id');
    }

    public function requestedByUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }

    public function approvedByUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function fromStore()
    {
        return $this->belongsTo(\App\Models\LocationStore::class, 'from_store_id');
    }

    public function stockIssue()
    {
        return $this->belongsTo(\Modules\Inventory\Models\StockIssue::class, 'stock_issue_id');
    }
}