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

    /**
     * Each line's markup share, keyed by the line's own id - the exact same
     * proportional-split-with-last-line-absorbs-the-remainder algorithm
     * ComputationController::push() uses to fold markup into every pushed
     * line's price, so a preview here never drifts from what actually gets
     * pushed. Weighted by each line's share of the subtotal (split evenly
     * if the subtotal is zero).
     *
     * @return array<int, float> line id => markup share
     */
    public function markupShares(): array
    {
        $lines = $this->lines;
        $lineCount = $lines->count();
        if ($lineCount === 0) {
            return [];
        }

        $subtotal = $this->subtotal();
        $markupAmount = $this->markupAmount();
        $allocated = 0.0;
        $shares = [];

        foreach ($lines as $i => $line) {
            if ($i === $lineCount - 1) {
                $share = round($markupAmount - $allocated, 2);
            } else {
                $ratio = $subtotal > 0 ? ((float) $line->line_total / $subtotal) : (1 / $lineCount);
                $share = round($markupAmount * $ratio, 2);
            }
            $allocated += $share;
            $shares[$line->id] = $share;
        }

        return $shares;
    }
}
