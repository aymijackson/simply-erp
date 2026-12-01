<?php

namespace Modules\Sales\Http\Controllers;

use App\Models\AuditLog;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CRM\Models\CustomerSite;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Projects\Http\Controllers\ProjectController;
use Modules\Projects\Models\Project;
use Modules\Sales\Exports\SalesQuoteExport;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesQuote;
use Modules\Sales\Models\SalesQuoteCatalogItem;
use Modules\Sales\Models\SalesQuoteCostLine;
use Modules\Sales\Models\SalesQuoteCostType;
use Modules\Sales\Models\SalesQuoteSection;
use Yajra\DataTables\Facades\DataTables;

class SalesQuoteController extends Controller
{
    public function index()
    {
        return view('sales.quotes.index');
    }

    public function datatable(Request $request)
    {
        $q = SalesQuote::query()
            ->whereIn('company_id', current_company_ids())
            ->with('customer:id,name')
            ->select(['id', 'quote_no', 'customer_id', 'quote_date', 'currency_code', 'status', 'total_amount', 'created_at'])
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }
        if ($request->filled('customer_id')) {
            $q->where('customer_id', $request->customer_id);
        }
        if ($request->filled('quote_no')) {
            $q->where('quote_no', 'like', '%'.$request->quote_no.'%');
        }
        if ($request->filled('date_from')) {
            $q->whereDate('quote_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $q->whereDate('quote_date', '<=', $request->date_to);
        }

        return DataTables::eloquent($q)
            ->addColumn('customer', fn ($r) => $r->customer?->name ?? '-')
            ->addColumn('quote_date_fmt', fn ($r) => optional($r->quote_date)->format('d-m-Y'))
            ->addColumn('total_amount_fmt', fn ($r) => number_format((float) $r->total_amount, 2))
            ->addColumn('actions', fn ($r) => view('sales.quotes.partials.actions', compact('r'))->render())
            ->addColumn('created_at', fn ($r) => date('d-m-Y', strtotime($r->created_at)))
            ->rawColumns(['actions'])
            ->make(true);
    }

    public function create(Request $request)
    {
        $presetProject = null;
        if ($request->filled('project_id')) {
            $presetProject = Project::visibleToCompanies(current_company_ids())->find($request->project_id);
        }

        // After a failed submit, old('customer_id')/old('project_id') only have
        // raw ids - resolve their names here so the select2s can restore a
        // readable label instead of just the id (same pattern as $presetProject).
        $oldCustomer = null;
        if (old('customer_id')) {
            $oldCustomer = \Modules\CRM\Models\Customer::whereIn('company_id', current_company_ids())->find(old('customer_id'));
        }

        $oldProject = null;
        if (old('project_id') && ctype_digit((string) old('project_id'))) {
            $oldProject = Project::visibleToCompanies(current_company_ids())->find(old('project_id'));
        }

        $costTypes = SalesQuoteCostType::active()->whereIn('company_id', current_company_ids())->orderBy('sort_order')->get();

        return view('sales.quotes.create', [
            'company' => pdf_company_branding(),
            'presetProject' => $presetProject,
            'oldCustomer' => $oldCustomer,
            'oldProject' => $oldProject,
            'costTypes' => $costTypes,
        ]);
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

    /**
     * Same tag-create-on-the-fly select2 pattern as BoqController::resolveProject(),
     * but a quote's project link is OPTIONAL (unlike a BoQ's) - an empty/blank
     * raw value simply means "not raised against a project", returning null
     * rather than creating a placeholder project.
     */
    protected function resolveProject(?string $raw, int $homeCompanyId, array $visibleCompanyIds): ?Project
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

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
            'project_name' => $raw,
            'status'       => 'draft',
            'priority'     => 'medium',
            'budget'       => 0,
            'actual_cost'  => 0,
            'created_by'   => auth()->id(),
            'updated_by'   => auth()->id(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateQuote($request);
        $companyId = current_company_id();
        $rawProject = $request->input('project_id');

        $quote = DB::transaction(function () use ($data, $companyId, $rawProject) {
            $header = $this->resolveSiteForHeader($data['header']);
            $project = $this->resolveProject($rawProject, $companyId, current_company_ids());

            $hdr = SalesQuote::create(array_merge($header, [
                'company_id' => $companyId,
                'project_id' => $project?->id,
                'quote_no'   => $this->nextQuoteNo($companyId),
                'status'     => 'draft',
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]));

            $this->saveSectionsAndLines($hdr, $data);
            $this->saveCostLines($hdr, $data['costElements'] ?? []);
            $hdr->update($this->computeTotals($hdr->fresh('lines')));

            return $hdr->fresh('lines');
        });

        $this->audit('create', 'Created sales quote draft', $quote, [
            'quote_no' => $quote->quote_no,
            'customer_id' => $quote->customer_id,
            'total_amount' => (float) $quote->total_amount,
        ]);

        return redirect()->route('admin.sales.quotes.show', $quote->id)
            ->with('success', 'Sales Quote created.');
    }

    public function show(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);
        $quote->load(['customer', 'sections', 'lines.variant.product', 'lines.variant.primaryImage', 'lines.variant.activeImages', 'lines.taxCode', 'lines.catalogItem', 'salesOrder', 'reviewer', 'project', 'linkedProject', 'costLines']);

        return view('sales.quotes.show', ['quote' => $quote, 'company' => pdf_company_branding()]);
    }

