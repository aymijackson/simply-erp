<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerSite extends Model
{
    protected $table = 'customer_sites';

    protected $fillable = [
        'customer_id',
        'name',
        'location',
        'state',
        'is_default',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function getLabelAttribute(): string
    {
        $place = trim(collect([$this->location, $this->state])->filter()->implode(', '));

        return $this->name ? "{$this->name} — {$place}" : $place;
    }
}
