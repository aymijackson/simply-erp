<?php

namespace Modules\Production\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\Facades\DataTables;
use Modules\Production\Services\WorkOrderService;
use Modules\Production\Models\WorkOrder;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Production\Exports\WorkOrderExport;

class WorkOrderController extends Controller
{
    public function __construct(private WorkOrderService $svc) {}

    public function routingStepsDatatable(Request $request, WorkOrder $work_order)
    {
        abort_unless(in_array((int) $work_order->company_id, current_company_ids(), true), 404);

        // No routing → no steps
        if (empty($work_order->routing_id)) {
            return DataTables::of(collect())->make(true);
        }

        // Detect the join column on work_order_steps
        $joinCol = null;
        if (Schema::hasTable('work_order_steps')) {
            if (Schema::hasColumn('work_order_steps', 'routing_step_id')) {
                $joinCol = 'routing_step_id';
            } elseif (Schema::hasColumn('work_order_steps', 'step_id')) {
                $joinCol = 'step_id'; // legacy name
            }
        }

        $q = DB::table('routing_steps as rs')
            ->where('rs.routing_id', $work_order->routing_id);

        if ($joinCol) {
            $q->leftJoin('work_order_steps as ws', function ($j) use ($work_order, $joinCol) {
                    $j->on("ws.$joinCol", '=', 'rs.id')
                    ->where('ws.work_order_id', '=', $work_order->id);
                })
            ->select([
                'rs.id as routing_step_id',
                'rs.routing_id',
                'rs.sequence',
                'rs.step_name',
                'rs.instructions',
                'ws.id as wo_step_id',
                'ws.status',
                'ws.started_at',
                'ws.completed_at',
            ]);
        } else {
            // Table/column missing: still show routing steps
            $q->select([
                'rs.id as routing_step_id',
                'rs.routing_id',
                'rs.sequence',
                'rs.step_name',
                'rs.instructions',
                DB::raw('NULL as wo_step_id'),
                DB::raw('NULL as status'),
                DB::raw('NULL as started_at'),
                DB::raw('NULL as completed_at'),
            ]);
        }

        $q->orderBy('rs.sequence')->orderBy('rs.id');

        return DataTables::of($q)
            ->addIndexColumn()
            ->editColumn('status', fn ($r) => $r->status ?? 'pending')
            ->addColumn('started', fn ($r) => $r->started_at ? date('Y-m-d H:i', strtotime($r->started_at)) : '—')
            ->addColumn('completed', fn ($r) => $r->completed_at ? date('Y-m-d H:i', strtotime($r->completed_at)) : '—')
            ->addColumn('actions', function ($r) {
                $data = e(json_encode($r));
                $start   = '<button class="btn btn-sm btn-primary start-step" data-record="'.$data.'"><i class="fas fa-play"></i></button>';
                $complete= '<button class="btn btn-sm btn-success complete-step" data-record="'.$data.'" '.($r->wo_step_id ? '' : 'disabled').'><i class="fas fa-check"></i></button>';
                $delete  = '<button class="btn btn-sm btn-danger delete-wo-step" data-id="'.($r->wo_step_id ?? 0).'" '.($r->wo_step_id ? '' : 'disabled').'><i class="fas fa-trash"></i></button>';
                return $start.' '.$complete.' '.$delete;
            })
            ->rawColumns(['actions'])
            ->make(true);
    }


    public function index()
    {
        $stores = DB::table('location_stores')->orderBy('name')->get(['id', 'name']);

        return view('production.work_orders.index', ['stores' => $stores]);
    }

