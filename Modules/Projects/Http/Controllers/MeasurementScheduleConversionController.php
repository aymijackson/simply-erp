<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Modules\CRM\Models\Customer;
use Modules\Projects\Models\MeasurementSchedule;
use Modules\Sales\Models\Boq;
use Modules\Sales\Models\BoqLine;
use Modules\Sales\Models\BoqSection;
use Modules\Sales\Models\SalesQuote;
use Modules\Sales\Models\SalesQuoteCatalogItem;
use Modules\Sales\Models\SalesQuoteLine;
use Modules\Sales\Models\SalesQuoteSection;

/**
 * Converts an issued MeasurementSchedule into a priced Boq or SalesQuote.
 * Schedules never carry pricing, so this is always a two-step flow: form()
 * builds an editable review (one row per MeasurementScheduleRow, qty/uom
 * defaulted from the template, unit_price left for the user to fill in),
 * store() creates the real document from the edited rows.
 */
class MeasurementScheduleConversionController extends BaseController
{
    private const TARGETS = ['boq', 'quote'];

    public function __construct()
    {
        $this->middleware('permission:projects.projects.measurement_schedules.convert');
    }

    public function form(Request $request, MeasurementSchedule $schedule, string $target)
    {
        abort_unless(in_array($target, self::TARGETS, true), 404);
        $this->authorizeSchedule($schedule);
        $this->authorizeTarget($target);
        abort_unless($schedule->status === 'issued', 422, 'Only an issued schedule can be converted.');

        $schedule->load(['rows', 'templateType', 'project:id,project_name,company_id', 'customer:id,name,company_id']);

        $rows = $this->previewRows($schedule, $target);

        return view('projects.measurement_schedules.convert', [
            'schedule' => $schedule,
            'target'   => $target,
            'rows'     => $rows,
            'defaultUom' => $schedule->templateType->default_uom,
        ]);
    }

