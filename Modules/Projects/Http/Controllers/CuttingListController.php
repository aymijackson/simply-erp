<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Models\LocationStore;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Inventory\Models\Product\Product;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Production\Models\BomHeader;
use Modules\Production\Models\BomItem;
use Modules\Production\Models\Routing;
use Modules\Production\Models\RoutingStep;
use Modules\Projects\Models\CuttingList;
use Modules\Projects\Models\MeasurementSchedule;
use Modules\Projects\Models\Project;

class CuttingListController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.cutting_lists.view')->only(['index', 'datatable', 'show', 'materialSelect2']);
        $this->middleware('permission:projects.cutting_lists.create')->only(['create', 'store']);
        $this->middleware('permission:projects.cutting_lists.edit')->only(['edit', 'update']);
        $this->middleware('permission:projects.cutting_lists.delete')->only(['destroy']);
        $this->middleware('permission:projects.cutting_lists.push')->only(['push']);
    }

    public function index(Request $request)
    {
        return view('projects.cutting_lists.index', [
            'presetProjectId' => $request->integer('project_id') ?: null,
        ]);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();

        $query = CuttingList::query()
            ->with(['project:id,project_name', 'component:id,name,parent_component_id', 'workOrder:id,work_order_number'])
            ->whereHas('project', fn ($q) => $q->visibleToCompanies(current_company_ids()))
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('project_id', $visibleIds))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('project_component_id'), fn ($q) => $q->where('project_component_id', $request->project_component_id))
            ->withCount('items');

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->latest('id')->offset($start)->limit($length)->get();

        $data = $rows->map(fn ($row) => [
            'id'        => $row->id,
            'title'     => e($row->title),
            'project'   => e($row->project->project_name ?? '—'),
            'component' => e($row->component?->fullPath() ?? '—'),
            'items'     => $row->items_count,
            'status'    => $row->status === 'pushed'
                ? '<span class="badge bg-success">PUSHED</span>'
                : '<span class="badge bg-secondary">DRAFT</span>',
            'actions'   => '
                <a href="'.route('admin.cutting_lists.show', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye"></i></a>
                '.($row->status === 'draft' ? '<a href="'.route('admin.cutting_lists.edit', $row->id).'" class="btn btn-sm btn-outline-secondary"><i class="fas fa-edit"></i></a>' : '').'
            ',
        ])->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function create(Request $request)
    {
        $project = $this->authorizedProject((int) $request->input('project_id'));

        return view('projects.cutting_lists.create', [
            'project'   => $project,
            'schedules' => $this->scheduleOptions($project),
        ]);
    }

    public function store(Request $request)
    {
        $project = $this->authorizedProject((int) $request->input('project_id'));
        $data = $this->validateCuttingList($request, $project);

        $cuttingList = DB::transaction(function () use ($data, $project) {
            $cuttingList = CuttingList::create([
                'company_id'              => $project->company_id,
                'project_id'              => $project->id,
                'project_component_id'    => $data['project_component_id'],
                'measurement_schedule_id' => $data['measurement_schedule_id'] ?? null,
                'title'                   => $data['title'],
                'status'                  => 'draft',
                'notes'                   => $data['notes'] ?? null,
                'created_by'              => auth()->id(),
                'updated_by'              => auth()->id(),
            ]);

            $this->saveItems($cuttingList, $data['items']);

            return $cuttingList;
        });

        $this->audit('projects.cutting_lists', 'created', "Cutting list '{$cuttingList->title}' created.", $cuttingList);

        return redirect()->route('admin.cutting_lists.show', $cuttingList->id)->with('success', 'Cutting list created.');
    }

    public function show(CuttingList $cuttingList)
    {
        $this->authorize($cuttingList);
        $cuttingList->load(['project:id,project_name', 'component', 'measurementSchedule:id,title', 'workOrder:id,work_order_number,status', 'items.productVariant:id,sku']);

        return view('projects.cutting_lists.show', [
            'cuttingList' => $cuttingList,
            'stores'      => LocationStore::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(CuttingList $cuttingList)
    {
        $this->authorize($cuttingList);
        abort_unless($cuttingList->status === 'draft', 422, 'Only a draft cutting list can be edited.');
        $cuttingList->load(['project', 'component', 'items.productVariant.product']);

        return view('projects.cutting_lists.edit', [
            'cuttingList'  => $cuttingList,
            'project'      => $cuttingList->project,
            'schedules'    => $this->scheduleOptions($cuttingList->project),
            'itemsForJs'   => $cuttingList->items->map(fn ($i) => [
                'part_name'           => $i->part_name,
                'product_variant_id'  => $i->product_variant_id,
                'material_label'      => trim(($i->productVariant->product->product_name ?? '').' - '.($i->productVariant->sku ?? '')),
                'length_mm'           => $i->length_mm,
                'width_mm'            => $i->width_mm,
                'thickness_mm'        => $i->thickness_mm,
                'qty'                 => $i->qty,
                'edge_banding'        => $i->edge_banding,
                'grain_direction'     => $i->grain_direction,
            ])->values(),
        ]);
    }

    public function update(Request $request, CuttingList $cuttingList)
    {
        $this->authorize($cuttingList);
        abort_unless($cuttingList->status === 'draft', 422, 'Only a draft cutting list can be edited.');

        $data = $this->validateCuttingList($request, $cuttingList->project);

        DB::transaction(function () use ($data, $cuttingList) {
            $cuttingList->update([
                'project_component_id'    => $data['project_component_id'],
                'measurement_schedule_id' => $data['measurement_schedule_id'] ?? null,
                'title'                   => $data['title'],
                'notes'                   => $data['notes'] ?? null,
                'updated_by'              => auth()->id(),
            ]);

            $cuttingList->items()->delete();
            $this->saveItems($cuttingList, $data['items']);
        });

        $this->audit('projects.cutting_lists', 'updated', "Cutting list '{$cuttingList->title}' updated.", $cuttingList);

        return redirect()->route('admin.cutting_lists.show', $cuttingList->id)->with('success', 'Cutting list updated.');
    }

    public function destroy(CuttingList $cuttingList)
    {
        $this->authorize($cuttingList);
        abort_unless($cuttingList->status === 'draft', 422, 'Only a draft cutting list can be deleted.');

        $this->audit('projects.cutting_lists', 'deleted', "Cutting list '{$cuttingList->title}' deleted.", $cuttingList);
        $cuttingList->delete();

        return response()->json(['message' => 'Cutting list deleted.']);
    }

    /**
     * Select2 AJAX source for the raw-material picker - product variants
     * flagged as raw stock, not finished goods or the custom "job"
     * variants this controller itself creates on push().
     */
    public function materialSelect2(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = ProductVariant::query()
            ->where('item_type', 'raw')
            ->with('product:id,product_name')
            ->when($q !== '', fn ($query) => $query->where('sku', 'like', "%{$q}%")
                ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%{$q}%")))
            ->orderBy('sku')
            ->limit(30)
            ->get()
            ->map(fn ($v) => ['id' => $v->id, 'text' => trim(($v->product->product_name ?? '').' - '.$v->sku)]);

        return response()->json(['results' => $rows]);
    }

    /**
     * The bridge to Production: auto-provisions a disposable catalog
     * product/variant/routing/BOM for this one-off furniture piece and
     * creates a draft Work Order against it - no Production code is
     * touched, the existing release()/execute()/complete() lifecycle
     * (Modules\Production\Services\WorkOrderService) works against it
     * exactly as it would against a hand-built BOM.
     */
    public function push(Request $request, CuttingList $cuttingList)
    {
        $this->authorize($cuttingList);
        abort_unless($cuttingList->status === 'draft', 422, 'This cutting list has already been pushed.');

        $cuttingList->loadMissing(['items', 'component', 'project']);
        abort_if($cuttingList->items->isEmpty(), 422, 'Add at least one item before pushing to production.');

        $data = $request->validate([
            'store_id'            => ['required', 'integer', 'exists:location_stores,id'],
            'quantity_to_produce' => ['nullable', 'numeric', 'min:0.0001'],
        ]);

        $workOrder = DB::transaction(function () use ($cuttingList, $data) {
            $componentName = $cuttingList->component->fullPath();

            $product = Product::create([
                'product_code' => "CL-{$cuttingList->id}",
                'product_name' => "{$componentName} - {$cuttingList->title} (Custom Job)",
                'is_active'    => true,
            ]);

            $variant = ProductVariant::create([
                'product_id'     => $product->id,
                'sku'            => "CL-{$cuttingList->id}",
                'item_type'      => 'fg',
                'stock_quantity' => 0,
                'reorder_point'  => 0,
            ]);

            $routing = Routing::create([
                'company_id'         => $cuttingList->company_id,
                'name'               => "Routing - {$componentName} - {$cuttingList->title}",
                'product_variant_id' => $variant->id,
            ]);

            RoutingStep::create([
                'routing_id' => $routing->id,
                'sequence'   => 1,
                'step_name'  => 'Cutting & Assembly',
            ]);

            $bom = BomHeader::create([
                'company_id'         => $cuttingList->company_id,
                'product_variant_id' => $variant->id,
                'name'               => "BOM - {$componentName} - {$cuttingList->title}",
                'bom_code'           => "BOM-CL-{$cuttingList->id}",
                'status'             => 'approved',
                'yield_qty'          => 1,
            ]);

            foreach ($cuttingList->items as $item) {
                $bomItem = BomItem::create([
                    'bom_header_id'      => $bom->id,
                    'product_variant_id' => $item->product_variant_id,
                    'qty_per_parent'     => $item->qty,
                ]);

                $item->update(['bom_item_id' => $bomItem->id]);
            }

            $workOrderId = DB::table('work_orders')->insertGetId([
                'company_id'           => $cuttingList->company_id,
                'work_order_number'    => "WO-CL-{$cuttingList->id}",
                'product_variant_id'   => $variant->id,
                'bom_header_id'        => $bom->id,
                'routing_id'           => $routing->id,
                'store_id'             => $data['store_id'],
                'quantity_to_produce'  => $data['quantity_to_produce'] ?? 1,
                'status'               => 'draft',
                'project_id'           => $cuttingList->project_id,
                'project_component_id' => $cuttingList->project_component_id,
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);

            $cuttingList->update(['status' => 'pushed', 'work_order_id' => $workOrderId]);

            return (object) ['id' => $workOrderId];
        });

        $this->audit('projects.cutting_lists', 'push', "Cutting list '{$cuttingList->title}' pushed to production (WO #{$workOrder->id}).", $cuttingList, ['work_order_id' => $workOrder->id]);

        $manager = $cuttingList->project->projectManager;
        if ($manager && (int) $manager->id !== (int) auth()->id()) {
            EventNotifier::notify([[
                'email'   => $manager->email,
                'name'    => $manager->name,
                'user_id' => $manager->id,
            ]], [
                'subject'        => 'Production started',
                'heading'        => 'Production started',
                'title'          => 'Production started',
                'message'        => "Cutting list '{$cuttingList->title}' for '{$cuttingList->component->fullPath()}' was pushed to production.",
                'lines'          => ['Project' => $cuttingList->project->project_name, 'Work Order' => "WO-CL-{$cuttingList->id}"],
                'type'           => 'projects',
                'reference_type' => 'work_order',
                'reference_id'   => $workOrder->id,
                'view_url'       => url("/admin/production/work-orders/{$workOrder->id}"),
            ]);
        }

        return response()->json([
            'message'  => 'Cutting list pushed to production.',
            'redirect' => route('admin.production.work-orders.show', $workOrder->id),
        ]);
    }

    /** ---------------- Helpers ---------------- */

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function authorize(CuttingList $cuttingList): void
    {
        $this->authorizedProject($cuttingList->project_id);
    }

    /**
     * Plain server-rendered options for the optional "Measurement
     * Schedule" traceability field - no dedicated select2 endpoint
     * exists for schedules yet, and this field is just a reference, not
     * a hard requirement, so a project's latest schedules (labelled with
     * their component) is enough without building one.
     */
    private function scheduleOptions(Project $project)
    {
        return MeasurementSchedule::where('project_id', $project->id)
            ->where('is_latest', true)
            ->with('component:id,name,parent_component_id')
            ->orderBy('title')
            ->get();
    }

    private function validateCuttingList(Request $request, Project $project): array
    {
        $data = $request->validate([
            'project_component_id'    => [
                'required', 'integer',
                Rule::exists('project_components', 'id')->where('project_id', $project->id),
            ],
            'measurement_schedule_id' => [
                'nullable', 'integer',
                Rule::exists('measurement_schedules', 'id')->where('project_id', $project->id),
            ],
            'title'   => ['required', 'string', 'max:255'],
            'notes'   => ['nullable', 'string'],
            'items'   => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.part_name'          => ['required', 'string', 'max:255'],
            'items.*.length_mm'          => ['nullable', 'numeric', 'min:0'],
            'items.*.width_mm'           => ['nullable', 'numeric', 'min:0'],
            'items.*.thickness_mm'       => ['nullable', 'numeric', 'min:0'],
            'items.*.qty'                => ['required', 'numeric', 'min:0.01'],
            'items.*.edge_banding'       => ['nullable', 'string', 'max:255'],
            'items.*.grain_direction'    => ['nullable', 'string', 'max:50'],
            'items.*.notes'              => ['nullable', 'string'],
        ]);

        return $data;
    }

    private function saveItems(CuttingList $cuttingList, array $items): void
    {
        foreach (array_values($items) as $i => $item) {
            $cuttingList->items()->create([
                'product_variant_id' => $item['product_variant_id'],
                'part_name'          => $item['part_name'],
                'length_mm'          => $item['length_mm'] ?? null,
                'width_mm'           => $item['width_mm'] ?? null,
                'thickness_mm'       => $item['thickness_mm'] ?? null,
                'qty'                => $item['qty'],
                'edge_banding'       => $item['edge_banding'] ?? null,
                'grain_direction'    => $item['grain_direction'] ?? null,
                'notes'              => $item['notes'] ?? null,
                'sort_order'         => $i,
            ]);
        }
    }
}
