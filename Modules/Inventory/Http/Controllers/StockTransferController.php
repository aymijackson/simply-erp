<?php

namespace Modules\Inventory\Http\Controllers;   

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Services\TransferService;
use App\Http\Controllers\Controller;
use Modules\Inventory\Models\StockLevel;
use Modules\Inventory\Models\Product\ProductVariant;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\Request;
use Modules\Inventory\Models\StockTransfer;
use App\Models\LocationStore;
use App\Models\AuditLog;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Inventory\Exports\StockTransferExport;

class StockTransferController extends Controller
{
    public function __construct(private TransferService $svc)
    {
        $this->middleware('permission:inventory.stock.transfers.view')
            ->only(['index', 'datatable', 'export', 'fetch_variants', 'fetch_stores', 'fetch_store_variants', 'fetch_store_variant_qty']);
        $this->middleware('permission:inventory.stock.transfers.create')->only(['create', 'store']);
        $this->middleware('permission:inventory.stock.transfers.edit')->only(['edit', 'update']);
        $this->middleware('permission:inventory.stock.transfers.delete')->only(['destroy']);
        $this->middleware('permission:inventory.stock.transfers.post')->only(['post']);
    }

     /**
     * GET /admin/api/variants?q=abc
     * Returns lightweight JSON array for Select2
     */
    public function fetch_variants(Request $req)
    {
        $q = $req->get('q', '');

        $variants = ProductVariant::query()
            ->with('product:id,product_name')   // eager ‑ tiny payload
            ->when($q, function ($qry) use ($q) {
                $qry->where('sku',   'like', "%$q%")
                     ->orWhereHas('product', fn($p) => $p->where('product_name','like',"%$q%"));
            })
            ->orderBy('sku')
            ->limit(30)
            ->get(['id','product_id','sku']);   // select only needed cols

        /* transform to slim JSON that Select2 expects:
           [ { id:123, sku:'ABC‑001', product_name:'Widget A' }, … ]
        */
        return $variants->map(fn($v)=>[
            'id'            => $v->id,
            'sku'           => $v->sku,
            'product_name'  => $v->product->product_name,
        ]);
    }

    public function index()
    {
        return view('inventory.stock.transfers.index', [
            'stores' => LocationStore::orderBy('name')->get(),
        ]);
    }