    public function edit(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if (! in_array($quote->status, ['draft', 'won'], true)) {
            return redirect()->route('admin.sales.quotes.show', $quote->id)
                ->with('error', 'Only draft or won quotes can be edited.');
        }

        $quote->load(['customer', 'sections', 'lines.variant.product', 'lines.taxCode', 'lines.catalogItem', 'linkedProject', 'costLines']);

        $costTypes = SalesQuoteCostType::active()->whereIn('company_id', current_company_ids())->orderBy('sort_order')->get();
        $includedByCostTypeId = $quote->costLines->pluck('amount', 'sales_quote_cost_type_id');

        $sectionIndexById = [];
        $sections = $quote->sections->sortBy('sort_order')->values()->map(function ($s, $i) use (&$sectionIndexById) {
            $sectionIndexById[$s->id] = $i;
            return ['title' => $s->title, 'code' => $s->code];
        });

        $lines = $quote->lines->sortBy('id')->values()->map(function ($l) use ($sectionIndexById) {
            $sourceLabel = $l->product_variant_id
                ? trim(($l->variant?->sku ?? '').' — '.($l->variant?->product?->product_name ?? '').' (inventory)')
                : ($l->catalog_item_id ? trim(($l->catalogItem?->code ? $l->catalogItem->code.' — ' : '').($l->catalogItem?->description ?? '').' (catalog)') : null);

            return [
                'product_variant_id' => $l->product_variant_id,
                'catalog_item_id'    => $l->catalog_item_id,
                'section_index'      => $l->section_id ? ($sectionIndexById[$l->section_id] ?? null) : null,
                'description'        => $l->description,
                'uom'                => $l->uom,
                'qty'                => (float) $l->qty,
                'unit_price'         => (float) $l->unit_price,
                'discount_percent'   => (float) $l->discount_percent,
                'tax_code_id'        => $l->tax_code_id,
                'tax_rate'           => (float) $l->tax_rate,
                'source_label'       => $sourceLabel,
                'image_url'          => $l->image_path ? \Illuminate\Support\Facades\Storage::disk('uploads')->url($l->image_path) : null,
                'existing_image_path' => $l->image_path,
            ];
        });

        $quotePrefill = [
            'customer_id'    => $quote->customer_id,
            'customer_label' => $quote->customer->name ?? null,
            'customer_site_id' => $quote->customer_site_id,
            'project_id'     => $quote->project_id,
            'project_label'  => $quote->linkedProject->project_name ?? null,
            'sections'       => $sections,
            'lines'          => $lines,
        ];

        return view('sales.quotes.edit', [
            'quote' => $quote,
            'quotePrefill' => $quotePrefill,
            'company' => pdf_company_branding(),
            'costTypes' => $costTypes,
            'includedByCostTypeId' => $includedByCostTypeId,
        ]);
    }

    public function update(Request $request, SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if (! in_array($quote->status, ['draft', 'won'], true)) {
            return back()->with('error', 'Only draft or won quotes can be edited.');
        }

        $data = $this->validateQuote($request);
        $rawProject = $request->input('project_id');

        DB::transaction(function () use ($data, $quote, $rawProject) {
            $header = $this->resolveSiteForHeader($data['header']);
            $project = $this->resolveProject($rawProject, (int) $quote->company_id, current_company_ids());

            $quote->update(array_merge($header, ['project_id' => $project?->id, 'updated_by' => auth()->id()]));

            // Lines are wiped and recreated wholesale (no stable per-line
            // identity to diff against) - capture which image files existed
            // before, so any not carried forward (via existing_image_path)
            // or replaced by a fresh upload can be cleaned up after, instead
            // of deleting them upfront and risking losing an image whose
            // line the user didn't touch.
            $oldImagePaths = $quote->lines->pluck('image_path')->filter()->all();

            $quote->lines()->delete();
            $quote->sections()->delete();

            $this->saveSectionsAndLines($quote, $data);
            $this->saveCostLines($quote, $data['costElements'] ?? []);
            $quote->update($this->computeTotals($quote->fresh('lines')));

            $keptImagePaths = $quote->lines()->pluck('image_path')->filter()->all();
            foreach (array_diff($oldImagePaths, $keptImagePaths) as $orphaned) {
                Storage::disk('uploads')->delete($orphaned);
            }
        });

        $this->audit('update', 'Updated sales quote', $quote, [
            'quote_no' => $quote->quote_no,
            'status' => $quote->status,
        ]);

        return redirect()->route('admin.sales.quotes.show', $quote->id)
            ->with('success', 'Sales Quote updated.');
    }