    public function store(Request $request, MeasurementSchedule $schedule, string $target)
    {
        abort_unless(in_array($target, self::TARGETS, true), 404);
        $this->authorizeSchedule($schedule);
        $this->authorizeTarget($target);
        abort_unless($schedule->status === 'issued', 422, 'Only an issued schedule can be converted.');

        $data = $this->validateConversion($request, $schedule, $target);

        $included = array_filter($data['rows'], fn ($r) => !empty($r['include']));
        abort_if(empty($included), 422, 'Select at least one row to convert.');

        $document = DB::transaction(function () use ($data, $schedule, $target, $included) {
            $companyId = $schedule->company_id;

            if ($target === 'quote') {
                $document = SalesQuote::create([
                    'company_id'  => $companyId,
                    'customer_id' => $data['customer_id'],
                    'project_id'  => $schedule->project_id,
                    'quote_no'    => $this->nextQuoteNo($companyId),
                    'quote_date'  => now()->toDateString(),
                    'currency_code' => 'NGN',
                    'notes'       => "Generated from Measurement Schedule #{$schedule->id} — {$schedule->title}",
                    'status'      => 'draft',
                    'subtotal'       => 0,
                    'tax_total'      => 0,
                    'discount_total' => 0,
                    'total_amount'   => 0,
                    'created_by'  => auth()->id(),
                    'updated_by'  => auth()->id(),
                ]);
                $section = SalesQuoteSection::create([
                    'sales_quote_id' => $document->id,
                    'title'          => $schedule->templateType->name,
                    'sort_order'     => 0,
                ]);
            } else {
                $document = Boq::create([
                    'company_id'   => $companyId,
                    'customer_id'  => $data['customer_id'],
                    'project_id'   => $schedule->project_id,
                    'boq_no'       => $this->nextBoqNo($companyId),
                    'project_name' => $schedule->project->project_name ?? $schedule->title,
                    'boq_date'     => now()->toDateString(),
                    'notes'        => "Generated from Measurement Schedule #{$schedule->id} — {$schedule->title}",
                    'status'       => 'draft',
                    'created_by'   => auth()->id(),
                    'updated_by'   => auth()->id(),
                ]);
                $section = BoqSection::create([
                    'boq_id'     => $document->id,
                    'title'      => $schedule->templateType->name,
                    'sort_order' => 0,
                ]);
            }

            $total = 0;

            foreach ($included as $rowData) {
                $row = $schedule->rows->firstWhere('id', $rowData['row_id']);
                if (!$row) {
                    continue;
                }

                $qty = (float) $rowData['qty'];
                $unitPrice = (float) $rowData['unit_price'];
                $amount = round($qty * $unitPrice, 2);
                $total += $amount;

                $catalogItemId = null;
                $imagePath = $this->sourceImagePath($row, $schedule->templateType);

                if (!empty($rowData['matched_catalog_item_id'])) {
                    $catalogItemId = (int) $rowData['matched_catalog_item_id'];
                } elseif (!empty($rowData['add_to_catalog'])) {
                    $catalogImagePath = $imagePath ? $this->copyImage($imagePath, 'catalog-item-images') : null;
                    $catalogItem = SalesQuoteCatalogItem::create([
                        'company_id'         => $companyId,
                        'description'        => $rowData['description'],
                        'default_uom'        => $rowData['uom'] ?? null,
                        'default_unit_price' => $unitPrice,
                        'image_path'         => $catalogImagePath,
                        'is_active'          => true,
                    ]);
                    $catalogItemId = $catalogItem->id;
                }

                if ($target === 'quote') {
                    $lineImagePath = $catalogItemId ? null : ($imagePath ? $this->copyImage($imagePath, 'quote-line-images') : null);

                    $line = SalesQuoteLine::create([
                        'sales_quote_id'   => $document->id,
                        'section_id'       => $section->id,
                        'catalog_item_id'  => $catalogItemId,
                        'description'      => $rowData['description'],
                        'uom'              => $rowData['uom'] ?? null,
                        'qty'              => $qty,
                        'unit_price'       => $unitPrice,
                        'line_total'       => $amount,
                        'image_path'       => $lineImagePath,
                    ]);
                    $row->update(['converted_quote_line_id' => $line->id]);
                } else {
                    $line = BoqLine::create([
                        'boq_id'          => $document->id,
                        'section_id'      => $section->id,
                        'catalog_item_id' => $catalogItemId,
                        'description'     => $rowData['description'],
                        'uom'             => $rowData['uom'] ?? null,
                        'qty'             => $qty,
                        'unit_price'      => $unitPrice,
                        'amount'          => $amount,
                    ]);
                    $row->update(['converted_boq_line_id' => $line->id]);
                }
            }

            if ($target === 'quote') {
                $document->update(['subtotal' => $total, 'total_amount' => $total]);
            }

            return $document;
        });

        $label = $target === 'quote' ? 'Sales Quote' : 'Bill of Quantities';
        $number = $target === 'quote' ? $document->quote_no : $document->boq_no;

        $this->audit(
            'projects.measurement_schedules',
            "convert_to_{$target}",
            "Measurement schedule '{$schedule->title}' converted to {$label} {$number}.",
            $schedule,
            ['document_id' => $document->id, 'document_type' => $target]
        );

        $this->notifyProjectManager($schedule, $label, $number);

        $redirectRoute = $target === 'quote' ? 'admin.sales.quotes.edit' : 'admin.sales.boqs.edit';

        return redirect()->route($redirectRoute, $document->id)->with('success', "{$label} {$number} created from schedule.");
    }

    /**
     * One preview entry per row: description built from every non-image,
     * non-qty-source column (so the row reads like the schedule itself),
     * qty from the template's is_qty_source column (else 1), uom from the
     * template's default_uom, and a case-insensitive catalog match so the
     * review screen can default "add to catalog" sensibly.
     */
    private function previewRows(MeasurementSchedule $schedule, string $target): array
    {
        $columns = $schedule->templateType->columns ?? [];
        $qtyColumn = collect($columns)->firstWhere('is_qty_source', true);
        $imageColumns = collect($columns)->where('data_type', 'image');
        $convertedKey = $target === 'quote' ? 'converted_quote_line_id' : 'converted_boq_line_id';

        return $schedule->rows->map(function ($row) use ($columns, $qtyColumn, $imageColumns, $schedule, $convertedKey) {
            $parts = [];
            foreach ($columns as $col) {
                if ($col['data_type'] === 'image' || ($qtyColumn && $col['key'] === $qtyColumn['key'])) {
                    continue;
                }
                $value = data_get($row->values, $col['key']);
                if ($value === null || $value === '') {
                    continue;
                }
                $parts[] = "{$col['label']}: {$value}" . (!empty($col['unit']) ? $col['unit'] : '');
            }

            $description = implode(', ', $parts);
            $qty = $qtyColumn ? (float) (data_get($row->values, $qtyColumn['key']) ?: 1) : 1;

            $imagePath = $this->sourceImagePath($row, $schedule->templateType);
            $imageUrl = $imagePath && Storage::disk('uploads')->exists($imagePath) ? Storage::disk('uploads')->url($imagePath) : null;

            $match = $description !== ''
                ? SalesQuoteCatalogItem::where('company_id', $schedule->company_id)
                    ->whereRaw('LOWER(description) = ?', [mb_strtolower($description)])
                    ->first()
                : null;

            return [
                'row_id'                   => $row->id,
                'description'               => $description,
                'qty'                       => $qty,
                'image_url'                 => $imageUrl,
                'matched_catalog_item_id'   => $match?->id,
                'matched_catalog_item_desc' => $match?->description,
                'already_converted'        => (bool) $row->{$convertedKey},
                'has_image'                 => (bool) $imagePath,
            ];
        })->values()->all();
    }