    public function datatable()
    {
        $q = StockTransfer::with('fromStore','toStore')
                ->select('*');
        return datatables()->eloquent($q)
            ->addColumn('stores', fn($r)=>$r->fromStore->name.' → '.$r->toStore->name)
            ->addColumn('lines',  fn($r)=>$r->lines()->count())
            ->addColumn('actions', function ($r) {
                $editUrl = route('admin.inventory.stock.transfers.edit', $r);

                if ($r->status === 'draft') {
                    return '
                        <div class="btn-group btn-group-sm" role="group">
                            <a class="btn btn-primary" href="'.$editUrl.'"><i class="fas fa-edit"></i> Edit</a>
                            <button type="button" class="btn btn-success post-transfer" data-id="'.$r->id.'"><i class="fas fa-check"></i> Post</button>
                            <button type="button" class="btn btn-danger delete-transfer" data-id="'.$r->id.'"><i class="fas fa-trash"></i> Delete</button>
                        </div>';
                }

                if ($r->status === 'posted') {
                    return '<a class="btn btn-sm btn-outline-secondary" href="'.$editUrl.'"><i class="fas fa-eye"></i> View</a>';
                }

                // 'void' - reachable in the schema but nothing currently
                // transitions a transfer into it; kept as a safe fallback.
                return '<a class="btn btn-sm btn-outline-secondary" href="'.$editUrl.'"><i class="fas fa-eye"></i> View</a>';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * Export transfers (Excel or PDF) filtered by date range, from/to store,
     * and status. query params: from, to, from_store_id, to_store_id,
     * status, type=excel|pdf
     */
    public function export(Request $request)
    {
        $transfers = StockTransfer::with(['fromStore', 'toStore', 'lines'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->when($request->filled('from_store_id'), fn ($q) => $q->where('from_store_id', $request->from_store_id))
            ->when($request->filled('to_store_id'), fn ($q) => $q->where('to_store_id', $request->to_store_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('id')
            ->get();

        $type = $request->get('type');

        if ($type === 'excel') {
            $this->audit(
                action: 'export.excel',
                description: 'Exported stock transfers to Excel',
                subject: null,
                meta: ['filters' => $request->only(['from', 'to', 'from_store_id', 'to_store_id', 'status']), 'count' => $transfers->count()]
            );

            return Excel::download(new StockTransferExport($transfers), 'stock-transfers.xlsx');
        }

        if ($type === 'pdf') {
            $this->audit(
                action: 'export.pdf',
                description: 'Exported stock transfers to PDF',
                subject: null,
                meta: ['filters' => $request->only(['from', 'to', 'from_store_id', 'to_store_id', 'status']), 'count' => $transfers->count()]
            );

            $pdf = Pdf::loadView('inventory.stock.transfers.pdf', [
                'transfers' => $transfers,
                'company'   => pdf_company_branding(),
            ]);

            return $pdf->download('stock-transfers.pdf');
        }

        return back()->with('error', 'Unknown export type.');
    }

    public function create()
    {
        return view('inventory.stock.transfers.edit', [
            'transfer' => null,
            'stores'   => LocationStore::all()
        ]);
    }

    public function store(Request $r)
    {
        $transfer = $this->svc->create(
            $r->only('from_store_id','to_store_id','reason','requested_by'),
            $r->lines ?? []
        );
    
        $this->audit(
            action: 'create',
            description: 'Created stock transfer draft',
            subject: $transfer,
            meta: [
                'from_store_id' => $transfer->from_store_id,
                'to_store_id'   => $transfer->to_store_id,
                'lines_count'   => $transfer->lines()->count(),
            ]
        );
    
        return redirect()
            ->route('admin.inventory.stock.transfers.edit', $transfer)
            ->with('ok', 'Draft created');
    }
    
    public function update(Request $r, StockTransfer $transfer)
    {
        abort_if($transfer->status !== 'draft', 403, 'Only draft transfers can be edited');
    
        $r->validate([
            'reason' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1',
            'lines.*.product_variant_id' => 'required|integer',
            'lines.*.qty' => 'required|numeric|min:0.0001',
        ]);
    
        $this->svc->updateDraft(
            $transfer,
            $r->only('reason'),
            $r->lines
        );
        return back()->with('ok', 'Draft updated');
    }

    public function edit(StockTransfer $transfer)
    {
        $this->audit(
            action: 'view',
            description: 'Viewed stock transfer',
            subject: $transfer
        );
    
        return view('inventory.stock.transfers.edit', [
            'transfer' => $transfer->load('lines.variant.product:id,product_name'),
            'stores'   => LocationStore::all()
        ]);
    }


    public function post(Request $r, StockTransfer $transfer)
    {
        abort_if($transfer->status !== 'draft', 403, 'Only draft transfers can be posted.');

        // Persist any changes user made on the form (qty, variant), then post
        // - both in ONE transaction, so a failed post (insufficient stock,
        // missing valuation) rolls back the line edits too instead of
        // leaving them committed against a transfer that's still a draft.
        $lines = $r->input('lines', []);

        try {
            DB::transaction(function () use ($transfer, $lines) {
                $transfer->lines()->delete();
                $transfer->lines()->createMany($lines);

                $transfer->load('lines.variant', 'fromStore', 'toStore');

                $this->svc->post($transfer);
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?? $e->getMessage());
        }

        return redirect()
            ->route('admin.inventory.stock.transfers.edit', $transfer)
            ->with('ok', 'Transfer posted successfully. It is now locked.');
    }


    public function destroy(StockTransfer $transfer)
    {
        abort_if($transfer->status === 'posted', 403, 'Posted transfers cannot be deleted');
    
        $this->audit(
            action: 'delete',
            description: 'Deleted stock transfer draft',
            subject: $transfer,
            meta: [
                'from_store_id' => $transfer->from_store_id,
                'to_store_id'   => $transfer->to_store_id,
                'status'        => $transfer->status,
            ]
        );
    
        $transfer->delete();
    
        return response()->json(['ok' => 'Stock transfer deleted successfully']);
    }

    public function fetch_stores(Request $req): JsonResponse
    {
        $exclude = $req->integer('exclude');

        $stores = LocationStore::query()
            ->when($exclude, fn($q) => $q->where('id', '!=', $exclude))
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(
            $stores->map(fn($s) => ['id' => $s->id, 'text' => $s->name])
        );
    }

    /**
     * GET /admin/api/store-variants?store_id=1&q=abc
     * Returns only variants with stock > 0 in the selected store (Select2 friendly)
     */
    public function fetch_store_variants(Request $req): JsonResponse
    {
        $storeId   = $req->integer('store_id');
        $q         = $req->get('q', '');
        $productId = $req->integer('product_id') ?: null;

        if (!$storeId) {
            return response()->json([]); // no store selected yet
        }

        // CHANGE THIS COLUMN NAME if yours differs:
        $qtyCol = 'qty_on_hand';

        // Get variant IDs that are in stock in this store
        $inStockVariantIds = StockLevel::query()
            ->where('location_store_id', $storeId)
            ->where($qtyCol, '>', 0)
            ->pluck('product_variant_id');

        $variants = ProductVariant::query()
            ->with('product:id,product_name')
            ->whereIn('id', $inStockVariantIds)
            // Scoped to one product (the user picked a product first) - only
            // narrow by SKU within it, no need to also match product name.
            ->when($productId, fn ($qry) => $qry->where('product_id', $productId))
            ->when($q && !$productId, function ($qry) use ($q) {
                $qry->where('sku', 'like', "%$q%")
                    ->orWhereHas('product', fn($p) => $p->where('product_name','like',"%$q%"));
            })
            ->when($q && $productId, fn ($qry) => $qry->where('sku', 'like', "%$q%"))
            ->orderBy('sku')
            ->limit(30)
            ->get(['id','product_id','sku']);

        // Also return available qty so you can display it in dropdown and set max
        $qtyByVariant = StockLevel::query()
            ->where('location_store_id', $storeId)
            ->whereIn('product_variant_id', $variants->pluck('id'))
            ->pluck($qtyCol, 'product_variant_id');

        return response()->json(
            $variants->map(function ($v) use ($qtyByVariant) {
                $avail = (float) ($qtyByVariant[$v->id] ?? 0);
                return [
                    'id'           => $v->id,
                    'sku'          => $v->sku,
                    'product_name' => $v->product->product_name,
                    'available'    => $avail,
                    // Select2 can use 'text' directly
                    'text'         => "{$v->sku} — {$v->product->product_name} (Avail: {$avail})",
                ];
            })
        );
    }

    /**
     * GET /admin/api/store-variant-qty?store_id=1&variant_id=10
     * Returns available quantity for selected variant in the selected store
     */
    public function fetch_store_variant_qty(Request $req): JsonResponse
    {
        $storeId   = $req->integer('store_id');
        $variantId = $req->integer('variant_id');

        if (!$storeId || !$variantId) {
            return response()->json(['available' => 0]);
        }

        $available = (float) StockLevel::query()
            ->where('location_store_id', $storeId)
            ->where('product_variant_id', $variantId)
            ->value('qty_on_hand');

        return response()->json(['available' => max(0, $available)]);
    }

    protected function audit(
        string $action,
        ?string $description = null,
        $subject = null,
        array $meta = []
    ): void {
        $user = auth()->user();
    
        AuditLog::create([
            'user_id'      => $user?->id,
            'module'       => 'inventory.stock.transfers',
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
