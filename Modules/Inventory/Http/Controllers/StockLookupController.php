<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\Product\Product;

/**
 * Quick "is this in stock anywhere" lookup - type or scan a product code/
 * SKU/name and see qty-on-hand per store, without opening the full Product
 * edit page. An exact product_code/SKU match (the normal case for a scan)
 * resolves straight to that one product's store breakdown; a partial/typed
 * search returns a pick list instead.
 */
class StockLookupController extends Controller
{
    public function index()
    {
        return view('inventory.stock_lookup.index');
    }

    public function search(Request $request)
    {
        $term = trim((string) $request->get('q', ''));
        abort_if($term === '', 422, 'Search term is required.');

        $exact = Product::query()
            ->where('product_code', $term)
            ->orWhereHas('variants', fn ($v) => $v->where('sku', $term))
            ->first();

        if ($exact) {
            return response()->json([
                'mode' => 'single',
                'product' => $this->productStockPayload($exact),
            ]);
        }

        $candidates = Product::query()
            ->where(function ($q) use ($term) {
                $q->where('product_code', 'like', "%{$term}%")
                    ->orWhere('product_name', 'like', "%{$term}%")
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$term}%"));
            })
            ->orderBy('product_name')
            ->limit(20)
            ->get();

        if ($candidates->count() === 1) {
            return response()->json([
                'mode' => 'single',
                'product' => $this->productStockPayload($candidates->first()),
            ]);
        }

        return response()->json([
            'mode' => 'list',
            'results' => $candidates->map(fn ($p) => [
                'id' => $p->id,
                'product_code' => $p->product_code,
                'product_name' => $p->product_name,
            ])->values(),
        ]);
    }

    public function show(int $id)
    {
        $product = Product::findOrFail($id);

        return response()->json([
            'mode' => 'single',
            'product' => $this->productStockPayload($product),
        ]);
    }

    protected function productStockPayload(Product $product): array
    {
        $product->loadMissing('unit:id,name,symbol', 'variants:id,product_id,sku,item_type');

        $variantIds = $product->variants->pluck('id')->filter()->values()->all();

        $storeStock = collect();
        $totalQty = 0.0;

        if ($this->viewExists('v_stock_levels') && !empty($variantIds)) {
            $storeStock = DB::table('v_stock_levels as vsl')
                ->leftJoin('location_stores as ls', 'ls.id', '=', 'vsl.location_store_id')
                ->whereIn('vsl.product_variant_id', $variantIds)
                ->selectRaw('
                    vsl.location_store_id,
                    COALESCE(ls.name, CONCAT("Store #", vsl.location_store_id)) as store_name,
                    SUM(COALESCE(vsl.qty_on_hand, 0)) as qty_on_hand
                ')
                ->groupBy('vsl.location_store_id', 'ls.name')
                ->having('qty_on_hand', '>', 0)
                ->orderByDesc('qty_on_hand')
                ->get();

            $totalQty = (float) DB::table('v_stock_levels')
                ->whereIn('product_variant_id', $variantIds)
                ->sum('qty_on_hand');
        }

        return [
            'id' => $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->product_name,
            'unit' => $product->unit ? trim($product->unit->name . ($product->unit->symbol ? ' (' . $product->unit->symbol . ')' : '')) : null,
            'variant_count' => $product->variants->count(),
            'total_qty' => $totalQty,
            'stores' => $storeStock->map(fn ($r) => [
                'store_name' => $r->store_name,
                'qty_on_hand' => (float) $r->qty_on_hand,
            ])->values(),
            'details_url' => route('admin.inventory.products.details', $product->id),
        ];
    }

    /**
     * Schema::hasTable() only matches base tables, not views - v_stock_levels
     * is a view, so that check silently returns false for it. Same fix
     * already applied in ProductController::tableExists().
     */
    protected function viewExists(string $name): bool
    {
        static $cache = [];
        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }

        return $cache[$name] = !empty(DB::select(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$name]
        ));
    }
}
