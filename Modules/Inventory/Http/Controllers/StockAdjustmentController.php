<?php

namespace Modules\Inventory\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LocationStore;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Inventory\Models\StockAdjustment;
use Modules\Inventory\Models\StockTransaction;
use Modules\Inventory\Services\StockService;
use Yajra\DataTables\Facades\DataTables;

class StockAdjustmentController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:inventory.stock.adjustments.view')
            ->only(['index', 'datatable', 'create', 'fetchVariants']);
        $this->middleware('permission:inventory.stock.adjustments.create')->only(['store']);
    }

    public function index()
    {
        return view('inventory.stock.adjustments.index');
    }

    public function datatable(Request $request)
    {
        $q = StockAdjustment::query()
            ->with(['variant.product', 'store', 'adjustedBy'])
            ->orderByDesc('id');

        return DataTables::of($q)
            ->addColumn('variant', fn ($r) => ($r->variant?->product?->product_name ?? 'Item') . ' - ' . ($r->variant?->sku ?? '#'.$r->product_variant_id))
            ->addColumn('store', fn ($r) => $r->store?->name ?? '-')
            ->addColumn('adjusted_by_name', fn ($r) => $r->adjustedBy?->name ?? '-')
            ->addColumn('adjusted_at_fmt', fn ($r) => optional($r->adjusted_at)->format('d-m-Y H:i'))
            ->make(true);
    }

    public function create()
    {
        return view('inventory.stock.adjustments.create');
    }

    /**
     * A stock adjustment is a single, immediate correction (found/missing/
     * damaged stock) - not a draft/approve/post workflow like entries or
     * issues, since the whole point is reconciling the system to what's
     * physically true right now. It writes one stock_adjustments row (for
     * the audit trail: who, why, before/after) and one stock_transactions
     * row (tx_type=ADJUST, signed qty) atomically.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'location_store_id'  => ['required', 'integer', 'exists:location_stores,id'],
            'qty_delta'          => ['required', 'numeric', 'not_in:0'],
            'reason'             => ['required', 'string', 'max:255'],
            'notes'              => ['nullable', 'string'],
        ]);

        $adjustment = DB::transaction(function () use ($data) {
            $qtyBefore = (float) (DB::table('v_stock_levels')
                ->where('product_variant_id', $data['product_variant_id'])
                ->where('location_store_id', $data['location_store_id'])
                ->lockForUpdate()
                ->value('qty_on_hand') ?? 0);

            $qtyDelta = (float) $data['qty_delta'];
            $qtyAfter = $qtyBefore + $qtyDelta;

            if ($qtyAfter < 0) {
                throw ValidationException::withMessages([
                    'qty_delta' => "This adjustment would take on-hand quantity negative (have {$qtyBefore}, adjusting by {$qtyDelta}).",
                ]);
            }

            // Value the adjustment at the current weighted-average cost, so
            // it doesn't distort v_stock_levels' running value_on_hand.
            $unitCost = null;
            if ($qtyBefore > 0) {
                $level = DB::table('v_stock_levels')
                    ->where('product_variant_id', $data['product_variant_id'])
                    ->where('location_store_id', $data['location_store_id'])
                    ->first();
                $unitCost = $level && (float) $level->qty_on_hand > 0
                    ? round((float) $level->value_on_hand / (float) $level->qty_on_hand, 4)
                    : null;
            }
            if ($unitCost === null) {
                $unitCost = (float) (ProductVariant::whereKey($data['product_variant_id'])->value('price') ?? 0);
            }

            $adj = StockAdjustment::create([
                'product_variant_id' => $data['product_variant_id'],
                'location_store_id'  => $data['location_store_id'],
                'qty_before'         => $qtyBefore,
                'qty_delta'          => $qtyDelta,
                'qty_after'          => $qtyAfter,
                'unit_cost'          => $unitCost,
                'reason'             => $data['reason'],
                'notes'              => $data['notes'] ?? null,
                'adjusted_by'        => auth()->id(),
                'adjusted_at'        => now(),
            ]);

            $tx = StockTransaction::create([
                'product_variant_id' => $data['product_variant_id'],
                'location_store_id'  => $data['location_store_id'],
                'tx_type'            => 'ADJUST',
                'qty'                => $qtyDelta,
                'unit_cost'          => $unitCost,
                'txable_type'        => StockAdjustment::class,
                'txable_id'          => $adj->id,
                'tx_date'            => now(),
            ]);

            StockService::recalculateVariantOnHand((int) $data['product_variant_id']);

            return $adj;
        });

        $this->audit(
            action: 'created',
            description: 'Stock adjustment: ' . $adjustment->qty_delta . ' units (' . $adjustment->reason . ')',
            subject: $adjustment,
            meta: [
                'product_variant_id' => $adjustment->product_variant_id,
                'location_store_id'  => $adjustment->location_store_id,
                'qty_before'         => (float) $adjustment->qty_before,
                'qty_delta'          => (float) $adjustment->qty_delta,
                'qty_after'          => (float) $adjustment->qty_after,
                'unit_cost'          => (float) $adjustment->unit_cost,
                'reason'             => $adjustment->reason,
            ]
        );

        return response()->json([
            'message'    => 'Stock adjustment recorded.',
            'adjustment' => $adjustment,
        ]);
    }

    public function fetchVariants(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $variants = ProductVariant::with('product')
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where('sku', 'like', "%{$q}%")
                    ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%{$q}%"));
            })
            ->limit(20)
            ->get();

        return response()->json($variants->map(fn ($v) => [
            'id'   => $v->id,
            'text' => ($v->product?->product_name ?? 'Item') . ' - ' . ($v->sku ?? '#'.$v->id),
        ]));
    }

    protected function audit(string $action, ?string $description = null, $subject = null, array $meta = []): void
    {
        AuditLog::create([
            'user_id'      => auth()->id(),
            'module'       => 'inventory.stock.adjustments',
            'action'       => $action,
            'description'  => $description,
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id'   => $subject?->id,
            'route'        => request()->route()?->getName(),
            'url'          => request()->fullUrl(),
            'method'       => request()->method(),
            'ip'           => request()->ip(),
            'user_agent'   => request()->userAgent(),
            'meta'         => $meta,
        ]);
    }
}