    public function destroy(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== 'draft') {
            return back()->with('error', 'Only draft quotes can be deleted.');
        }

        $meta = ['quote_no' => $quote->quote_no, 'customer_id' => $quote->customer_id];

        $quote->lines()->delete();
        $quote->delete();

        $this->audit('delete', 'Deleted sales quote draft', null, $meta + ['quote_id' => $quote->id]);

        return redirect()->route('admin.sales.quotes.index')->with('success', 'Quote deleted.');
    }

    public function send(SalesQuote $quote)
    {
        return $this->changeStatus($quote, 'draft', 'sent', 'sent_at', 'sent_by', 'Sales quote sent to customer');
    }

    public function win(SalesQuote $quote)
    {
        return $this->changeStatus($quote, 'sent', 'won', 'won_at', 'won_by', 'Sales quote marked as won');
    }

    public function reject(SalesQuote $quote)
    {
        return $this->changeStatus($quote, 'sent', 'rejected', 'rejected_at', 'rejected_by', 'Sales quote rejected');
    }

    public function expire(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== 'sent') {
            return response()->json(['message' => 'Only sent quotes can be marked as expired.'], 422);
        }

        $quote->update(['status' => 'expired', 'expired_at' => now(), 'updated_by' => auth()->id()]);

        $this->audit('expire', 'Sales quote expired', $quote, ['quote_no' => $quote->quote_no]);

        return response()->json(['message' => 'Quote marked as expired.']);
    }

    /**
     * Not a status transition — an edit action available only while the quote is
     * 'won', repeatable, before someone with the convert permission clicks the
     * single Convert button. Status stays 'won'.
     */
    public function review(Request $request, SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== 'won') {
            return response()->json(['message' => 'Only won quotes can be reviewed.'], 422);
        }

        $request->validate(['review_comments' => ['nullable', 'string']]);

        $quote->update([
            'reviewed_at'     => now(),
            'reviewed_by'     => auth()->id(),
            'review_comments' => $request->input('review_comments'),
            'updated_by'      => auth()->id(),
        ]);

        $this->audit('review', 'Sales quote reviewed', $quote, ['quote_no' => $quote->quote_no]);

        return response()->json(['message' => 'Review saved.']);
    }

    public function convert(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== 'won') {
            return response()->json(['message' => 'Only won quotes can be converted to a sales order.'], 422);
        }

        $quote->load('lines');

        // A Sales Order line is always Inventory-variant-bound - a freeform/
        // catalog service line (e.g. "Repainting of kitchen back door") has
        // no product to fulfil and can't be represented there. Those quotes
        // go through "Create Project" instead.
        if ($quote->lines->contains(fn ($l) => empty($l->product_variant_id))) {
            return response()->json([
                'message' => 'This quote has freeform/catalog lines with no Inventory product, so it can\'t be converted to a Sales Order. Use "Create Project" instead for service/job quotes.',
            ], 422);
        }

        $order = DB::transaction(function () use ($quote) {
            $hdr = SalesOrder::create([
                'order_no'      => $this->nextOrderNumberForConversion(),
                'customer_id'   => $quote->customer_id,
                'order_date'    => now()->toDateString(),
                'currency_code' => $quote->currency_code,
                'status'        => 'draft',
                'reference'     => $quote->quote_no,
                'remarks'       => $quote->notes,
            ]);

            $lines = $quote->lines->map(fn ($l) => [
                'product_variant_id' => $l->product_variant_id,
                'description'        => $l->description,
                'qty_ordered'        => (float) $l->qty,
                'unit_price'         => (float) $l->unit_price,
                'tax_code_id'        => $l->tax_code_id,
                'tax_rate'           => $l->tax_rate,
                'tax_amount'         => $l->tax_amount,
            ])->all();

            $hdr->lines()->createMany($lines);

            $subtotal = $hdr->lines->sum(fn ($l) => ((float) $l->qty_ordered) * ((float) $l->unit_price));
            $taxTotal = $hdr->lines->sum(fn ($l) => (float) ($l->tax_amount ?? 0));
            $hdr->update(['subtotal' => $subtotal, 'tax_total' => $taxTotal, 'grand_total' => $subtotal + $taxTotal]);

            $quote->update([
                'status'        => 'converted',
                'converted_at'  => now(),
                'converted_by'  => auth()->id(),
                'sales_order_id' => $hdr->id,
                'updated_by'    => auth()->id(),
            ]);

            return $hdr->fresh('lines');
        });

        $this->audit('convert', 'Sales quote converted to sales order', $quote, [
            'quote_no' => $quote->quote_no,
            'sales_order_id' => $order->id,
            'order_no' => $order->order_no,
        ]);

        return response()->json([
            'message' => 'Converted to Sales Order.',
            'redirect' => route('admin.sales.orders.show', $order->id),
        ]);
    }

    public function select2(Request $request)
    {
        $q = $request->get('q', '');

        $quotes = SalesQuote::query()
            ->whereIn('company_id', current_company_ids())
            ->when($q, fn ($qry) => $qry->where('quote_no', 'like', "%{$q}%"))
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'quote_no', 'status']);

        return $quotes->map(fn ($o) => [
            'id' => $o->id,
            'text' => $o->quote_no.' ('.$o->status.')',
        ]);
    }

    public function select2TaxCodes(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = DB::table('finance_tax_codes as tc')
            ->leftJoin('finance_tax_rates as tr', 'tr.id', '=', 'tc.rate_id')
            ->whereIn('tc.company_id', current_company_ids())
            ->where('tc.is_active', 1)
            ->whereNull('tc.deleted_at')
            ->when($q !== '', function ($x) use ($q) {
                $x->where(function ($w) use ($q) {
                    $w->where('tc.name', 'like', "%{$q}%")
                      ->orWhere('tc.code', 'like', "%{$q}%");
                });
            })
            ->orderBy('tc.name')
            ->limit(30)
            ->get([
                'tc.id',
                'tc.name',
                'tc.code',
                'tc.rate_id',
                'tc.is_exempt',
                'tc.is_out_of_scope',
                'tr.rate',
            ]);

        return response()->json([
            'results' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'text' => trim(($r->code ?? '').' - '.($r->name ?? '')),
                'rate_id' => $r->rate_id,
                'rate' => $r->rate ?? 0,
                'is_exempt' => (int) $r->is_exempt,
                'is_out_of_scope' => (int) $r->is_out_of_scope,
            ])->values(),
        ]);
    }

    public function pdf(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        $pdf = Pdf::loadView('sales.quotes.pdf', $this->buildQuoteViewModel($quote))->setPaper('a4', 'portrait');

        $this->audit('download_pdf', 'Sales quote PDF downloaded', $quote, ['quote_no' => $quote->quote_no]);

        return $pdf->download(($quote->quote_no ?: 'sales-quote-'.$quote->id).'.pdf');
    }

    /** Same render as pdf(), opened inline (no save dialog, no audit noise) so toggling a display setting can be eyeballed without downloading each time. */
    public function preview(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        $pdf = Pdf::loadView('sales.quotes.pdf', $this->buildQuoteViewModel($quote))->setPaper('a4', 'portrait');

        return $pdf->stream(($quote->quote_no ?: 'sales-quote-'.$quote->id).'.pdf');
    }

    public function excel(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        $this->audit('download_excel', 'Sales quote Excel downloaded', $quote, ['quote_no' => $quote->quote_no]);

        return Excel::download(
            new SalesQuoteExport($this->buildQuoteViewModel($quote)),
            ($quote->quote_no ?: 'sales-quote-'.$quote->id).'.xlsx'
        );
    }

    /**
     * Independent of convert()-to-Sales-Order: spins up a Project seeded
     * with a budget line per quote line, so execution (costs, timesheets,
     * milestones - all pre-existing Projects features) has something real
     * to track actual-vs-quoted against from day one.
     */
    public function createProject(SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== 'won') {
            return response()->json(['message' => 'Only won quotes can have a Project created from them.'], 422);
        }

        if ($quote->project()->exists()) {
            return response()->json(['message' => 'A Project has already been created from this quote.'], 422);
        }

        $project = app(ProjectController::class)->createFromQuote($quote);

        $this->audit('create_project', 'Project created from sales quote', $quote, [
            'quote_no' => $quote->quote_no,
            'project_id' => $project->id,
            'project_code' => $project->project_code,
        ]);

        return response()->json([
            'message' => 'Project created.',
            'redirect' => route('admin.projects.index'),
            'project_id' => $project->id,
        ]);
    }

    /**
     * Captures this quote's current sections/lines into a new, reusable
     * SalesQuoteTemplate - the "huge usability win" so the next similar job
     * can skip straight to adjusting line items instead of retyping them.
     */
    public function saveAsTemplate(Request $request, SalesQuote $quote)
    {
        $this->authorizeCompany($quote);

        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $quote->load(['sections', 'lines']);

        $template = DB::transaction(function () use ($data, $quote) {
            $tpl = \Modules\Sales\Models\SalesQuoteTemplate::create([
                'company_id' => $quote->company_id,
                'name'       => $data['name'],
                'default_vat_rate'                     => $quote->vat_rate,
                'default_delivery_installation_amount' => $quote->delivery_installation_amount,
                'default_upfront_percent'              => $quote->upfront_percent,
                'default_lead_time'                    => $quote->lead_time,
                'default_other_comments'               => $quote->other_comments,
            ]);

            $sectionIdMap = [];
            foreach ($quote->sections as $section) {
                $sectionIdMap[$section->id] = $tpl->sections()->create([
                    'code' => $section->code,
                    'title' => $section->title,
                    'sort_order' => $section->sort_order,
                ])->id;
            }

            foreach ($quote->lines as $line) {
                $tpl->lines()->create([
                    'section_id'         => $line->section_id ? ($sectionIdMap[$line->section_id] ?? null) : null,
                    'product_variant_id' => $line->product_variant_id,
                    'catalog_item_id'    => $line->catalog_item_id,
                    'description'        => $line->description,
                    'uom'                => $line->uom,
                    'qty'                => $line->qty,
                    'unit_price'         => $line->unit_price,
                    'discount_percent'   => $line->discount_percent,
                    'tax_code_id'        => $line->tax_code_id,
                    'tax_rate'           => $line->tax_rate,
                ]);
            }

            return $tpl;
        });

        $this->audit('save_as_template', 'Sales quote saved as a reusable template', $quote, [
            'quote_no' => $quote->quote_no,
            'template_id' => $template->id,
            'template_name' => $template->name,
        ]);

        return response()->json(['message' => 'Saved as template.', 'template_id' => $template->id]);
    }

    /**
     * Combined Select2 search for quote lines: Inventory variants (same
     * query shape as admin.inventory.products.variants.fetch) union'd with
     * the freeform Quote Catalog - one picker, two sources, matching how
     * the user described wanting to search "pre-defined entries" for either.
     */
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
                'source' => 'catalog',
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
                'source' => 'variant',
                'catalog_item_id' => null,
                'product_variant_id' => $v->id,
                'description' => trim($v->sku.' '.($v->product?->product_name ? '— '.$v->product->product_name : '')),
                'uom' => null,
                'unit_price' => null,
                'image_url' => $v->display_image_path ? Storage::disk('public')->url($v->display_image_path) : null,
            ]);

        return response()->json($catalog->concat($variants)->values());
    }

    /** ---------------- Helpers ---------------- */

    /**
     * Shared by pdf()/excel() so both renderers are always built from the
     * exact same numbers and never drift apart.
     */
    protected function buildQuoteViewModel(SalesQuote $quote): array
    {
        $quote->load(['customer', 'sections', 'lines.variant.product', 'lines.variant.primaryImage', 'lines.variant.activeImages', 'lines.catalogItem']);

        // the markup line (if any) still counts toward subtotal/total_amount
        // below regardless of show_markup_line, since those are the quote's
        // own stored header columns, computed once at save/push time from
        // every line - hiding it here only affects which rows render
        $showMarkup = (bool) $quote->show_markup_line;
        $renderable = fn ($lines) => $showMarkup ? $lines : $lines->reject->is_markup_line->values();

        $ungroupedLines = $renderable($quote->lines->whereNull('section_id')->sortBy('id')->values());
        $sections = $quote->sections->map(fn ($section) => [
            'section' => $section,
            'lines' => $renderable($quote->lines->where('section_id', $section->id)->sortBy('id')->values()),
        ])->values();

        $costLines = $quote->costLines()->orderBy('sort_order')->get();
        $costLinesTotal = (float) $costLines->sum('amount');

        $goodsSubtotal = (float) $quote->subtotal - (float) $quote->discount_total;
        $vatRate = (float) ($quote->vat_rate ?? 7.5);
        $vatAmount = round($goodsSubtotal * $vatRate / 100, 2);
        $grandTotal = round($goodsSubtotal + $vatAmount + $costLinesTotal, 2);
        $upfrontPercent = (float) ($quote->upfront_percent ?? 80);
        $upfrontAmount = round($grandTotal * $upfrontPercent / 100, 2);
        $balanceAmount = round($grandTotal - $upfrontAmount, 2);

        return [
            'quote' => $quote,
            'company' => pdf_company_branding(),
            'ungroupedLines' => $ungroupedLines,
            'sections' => $sections,
            'goodsSubtotal' => $goodsSubtotal,
            'vatRate' => $vatRate,
            'vatAmount' => $vatAmount,
            'costLines' => $costLines,
            'costLinesTotal' => $costLinesTotal,
            'grandTotal' => $grandTotal,
            'upfrontPercent' => $upfrontPercent,
            'upfrontAmount' => $upfrontAmount,
            'balanceAmount' => $balanceAmount,
            'amountInWords' => NumberToWords::currency($grandTotal, $quote->currency_code ?: 'NGN'),
            'preparedBy' => \App\Models\User::find($quote->created_by)?->name,
            'itemSegmentationSummary' => $this->itemSegmentationSummary($renderable($quote->lines)),
            // Excel-only: how many fixed header rows sales.quotes.export renders
            // before the items table body starts, so SalesQuoteExport::drawings()
            // can place each line's image on the right row. Keep in sync with
            // that view if its header row count ever changes.
            'imageStartRow' => 11,
        ];
    }

    /**
     * Consolidates identical items that appear across multiple sections
     * (e.g. "Spot Light" quoted under both Kitchen and Living Room) into
     * one row with a combined qty and amount, printed just before the
     * final cost summary. Grouped by product variant / catalog item /
     * exact description text, in that preference order - whichever
     * identifies the same real-world item most precisely. Uses line_total
     * (post discount/tax) to match the amount shown in the items table's
     * TOTAL AMOUNT column.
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
                    'qty' => 0.0,
                    'amount' => 0.0,
                    'lines' => 0,
                ];
            }

            $groups[$key]['lines']++;
            $groups[$key]['qty'] += (float) $line->qty;
            $groups[$key]['amount'] += (float) $line->line_total;
        }

        return collect($groups)->sortByDesc('amount')->values();
    }

    /**
     * Shared by store()/update(): if the user ticked "save as a new site"
     * (and didn't instead pick an existing one), creates the CustomerSite
     * row and links it. Always strips the non-column save_new_site flag
     * before the header array is passed to SalesQuote::create()/update().
     */
    protected function resolveSiteForHeader(array $header): array
    {
        $saveNewSite = ! empty($header['save_new_site']);
        unset($header['save_new_site']);

        if ($saveNewSite && empty($header['customer_site_id']) && !empty($header['site_location'])) {
            $site = CustomerSite::create([
                'customer_id' => $header['customer_id'],
                'location'    => $header['site_location'],
                'state'       => $header['site_state'] ?? null,
                'created_by'  => auth()->id(),
                'updated_by'  => auth()->id(),
            ]);

            $header['customer_site_id'] = $site->id;
        }

        return $header;
    }

    /**
     * Shared by store()/update(): persists any sections first, then the
     * lines, mapping each line's client-side section_index to the real
     * section_id just created, and storing an uploaded line image if any.
     */
    protected function saveSectionsAndLines(SalesQuote $quote, array $data): void
    {
        $sectionIds = [];
        foreach ($data['sections'] as $index => $section) {
            $sectionIds[$index] = $quote->sections()->create($section)->id;
        }

        foreach ($data['lines'] as $index => $line) {
            $sectionIndex = $line['section_index'] ?? null;
            unset($line['section_index']);
            $line['section_id'] = $sectionIndex !== null && isset($sectionIds[$sectionIndex])
                ? $sectionIds[$sectionIndex]
                : null;

            $imageKey = "lines.{$index}.image";
            if (request()->hasFile($imageKey)) {
                $line['image_path'] = request()->file($imageKey)->store('quote-line-images', 'uploads');
            } elseif (! empty($line['existing_image_path'])) {
                $line['image_path'] = $line['existing_image_path'];
            }
            unset($line['existing_image_path']);

            $quote->lines()->create($line);
        }
    }

    protected function authorizeCompany(SalesQuote $quote): void
    {
        abort_unless(in_array((int) $quote->company_id, current_company_ids(), true), 404);
    }

    protected function changeStatus(SalesQuote $quote, string $from, string $to, string $stampField, string $userField, string $desc)
    {
        $this->authorizeCompany($quote);

        if ($quote->status !== $from) {
            return response()->json(['message' => "Only {$from} quotes can be moved to {$to}."], 422);
        }

        $quote->update([
            'status'     => $to,
            $stampField  => now(),
            $userField   => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit($to, $desc, $quote, ['quote_no' => $quote->quote_no]);

        return response()->json(['message' => ucfirst($to).' successfully.']);
    }

    protected function computeTotals(SalesQuote $quote): array
    {
        $subtotal = $quote->lines->sum(fn ($l) => ((float) $l->qty) * ((float) $l->unit_price));
        $discountTotal = $quote->lines->sum(fn ($l) => (float) $l->discount_amount);
        $taxTotal = $quote->lines->sum(fn ($l) => (float) $l->tax_amount);
        $total = $quote->lines->sum(fn ($l) => (float) $l->line_total);

        return [
            'subtotal'       => round($subtotal, 2),
            'discount_total' => round($discountTotal, 2),
            'tax_total'      => round($taxTotal, 2),
            'total_amount'   => round($total, 2),
        ];
    }

    protected function validateQuote(Request $request): array
    {
        $v = $request->validate([
            'customer_id' => ['required', 'integer'],
            'project_id' => ['nullable', 'string', 'max:255'],
            'customer_site_id' => ['nullable', 'integer', 'exists:customer_sites,id'],
            'save_new_site'  => ['nullable', 'boolean'],
            'site_location' => ['nullable', 'string', 'max:255'],
            'site_state'    => ['nullable', 'string', 'max:255'],
            'quote_date'  => ['required', 'date'],
            'valid_until' => ['nullable', 'date'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'reference'   => ['nullable', 'string', 'max:100'],
            'notes'       => ['nullable', 'string'],
            'show_cost_breakdown'    => ['nullable', 'boolean'],
            'show_item_segmentation' => ['nullable', 'boolean'],
            'show_markup_line'       => ['nullable', 'boolean'],
            'vat_rate'                     => ['nullable', 'numeric', 'min:0', 'max:100'],
            'delivery_installation_amount' => ['nullable', 'numeric', 'min:0'],
            'upfront_percent'              => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lead_time'                    => ['nullable', 'string', 'max:255'],
            'other_comments'               => ['nullable', 'string'],

            'cost_elements'                   => ['nullable', 'array'],
            'cost_elements.*.included'        => ['nullable', 'boolean'],
            'cost_elements.*.amount'          => ['nullable', 'numeric', 'min:0'],

            'sections'              => ['nullable', 'array'],
            'sections.*.code'       => ['nullable', 'string', 'max:40'],
            'sections.*.title'      => ['required_with:sections', 'string', 'max:255'],

            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_variant_id' => ['nullable', 'integer'],
            'lines.*.catalog_item_id'    => ['nullable', 'integer'],
            'lines.*.section_index'      => ['nullable', 'integer'],
            'lines.*.description'        => ['nullable', 'string', 'max:255'],
            'lines.*.uom'                 => ['nullable', 'string', 'max:20'],
            'lines.*.qty'                 => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'lines.*.unit_price'          => ['required', 'numeric', 'min:0'],
            'lines.*.discount_percent'    => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax_code_id'         => ['nullable', 'integer'],
            'lines.*.tax_rate'            => ['nullable', 'numeric', 'min:0'],
            'lines.*.image'               => ['nullable', 'image', 'max:2048'],
            'lines.*.existing_image_path' => ['nullable', 'string'],
        ]);

        // Same key-order gotcha as sections (see ksort($rawSections) below) -
        // sort by key without touching the keys themselves, so file uploads
        // keyed to "lines.N.image" still resolve correctly, but iteration
        // (and therefore DB insertion / final display order) now matches
        // the line builder's actual submitted (= on-screen, drag-reordered) order.
        ksort($v['lines']);

        // A line must be either Inventory-variant-linked, Catalog-linked, or
        // fully freeform with its own description - never none of the above.
        foreach ($v['lines'] as $i => $ln) {
            if (empty($ln['product_variant_id']) && empty($ln['catalog_item_id']) && empty($ln['description'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "lines.{$i}.description" => 'Pick a catalog/inventory item or type a description for this line.',
                ]);
            }
        }

        $header = [
            'customer_id'   => (int) $v['customer_id'],
            'customer_site_id' => $v['customer_site_id'] ?? null,
            'save_new_site'     => ! empty($v['save_new_site']),
            'site_location' => $v['site_location'] ?? null,
            'site_state'    => $v['site_state'] ?? null,
            'quote_date'    => $v['quote_date'],
            'valid_until'   => $v['valid_until'] ?? null,
            'currency_code' => ! empty($v['currency_code']) ? strtoupper(trim($v['currency_code'])) : 'NGN',
            'reference'     => $v['reference'] ?? null,
            'notes'         => $v['notes'] ?? null,
            // the create/edit forms always submit these via a hidden
            // fallback + checkbox pair, so !empty() alone correctly reads
            // an unchecked box as false rather than "field absent"
            'show_cost_breakdown'    => !empty($v['show_cost_breakdown']),
            'show_item_segmentation' => !empty($v['show_item_segmentation']),
            'show_markup_line'       => !empty($v['show_markup_line']),
            'vat_rate'                     => $v['vat_rate'] ?? 7.5,
            'delivery_installation_amount' => $v['delivery_installation_amount'] ?? 0,
            'upfront_percent'              => $v['upfront_percent'] ?? 80,
            'lead_time'                    => $v['lead_time'] ?? null,
            'other_comments'               => $v['other_comments'] ?? null,
        ];

        // Laravel's validator does not guarantee preserving the original
        // array key order for wildcard rules (sections.*.title etc.) - its
        // internal data reconstruction can return e.g. key 1 before key 0.
        // ksort() restores true submission order before this gets rebuilt
        // into a plain 0,1,2... list that saveSectionsAndLines() maps
        // lines[].section_index against by position.
        $rawSections = $v['sections'] ?? [];
        ksort($rawSections);

        $sections = [];
        foreach ($rawSections as $i => $s) {
            $sections[] = [
                'code'       => $s['code'] ?? null,
                'title'      => $s['title'],
                'sort_order' => $i,
            ];
        }

        // Keyed by the original request index (not re-indexed) so
        // saveSectionsAndLines() can still find each line's uploaded file by
        // its original "lines.N.image" key even if the browser posted a
        // gapped array (e.g. a middle row was removed client-side before
        // submit, leaving lines[0], lines[2]).
        $lines = [];
        foreach ($v['lines'] as $key => $ln) {
            $qty = (float) $ln['qty'];
            $unitPrice = (float) $ln['unit_price'];
            $discountPercent = ! empty($ln['discount_percent']) ? (float) $ln['discount_percent'] : 0.0;
            $taxRate = ! empty($ln['tax_rate']) ? (float) $ln['tax_rate'] : 0.0;

            $gross = $qty * $unitPrice;
            $discountAmount = $discountPercent > 0 ? round($gross * $discountPercent / 100, 2) : 0.0;
            $taxBase = $gross - $discountAmount;
            $taxAmount = $taxRate > 0 ? round($taxBase * $taxRate / 100, 2) : 0.0;
            $lineTotal = round($taxBase + $taxAmount, 2);

            $lines[$key] = [
                'product_variant_id' => ! empty($ln['product_variant_id']) ? (int) $ln['product_variant_id'] : null,
                'catalog_item_id'    => ! empty($ln['catalog_item_id']) ? (int) $ln['catalog_item_id'] : null,
                'section_index'      => $ln['section_index'] ?? null,
                'description'        => $ln['description'] ?? null,
                'uom'                => $ln['uom'] ?? null,
                'qty'                => $qty,
                'unit_price'         => $unitPrice,
                'discount_percent'   => $discountPercent,
                'discount_amount'    => $discountAmount,
                'tax_code_id'        => $ln['tax_code_id'] ?? null,
                'tax_rate'           => $taxRate,
                'tax_amount'         => $taxAmount,
                'line_total'         => $lineTotal,
                'existing_image_path' => $ln['existing_image_path'] ?? null,
            ];
        }

        $costElements = $v['cost_elements'] ?? [];

        return compact('header', 'sections', 'lines', 'costElements');
    }

    /**
     * A checked cost-element checkbox persists one SalesQuoteCostLine,
     * labelled from the type's CURRENT name (snapshot) - an unchecked
     * type simply gets no row, same "a line is added or it isn't"
     * convention work_order_cost_lines already uses. Delete-and-recreate
     * on every save, same as saveSectionsAndLines() does for quote lines.
     */
    protected function saveCostLines(SalesQuote $quote, array $costElements): void
    {
        $quote->costLines()->delete();

        if (empty($costElements)) {
            return;
        }

        $types = SalesQuoteCostType::whereIn('id', array_keys($costElements))
            ->whereIn('company_id', current_company_ids())
            ->get()
            ->keyBy('id');

        foreach ($costElements as $typeId => $el) {
            if (empty($el['included'])) {
                continue;
            }

            $type = $types->get((int) $typeId);
            if (!$type) {
                continue;
            }

            SalesQuoteCostLine::create([
                'sales_quote_id' => $quote->id,
                'sales_quote_cost_type_id' => $type->id,
                'label' => $type->name,
                'amount' => (float) ($el['amount'] ?? 0),
                'sort_order' => $type->sort_order,
            ]);
        }
    }

    protected function nextQuoteNo(int $companyId): string
    {
        $date = now()->format('Ymd');
        $count = SalesQuote::where('company_id', $companyId)
            ->whereDate('created_at', now()->toDateString())
            ->count() + 1;

        return 'QT-'.$date.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    protected function nextOrderNumberForConversion(): string
    {
        $date = now()->format('Ymd');
        $count = SalesOrder::whereDate('created_at', now()->toDateString())->count() + 1;

        return 'SO-'.$date.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    protected function audit(string $action, ?string $description, $subject = null, array $meta = []): void
    {
        AuditLog::create([
            'user_id'      => auth()->id(),
            'module'       => 'sales.quotes',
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
