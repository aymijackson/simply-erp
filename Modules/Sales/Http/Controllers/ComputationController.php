<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\CRM\Models\Customer;
use Modules\Projects\Models\Project;
use Modules\Sales\Models\Boq;
use Modules\Sales\Models\BoqLine;
use Modules\Sales\Models\BoqSection;
use Modules\Sales\Models\Computation;
use Modules\Sales\Models\ComputationLine;
use Modules\Sales\Models\ComputationTemplate;
use Modules\Sales\Models\SalesQuote;
use Modules\Sales\Models\SalesQuoteLine;
use Modules\Sales\Models\SalesQuoteSection;

class ComputationController extends BaseController
{
    private const TARGETS = ['boq', 'quote'];

    public function index(Request $request)
    {
        return view('sales.computations.index', [
            'presetProjectId' => $request->integer('project_id') ?: null,
        ]);
    }

    public function datatable(Request $request)
    {
        $query = Computation::query()
            ->whereIn('company_id', current_company_ids())
            ->with(['project:id,project_name', 'template:id,name'])
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 25);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();
        $rows = $query->latest('id')->offset($start)->limit($length)->get();

        $data = $rows->map(function ($row) {
            $row->loadMissing('lines');

            return [
                'id'        => $row->id,
                'title'     => e($row->title),
                'project'   => e($row->project->project_name ?? '—'),
                'template'  => e($row->template->name ?? '—'),
                'source'    => $row->source_type ? '<span class="badge bg-info text-dark">'.strtoupper($row->source_type).' #'.$row->source_id.'</span>' : '—',
                'subtotal'  => number_format($row->subtotal(), 2),
                'markup'    => number_format($row->markupAmount(), 2),
                'grand_total' => number_format($row->grandTotal(), 2),
                'updated_at' => $row->updated_at->format('d M Y'),
                'actions'   => '
                    <a href="'.route('admin.sales.computations.show', $row->id).'" class="btn btn-sm btn-outline-secondary"><i class="fas fa-eye"></i></a>
                    <a href="'.route('admin.sales.computations.edit', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                ',
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function create(Request $request)
    {
        return view('sales.computations.create', [
            'templates'      => ComputationTemplate::whereIn('company_id', current_company_ids())->where('is_active', true)->orderBy('name')->get(),
            'presetProjectId' => $request->integer('project_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $template = $this->authorizedTemplate((int) $request->input('computation_template_id'));
        $data = $this->validateComputation($request, $template);

        $computation = DB::transaction(function () use ($data, $template) {
            $computation = Computation::create([
                'company_id'              => current_company_id(),
                'project_id'              => $data['project_id'] ?? null,
                'computation_template_id' => $template->id,
                'title'                   => $data['title'],
                'source_type'             => $data['source_type'] ?? null,
                'source_id'               => $data['source_id'] ?? null,
                'markup_type'             => $data['markup_type'],
                'markup_value'            => $data['markup_value'],
                'markup_label'            => $data['markup_label'] ?? 'Markup',
                'notes'                   => $data['notes'] ?? null,
                'created_by'              => auth()->id(),
                'updated_by'              => auth()->id(),
            ]);

            $this->saveLines($computation, $data['lines']);

            return $computation;
        });

        $this->audit('sales.computations', 'created', "Computation '{$computation->title}' created.", $computation);

        return redirect()->route('admin.sales.computations.edit', $computation->id)->with('success', 'Computation created.');
    }

    public function edit(Computation $computation)
    {
        $this->authorize($computation);
        $computation->load(['lines', 'template', 'project:id,project_name']);

        return view('sales.computations.edit', [
            'computation' => $computation,
            'templates'   => ComputationTemplate::whereIn('company_id', current_company_ids())->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Computation $computation)
    {
        $this->authorize($computation);
        $template = $computation->template;
        $data = $this->validateComputation($request, $template);

        DB::transaction(function () use ($data, $computation) {
            $computation->update([
                'project_id'   => $data['project_id'] ?? null,
                'title'        => $data['title'],
                'markup_type'  => $data['markup_type'],
                'markup_value' => $data['markup_value'],
                'markup_label' => $data['markup_label'] ?? 'Markup',
                'notes'        => $data['notes'] ?? null,
                'updated_by'   => auth()->id(),
            ]);

            $computation->lines()->delete();
            $this->saveLines($computation, $data['lines']);
        });

        $this->audit('sales.computations', 'updated', "Computation '{$computation->title}' updated.", $computation);

        return redirect()->route('admin.sales.computations.edit', $computation->id)->with('success', 'Computation updated.');
    }

    public function show(Computation $computation)
    {
        $this->authorize($computation);
        $computation->load(['lines', 'template', 'project:id,project_name']);

        $sourceStillExists = false;
        if ($computation->source_type === 'boq') {
            $sourceStillExists = Boq::whereKey($computation->source_id)->exists();
        } elseif ($computation->source_type === 'quote') {
            $sourceStillExists = SalesQuote::whereKey($computation->source_id)->exists();
        }

        return view('sales.computations.show', [
            'computation' => $computation,
            'sourceStillExists' => $sourceStillExists,
        ]);
    }

    public function destroy(Computation $computation)
    {
        $this->authorize($computation);
        $this->audit('sales.computations', 'deleted', "Computation '{$computation->title}' deleted.", $computation);
        $computation->delete();

        return response()->json(['message' => 'Computation deleted.']);
    }

    public function projectSelect2(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $visibleIds = visible_project_ids();

        $rows = Project::query()
            ->visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($query) => $query->whereIn('id', $visibleIds))
            ->when($q !== '', fn ($query) => $query->where('project_name', 'like', "%{$q}%"))
            ->orderBy('project_name')->limit(30)->get()
            ->map(fn ($p) => ['id' => $p->id, 'text' => $p->project_name]);

        return response()->json(['results' => $rows]);
    }

    /** Search BoQs or Sales Quotes by number, scoped to current companies - feeds the "Load from..." picker. */
    public function sourceSelect2(Request $request)
    {
        $type = $request->get('source_type');
        abort_unless(in_array($type, self::TARGETS, true), 422);
        $q = trim((string) $request->get('q', ''));

        if ($type === 'boq') {
            $rows = Boq::whereIn('company_id', current_company_ids())
                ->when($q !== '', fn ($query) => $query->where('boq_no', 'like', "%{$q}%"))
                ->orderByDesc('id')->limit(20)->get()
                ->map(fn ($b) => ['id' => $b->id, 'text' => $b->boq_no.' ('.$b->status.')']);
        } else {
            $rows = SalesQuote::whereIn('company_id', current_company_ids())
                ->when($q !== '', fn ($query) => $query->where('quote_no', 'like', "%{$q}%"))
                ->orderByDesc('id')->limit(20)->get()
                ->map(fn ($qt) => ['id' => $qt->id, 'text' => $qt->quote_no.' ('.$qt->status.')']);
        }

        return response()->json(['results' => $rows]);
    }

    /** Pulls an existing BoQ's/Quote's current lines in as a fresh base for computation. */
    public function loadSource(Request $request)
    {
        $type = $request->get('source_type');
        abort_unless(in_array($type, self::TARGETS, true), 422);
        $sourceId = (int) $request->get('source_id');
        $templateId = (int) $request->get('computation_template_id');
        $template = $this->authorizedTemplate($templateId);

        if ($type === 'boq') {
            $doc = Boq::whereIn('company_id', current_company_ids())->with('lines')->findOrFail($sourceId);
            $header = ['project_id' => $doc->project_id, 'customer_id' => $doc->customer_id];
            $sourceLines = $doc->lines;
        } else {
            $doc = SalesQuote::whereIn('company_id', current_company_ids())->with('lines')->findOrFail($sourceId);
            $header = ['project_id' => $doc->project_id, 'customer_id' => $doc->customer_id];
            $sourceLines = $doc->lines;
        }

        $lines = $sourceLines->map(fn ($line) => [
            'product_variant_id' => $line->product_variant_id,
            'catalog_item_id'    => $line->catalog_item_id,
            'description'        => $line->description,
            'uom'                => $line->uom,
            'qty'                => (float) $line->qty,
            'unit_price'         => (float) $line->unit_price,
            'elements'           => $this->defaultElements($template),
            'source_line_type'   => $type,
            'source_line_id'     => $line->id,
        ])->values();

        return response()->json(['header' => $header, 'lines' => $lines]);
    }

    /**
     * Pushes a computation's lines into a BoQ or Sales Quote - either
     * replacing an existing document's sections/lines (mode=update_source,
     * only when that document is this computation's own source) or
     * creating a brand new draft document (mode=create_new). The markup is
     * appended as one extra freeform line rather than redistributed across
     * every line - simpler, transparent, and survives a future re-push
     * without recalculating every other line's share of it.
     */
    public function push(Request $request, Computation $computation)
    {
        $this->authorize($computation);
        $computation->load(['lines', 'template']);

        $v = Validator::make($request->all(), [
            'target'      => ['required', 'in:boq,quote'],
            'mode'        => ['required', 'in:update_source,create_new'],
            // sales_quotes.customer_id has no DB default and is never
            // nullable - a new Sales Quote can't be created without one,
            // unlike a new BoQ (whose customer_id is genuinely optional)
            'customer_id' => [$request->input('target') === 'quote' && $request->input('mode') === 'create_new' ? 'required' : 'nullable', 'integer', 'exists:customers,id'],
            'project_id'  => ['nullable', 'integer', 'exists:projects,id'],
        ])->validate();

        $target = $v['target'];
        $mode = $v['mode'];

        if ($mode === 'update_source') {
            abort_unless($computation->source_type === $target && $computation->source_id, 422, 'This computation has no matching source document for that target.');
        }

        abort_if($computation->lines->isEmpty(), 422, 'This computation has no lines to push.');

        $document = DB::transaction(function () use ($computation, $target, $mode, $v) {
            if ($mode === 'update_source') {
                $document = $target === 'quote' ? SalesQuote::findOrFail($computation->source_id) : Boq::findOrFail($computation->source_id);
                $document->lines()->delete();
                $document->sections()->delete();
            } else {
                $companyId = $computation->company_id;
                $customerId = $v['customer_id'] ?? null;
                $projectId = $v['project_id'] ?? $computation->project_id;

                if ($target === 'quote') {
                    $document = SalesQuote::create([
                        'company_id'  => $companyId,
                        'customer_id' => $customerId,
                        'project_id'  => $projectId,
                        'quote_no'    => $this->nextQuoteNo($companyId),
                        'quote_date'  => now()->toDateString(),
                        'currency_code' => 'NGN',
                        'notes'       => "Generated from Computation #{$computation->id} — {$computation->title}",
                        'status'      => 'draft',
                        'subtotal' => 0, 'tax_total' => 0, 'discount_total' => 0, 'total_amount' => 0,
                        'created_by' => auth()->id(), 'updated_by' => auth()->id(),
                    ]);
                } else {
                    $document = Boq::create([
                        'company_id'   => $companyId,
                        'customer_id'  => $customerId,
                        'project_id'   => $projectId,
                        'boq_no'       => $this->nextBoqNo($companyId),
                        'project_name' => $computation->title,
                        'boq_date'     => now()->toDateString(),
                        'notes'        => "Generated from Computation #{$computation->id} — {$computation->title}",
                        'status'       => 'draft',
                        'created_by' => auth()->id(), 'updated_by' => auth()->id(),
                    ]);
                }
            }

            $section = $target === 'quote'
                ? SalesQuoteSection::create(['sales_quote_id' => $document->id, 'title' => $computation->title, 'sort_order' => 0])
                : BoqSection::create(['boq_id' => $document->id, 'title' => $computation->title, 'sort_order' => 0]);

            $visibleKeys = collect($computation->template->elements ?? [])->where('is_visible_on_document', true)->pluck('key')->all();

            // Base amount per line (before markup) - needed up front so each
            // line's markup share can be weighted by its portion of the
            // subtotal, and so the last line can absorb whatever rounding
            // remainder the proportional split leaves over.
            $baseAmounts = $computation->lines->map(
                fn ($line) => round((float) $line->computed_unit_price * (float) $line->qty, 2)
            );
            $subtotal = $baseAmounts->sum();
            $markupAmount = $computation->markupAmount();

            $lineCount = $computation->lines->count();
            $allocated = 0.0;

            foreach ($computation->lines as $i => $line) {
                $baseAmount = $baseAmounts[$i];

                // Markup is folded directly into each line's own price - not
                // appended as a separate line - so the lines a client sees
                // always sum to the document's stated total on their own.
                // Distributed proportionally to each line's share of the
                // subtotal (evenly if the subtotal is zero); the last line
                // takes whatever remainder rounding leaves, so the sum of
                // every line's share is always exactly $markupAmount.
                if ($i === $lineCount - 1) {
                    $markupShare = round($markupAmount - $allocated, 2);
                } else {
                    $ratio = $subtotal > 0 ? ($baseAmount / $subtotal) : (1 / $lineCount);
                    $markupShare = round($markupAmount * $ratio, 2);
                }
                $allocated += $markupShare;

                $amount = round($baseAmount + $markupShare, 2);
                $qty = (float) $line->qty;
                $unitPrice = $qty != 0.0 ? round($amount / $qty, 4) : $amount;

                $breakdown = collect($line->elements ?? [])
                    ->filter(fn ($el) => !empty($el['is_applicable'])
                        && (float) ($el['computed_amount'] ?? 0) !== 0.0
                        && in_array($el['key'] ?? null, $visibleKeys, true))
                    ->map(fn ($el) => ['label' => $el['label'], 'amount' => (float) $el['computed_amount']])
                    ->values()->all();
                $hasVisibleBreakdown = !empty($breakdown);

                if ($target === 'quote') {
                    SalesQuoteLine::create([
                        'sales_quote_id'  => $document->id,
                        'section_id'      => $section->id,
                        'product_variant_id' => $line->product_variant_id,
                        'catalog_item_id' => $line->catalog_item_id,
                        'description'     => $line->description,
                        'uom'             => $line->uom,
                        'qty'             => $line->qty,
                        'unit_price'      => $unitPrice,
                        'line_total'      => $amount,
                        'cost_breakdown'  => $hasVisibleBreakdown ? $breakdown : null,
                        'cost_breakdown_visible' => $hasVisibleBreakdown,
                    ]);
                } else {
                    BoqLine::create([
                        'boq_id'          => $document->id,
                        'section_id'      => $section->id,
                        'product_variant_id' => $line->product_variant_id,
                        'catalog_item_id' => $line->catalog_item_id,
                        'description'     => $line->description,
                        'uom'             => $line->uom,
                        'qty'             => $line->qty,
                        'unit_price'      => $unitPrice,
                        'amount'          => $amount,
                        'cost_breakdown'  => $hasVisibleBreakdown ? $breakdown : null,
                        'cost_breakdown_visible' => $hasVisibleBreakdown,
                    ]);
                }
            }

            if ($target === 'quote') {
                // Recompute from the lines actually just persisted (their
                // amounts already carry the distributed markup) - matching
                // SalesQuoteController::computeTotals()'s own formula
                // exactly, rather than reusing $subtotal/$markupAmount
                // (the PRE-distribution figures) which would leave the
                // quote's stored subtotal understated by the whole markup.
                $freshLines = $document->lines()->get();
                $document->update([
                    'subtotal'       => round($freshLines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_price), 2),
                    'discount_total' => round($freshLines->sum(fn ($l) => (float) $l->discount_amount), 2),
                    'tax_total'      => round($freshLines->sum(fn ($l) => (float) $l->tax_amount), 2),
                    'total_amount'   => round($freshLines->sum(fn ($l) => (float) $l->line_total), 2),
                ]);
            }

            return $document;
        });

        $label = $target === 'quote' ? 'Sales Quote' : 'Bill of Quantities';
        $number = $target === 'quote' ? $document->quote_no : $document->boq_no;

        $this->audit(
            'sales.computations',
            "push_to_{$target}",
            "Computation '{$computation->title}' pushed to {$label} {$number}.",
            $computation,
            ['document_id' => $document->id, 'document_type' => $target, 'mode' => $mode]
        );

        $this->notifyProjectManager($computation, $label, $number);

        $redirectRoute = $target === 'quote' ? 'admin.sales.quotes.edit' : 'admin.sales.boqs.edit';

        return response()->json([
            'message'  => "{$label} {$number} " . ($mode === 'update_source' ? 'updated' : 'created') . '.',
            'redirect' => route($redirectRoute, $document->id),
        ]);
    }

    /** ---------------- Helpers ---------------- */

    private function defaultElements(ComputationTemplate $template): array
    {
        return collect($template->elements ?? [])->map(fn ($el) => [
            'key'             => $el['key'],
            'label'           => $el['label'],
            'type'            => $el['type'],
            'value'           => $el['default_value'],
            'is_applicable'   => !empty($el['default_applicable']),
            'computed_amount' => 0,
        ])->values()->all();
    }

    private function saveLines(Computation $computation, array $lines): void
    {
        foreach ($lines as $row) {
            $line = new ComputationLine([
                'computation_id'     => $computation->id,
                'product_variant_id' => $row['product_variant_id'] ?? null,
                'catalog_item_id'    => $row['catalog_item_id'] ?? null,
                'description'        => $row['description'] ?? null,
                'uom'                => $row['uom'] ?? null,
                'qty'                => $row['qty'],
                'unit_price'         => $row['unit_price'],
                'elements'           => $row['elements'] ?? [],
                'sort_order'         => $row['sort_order'],
                'source_line_type'   => $row['source_line_type'] ?? null,
                'source_line_id'     => $row['source_line_id'] ?? null,
            ]);
            $line->recompute();
            $line->save();
        }
    }

    private function authorizedTemplate(int $id): ComputationTemplate
    {
        return ComputationTemplate::whereIn('company_id', current_company_ids())->findOrFail($id);
    }

    private function authorize(Computation $computation): void
    {
        abort_unless(in_array((int) $computation->company_id, current_company_ids(), true), 404);

        if ($computation->project_id) {
            $visibleIds = visible_project_ids();
            abort_unless($visibleIds === null || in_array($computation->project_id, $visibleIds, true), 404);
        }
    }

    private function notifyProjectManager(Computation $computation, string $label, ?string $number): void
    {
        if (!$computation->project_id) {
            return;
        }

        $project = $computation->project ?? Project::find($computation->project_id);
        $managerId = $project?->project_manager_id;

        if (!$managerId || $managerId === auth()->id()) {
            return;
        }

        $manager = \App\Models\User::find($managerId);
        if (!$manager) {
            return;
        }

        EventNotifier::notify([
            ['email' => $manager->email, 'name' => $manager->name, 'user_id' => $manager->id],
        ], [
            'subject' => "{$label} created from Computation",
            'heading' => "{$label} {$number} created",
            'lines'   => ["Computation '{$computation->title}' was pushed to {$label} {$number}."],
            'title'   => "{$label} created",
            'message' => "Computation '{$computation->title}' was pushed to {$label} {$number}.",
            'type'    => 'info',
        ]);
    }

    private function nextBoqNo(int $companyId): string
    {
        $date = now()->format('Ymd');
        $count = Boq::where('company_id', $companyId)->whereDate('created_at', now()->toDateString())->count() + 1;

        return 'BOQ-'.$date.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    private function nextQuoteNo(int $companyId): string
    {
        $date = now()->format('Ymd');
        $count = SalesQuote::where('company_id', $companyId)->whereDate('created_at', now()->toDateString())->count() + 1;

        return 'QT-'.$date.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    private function validateComputation(Request $request, ComputationTemplate $template): array
    {
        $rules = [
            'project_id'    => ['nullable', 'integer', 'exists:projects,id'],
            'title'         => ['required', 'string', 'max:255'],
            'source_type'   => ['nullable', 'in:boq,quote'],
            'source_id'     => ['nullable', 'integer'],
            'markup_type'   => ['required', 'in:percent,fixed'],
            'markup_value'  => ['required', 'numeric', 'min:0'],
            'markup_label'  => ['nullable', 'string', 'max:255'],
            'notes'         => ['nullable', 'string'],
            'lines'                        => ['required', 'array', 'min:1'],
            'lines.*.product_variant_id'   => ['nullable', 'integer'],
            'lines.*.catalog_item_id'      => ['nullable', 'integer'],
            'lines.*.description'          => ['nullable', 'string', 'max:255'],
            'lines.*.uom'                  => ['nullable', 'string', 'max:20'],
            'lines.*.qty'                  => ['required', 'numeric', 'min:0.0001'],
            'lines.*.unit_price'           => ['required', 'numeric', 'min:0'],
            'lines.*.source_line_type'     => ['nullable', 'in:boq,quote'],
            'lines.*.source_line_id'       => ['nullable', 'integer'],
            'lines.*.elements'             => ['nullable', 'array'],
            'lines.*.elements.*.key'       => ['required_with:lines.*.elements', 'string'],
            'lines.*.elements.*.label'     => ['required_with:lines.*.elements', 'string'],
            'lines.*.elements.*.type'      => ['required_with:lines.*.elements', 'in:percent,fixed'],
            'lines.*.elements.*.value'     => ['required_with:lines.*.elements', 'numeric'],
            'lines.*.elements.*.is_applicable' => ['nullable', 'boolean'],
        ];

        $v = Validator::make($request->all(), $rules)->validate();

        foreach ($v['lines'] as $i => $line) {
            if (empty($line['product_variant_id']) && empty($line['catalog_item_id']) && empty($line['description'])) {
                throw ValidationException::withMessages([
                    "lines.{$i}.description" => 'Row '.($i + 1).': pick an item or enter a description.',
                ]);
            }
        }

        ksort($v['lines']);
        $lines = [];
        foreach (array_values($v['lines']) as $i => $row) {
            $row['sort_order'] = $i;
            $row['elements'] = $row['elements'] ?? $this->defaultElements($template);
            $lines[] = $row;
        }
        $v['lines'] = $lines;

        return $v;
    }
}
