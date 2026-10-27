<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Sales\Models\SalesQuoteCatalogItem;
use Yajra\DataTables\Facades\DataTables;

class SalesQuoteCatalogController extends BaseController
{
    /**
     * Opt-in per company via Sales Settings - most companies don't care
     * about catalog codes being unique (many items are left without a
     * code at all), so this defaults to off rather than retroactively
     * enforcing uniqueness on data that predates the setting.
     */
    private function requireUniqueCode(): bool
    {
        return (bool) DB::table('sales_company_settings')
            ->where('company_id', current_company_id())
            ->value('require_unique_quote_catalog_code');
    }

    private function codeUniquenessRule(?int $ignoreId = null): array
    {
        if (! $this->requireUniqueCode()) {
            return [];
        }

        $rule = Rule::unique('sales_quote_catalog_items', 'code')
            ->where('company_id', current_company_id());

        if ($ignoreId) {
            $rule = $rule->ignore($ignoreId);
        }

        return [$rule];
    }

    public function index()
    {
        return view('sales.quotes.catalog.index');
    }

    public function datatable(Request $request)
    {
        return DataTables::of(SalesQuoteCatalogItem::whereIn('company_id', current_company_ids()))
            ->addColumn('active_badge', fn ($c) => $c->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>')
            ->addColumn('default_unit_price_fmt', fn ($c) => number_format((float) $c->default_unit_price, 2))
            ->addColumn('thumbnail', fn ($c) => $c->image_path
                ? '<img src="'.Storage::disk('uploads')->url($c->image_path).'" class="rounded" style="width:40px;height:40px;object-fit:cover;cursor:zoom-in;" data-zoomable data-zoom-src="'.Storage::disk('uploads')->url($c->image_path).'" data-zoom-caption="'.e($c->description).'">'
                : '<span class="text-muted">—</span>')
            ->addColumn('actions', function ($row) {
                $row->image_url = $row->image_path ? Storage::disk('uploads')->url($row->image_path) : null;
                $data = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                return '
                    <button class="btn btn-sm btn-info edit-catalog-item" data-record="'.$data.'"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-catalog-item" data-id="'.$row->id.'"><i class="fas fa-trash-alt"></i></button>
                ';
            })
            ->rawColumns(['active_badge', 'actions', 'thumbnail'])
            ->make(true);
    }

    public function select2(Request $r)
    {
        $term = trim((string) $r->get('q', ''));

        $rows = SalesQuoteCatalogItem::whereIn('company_id', current_company_ids())
            ->where('is_active', true)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('description', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->orderBy('description')
            ->limit(20)
            ->get(['id', 'code', 'description', 'default_uom', 'default_unit_price', 'image_path']);

        return response()->json($rows->map(fn ($c) => [
            'id' => 'catalog-'.$c->id,
            'text' => ($c->code ? "{$c->code} — " : '').$c->description,
            'source' => 'catalog',
            'catalog_item_id' => $c->id,
            'description' => $c->description,
            'uom' => $c->default_uom,
            'unit_price' => (float) $c->default_unit_price,
            'image_url' => $c->image_path ? Storage::disk('uploads')->url($c->image_path) : null,
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code'                => ['nullable', 'string', 'max:40', ...$this->codeUniquenessRule()],
            'description'         => 'required|string|max:255',
            'default_uom'         => 'nullable|string|max:20',
            'default_unit_price'  => 'nullable|numeric|min:0',
            'is_active'           => 'nullable|boolean',
            'image'               => 'nullable|image|max:2048',
        ]);

        $data['company_id'] = current_company_id();
        $data['is_active'] = $data['is_active'] ?? true;

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('catalog-item-images', 'uploads');
        }
        unset($data['image']);

        $item = SalesQuoteCatalogItem::create($data);

        $this->audit('sales.quote_catalog', 'created', "Catalog item '{$item->description}' created.", $item);

        return response()->json(['message' => 'Catalog item added']);
    }

    public function update(Request $request, SalesQuoteCatalogItem $catalog_item)
    {
        abort_unless(in_array((int) $catalog_item->company_id, current_company_ids(), true), 404);

        $data = $request->validate([
            'code'                => ['nullable', 'string', 'max:40', ...$this->codeUniquenessRule($catalog_item->id)],
            'description'         => 'required|string|max:255',
            'default_uom'         => 'nullable|string|max:20',
            'default_unit_price'  => 'nullable|numeric|min:0',
            'is_active'           => 'nullable|boolean',
            'image'               => 'nullable|image|max:2048',
            'remove_image'        => 'nullable|boolean',
        ]);

        $data['is_active'] = $data['is_active'] ?? false;

        $oldImagePath = $catalog_item->image_path;

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('catalog-item-images', 'uploads');
        } elseif ($request->boolean('remove_image')) {
            $data['image_path'] = null;
        }
        unset($data['image'], $data['remove_image']);

        $catalog_item->update($data);

        if ($oldImagePath && $oldImagePath !== $catalog_item->image_path) {
            Storage::disk('uploads')->delete($oldImagePath);
        }

        $this->audit('sales.quote_catalog', 'updated', "Catalog item '{$catalog_item->description}' updated.", $catalog_item);

        return response()->json(['message' => 'Catalog item updated']);
    }

    public function destroy(Request $request, SalesQuoteCatalogItem $catalog_item)
    {
        abort_unless(in_array((int) $catalog_item->company_id, current_company_ids(), true), 404);

        if ($catalog_item->image_path) {
            Storage::disk('uploads')->delete($catalog_item->image_path);
        }

        $this->audit('sales.quote_catalog', 'deleted', "Catalog item '{$catalog_item->description}' deleted.", $catalog_item);

        $catalog_item->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
