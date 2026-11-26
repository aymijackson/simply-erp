<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Projects\Models\Project;

class Computation extends Model
{
    use SoftDeletes;

    protected $table = 'computations';

    protected $fillable = [
        'company_id',
        'project_id',
        'computation_template_id',
        'title',
        'source_type',
        'source_id',
        'markup_type',
        'markup_value',
        'markup_label',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'markup_value' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function template()
    {
        return $this->belongsTo(ComputationTemplate::class, 'computation_template_id');
    }

    public function lines()
    {
        return $this->hasMany(ComputationLine::class, 'computation_id')->orderBy('sort_order');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Sum of every line's computed line_total. */
    public function subtotal(): float
    {
        return (float) $this->lines->sum('line_total');
    }

    /** The grand-total markup - a % of the subtotal, or a flat amount. */
    public function markupAmount(): float
    {
        $subtotal = $this->subtotal();

        return $this->markup_type === 'fixed'
            ? round((float) $this->markup_value, 2)
            : round($subtotal * (float) $this->markup_value / 100, 2);
    }

    public function grandTotal(): float
    {
        return round($this->subtotal() + $this->markupAmount(), 2);
    }
}
