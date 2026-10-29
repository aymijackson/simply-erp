<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\Inventory\Models\StockIssue;
use Modules\Inventory\Models\StockIssueLine;
use App\Models\AuditLog;
use App\Models\LocationStore;
use Modules\HRM\Models\Employee;
use Modules\Inventory\Models\Product\ProductVariant;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Modules\Inventory\Services\StockIssueService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Inventory\Exports\StockIssueExport;

class StockIssueController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:inventory.stock.issues.view')->only([
            'index', 'datatable', 'show', 'edit', 'linesDatatable',
            'fetch_variants', 'fetch_variant_qty', 'employeesLookup',
            'loansIndex', 'loansDatatable',
        ]);
        $this->middleware('permission:inventory.stock.issues.create')->only(['store']);
        $this->middleware('permission:inventory.stock.issues.edit')->only(['update']);
        $this->middleware('permission:inventory.stock.issues.delete')->only(['destroy']);
        $this->middleware('permission:inventory.stock.issues.approve')->only(['approve']);
        $this->middleware('permission:inventory.stock.issues.post')->only(['post']);
        $this->middleware('permission:inventory.stock.issues.unpost')->only(['unpost']);
        $this->middleware('permission:inventory.stock.issues.export')->only(['export']);
        $this->middleware('permission:inventory.stock.issues.acknowledge')->only(['acknowledge', 'markLineReturned']);
    }

    /**
     * Recipient picker lookup, scoped to inventory's own permission rather
     * than reusing HRM's EmployeeController::select2() (which requires
     * hrm.employees.view - storekeepers issuing stock shouldn't need an
     * unrelated HRM permission just to pick who's receiving an item).
     */
    public function employeesLookup(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $employees = Employee::query()
            ->where('is_active', true)
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('first_name', 'like', "%{$q}%")
                        ->orWhere('last_name', 'like', "%{$q}%")
                        ->orWhere('employee_code', 'like', "%{$q}%");
                });
            })
            ->orderBy('first_name')
            ->limit(20)
            ->get(['id', 'first_name', 'last_name', 'employee_code']);

        return response()->json($employees->map(fn ($e) => [
            'id' => $e->id,
            'text' => trim($e->employee_code.' - '.$e->full_name),
        ]));
    }

    /* ---------------------------------------------------------
     * AJAX: variant lookup, scoped to a store (in-stock only,
     * with live availability) and optionally to one product -
     * same cascading Product -> Variant pattern used by Stock
     * Entries / Stock Transfers. (NO audit - read-only lookup)
     * --------------------------------------------------------- */
    public function fetch_variants(Request $req)
    {
        $q = $req->get('q', '');
        $storeId = $req->integer('store_id') ?: null;
        $productId = $req->integer('product_id') ?: null;

        $query = ProductVariant::query()->with('product:id,product_name');

        if ($storeId) {
            $inStockIds = DB::table('v_stock_levels')
                ->where('location_store_id', $storeId)
                ->where('qty_on_hand', '>', 0)
                ->pluck('product_variant_id');

            $query->whereIn('id', $inStockIds);
        }

        if ($productId) {
            $query->where('product_id', $productId);
            if ($q) {
                $query->where('sku', 'like', "%$q%");
            }
        } elseif ($q) {
            $query->where(function ($qq) use ($q) {
                $qq->where('sku', 'like', "%$q%")
                    ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%$q%"));
            });
        }

        $variants = $query->orderBy('sku')->limit(30)->get(['id', 'product_id', 'sku', 'item_type']);

        $qtyByVariant = $storeId
            ? DB::table('v_stock_levels')
                ->where('location_store_id', $storeId)
                ->whereIn('product_variant_id', $variants->pluck('id'))
                ->selectRaw('product_variant_id, SUM(qty_on_hand) as qty')
                ->groupBy('product_variant_id')
                ->pluck('qty', 'product_variant_id')
            : collect();

        return response()->json(
            $variants->map(function ($v) use ($qtyByVariant) {
                $pname = optional($v->product)->product_name;
                $avail = $qtyByVariant[$v->id] ?? null;
                $text = $v->sku . ($pname ? " — {$pname}" : '') . ($v->item_type === 'tool' ? ' [TOOL]' : '') . ($avail !== null ? " (Avail: {$avail})" : '');

                return [
                    'id' => $v->id,
                    'text' => $text,
                    'available' => $avail !== null ? (float) $avail : null,
                    'item_type' => $v->item_type,
                ];
            })->values()
        );
    }

    /** Fallback single-variant availability lookup (edit-mode pre-fill, when the pre-rendered select2 option has no 'available' data attached). NO audit. */
    public function fetch_variant_qty(Request $req)
    {
        $storeId = $req->integer('store_id');
        $variantId = $req->integer('variant_id');

        if (!$storeId || !$variantId) {
            return response()->json(['available' => 0]);
        }

        $available = (float) DB::table('v_stock_levels')
            ->where('location_store_id', $storeId)
            ->where('product_variant_id', $variantId)
            ->value('qty_on_hand');

        return response()->json(['available' => max(0, $available)]);
    }

    /* ---------------------------------------------------------
     * Index
     * --------------------------------------------------------- */
    public function index()
    {
        $stores = LocationStore::orderBy('name')->get(['id', 'name']);

        $kpis = [
            'total'    => StockIssue::count(),
            'draft'    => StockIssue::where('status', 'draft')->count(),
            'approved' => StockIssue::where('status', 'approved')->count(),
            'posted'   => StockIssue::where('status', 'posted')->count(),
        ];

        return view('inventory.stock.issues.index', compact('stores', 'kpis'));
    }

    /* ---------------------------------------------------------
     * Datatable (NO audit)
     * --------------------------------------------------------- */
    public function datatable()
    {
        $q = StockIssue::with('fromStore')
            ->orderBy('id', 'DESC')
            ->select(['id','issue_no','from_store_id','status','issue_type','bom_header_id','sales_delivery_id','created_at','posted_at']);

        return datatables()->eloquent($q)
            ->addColumn('posted_at', fn($r) => optional($r->posted_at)->format('d-m-Y h:i a') ?? '-')
            ->addColumn('store', fn($r) => $r->fromStore->name)
            ->addColumn('status', fn($r) => match ($r->status) {
                'draft'    => '<span class="badge bg-secondary">Draft</span>',
                'approved' => '<span class="badge bg-warning text-dark">Approved</span>',
                'posted'   => '<span class="badge bg-success">Posted</span>',
                default    => '<span class="badge bg-light text-dark">'.ucfirst($r->status).'</span>',
            })
            ->addColumn('actions', fn($r) =>
                view('inventory.stock.issues.partials.actions', compact('r'))
            )
            ->rawColumns(['status', 'actions'])
            ->make(true);
    }

    /* ---------------------------------------------------------
     * Store (CREATE draft) — AUDIT
     * --------------------------------------------------------- */
    public function store(Request $r)
    {
        $data = $this->validated($r);

        $issue = DB::transaction(function () use ($data) {
            $hdr = StockIssue::create($data['header'] + [
                'issue_no' => $this->nextNumber($data['header']['issue_type']),
                'requested_by' => auth()->id(),
                'status' => 'draft',
            ]);

            $hdr->lines()->createMany($data['lines']);

            return $hdr;
        });

        $this->audit(
            action: 'create',
            description: 'Created stock issue draft',
            subject: $issue,
            meta: [
                'issue_no'  => $issue->issue_no,
                'store_id'  => $issue->from_store_id,
                'lines'     => $issue->lines()->count(),
            ]
        );

        return response()->json([
            'id' => $issue->id,
            'message' => 'Issue saved (draft).'
        ]);
    }

    /* ---------------------------------------------------------
     * Edit-hydration JSON (view-permission gated - read only)
     * --------------------------------------------------------- */
    public function edit(StockIssue $issue)
    {
        $issue->load(['lines.variant.product:id,product_name', 'project:id,project_code,project_name', 'projectComponent:id,name,code']);

        return response()->json([
            'id'                => $issue->id,
            'issue_type'        => $issue->issue_type,
            'from_store_id'     => $issue->from_store_id,
            'reference'         => $issue->reference,
            'reason'            => $issue->reason,
            'issue_date'        => optional($issue->issue_date)->format('Y-m-d'),
            'status'            => $issue->status,
            'bom_header_id'     => $issue->bom_header_id,
            'sales_delivery_id' => $issue->sales_delivery_id,
            'project_id'           => $issue->project_id,
            'project_label'        => $issue->project ? trim(($issue->project->project_code ?? '') . ' - ' . ($issue->project->project_name ?? '')) : null,
            'project_component_id' => $issue->project_component_id,
            'component_label'      => $issue->projectComponent ? trim(($issue->projectComponent->code ? $issue->projectComponent->code.' - ' : '').$issue->projectComponent->name) : null,
            'lines' => $issue->lines->map(fn ($l) => [
                'product_variant_id' => $l->product_variant_id,
                'product_id'         => $l->variant?->product_id,
                'item_type'          => $l->variant?->item_type,
                'variant_label'      => $l->variant
                    ? $l->variant->sku . ' — ' . ($l->variant->product?->product_name ?? '') . ($l->variant->item_type === 'tool' ? ' [TOOL]' : '')
                    : null,
                'product_label'      => $l->variant?->product?->product_name,
                'qty'                => (float) $l->qty,
                'unit_cost'          => $l->unit_cost !== null ? (float) $l->unit_cost : null,
                'expected_return_date' => optional($l->expected_return_date)->format('Y-m-d'),
            ])->values(),
        ]);
    }

    /* ---------------------------------------------------------
     * Update (edit a draft/approved issue) — AUDIT
     * --------------------------------------------------------- */
    public function update(Request $r, StockIssue $issue)
    {
        // Standard practice, matching Stock Entries/Transfers: a posted
        // issue is a committed ledger transaction, not a draft to rewrite.
        // Unpost first (its own audited action), then edit, then post again.
        if ($issue->status === 'posted') {
            return response()->json([
                'message' => 'This issue is posted. Unpost it first to make changes, then post again.',
            ], 422);
        }

        $data = $this->validated($r);
        $before = $this->snapshot($issue);

        DB::transaction(function () use ($issue, $data) {
            $issue->update($data['header']);
            $issue->lines()->delete();
            $issue->lines()->createMany($data['lines']);
        });

        $after = $this->snapshot($issue->fresh('lines'));

        $this->audit(
            action: 'update',
            description: 'Updated stock issue ' . $issue->issue_no,
            subject: $issue,
            meta: ['before' => $before, 'after' => $after]
        );

        return response()->json(['message' => 'Issue updated.']);
    }

    /* ---------------------------------------------------------
     * Destroy (delete a draft issue only) — AUDIT
     * --------------------------------------------------------- */
    public function destroy(StockIssue $issue)
    {
        if ($issue->status !== 'draft') {
            return response()->json([
                'message' => 'Only draft issues can be deleted.',
            ], 422);
        }

        $meta = $this->snapshot($issue);

        $issue->lines()->delete();
        $issue->delete();

        $this->audit(
            action: 'delete',
            description: 'Deleted stock issue ' . ($meta['issue_no'] ?? '#'.$issue->id),
            subject: null,
            meta: $meta
        );

        return response()->json(['message' => 'Issue deleted.']);
    }

    /* ---------------------------------------------------------
     * Approve — AUDIT
     * --------------------------------------------------------- */
    public function approve(StockIssue $issue)
    {
        if ($issue->status !== 'draft') {
            return response()->json([
                'message' => 'Only draft issues can be approved'
            ], 422);
        }

        $issue->update([
            'status'      => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        $this->audit(
            action: 'approve',
            description: 'Approved stock issue',
            subject: $issue,
            meta: [
                'issue_no' => $issue->issue_no,
            ]
        );

        return response()->json(['message' => 'Issue approved']);
    }

    /* ---------------------------------------------------------
     * Post — AUDIT (CRITICAL)
     * --------------------------------------------------------- */
    public function post(StockIssue $issue, StockIssueService $service)
    {
        try {
            $service->post($issue->loadMissing('lines.variant'));
            $fresh = $issue->fresh();

            $this->audit(
                action: 'post',
                description: 'Posted stock issue',
                subject: $fresh,
                meta: [
                    'issue_no' => $fresh->issue_no,
                    'store_id' => $fresh->from_store_id,
                    'lines'    => $fresh->lines()->count(),
                ]
            );

            return response()->json([
                'id'        => $fresh->id,
                'status'    => $fresh->status,
                'posted_at' => optional($fresh->posted_at)->toDateTimeString(),
                'message'   => 'Issue posted successfully.',
            ]);

        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'message' => 'Post failed',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /* ---------------------------------------------------------
     * Unpost — AUDIT
     * --------------------------------------------------------- */
    public function unpost(StockIssue $issue, StockIssueService $service)
    {
        try {
            $before = $this->snapshot($issue);
            $service->unpost($issue);

            $this->audit(
                action: 'unpost',
                description: 'Unposted stock issue ' . $issue->issue_no,
                subject: $issue->fresh(),
                meta: ['before' => $before]
            );

            return response()->json(['message' => 'Issue unposted.']);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    /* ---------------------------------------------------------
     * Acknowledge receipt — three methods: the recipient signs
     * (drawn signature), the recipient enters their own password
     * (verified via Hash::check against their employees row, no
     * login/session involved), or the storekeeper records it on the
     * recipient's behalf when they're not immediately available
     * (clearly flagged as 'proxy' everywhere this is displayed) — AUDIT
     * --------------------------------------------------------- */
    public function acknowledge(Request $request, StockIssue $issue)
    {
        if ($issue->status === 'draft') {
            return response()->json(['message' => 'This issue must be approved before receipt can be acknowledged.'], 422);
        }

        if ($issue->isAcknowledged()) {
            return response()->json(['message' => 'This issue has already been acknowledged.'], 422);
        }

        $method = $request->input('ack_method');

        $validator = Validator::make($request->all(), [
            'ack_method' => ['required', 'in:signature,password,proxy'],
            'recipient_employee_id' => ['required', 'integer', 'exists:employees,id'],
            'password' => ['required_if:ack_method,password', 'string'],
            'signature' => ['required_if:ack_method,signature', 'string'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $validator->validated();
        $recipient = Employee::findOrFail($data['recipient_employee_id']);

        $update = [
            'recipient_employee_id' => $recipient->id,
            'ack_method' => $method,
            'acknowledged_at' => now(),
        ];

        if ($method === 'password') {
            if (!Hash::check($data['password'], $recipient->password)) {
                return response()->json(['message' => 'That password is incorrect.'], 422);
            }
        }

        if ($method === 'signature') {
            if (!preg_match('/^data:image\/png;base64,/', $data['signature'])) {
                return response()->json(['message' => 'Invalid signature data.'], 422);
            }
            $bytes = base64_decode(substr($data['signature'], strpos($data['signature'], ',') + 1));
            $path = 'stock-issue-signatures/'.$issue->id.'-'.now()->timestamp.'.png';
            Storage::disk('uploads')->put($path, $bytes);
            $update['ack_signature_path'] = $path;
        }

        if ($method === 'proxy') {
            $update['acknowledged_by_user_id'] = auth()->id();
        }

        $issue->update($update);

        $this->audit(
            action: 'acknowledge',
            description: $method === 'proxy'
                ? "Receipt recorded by storekeeper on behalf of {$recipient->full_name}"
                : "Receipt acknowledged by {$recipient->full_name} via {$method}",
            subject: $issue,
            meta: ['issue_no' => $issue->issue_no, 'ack_method' => $method, 'recipient_employee_id' => $recipient->id]
        );

        return response()->json(['message' => 'Receipt acknowledged.']);
    }

    /* ---------------------------------------------------------
     * Mark a loaned line (tool) as returned — AUDIT
     * --------------------------------------------------------- */
    public function markLineReturned(StockIssueLine $line)
    {
        if (!$line->isLoan()) {
            return response()->json(['message' => 'This line was not issued as a loan.'], 422);
        }

        if ($line->isReturned()) {
            return response()->json(['message' => 'This line is already marked as returned.'], 422);
        }

        $line->update(['returned_at' => now()]);

        $this->audit(
            action: 'line.returned',
            description: 'Marked loaned item as returned',
            subject: $line->issue,
            meta: ['stock_issue_line_id' => $line->id, 'product_variant_id' => $line->product_variant_id]
        );

        return response()->json(['message' => 'Item marked as returned.']);
    }

    /* ---------------------------------------------------------
     * Borrowed/loaned stock (tools etc.) - every line with an
     * expected_return_date, across every issue, in one place rather
     * than having to open each Stock Issue individually to see what's
     * out and overdue. (NO audit - read-only report)
     * --------------------------------------------------------- */
    public function loansIndex()
    {
        $base = StockIssueLine::whereNotNull('expected_return_date');

        $kpis = [
            'active'   => (clone $base)->whereNull('returned_at')->count(),
            'overdue'  => (clone $base)->whereNull('returned_at')->whereDate('expected_return_date', '<', now()->toDateString())->count(),
            'returned' => (clone $base)->whereNotNull('returned_at')->count(),
        ];

        return view('inventory.stock.loans.index', compact('kpis'));
    }

    public function loansDatatable(Request $request)
    {
        $query = StockIssueLine::whereNotNull('expected_return_date')
            ->with([
                'variant:id,product_id,sku,item_type',
                'variant.product:id,product_name',
                'issue:id,issue_no,status,recipient_employee_id',
                'issue.recipient:id,first_name,last_name,employee_code',
            ])
            ->when($request->filled('status'), function ($q) use ($request) {
                match ($request->status) {
                    'overdue' => $q->whereNull('returned_at')->whereDate('expected_return_date', '<', now()->toDateString()),
                    'active' => $q->whereNull('returned_at')->whereDate('expected_return_date', '>=', now()->toDateString()),
                    'returned' => $q->whereNotNull('returned_at'),
                    default => null,
                };
            });

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->orderBy('expected_return_date')->offset($start)->limit($length)->get();

        $canReturn = auth()->user()?->can('inventory.stock.issues.acknowledge');

        $data = $rows->map(function ($line) use ($canReturn) {
            $statusBadge = match (true) {
                $line->isReturned() => '<span class="badge bg-success">Returned '.$line->returned_at->format('d-m-Y').'</span>',
                $line->isOverdue()  => '<span class="badge bg-danger">Overdue</span>',
                default             => '<span class="badge bg-warning text-dark">On Loan</span>',
            };

            $recipient = $line->issue?->recipient;

            return [
                'sku'            => $line->variant?->sku ?? '[deleted variant]',
                'product_name'   => $line->variant?->product?->product_name ?? '[deleted product]',
                'item_type'      => $line->variant?->item_type === 'tool' ? '<span class="badge bg-info text-dark">Tool</span>' : ($line->variant?->item_type ?? '—'),
                'qty'            => number_format((float) $line->qty, 2),
                'issue_no'       => $line->issue
                    ? '<a href="'.route('admin.inventory.stock_issues.show', $line->issue->id).'">'.$line->issue->issue_no.'</a>'
                    : '—',
                'recipient'      => $recipient ? $recipient->full_name : 'Not yet acknowledged',
                'expected_return_date' => optional($line->expected_return_date)->format('d-m-Y'),
                'status'         => $statusBadge,
                'actions'        => ($canReturn && !$line->isReturned())
                    ? '<button class="btn btn-sm btn-outline-success mark-returned" data-id="'.$line->id.'"><i class="fas fa-undo"></i> Mark Returned</button>'
                    : '',
            ];
        });

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    /* ---------------------------------------------------------
     * Export (Excel/PDF), filtered — AUDIT
     * --------------------------------------------------------- */
    public function export(Request $request)
    {
        $issues = StockIssue::with(['fromStore', 'lines'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->when($request->filled('store_id'), fn ($q) => $q->where('from_store_id', $request->store_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('id')
            ->get();

        $type = $request->get('type');

        if ($type === 'excel') {
            $this->audit(
                action: 'export.excel',
                description: 'Exported stock issues to Excel',
                subject: null,
                meta: ['filters' => $request->only(['from', 'to', 'store_id', 'status']), 'count' => $issues->count()]
            );

            return Excel::download(new StockIssueExport($issues), 'stock-issues.xlsx');
        }

        if ($type === 'pdf') {
            $this->audit(
                action: 'export.pdf',
                description: 'Exported stock issues to PDF',
                subject: null,
                meta: ['filters' => $request->only(['from', 'to', 'store_id', 'status']), 'count' => $issues->count()]
            );

            $pdf = Pdf::loadView('inventory.stock.issues.pdf', [
                'issues'  => $issues,
                'company' => pdf_company_branding(),
            ]);

            return $pdf->download('stock-issues.pdf');
        }

        return back()->with('error', 'Unknown export type.');
    }

    /* ---------------------------------------------------------
     * Show (NO audit – intentional)
     * --------------------------------------------------------- */
    public function show(StockIssue $issue)
    {
        $issue->load([
            'fromStore',
            'lines.variant.product',
            'project:id,project_code,project_name',
            'projectComponent:id,name,code',
            'recipient:id,first_name,last_name,employee_code',
            'acknowledgedByUser:id,name',
        ]);

        return view('inventory.stock.issues.show', compact('issue'));
    }

    /* ---------------------------------------------------------
     * Lines datatable (NO audit)
     * --------------------------------------------------------- */
    public function linesDatatable(StockIssue $issue)
    {
        $q = $issue->lines()->with('variant.product');

        return datatables()->eloquent($q)
            ->addColumn('sku', fn($l) => $l->variant?->sku ?? '[deleted variant]')
            ->addColumn('name', fn($l) => $l->variant?->product?->product_name ?? '[deleted product]')
            ->addColumn('qty', fn($l) => number_format($l->qty, 4))
            ->addColumn('u_cost', fn($l) => number_format($l->unit_cost, 2))
            ->addColumn('value', fn($l) => number_format($l->value, 2))
            ->addColumn('loan_status', function ($l) {
                if (!$l->isLoan()) {
                    return '<span class="text-muted">—</span>';
                }
                if ($l->isReturned()) {
                    return '<span class="badge bg-success">Returned '.$l->returned_at->format('d-m-Y').'</span>';
                }
                $due = $l->expected_return_date->format('d-m-Y');
                return $l->isOverdue()
                    ? '<span class="badge bg-danger">Overdue (due '.$due.')</span>'
                    : '<span class="badge bg-warning text-dark">On loan (due '.$due.')</span>';
            })
            ->addColumn('loan_action', function ($l) {
                if ($l->isLoan() && !$l->isReturned() && auth()->user()?->can('inventory.stock.issues.acknowledge')) {
                    return '<button class="btn btn-sm btn-outline-success mark-returned" data-id="'.$l->id.'"><i class="fas fa-undo"></i> Mark Returned</button>';
                }
                return '';
            })
            ->rawColumns(['loan_status', 'loan_action'])
            ->make(true);
    }

    /* ---------------------------------------------------------
     * Shared validation + helpers
     * --------------------------------------------------------- */
    protected function validated(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'issue_type'                 => ['required', 'in:normal,supp_return,bom,sales,scrap,transfer,requisition'],
            'from_store_id'              => ['required', 'integer', 'exists:location_stores,id'],
            'reference'                  => ['nullable', 'string', 'max:255'],
            'reason'                     => ['nullable', 'string', 'max:255'],
            'issue_date'                 => ['nullable', 'date'],
            'bom_header_id'              => ['nullable', 'integer'],
            'sales_delivery_id'          => ['nullable', 'integer'],
            'project_id'                 => ['nullable', 'integer', 'exists:projects,id'],
            'project_component_id'       => ['nullable', 'integer', 'exists:project_components,id'],
            'lines'                      => ['required', 'array', 'min:1'],
            'lines.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'lines.*.qty'                => ['required', 'numeric', 'min:0.001'],
            'lines.*.unit_cost'          => ['nullable', 'numeric', 'min:0'],
            'lines.*.expected_return_date' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $validator->validated();

        $variantIds = array_column($data['lines'], 'product_variant_id');
        if (count($variantIds) !== count(array_unique($variantIds))) {
            throw ValidationException::withMessages([
                'lines' => 'The same variant appears in more than one line. Combine them into a single line instead.',
            ]);
        }

        $lines = array_map(fn ($ln) => [
            'product_variant_id' => (int) $ln['product_variant_id'],
            'qty'                => (float) $ln['qty'],
            'unit_cost'          => (float) ($ln['unit_cost'] ?? 0),
            'value'              => (float) $ln['qty'] * (float) ($ln['unit_cost'] ?? 0),
            'expected_return_date' => $ln['expected_return_date'] ?? null,
        ], $data['lines']);

        return [
            'header' => [
                'issue_type'        => $data['issue_type'],
                'from_store_id'     => $data['from_store_id'],
                'reference'         => $data['reference'] ?? null,
                'reason'            => $data['reason'] ?? null,
                'issue_date'        => $data['issue_date'] ?? now()->toDateString(),
                'bom_header_id'     => $data['bom_header_id'] ?? null,
                'sales_delivery_id' => $data['sales_delivery_id'] ?? null,
                'project_id'           => $data['project_id'] ?? null,
                'project_component_id' => $data['project_component_id'] ?? null,
            ],
            'lines' => $lines,
        ];
    }

    private function snapshot(StockIssue $issue): array
    {
        return [
            'issue_no'              => $issue->issue_no,
            'issue_type'            => $issue->issue_type,
            'from_store_id'         => $issue->from_store_id,
            'status'                => $issue->status,
            'project_id'            => $issue->project_id,
            'project_component_id'  => $issue->project_component_id,
            'lines'                 => $issue->lines->map(fn ($l) => $l->only(['product_variant_id', 'qty', 'unit_cost']))->toArray(),
        ];
    }

    protected function nextNumber(string $type = 'normal'): string
    {
        $prefix = match ($type) {
            'sales'       => 'SIS',
            'bom'         => 'BIS',
            'scrap'       => 'SCR',
            'supp_return' => 'SRT',
            default       => 'ISS',
        };

        $latest = StockIssue::where('issue_no', 'like', $prefix.'-%')
            ->orderByDesc('id')
            ->value('issue_no');

        $lastSeq = 0;
        if ($latest) {
            $parts = explode('-', $latest);
            $lastSeq = (int) end($parts);
        }

        $seq = $lastSeq + 1;

        return $prefix . '-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);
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
            'module'       => 'inventory.stock.issues',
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
