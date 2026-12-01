<?php

namespace Modules\Sales\Http\Controllers;

use App\Models\AuditLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Projects\Models\Project;
use Modules\Sales\Exports\BoqExport;
use Modules\Sales\Models\Boq;
use Modules\Sales\Models\SalesQuoteCatalogItem;
use Yajra\DataTables\Facades\DataTables;

class BoqController extends Controller
{
    public function index()
    {
        return view('sales.boqs.index');
    }

    public function datatable(Request $request)
    {
        $q = Boq::query()
            ->whereIn('company_id', current_company_ids())
            ->with('customer:id,name')
            ->withSum('lines', 'amount')
            ->orderByDesc('id');

        return DataTables::of($q)
            ->addColumn('customer', fn ($r) => $r->customer?->name ?? '—')
            ->addColumn('boq_date_fmt', fn ($r) => optional($r->boq_date)->format('d-m-Y'))
            ->addColumn('total_fmt', fn ($r) => number_format((float) $r->lines_sum_amount, 2))
            ->addColumn('status_badge', fn ($r) => '<span class="badge bg-'.($r->status === 'issued' ? 'success' : 'secondary').'">'.strtoupper($r->status).'</span>')
            ->addColumn('actions', fn ($r) => view('sales.boqs.partials.actions', ['r' => $r])->render())
            ->rawColumns(['status_badge', 'actions'])
            ->make(true);
    }

