<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerSite extends Model
{
    protected $table = 'customer_sites';

    protected $fillable = [
        'customer_id',
        'location_id',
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

    // named siteLocation (not "location") - that name is already the legacy
    // free-text column, and Eloquent would always resolve $site->location to
    // that raw string, never to this relation, if they shared a name
    public function siteLocation()
    {
        return $this->belongsTo(\App\Models\Location::class, 'location_id');
    }

    public function getLabelAttribute(): string
    {
        // prefer the linked Location (current path); fall back to the legacy
        // free-text columns for sites created before this link existed
        $place = $this->siteLocation
            ? trim(collect([$this->siteLocation->name, $this->siteLocation->city?->name])->filter()->implode(', '))
            : trim(collect([$this->getAttribute('location'), $this->state])->filter()->implode(', '));

        return $this->name ? "{$this->name} — {$place}" : $place;
    }
}
