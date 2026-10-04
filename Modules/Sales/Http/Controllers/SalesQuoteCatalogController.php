<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Sales\Models\SalesQuoteCatalogItem;
use Yajra\DataTables\Facades\DataTables;

class SalesQuoteCatalogController extends Controller
{
    private function companyId(Request $r): int
    {
        return (int) ($r->user()->company_id ?? 1);
    }

    public function index()
    {
        return view('sales.quotes.catalog.index');
    }

    public function datatable(Request $request)
    {
        return DataTables::of(SalesQuoteCatalogItem::where('company_id', $this->companyId($request)))
            ->addColumn('active_badge', fn ($c) => $c->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>')
            ->addColumn('default_unit_price_fmt', fn ($c) => number_format((float) $c->default_unit_price, 2))
            ->addColumn('actions', function ($row) {
                $data = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                return '
                    <button class="btn btn-sm btn-info edit-catalog-item" data-record="'.$data.'"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-catalog-item" data-id="'.$row->id.'"><i class="fas fa-trash-alt"></i></button>
                ';
            })
            ->rawColumns(['active_badge', 'actions'])
            ->make(true);
    }

    public function select2(Request $r)
    {
        $term = trim((string) $r->get('q', ''));

        $rows = SalesQuoteCatalogItem::where('company_id', $this->companyId($r))
            ->where('is_active', true)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('description', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->orderBy('description')
            ->limit(20)
            ->get(['id', 'code', 'description', 'default_uom', 'default_unit_price']);

        return response()->json($rows->map(fn ($c) => [
            'id' => 'catalog-'.$c->id,
            'text' => ($c->code ? "{$c->code} — " : '').$c->description,
            'source' => 'catalog',
            'catalog_item_id' => $c->id,
            'description' => $c->description,
            'uom' => $c->default_uom,
            'unit_price' => (float) $c->default_unit_price,
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code'                => 'nullable|string|max:40',
            'description'         => 'required|string|max:255',
            'default_uom'         => 'nullable|string|max:20',
            'default_unit_price'  => 'nullable|numeric|min:0',
            'is_active'           => 'nullable|boolean',
        ]);

        $data['company_id'] = $this->companyId($request);
        $data['is_active'] = $data['is_active'] ?? true;

        SalesQuoteCatalogItem::create($data);
        return response()->json(['message' => 'Catalog item added']);
    }

    public function update(Request $request, SalesQuoteCatalogItem $catalog_item)
    {
        abort_unless($catalog_item->company_id == $this->companyId($request), 404);

        $data = $request->validate([
            'code'                => 'nullable|string|max:40',
            'description'         => 'required|string|max:255',
            'default_uom'         => 'nullable|string|max:20',
            'default_unit_price'  => 'nullable|numeric|min:0',
            'is_active'           => 'nullable|boolean',
        ]);

        $data['is_active'] = $data['is_active'] ?? false;

        $catalog_item->update($data);
        return response()->json(['message' => 'Catalog item updated']);
    }

    public function destroy(Request $request, SalesQuoteCatalogItem $catalog_item)
    {
        abort_unless($catalog_item->company_id == $this->companyId($request), 404);

        $catalog_item->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