    public function datatable(Request $r)
    {
        $q = DB::table('work_orders as w')
            ->leftJoin('product_variants as v', 'v.id', '=', 'w.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('bom_headers as b', 'b.id', '=', 'w.bom_header_id')
            ->leftJoin('routings as rt', 'rt.id', '=', 'w.routing_id')
            ->leftJoin('location_stores as ls', 'ls.id', '=', 'w.store_id')
            ->whereIn('w.company_id', current_company_ids())
            ->selectRaw("
                w.id, w.status, w.quantity_to_produce, w.start_date, w.end_date,
                w.work_order_number, w.product_variant_id, w.bom_header_id, w.routing_id,
                w.store_id, w.project_id, w.project_component_id,
                v.sku as variant_sku, COALESCE(p.product_name,'') as product_name,
                b.bom_code, rt.name as routing_name, ls.name as store_name, w.created_at
            ");

        return DataTables::of($q)
            ->addIndexColumn()
            ->addColumn('variant', fn($x) => $x->variant_sku ?: '—')
            ->addColumn('product', fn($x) => $x->product_name ?: '—')
            ->addColumn('bom',     fn($x) => $x->bom_code ? '#'.$x->bom_code : '—')
            ->addColumn('routing', fn($x) => $x->routing_name ?: '—')
            ->addColumn('qty',     fn($x) => number_format($x->quantity_to_produce, 2))
            ->addColumn('status_badge', function($x){
                $map = [
                    'draft'=>'secondary','released'=>'info','in_progress'=>'warning','paused'=>'warning',
                    'completed'=>'success','closed'=>'dark','cancelled'=>'danger'
                ];
                $c = $map[$x->status] ?? 'secondary';
                return '<span class="badge bg-'.$c.' text-white">'.ucfirst($x->status).'</span>';
            })
            ->addColumn('actions', function($x){
                $show = route('admin.production.work-orders.show', $x->id);
                $open = '<a href="'.$show.'" class="btn btn-sm btn-outline-primary">Open</a>';
                $dup  = ' <button class="btn btn-sm btn-secondary duplicate-wo" data-id="'.$x->id.'" title="Duplicate"><i class="fas fa-copy"></i></button>';

                if ($x->status !== 'draft') {
                    return $open . $dup;
                }

                $data = e(json_encode($x));
                return $open . $dup . ' <button class="btn btn-sm btn-info edit-wo" data-record="'.$data.'"><i class="fas fa-edit"></i></button>';
            })
            ->rawColumns(['status_badge','actions'])
            ->make(true);
    }

    public function create()
    {
        // Work orders are created via the "New Work Order" modal on the index page, not a
        // dedicated form - there is no production.work_orders.create view.
        return redirect()->route('admin.production.work-orders.index');
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'work_order_number'   => ['required','string','max:50'],
            'product_variant_id' => ['required','integer','exists:product_variants,id'],
            'bom_header_id'      => ['required','integer','exists:bom_headers,id'],
            'routing_id'         => ['required','integer','exists:routings,id'],
            'store_id'           => ['required','integer','exists:location_stores,id'],
            'quantity_to_produce'=> ['required','numeric','min:0.0001'],
            'start_date' => ['nullable','date'],
            'end_date' => ['nullable','date'],
            'project_id' => ['nullable','integer','exists:projects,id'],
            'project_component_id' => ['nullable','integer','exists:project_components,id'],
        ]);

        $companyId = current_company_id();

        $id = DB::table('work_orders')->insertGetId([
            'company_id'          => $companyId,
            'work_order_number'  => $data['work_order_number'],
            'product_variant_id'  => $data['product_variant_id'],
            'bom_header_id'       => $data['bom_header_id'],
            'routing_id'          => $data['routing_id'],
            'store_id'            => $data['store_id'],
            'quantity_to_produce' => $data['quantity_to_produce'],
            'status'              => 'draft',
            'start_date'              => isset($data['start_date']) ? $data['start_date'] : NULL,
            'end_date'              => isset($data['end_date']) ? $data['end_date'] : NULL,
            'project_id'           => $data['project_id'] ?? null,
            'project_component_id' => $data['project_component_id'] ?? null,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        $this->audit('created', "Work order {$data['work_order_number']} created.", (object) ['id' => $id]);

        return redirect()->route('admin.production.work-orders.show', $id)
            ->with('success','Work Order created.');
    }

    public function update(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();

        $data = $r->validate([
            'work_order_number'   => ['required','string','max:50'],
            'product_variant_id' => ['required','integer','exists:product_variants,id'],
            'bom_header_id'      => ['required','integer','exists:bom_headers,id'],
            'routing_id'         => ['required','integer','exists:routings,id'],
            'store_id'           => ['required','integer','exists:location_stores,id'],
            'quantity_to_produce'=> ['required','numeric','min:0.0001'],
            'start_date' => ['nullable','date'],
            'end_date' => ['nullable','date'],
            'project_id' => ['nullable','integer','exists:projects,id'],
            'project_component_id' => ['nullable','integer','exists:project_components,id'],
        ]);

        if ($row->status !== 'draft') {
            return response()->json(['message' => 'Only draft Work Orders can be edited.'], 422);
        }

        DB::table('work_orders')->where('id', $wo)->update([
            'work_order_number'  => $data['work_order_number'],
            'product_variant_id'  => $data['product_variant_id'],
            'bom_header_id'       => $data['bom_header_id'],
            'routing_id'          => $data['routing_id'],
            'store_id'            => $data['store_id'],
            'quantity_to_produce' => $data['quantity_to_produce'],
            'start_date'          => $data['start_date'] ?? null,
            'end_date'            => $data['end_date'] ?? null,
            'project_id'           => $data['project_id'] ?? null,
            'project_component_id' => $data['project_component_id'] ?? null,
            'updated_at'          => now(),
        ]);

        $this->audit('updated', "Work order {$data['work_order_number']} updated.", $row);

        return response()->json(['message' => 'Work Order updated.']);
    }

    public function destroy(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();

        if ($row->status !== 'draft') {
            return response()->json(['message' => 'Only draft Work Orders can be deleted.'], 422);
        }

        $this->audit('deleted', "Work order {$row->work_order_number} deleted.", $row);

        DB::table('work_orders')->where('id', $wo)->delete();

        return response()->json(['message' => 'Work Order deleted.']);
    }

    /**
     * Clone a Work Order's plan (variant/BOM/routing/store/qty/project tag)
     * into a fresh draft, for a future similar production run. work_order_number
     * is DB-unique (store()/update() don't validate that today - a separate,
     * pre-existing gap, not fixed here) so this generates its own guaranteed-
     * unique number rather than risk a raw QueryException.
     */
    public function duplicate(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();

        $newId = DB::table('work_orders')->insertGetId([
            'company_id'           => $row->company_id,
            'work_order_number'    => "{$row->work_order_number}-COPY-" . time(),
            'product_variant_id'   => $row->product_variant_id,
            'bom_header_id'        => $row->bom_header_id,
            'routing_id'           => $row->routing_id,
            'store_id'             => $row->store_id,
            'quantity_to_produce'  => $row->quantity_to_produce,
            'status'               => 'draft',
            'project_id'           => $row->project_id,
            'project_component_id' => $row->project_component_id,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        $this->audit('duplicated', "Work order {$row->work_order_number} duplicated.", (object) ['id' => $newId], ['source_work_order_id' => $row->id]);

        return response()->json(['message' => 'Work Order duplicated.', 'id' => $newId]);
    }

    public function show(Request $r, int $wo)
    {
        $woRow = DB::table('work_orders as w')
            ->leftJoin('product_variants as v', 'v.id', '=', 'w.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('bom_headers as b', 'b.id', '=', 'w.bom_header_id')
            ->leftJoin('routings as rt', 'rt.id', '=', 'w.routing_id')
            ->leftJoin('projects as pj', 'pj.id', '=', 'w.project_id')
            ->leftJoin('project_components as pc', 'pc.id', '=', 'w.project_component_id')
            ->leftJoin('location_stores as ls', 'ls.id', '=', 'w.store_id')
            ->where('w.id', $wo)
            ->whereIn('w.company_id', current_company_ids())
            ->selectRaw("
               w.*, v.sku as variant_sku, COALESCE(p.product_name,'') as product_name,
               b.bom_code, rt.name as routing_name, ls.name as store_name,
               pj.project_code, pj.project_name, pc.name as component_name, pc.code as component_code
            ")
            ->firstOrFail();

        return view('production.work_orders.show', ['wo' => $woRow]);
    }

    public function release(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $this->svc->release($row);
        $this->audit('released', "Work order {$row->work_order_number} released.", $row);
        return response()->json(['message'=>'Work Order released.']);
    }

    public function start(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $this->svc->start($row);
        $this->audit('started', "Work order {$row->work_order_number} started.", $row);
        return response()->json(['message'=>'Work Order started.']);
    }

    public function pause(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $this->svc->pause($row);
        $this->audit('paused', "Work order {$row->work_order_number} paused.", $row);
        return response()->json(['message'=>'Work Order paused.']);
    }

    public function cancel(Request $r, int $wo)
    {
        $data = $r->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $this->svc->cancel($row, $data['reason'] ?? null);
        $this->audit('cancelled', "Work order {$row->work_order_number} cancelled.", $row, ['reason' => $data['reason'] ?? null]);
        $this->notifyWorkOrderEvent($row, 'cancelled', "Work Order {$row->work_order_number} was cancelled." . (!empty($data['reason']) ? ' Reason: ' . $data['reason'] : ''));
        return response()->json(['message'=>'Work Order cancelled.']);
    }

    public function complete(Request $r, int $wo)
    {
        $data = $r->validate([
            'good_qty'  => ['nullable', 'numeric', 'min:0'],
            'scrap_qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $res = $this->svc->complete(
            $row,
            isset($data['good_qty']) ? (float) $data['good_qty'] : null,
            isset($data['scrap_qty']) ? (float) $data['scrap_qty'] : null,
        );
        $this->audit('completed', "Work order {$row->work_order_number} completed.", $row, ['summary' => $res]);
        $this->notifyWorkOrderEvent($row, 'completed', "Work Order {$row->work_order_number} was completed" . (!empty($res['project_cost_created']) ? ', and cost was recorded against your project.' : '.'));
        return response()->json(['message'=>'Work Order completed.', 'summary'=>$res]);
    }

    public function close(Request $r, int $wo)
    {
        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $this->svc->close($row);
        $this->audit('closed', "Work order {$row->work_order_number} closed.", $row);
        return response()->json(['message'=>'Work Order closed.']);
    }

    public function uncomplete(Request $r, int $wo)
    {
        $data = $r->validate(['reason' => ['required', 'string', 'max:500']]);

        $row = DB::table('work_orders')->where('id', $wo)->whereIn('company_id', current_company_ids())->firstOrFail();
        $res = $this->svc->uncomplete($row, $data['reason']);
        $this->audit('uncompleted', "Work order {$row->work_order_number} completion reversed.", $row, ['reason' => $data['reason'], 'summary' => $res]);
        $this->notifyWorkOrderEvent($row, 'reopened for correction', "Work Order {$row->work_order_number}'s completion was reversed: {$data['reason']}");
        return response()->json(['message'=>'Work Order completion reversed.', 'summary'=>$res]);
    }

    /**
     * Only a project-tagged Work Order has a resolvable recipient (the
     * project's manager) - a standalone WO has no owner/requester column to
     * notify at all, so this silently no-ops for those rather than
     * inventing a broadcast-to-everyone mechanism.
     */
    private function notifyWorkOrderEvent(object $row, string $eventLabel, string $message): void
    {
        if (empty($row->project_id)) {
            return;
        }

        $project = DB::table('projects')->where('id', $row->project_id)->first();
        if (!$project || empty($project->project_manager_id)) {
            return;
        }

        $user = DB::table('users')->where('id', $project->project_manager_id)->first();
        if (!$user) {
            return;
        }

        \App\Services\EventNotifier::notify([[
            'email' => $user->email,
            'name' => $user->name,
            'user_id' => $user->id,
        ]], [
            'subject' => "Work Order {$row->work_order_number} " . ucfirst($eventLabel),
            'heading' => 'Work Order ' . ucfirst($eventLabel),
            'title' => 'Work Order ' . ucfirst($eventLabel),
            'message' => $message,
            'lines' => ['Work Order' => $row->work_order_number, 'Project' => $project->project_name],
            'type' => 'production',
            'reference_type' => 'work_order',
            'reference_id' => $row->id,
            'view_url' => url('/admin/production/work-orders/' . $row->id),
        ]);
    }

    public function export(Request $r)
    {
        $workOrders = DB::table('work_orders as w')
            ->leftJoin('product_variants as v', 'v.id', '=', 'w.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('bom_headers as b', 'b.id', '=', 'w.bom_header_id')
            ->leftJoin('routings as rt', 'rt.id', '=', 'w.routing_id')
            ->leftJoin('location_stores as ls', 'ls.id', '=', 'w.store_id')
            ->whereIn('w.company_id', current_company_ids())
            ->when($r->filled('from'), fn ($q) => $q->whereDate('w.created_at', '>=', $r->from))
            ->when($r->filled('to'), fn ($q) => $q->whereDate('w.created_at', '<=', $r->to))
            ->when($r->filled('status'), fn ($q) => $q->where('w.status', $r->status))
            ->when($r->filled('store_id'), fn ($q) => $q->where('w.store_id', $r->store_id))
            ->orderByDesc('w.id')
            ->selectRaw("
                w.id, w.work_order_number, w.status, w.quantity_to_produce, w.start_date, w.end_date,
                w.material_cost, w.total_cost, w.created_at,
                v.sku as variant_sku, COALESCE(p.product_name,'') as product_name,
                b.bom_code, rt.name as routing_name, ls.name as store_name
            ")
            ->get();

        $type = $r->get('type');

        if ($type === 'excel') {
            $this->audit(
                action: 'export.excel',
                description: 'Exported work orders to Excel',
                meta: ['filters' => $r->only(['from', 'to', 'status', 'store_id']), 'count' => $workOrders->count()]
            );

            return Excel::download(new WorkOrderExport($workOrders), 'work-orders.xlsx');
        }

        if ($type === 'pdf') {
            $this->audit(
                action: 'export.pdf',
                description: 'Exported work orders to PDF',
                meta: ['filters' => $r->only(['from', 'to', 'status', 'store_id']), 'count' => $workOrders->count()]
            );

            $pdf = Pdf::loadView('production.work_orders.pdf', [
                'workOrders' => $workOrders,
                'company'    => pdf_company_branding(),
            ]);

            return $pdf->download('work-orders.pdf');
        }

        return back()->with('error', 'Unknown export type.');
    }

    private function audit(string $action, string $description, $subject = null, array $meta = []): void
    {
        \App\Models\AuditLog::create([
            'user_id'      => auth()->id(),
            'module'       => 'production.work_orders',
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
