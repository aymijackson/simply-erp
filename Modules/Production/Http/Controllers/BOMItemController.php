<?php

namespace Modules\Production\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Modules\Production\Models\BomItem;
use Modules\Production\Models\BomHeader;
use Modules\Inventory\Models\Product\ProductVariant;
use Yajra\DataTables\Facades\DataTables;

class BOMItemController extends BaseController
{
    /**
     * Show the BOM Items page.
     */
    public function index(Request $request)
    {
        $boms = BomHeader::whereIn('company_id', current_company_ids())->get();          // for dropdown
        $variants = ProductVariant::with('product')->get();     // for dropdown
        return view('production.boms.items.index', compact('boms', 'variants'));
    }

    /**
     * Return JSON for DataTables.
     */
    public function datatable(Request $request)
    {
        $query = BomItem::with(['bom', 'product_variant'])
            ->whereHas('bom', fn ($q) => $q->whereIn('company_id', current_company_ids()))
            ->select('bom_items.*');

        return DataTables::of($query)
            ->addIndexColumn()               // <<< add this
            ->addColumn('checkbox', fn($item) =>
                '<input type="checkbox" class="row‑checkbox" value="'.$item->id.'">'
            )
            ->addColumn('bom_code', fn($item) =>
                $item->bom->bom_code ?? '-'
            )
            ->addColumn('product_variant', fn($item) =>
                $item->product_variant?->product?->product_name ?? '-'
            )
            ->addColumn('variant_sku', fn($item) =>
                $item->product_variant?->sku ?? '-'
            )
            ->addColumn('product_name', fn($item) =>
                $item->product_variant?->product?->product_name ?? '-'
            )
            ->addColumn('qty_per_parent', fn($item) =>
                number_format($item->qty_per_parent, 2) ?? '-'
            )
            ->addColumn('actions', function ($row) {
                $data = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                return '
                    <button class="btn btn-sm btn-info edit-bom-item" data-record="'.$data.'"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-bom-item" data-id="'.$row->id.'"><i class="fas fa-trash-alt"></i></button>
                ';
            })
            ->rawColumns(['checkbox','actions'])
            ->make(true);

    }

    /**
     * Store a new BOM item.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'bom_header_id'      => 'required|exists:bom_headers,id',
            'product_variant_id' => 'required|exists:product_variants,id',
            'qty_per_parent'     => 'required|numeric|min:0.0001',
        ]);

        $bom = BomHeader::findOrFail($data['bom_header_id']);
        abort_unless(in_array((int) $bom->company_id, current_company_ids(), true), 404);

        $item = BomItem::create($data);

        $this->audit('production.bom_items', 'created', 'BOM item added.', $item);

        return response()->json(['message' => 'BOM item added successfully']);
    }

    /**
     * Update an existing BOM item.
     */
    public function update(Request $request, BomItem $bom_item)
    {
        abort_unless(in_array((int) $bom_item->bom->company_id, current_company_ids(), true), 404);

        $data = $request->validate([
            'bom_header_id'      => 'required|exists:bom_headers,id',
            'product_variant_id' => 'required|exists:product_variants,id',
            'qty_per_parent'     => 'required|numeric|min:0.0001',
        ]);

        $bom = BomHeader::findOrFail($data['bom_header_id']);
        abort_unless(in_array((int) $bom->company_id, current_company_ids(), true), 404);

        $bom_item->update($data);

        $this->audit('production.bom_items', 'updated', 'BOM item updated.', $bom_item);

        return response()->json(['message' => 'BOM item updated successfully']);
    }

    /**
     * Delete a single BOM item.
     */
    public function destroy(Request $request, BomItem $bom_item)
    {
        abort_unless(in_array((int) $bom_item->bom->company_id, current_company_ids(), true), 404);

        $this->audit('production.bom_items', 'deleted', 'BOM item deleted.', $bom_item);

        $bom_item->delete();
        return response()->json(['message' => 'BOM item deleted']);
    }

    /**
     * Bulk delete selected BOM items.
     */
    public function bulkDelete(Request $request)
    {
        $ids = $request->ids ?? [];

        BomItem::whereIn('id', $ids)
            ->whereHas('bom', fn ($q) => $q->whereIn('company_id', current_company_ids()))
            ->delete();

        $this->audit('production.bom_items', 'bulk_deleted', count($ids) . ' BOM item(s) deleted.', null, ['ids' => $ids]);

        return response()->json(['message' => 'Selected BOM items deleted']);
    }
}
