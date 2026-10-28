<?php

// app/Models/StockLevel.php
namespace Modules\Inventory\Models;
use Modules\Inventory\Models\Product\ProductVariant;
use App\Models\LocationStore;

use Illuminate\Database\Eloquent\Model;

class StockIssue extends Model
{
    protected $fillable = [
        'issue_no', 'from_store_id', 'bom_header_id', 'sales_delivery_id', 'work_order_id',
        'reference', 'reason', 'issue_date', 'status', 'issue_type', 'supplier_id',
        'requested_by', 'approved_by', 'approved_at', 'posted_by', 'posted_at',
        'project_id', 'project_component_id',
        'recipient_employee_id', 'ack_method', 'ack_signature_path', 'acknowledged_by_user_id', 'acknowledged_at',
    ];

    protected $casts = [
        'issue_date'      => 'date',
        'approved_at'     => 'datetime',
        'posted_at'       => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    public function lines()      
    { 
        return $this->hasMany(StockIssueLine::class, 'stock_issue_id'); 
    }
    
    public function fromStore()  
    { 
        return $this->belongsTo(LocationStore::class,'from_store_id'); 
    }

    public function bomHeader()  
    { 
        return $this->belongsTo(\Modules\Production\Models\BomHeader::class,'bom_header_id');                           
    }

    public function salesDelivery() 
    { 
        return $this->belongsTo(\Modules\Sales\Models\SalesDelivery::class,'sales_delivery_id'); 
    }
    
    public function supplier()
    {
        return $this->belongsTo(\App\Models\Supplier::class,'supplier_id');
    }

    public function project()
    {
        return $this->belongsTo(\Modules\Projects\Models\Project::class, 'project_id');
    }

    public function projectComponent()
    {
        return $this->belongsTo(\Modules\Projects\Models\ProjectComponent::class, 'project_component_id');
    }

    public function requestedBy() { return $this->belongsTo(\App\Models\User::class, 'requested_by'); }
    public function approvedBy()  { return $this->belongsTo(\App\Models\User::class, 'approved_by'); }
    public function postedBy()    { return $this->belongsTo(\App\Models\User::class, 'posted_by'); }

    public function recipient()
    {
        return $this->belongsTo(\Modules\HRM\Models\Employee::class, 'recipient_employee_id');
    }

    public function acknowledgedByUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'acknowledged_by_user_id');
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }
}