    public function create(Request $request)
    {
        $presetProject = null;
        if ($request->filled('project_id')) {
            $presetProject = Project::whereIn('company_id', current_company_ids())->find($request->project_id);
        }

        // after a failed submit, old('customer_id') only has the raw id - resolve
        // its name here so the select2 can restore a readable label, not just the id
        $oldCustomer = null;
        if (old('customer_id')) {
            $oldCustomer = \Modules\CRM\Models\Customer::whereIn('company_id', current_company_ids())->find(old('customer_id'));
        }

        return view('sales.boqs.create', [
            'company' => pdf_company_branding(),
            'presetProject' => $presetProject,
            'oldCustomer' => $oldCustomer,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateBoq($request);
        $companyId = current_company_id();
        $rawProject = $request->input('project_id');

        $boq = DB::transaction(function () use ($data, $companyId, $rawProject) {
            $project = $this->resolveProject($rawProject, $companyId, current_company_ids());

            $hdr = Boq::create(array_merge($data['header'], [
                'company_id'   => $companyId,
                'project_id'   => $project->id,
                'project_name' => $project->project_name,
                'boq_no'       => $this->nextBoqNo($companyId),
                'status'       => 'draft',
                'created_by'   => auth()->id(),
                'updated_by'   => auth()->id(),
            ]));

            $this->saveSectionsAndLines($hdr, $data);

            return $hdr;
        });

        $this->audit('create', 'Created Bill of Quantities draft', $boq, ['boq_no' => $boq->boq_no]);

        return redirect()->route('admin.sales.boqs.show', $boq->id)->with('success', 'Bill of Quantities created.');
    }

    public function show(Boq $boq)
    {
        $this->authorizeCompany($boq);
        $boq->load(['customer', 'customerSite', 'sections', 'lines.variant.product', 'lines.variant.primaryImage', 'lines.variant.activeImages', 'lines.catalogItem']);

        return view('sales.boqs.show', ['boq' => $boq, 'company' => pdf_company_branding()]);
    }

    public function edit(Boq $boq)
    {
        $this->authorizeCompany($boq);

        if ($boq->status !== 'draft') {
            return redirect()->route('admin.sales.boqs.show', $boq->id)->with('error', 'Only draft BoQs can be edited.');
        }

        $boq->load(['customer', 'sections', 'lines.variant.product', 'lines.catalogItem']);

        $sectionIndexById = [];
        $sections = $boq->sections->values()->map(function ($s, $i) use (&$sectionIndexById) {
            $sectionIndexById[$s->id] = $i;
            return ['title' => $s->title, 'code' => $s->code, 'note' => $s->note];
        });

        $lines = $boq->lines->sortBy('id')->values()->map(function ($l) use ($sectionIndexById) {
            $sourceLabel = $l->product_variant_id
                ? trim(($l->variant?->sku ?? '').' — '.($l->variant?->product?->product_name ?? '').' (inventory)')
                : ($l->catalog_item_id ? trim(($l->catalogItem?->code ? $l->catalogItem->code.' — ' : '').($l->catalogItem?->description ?? '').' (catalog)') : null);

            return [
                'product_variant_id' => $l->product_variant_id,
                'catalog_item_id'    => $l->catalog_item_id,
                'section_index'      => $l->section_id ? ($sectionIndexById[$l->section_id] ?? null) : null,
                'description'        => $l->description,
                'uom'                => $l->uom,
                'qty'                => $l->qty !== null ? (float) $l->qty : null,
                'unit_price'         => $l->unit_price !== null ? (float) $l->unit_price : null,
                'is_lump_sum'        => (bool) $l->is_lump_sum,
                'amount'             => (float) $l->amount,
                'source_label'       => $sourceLabel,
            ];
        });

        return view('sales.boqs.edit', [
            'boq' => $boq,
            'boqPrefill' => ['customer_id' => $boq->customer_id, 'customer_label' => $boq->customer->name ?? null, 'sections' => $sections, 'lines' => $lines],
            'company' => pdf_company_branding(),
        ]);
    }

    public function update(Request $request, Boq $boq)
    {
        $this->authorizeCompany($boq);

        if ($boq->status !== 'draft') {
            return back()->with('error', 'Only draft BoQs can be edited.');
        }

        $data = $this->validateBoq($request);
        $companyId = current_company_id();
        $rawProject = $request->input('project_id');

        DB::transaction(function () use ($data, $boq, $companyId, $rawProject) {
            $project = $this->resolveProject($rawProject, $companyId, current_company_ids());

            $boq->update(array_merge($data['header'], [
                'project_id'   => $project->id,
                'project_name' => $project->project_name,
                'updated_by'   => auth()->id(),
            ]));
            $boq->lines()->delete();
            $boq->sections()->delete();
            $this->saveSectionsAndLines($boq, $data);
        });

        $this->audit('update', 'Updated Bill of Quantities', $boq, ['boq_no' => $boq->boq_no]);

        return redirect()->route('admin.sales.boqs.show', $boq->id)->with('success', 'Bill of Quantities updated.');
    }

    public function destroy(Boq $boq)
    {
        $this->authorizeCompany($boq);

        if ($boq->status !== 'draft') {
            return back()->with('error', 'Only draft BoQs can be deleted.');
        }

        $meta = ['boq_no' => $boq->boq_no];
        $boq->lines()->delete();
        $boq->sections()->delete();
        $boq->delete();

        $this->audit('delete', 'Deleted Bill of Quantities', null, $meta);

        return redirect()->route('admin.sales.boqs.index')->with('success', 'BoQ deleted.');
    }

    public function issue(Boq $boq)
    {
        $this->authorizeCompany($boq);

        if ($boq->status !== 'draft') {
            return response()->json(['message' => 'Only draft BoQs can be issued.'], 422);
        }

        $boq->update(['status' => 'issued', 'updated_by' => auth()->id()]);
        $this->audit('issue', 'Bill of Quantities issued', $boq, ['boq_no' => $boq->boq_no]);

        return response()->json(['message' => 'BoQ marked as issued.']);
    }

    /**
     * Unlocks an issued BoQ back to draft so it can be corrected. Issuing
     * never writes to ProjectCost/GL (confirmed - nothing downstream to
     * unwind), so this is a plain status flip with an audit trail, not a
     * linked-reversal-record pattern like GL journal entries use.
     * reversed_at/reversed_by/reversal_reason stay on the row as history
     * even after it's edited and re-issued.
     */
    public function reverse(Request $request, Boq $boq)
    {
        $this->authorizeCompany($boq);

        if ($boq->status !== 'issued') {
            return response()->json(['message' => 'Only an issued BoQ can be reversed.'], 422);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $boq->update([
            'status' => 'draft',
            'reversed_at' => now(),
            'reversed_by' => auth()->id(),
            'reversal_reason' => $data['reason'],
            'updated_by' => auth()->id(),
        ]);

        $this->audit('reverse', 'Bill of Quantities reversed to draft', $boq, ['boq_no' => $boq->boq_no, 'reason' => $data['reason']]);
        $this->notifyProjectManager($boq, 'BoQ reversed', "BoQ \"{$boq->boq_no}\" was reversed back to draft: {$data['reason']}");

        return response()->json(['message' => 'BoQ reversed to draft.']);
    }

    /** Only resolvable recipient is the linked Project's manager - skipped entirely when unlinked or the actor is that manager. */
    private function notifyProjectManager(Boq $boq, string $title, string $message): void
    {
        $boq->loadMissing('project.projectManager');
        $manager = $boq->project?->projectManager;

        if (!$manager || (int) $manager->id === (int) auth()->id()) {
            return;
        }

        \App\Services\EventNotifier::notify([[
            'email' => $manager->email,
            'name' => $manager->name,
            'user_id' => $manager->id,
        ]], [
            'subject' => $title,
            'heading' => $title,
            'title' => $title,
            'message' => $message,
            'lines' => ['BoQ' => $boq->boq_no, 'Project' => $boq->project_name],
            'type' => 'sales',
            'reference_type' => 'boq',
            'reference_id' => $boq->id,
            'view_url' => route('admin.sales.boqs.show', $boq->id),
        ]);
    }

    public function pdf(Boq $boq)
    {
        $this->authorizeCompany($boq);

        $pdf = Pdf::loadView('sales.boqs.pdf', $this->buildBoqViewModel($boq))->setPaper('a4', 'portrait');

        $this->audit('download_pdf', 'BoQ PDF downloaded', $boq, ['boq_no' => $boq->boq_no]);

        return $pdf->download(($boq->boq_no ?: 'boq-'.$boq->id).'.pdf');
    }

    /** Same render as pdf(), opened inline (no save dialog, no audit noise) so toggling a display setting can be eyeballed without downloading each time. */
    public function preview(Boq $boq)
    {
        $this->authorizeCompany($boq);

        $pdf = Pdf::loadView('sales.boqs.pdf', $this->buildBoqViewModel($boq))->setPaper('a4', 'portrait');

        return $pdf->stream(($boq->boq_no ?: 'boq-'.$boq->id).'.pdf');
    }

    public function excel(Boq $boq)
    {
        $this->authorizeCompany($boq);

        $this->audit('download_excel', 'BoQ Excel downloaded', $boq, ['boq_no' => $boq->boq_no]);

        return Excel::download(new BoqExport($this->buildBoqViewModel($boq)), ($boq->boq_no ?: 'boq-'.$boq->id).'.xlsx');
    }

    public function lineSourceSelect2(Request $request)
    {
        $term = trim((string) $request->get('q', ''));

        $catalog = SalesQuoteCatalogItem::whereIn('company_id', current_company_ids())
            ->where('is_active', true)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('description', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->orderBy('description')
            ->limit(15)
            ->get()
            ->map(fn ($c) => [
                'id' => 'catalog-'.$c->id,
                'text' => ($c->code ? "{$c->code} — " : '').$c->description.' (catalog)',
                'catalog_item_id' => $c->id,
                'product_variant_id' => null,
                'description' => $c->description,
                'uom' => $c->default_uom,
                'unit_price' => (float) $c->default_unit_price,
                'image_url' => $c->image_path ? Storage::disk('uploads')->url($c->image_path) : null,
            ]);

        $variants = ProductVariant::query()
            ->select(['product_variants.id', 'product_variants.sku', 'product_variants.product_id'])
            ->with(['product:id,product_name', 'primaryImage', 'activeImages' => fn ($q) => $q->limit(1)])
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($qq) use ($term) {
                    $qq->where('product_variants.sku', 'like', "%{$term}%")
                        ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%{$term}%"));
                });
            })
            ->orderBy('product_variants.sku')
            ->limit(15)
            ->get()
            ->map(fn ($v) => [
                'id' => 'variant-'.$v->id,
                'text' => $v->sku.($v->product?->product_name ? " — {$v->product->product_name}" : '').' (inventory)',
                'catalog_item_id' => null,
                'product_variant_id' => $v->id,
                'description' => trim($v->sku.' '.($v->product?->product_name ? '— '.$v->product->product_name : '')),
                'uom' => null,
                'unit_price' => null,
                'image_url' => $v->display_image_path ? Storage::disk('public')->url($v->display_image_path) : null,
            ]);

        return response()->json($catalog->concat($variants)->values());
    }

    public function projectSelect2(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = Project::query()
            ->visibleToCompanies(current_company_ids())
            ->when($q !== '', fn ($query) => $query->where('project_name', 'like', "%{$q}%"))
            ->orderBy('project_name')
            ->limit(30)
            ->get()
            ->map(fn ($p) => ['id' => $p->id, 'text' => $p->project_name]);

        return response()->json(['results' => $rows]);
    }

    /** ---------------- Helpers ---------------- */

    /**
     * The "project_id" field is a select2 tag: picking an existing option
     * posts its real numeric id, typing a new name (no match) posts that
     * name as plain text instead - select2's standard tags+ajax behaviour.
     * Resolves to the matching Project, or creates one on the fly (also
     * guards against recreating a duplicate if the typed text happens to
     * exactly match an existing project's name).
     *
     * Lookups must consider every company the project could be visible
     * under ($visibleCompanyIds - owning company_id or a project_companies
     * collaborator) rather than just $homeCompanyId, otherwise picking an
     * existing project owned by a different (but still visible/collaborating)
     * company silently fails the id lookup and falls through to creating a
     * bogus duplicate project literally named after the typed/selected id.
     */
    protected function resolveProject(?string $raw, int $homeCompanyId, array $visibleCompanyIds): Project
    {
        $raw = trim((string) $raw);

        if (ctype_digit($raw)) {
            $existing = Project::visibleToCompanies($visibleCompanyIds)->find((int) $raw);
            if ($existing) {
                return $existing;
            }
        }

        $existing = Project::visibleToCompanies($visibleCompanyIds)->where('project_name', $raw)->first();
        if ($existing) {
            return $existing;
        }

        $nextId = (Project::max('id') ?? 0) + 1;

        return Project::create([
            'company_id'   => $homeCompanyId,
            'project_code' => 'PRJ-'.now()->format('Ymd').'-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT),
            'project_name' => $raw !== '' ? $raw : 'Untitled Project',
            'status'       => 'draft',
            'priority'     => 'medium',
            'budget'       => 0,
            'actual_cost'  => 0,
            'created_by'   => auth()->id(),
            'updated_by'   => auth()->id(),
        ]);
    }

    /**
     * One unified list of groups - every real BoqSection, plus (only if
     * any exist) a synthetic "Other Items" group for lines with no
     * section, so nothing is silently left out of the per-group subtotal
     * or the closing summary. A BoQ's lines normally always sit under a
     * real section (Preliminaries included - it's just a section with no
     * letter code), but the builder UI doesn't hard-require one.
     */
    protected function buildBoqViewModel(Boq $boq): array
    {
        $boq->load(['customer', 'customerSite', 'sections', 'lines.variant.product', 'lines.variant.primaryImage', 'lines.variant.activeImages', 'lines.catalogItem']);

        // the markup line (if any) still counts toward every subtotal/grand
        // total below regardless of show_markup_line - hiding it only
        // affects which rows render, never what's actually being charged
        $showMarkup = (bool) $boq->show_markup_line;
        $renderable = fn ($lines) => $showMarkup ? $lines : $lines->reject->is_markup_line->values();

        $groups = $boq->sections->map(function ($section) use ($boq, $renderable) {
            $allLines = $boq->lines->where('section_id', $section->id)->sortBy('id')->values();

            return [
                'code' => $section->code,
                'title' => $section->title,
                'note' => $section->note,
                'lines' => $renderable($allLines),
                'subtotal' => $allLines->sum('amount'),
            ];
        })->values();

        $ungrouped = $boq->lines->whereNull('section_id')->sortBy('id')->values();
        if ($ungrouped->isNotEmpty()) {
            $groups->push([
                'code' => null,
                'title' => 'Other Items',
                'note' => null,
                'lines' => $renderable($ungrouped),
                'subtotal' => $ungrouped->sum('amount'),
            ]);
        }

        $grandTotal = $groups->sum('subtotal');

        return [
            'boq' => $boq,
            'company' => pdf_company_branding(),
            'groups' => $groups,
            'grandTotal' => $grandTotal,
            'itemSegmentationSummary' => $this->itemSegmentationSummary($renderable($boq->lines)),
        ];
    }

    /**
     * Consolidates identical items that appear across multiple sections
     * (e.g. "Spot Light" ordered under both Bill 1 and Bill 3) into one
     * row with a combined qty and amount, printed just before the final
     * cost summary. Grouped by product variant / catalog item / exact
     * description text, in that preference order - whichever identifies
     * the same real-world item most precisely. Lump-sum lines contribute
     * to the amount but not the qty total (they have none); a row stays
     * "—" for qty only if every line in that group was lump-sum.
     */
    protected function itemSegmentationSummary($lines): \Illuminate\Support\Collection
    {
        $groups = [];

        foreach ($lines as $line) {
            if ($line->product_variant_id) {
                $key = 'variant-'.$line->product_variant_id;
                $label = trim(($line->variant?->sku ?? '').($line->variant?->product?->product_name ? ' — '.$line->variant->product->product_name : ''));
            } elseif ($line->catalog_item_id) {
                $key = 'catalog-'.$line->catalog_item_id;
                $label = $line->catalogItem?->description;
            } else {
                $desc = trim((string) $line->description);
                $key = 'desc-'.mb_strtolower($desc);
                $label = $desc;
            }

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'label' => $label ?: $line->display_description,
                    'uom' => $line->uom,
                    'qty' => null,
                    'amount' => 0.0,
                    'lines' => 0,
                ];
            }

            $groups[$key]['lines']++;
            $groups[$key]['amount'] += (float) $line->amount;

            if (! $line->is_lump_sum && $line->qty !== null) {
                $groups[$key]['qty'] = ($groups[$key]['qty'] ?? 0.0) + (float) $line->qty;
            }
        }

