<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\SalesQuoteTemplate;
use Yajra\DataTables\Facades\DataTables;

class SalesQuoteTemplateController extends BaseController
{
    public function index()
    {
        return view('sales.quotes.templates.index');
    }

    public function create()
    {
        return view('sales.quotes.templates.form', ['template' => null, 'templatePrefill' => null]);
    }

    public function datatable(Request $request)
    {
        $q = SalesQuoteTemplate::whereIn('company_id', current_company_ids())
            ->withCount('lines')
            ->orderByDesc('id');

        return DataTables::of($q)
            ->addColumn('lines_count', fn ($t) => $t->lines_count)
            ->addColumn('actions', fn ($t) => '
                <a href="'.route('admin.sales.quote-templates.edit', $t->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                <button class="btn btn-sm btn-outline-danger delete-template" data-id="'.$t->id.'"><i class="fas fa-trash"></i></button>
            ')
            ->rawColumns(['actions'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $data = $this->validateTemplate($request);
        $companyId = current_company_id();

        $template = DB::transaction(function () use ($data, $companyId) {
            $tpl = SalesQuoteTemplate::create(array_merge($data['header'], ['company_id' => $companyId]));
            $this->saveSectionsAndLines($tpl, $data);

            return $tpl;
        });

        $this->audit('sales.quote_templates', 'created', "Quote template '{$template->name}' created.", $template);

        return redirect()->route('admin.sales.quote-templates.index')
            ->with('success', 'Quote template created.');
    }

    public function edit(SalesQuoteTemplate $template)
    {
        abort_unless(in_array((int) $template->company_id, current_company_ids(), true), 404);

        return view('sales.quotes.templates.form', [
            'template' => $template,
            'templatePrefill' => $this->buildPrefill($template),
        ]);
    }

    public function update(Request $request, SalesQuoteTemplate $template)
    {
        abort_unless(in_array((int) $template->company_id, current_company_ids(), true), 404);

        $data = $this->validateTemplate($request);

        DB::transaction(function () use ($data, $template) {
            $template->update($data['header']);
            $template->lines()->delete();
            $template->sections()->delete();
            $this->saveSectionsAndLines($template, $data);
        });

        $this->audit('sales.quote_templates', 'updated', "Quote template '{$template->name}' updated.", $template);

        return redirect()->route('admin.sales.quote-templates.index')
            ->with('success', 'Quote template updated.');
    }

    public function destroy(Request $request, SalesQuoteTemplate $template)
    {
        abort_unless(in_array((int) $template->company_id, current_company_ids(), true), 404);

        $this->audit('sales.quote_templates', 'deleted', "Quote template '{$template->name}' deleted.", $template);

        $template->delete();

        return response()->json(['message' => 'Template deleted.']);
    }

    /**
     * Feeds the "Load from Template" picker on the Create Quote page - same
     * shape as SalesQuoteController::edit()'s QUOTE_PREFILL, so the
     * frontend can hand it straight to the existing addSectionRow()/
     * addLineRow() functions with no new JS parsing.
     */
    public function data(Request $request, SalesQuoteTemplate $template)
    {
        abort_unless(in_array((int) $template->company_id, current_company_ids(), true), 404);

        return response()->json($this->buildPrefill($template) + [
            'default_vat_rate' => $template->default_vat_rate,
            'default_delivery_installation_amount' => $template->default_delivery_installation_amount,
            'default_upfront_percent' => $template->default_upfront_percent,
            'default_lead_time' => $template->default_lead_time,
            'default_other_comments' => $template->default_other_comments,
        ]);
    }

    public function select2(Request $request)
    {
        $term = trim((string) $request->get('q', ''));

        $rows = SalesQuoteTemplate::whereIn('company_id', current_company_ids())
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name']);

        return response()->json($rows->map(fn ($t) => ['id' => $t->id, 'text' => $t->name]));
    }

    /** ---------------- Helpers ---------------- */

    private function buildPrefill(SalesQuoteTemplate $template): array
    {
        $template->load(['sections', 'lines.variant.product', 'lines.catalogItem']);

        $sectionIndexById = [];
        $sections = $template->sections->values()->map(function ($s, $i) use (&$sectionIndexById) {
            $sectionIndexById[$s->id] = $i;
            return ['title' => $s->title, 'code' => $s->code];
        });

        $lines = $template->lines->sortBy('id')->values()->map(function ($l) use ($sectionIndexById) {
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
            ];
        });

        return ['sections' => $sections, 'lines' => $lines];
    }

    private function validateTemplate(Request $request): array
    {
        $v = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'default_vat_rate'                     => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_delivery_installation_amount' => ['nullable', 'numeric', 'min:0'],
            'default_upfront_percent'              => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_lead_time'                    => ['nullable', 'string', 'max:255'],
            'default_other_comments'               => ['nullable', 'string'],

            'sections'         => ['nullable', 'array'],
            'sections.*.code'  => ['nullable', 'string', 'max:40'],
            'sections.*.title' => ['required_with:sections', 'string', 'max:255'],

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
        ]);

        // Same key-order gotcha fixed for sections below - sort by key
        // without touching the keys, so iteration order matches the
        // builder's actual submitted (= on-screen, drag-reordered) order.
        ksort($v['lines']);

        foreach ($v['lines'] as $i => $ln) {
            if (empty($ln['product_variant_id']) && empty($ln['catalog_item_id']) && empty($ln['description'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "lines.{$i}.description" => 'Pick a catalog/inventory item or type a description for this line.',
                ]);
            }
        }

        $header = [
            'name'        => $v['name'],
            'description' => $v['description'] ?? null,
            'default_vat_rate'                     => $v['default_vat_rate'] ?? null,
            'default_delivery_installation_amount' => $v['default_delivery_installation_amount'] ?? 0,
            'default_upfront_percent'              => $v['default_upfront_percent'] ?? null,
            'default_lead_time'                    => $v['default_lead_time'] ?? null,
            'default_other_comments'               => $v['default_other_comments'] ?? null,
        ];

        // See SalesQuoteController::validateQuote() for why ksort() is
        // needed here - Laravel's validator doesn't guarantee preserving
        // original array key order for wildcard rules.
        $rawSections = $v['sections'] ?? [];
        ksort($rawSections);

        $sections = [];
        foreach ($rawSections as $i => $s) {
            $sections[] = ['code' => $s['code'] ?? null, 'title' => $s['title'], 'sort_order' => $i];
        }

        $lines = [];
        foreach ($v['lines'] as $key => $ln) {
            $lines[$key] = [
                'product_variant_id' => ! empty($ln['product_variant_id']) ? (int) $ln['product_variant_id'] : null,
                'catalog_item_id'    => ! empty($ln['catalog_item_id']) ? (int) $ln['catalog_item_id'] : null,
                'section_index'      => $ln['section_index'] ?? null,
                'description'        => $ln['description'] ?? null,
                'uom'                => $ln['uom'] ?? null,
                'qty'                => (float) $ln['qty'],
                'unit_price'         => (float) $ln['unit_price'],
                'discount_percent'   => ! empty($ln['discount_percent']) ? (float) $ln['discount_percent'] : 0.0,
                'tax_code_id'        => $ln['tax_code_id'] ?? null,
                'tax_rate'           => ! empty($ln['tax_rate']) ? (float) $ln['tax_rate'] : 0.0,
            ];
        }

        return compact('header', 'sections', 'lines');
    }

    private function saveSectionsAndLines(SalesQuoteTemplate $template, array $data): void
    {
        $sectionIds = [];
        foreach ($data['sections'] as $index => $section) {
            $sectionIds[$index] = $template->sections()->create($section)->id;
        }

        foreach ($data['lines'] as $line) {
            $sectionIndex = $line['section_index'] ?? null;
            unset($line['section_index']);
            $line['section_id'] = $sectionIndex !== null && isset($sectionIds[$sectionIndex])
                ? $sectionIds[$sectionIndex]
                : null;

            $template->lines()->create($line);
        }
    }
}