    /** First non-empty image-type column's stored path on this row, if any. */
    private function sourceImagePath($row, $templateType): ?string
    {
        $imageKeys = collect($templateType->columns ?? [])->where('data_type', 'image')->pluck('key');
        foreach ($imageKeys as $key) {
            $path = $row->values[$key] ?? null;
            if ($path) {
                return $path;
            }
        }

        return null;
    }

    private function copyImage(string $sourcePath, string $destFolder): ?string
    {
        if (!Storage::disk('uploads')->exists($sourcePath)) {
            return null;
        }

        $ext = pathinfo($sourcePath, PATHINFO_EXTENSION);
        $destPath = $destFolder.'/'.\Illuminate\Support\Str::uuid().($ext ? ".{$ext}" : '');
        Storage::disk('uploads')->copy($sourcePath, $destPath);

        return $destPath;
    }

    private function validateConversion(Request $request, MeasurementSchedule $schedule, string $target): array
    {
        $rules = [
            'customer_id' => [$target === 'quote' && !$schedule->customer_id ? 'required' : 'nullable', 'integer', 'exists:customers,id'],
            'rows'                          => ['required', 'array'],
            'rows.*.row_id'                 => ['required', 'integer'],
            'rows.*.include'                => ['nullable', 'boolean'],
            'rows.*.description'            => ['required_if:rows.*.include,1', 'nullable', 'string'],
            'rows.*.qty'                     => ['required_if:rows.*.include,1', 'nullable', 'numeric', 'min:0.0001'],
            'rows.*.uom'                     => ['nullable', 'string', 'max:20'],
            'rows.*.unit_price'              => ['required_if:rows.*.include,1', 'nullable', 'numeric', 'min:0'],
            'rows.*.add_to_catalog'          => ['nullable', 'boolean'],
            'rows.*.matched_catalog_item_id' => ['nullable', 'integer', 'exists:sales_quote_catalog_items,id'],
        ];

        $v = Validator::make($request->all(), $rules)->validate();

        $customerId = $v['customer_id'] ?? $schedule->customer_id;

        return [
            'customer_id' => $customerId,
            'rows'        => array_values($v['rows']),
        ];
    }

    private function notifyProjectManager(MeasurementSchedule $schedule, string $label, ?string $number): void
    {
        if (!$schedule->project_id) {
            return;
        }

        $project = $schedule->project ?? $schedule->project()->first();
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
            'subject' => "{$label} created from Measurement Schedule",
            'heading' => "{$label} {$number} created",
            'lines'   => ["Measurement schedule '{$schedule->title}' on project '{$project?->project_name}' was converted to {$label} {$number}."],
            'title'   => "{$label} created",
            'message' => "Measurement schedule '{$schedule->title}' was converted to {$label} {$number}.",
            'type'    => 'info',
        ]);
    }

    private function authorizeSchedule(MeasurementSchedule $schedule): void
    {
        if ($schedule->project_id) {
            $visibleIds = visible_project_ids();
            abort_unless($visibleIds === null || in_array($schedule->project_id, $visibleIds, true), 404);
            abort_unless($schedule->project && in_array((int) $schedule->project->company_id, current_company_ids(), true), 404);

            return;
        }

        if ($schedule->customer_id) {
            abort_unless(Customer::whereIn('company_id', current_company_ids())->whereKey($schedule->customer_id)->exists(), 404);

            return;
        }

        abort_unless(in_array((int) $schedule->company_id, current_company_ids(), true), 404);
    }

    private function authorizeTarget(string $target): void
    {
        $permission = $target === 'quote' ? 'sales.quotes.create' : 'sales.boqs.create';
        abort_unless(auth()->user()->can($permission), 403);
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
}