        return collect($groups)->sortByDesc('amount')->values();
    }

    protected function saveSectionsAndLines(Boq $boq, array $data): void
    {
        $sectionIds = [];
        foreach ($data['sections'] as $index => $section) {
            $sectionIds[$index] = $boq->sections()->create($section)->id;
        }

        foreach ($data['lines'] as $line) {
            $sectionIndex = $line['section_index'] ?? null;
            unset($line['section_index']);
            $line['section_id'] = $sectionIndex !== null && isset($sectionIds[$sectionIndex])
                ? $sectionIds[$sectionIndex]
                : null;

            $boq->lines()->create($line);
        }
    }

    protected function authorizeCompany(Boq $boq): void
    {
        abort_unless(in_array((int) $boq->company_id, current_company_ids(), true), 404);
    }

    protected function validateBoq(Request $request): array
    {
        $v = $request->validate([
            'customer_id'      => ['nullable', 'integer'],
            'customer_site_id' => ['nullable', 'integer', 'exists:customer_sites,id'],
            'project_id'   => ['required', 'string', 'max:255'],
            'boq_date'     => ['required', 'date'],
            'notes'        => ['nullable', 'string'],
            'show_cost_breakdown'    => ['nullable', 'boolean'],
            'show_item_segmentation' => ['nullable', 'boolean'],
            'show_markup_line'       => ['nullable', 'boolean'],

            'sections'         => ['nullable', 'array'],
            'sections.*.code'  => ['nullable', 'string', 'max:40'],
            'sections.*.title' => ['required_with:sections', 'string', 'max:255'],
            'sections.*.note'  => ['nullable', 'string', 'max:255'],

            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_variant_id' => ['nullable', 'integer'],
            'lines.*.catalog_item_id'    => ['nullable', 'integer'],
            'lines.*.section_index'      => ['nullable', 'integer'],
            'lines.*.description'        => ['nullable', 'string', 'max:255'],
            'lines.*.uom'                 => ['nullable', 'string', 'max:20'],
            'lines.*.is_lump_sum'         => ['nullable', 'boolean'],
            'lines.*.qty'                 => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit_price'          => ['nullable', 'numeric', 'min:0'],
            'lines.*.amount'              => ['nullable', 'numeric', 'min:0'],
        ]);

        // Same key-order gotcha fixed for sections below - sort by key
        // without touching the keys, so iteration (and therefore DB
        // insertion / final display order) matches the builder's actual
        // submitted (= on-screen, drag-reordered) order.
        ksort($v['lines']);

        foreach ($v['lines'] as $i => $ln) {
            if (empty($ln['product_variant_id']) && empty($ln['catalog_item_id']) && empty($ln['description'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "lines.{$i}.description" => 'Pick a catalog/inventory item or type a description for this line.',
                ]);
            }

            $isLumpSum = ! empty($ln['is_lump_sum']);
            if ($isLumpSum && empty($ln['amount'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "lines.{$i}.amount" => 'A lump-sum line needs an amount.',
                ]);
            }
            if (! $isLumpSum && (empty($ln['qty']) || ! isset($ln['unit_price']))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "lines.{$i}.qty" => 'A normal line needs a quantity and unit price (or tick Lump Sum).',
                ]);
            }
        }

        $header = [
            'customer_id'      => $v['customer_id'] ?? null,
            'customer_site_id' => $v['customer_site_id'] ?? null,
            'boq_date'         => $v['boq_date'],
            'notes'            => $v['notes'] ?? null,
            // the create/edit forms always submit these via a hidden
            // fallback + checkbox pair, so !empty() alone correctly reads
            // an unchecked box as false rather than "field absent"
            'show_cost_breakdown'    => !empty($v['show_cost_breakdown']),
            'show_item_segmentation' => !empty($v['show_item_segmentation']),
            'show_markup_line'       => !empty($v['show_markup_line']),
        ];

        // See SalesQuoteController::validateQuote() for why ksort() is
        // needed here - Laravel's validator doesn't guarantee preserving
        // original array key order for wildcard rules.
        $rawSections = $v['sections'] ?? [];
        ksort($rawSections);

        $sections = [];
        foreach ($rawSections as $i => $s) {
            $sections[] = ['code' => $s['code'] ?? null, 'title' => $s['title'], 'note' => $s['note'] ?? null, 'sort_order' => $i];
        }

        $lines = [];
        foreach ($v['lines'] as $key => $ln) {
            $isLumpSum = ! empty($ln['is_lump_sum']);
            $qty = $isLumpSum ? null : (float) $ln['qty'];
            $unitPrice = $isLumpSum ? null : (float) $ln['unit_price'];
            $amount = $isLumpSum ? (float) $ln['amount'] : round($qty * $unitPrice, 2);

            $lines[$key] = [
                'product_variant_id' => ! empty($ln['product_variant_id']) ? (int) $ln['product_variant_id'] : null,
                'catalog_item_id'    => ! empty($ln['catalog_item_id']) ? (int) $ln['catalog_item_id'] : null,
                'section_index'      => $ln['section_index'] ?? null,
                'description'        => $ln['description'] ?? null,
                'uom'                => $ln['uom'] ?? null,
                'qty'                => $qty,
                'unit_price'         => $unitPrice,
                'is_lump_sum'        => $isLumpSum,
                'amount'             => $amount,
            ];
        }

        return compact('header', 'sections', 'lines');
    }

    protected function nextBoqNo(int $companyId): string
    {
        $date = now()->format('Ymd');
        $count = Boq::where('company_id', $companyId)->whereDate('created_at', now()->toDateString())->count() + 1;

        return 'BOQ-'.$date.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    protected function audit(string $action, ?string $description, $subject = null, array $meta = []): void
    {
        AuditLog::create([
            'user_id'      => auth()->id(),
            'module'       => 'sales.boqs',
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
