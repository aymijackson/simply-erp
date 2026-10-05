<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class BoqSection extends Model
{
    protected $table = 'boq_sections';

    protected $fillable = [
        'boq_id',
        'code',
        'title',
        'note',
        'sort_order',
    ];

    public function boq()
    {
        return $this->belongsTo(Boq::class, 'boq_id');
    }

    public function lines()
    {
        return $this->hasMany(BoqLine::class, 'section_id');
    }
}
