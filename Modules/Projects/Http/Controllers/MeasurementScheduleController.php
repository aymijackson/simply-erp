<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CRM\Models\Customer;
use Modules\Projects\Exports\MeasurementScheduleExport;
use Modules\Projects\Services\DoorSwingDiagram;
use Modules\Projects\Models\MeasurementSchedule;
use Modules\Projects\Models\MeasurementTemplateType;
use Modules\Projects\Models\Project;

class MeasurementScheduleController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.projects.measurement_schedules.view')->only(['index', 'datatable', 'pdf', 'excel']);
        $this->middleware('permission:projects.projects.measurement_schedules.create')->only(['create', 'store', 'autosaveCreate']);
        $this->middleware('permission:projects.projects.measurement_schedules.edit')->only(['edit', 'update', 'autosave', 'newVersion']);
        $this->middleware('permission:projects.projects.measurement_schedules.issue')->only(['issue']);
        $this->middleware('permission:projects.projects.measurement_schedules.delete')->only(['destroy']);
    }

    public function index(Request $request)
    {
        return view('projects.measurement_schedules.index', [
            'presetProjectId'  => $request->integer('project_id') ?: null,
            'presetCustomerId' => $request->integer('customer_id') ?: null,
        ]);
    }

    public function datatable(Request $request)
    {
        $visibleIds = visible_project_ids();
        $companyIds = current_company_ids();

        $query = MeasurementSchedule::query()
            ->where('is_latest', true)
            ->with(['project:id,project_name', 'customer:id,name', 'component:id,name', 'templateType:id,name'])
            ->where(function ($q) use ($visibleIds, $companyIds) {
                $q->where(function ($qq) use ($visibleIds) {
                    $qq->whereNotNull('project_id')
                        ->whereHas('project', fn ($p) => $p->visibleToCompanies(current_company_ids()))
                        ->when($visibleIds !== null, fn ($qqq) => $qqq->whereIn('project_id', $visibleIds));
                })->orWhere(function ($qq) use ($companyIds) {
                    $qq->whereNull('project_id')->whereIn('company_id', $companyIds);
                });
            })
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id));

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query->latest('id')->offset($start)->limit($length)->get();

        $data = $rows->map(fn ($row) => [
            'id'         => $row->id,
            'title'      => e($row->title),
            'project'    => e($row->project->project_name ?? ($row->customer?->name ?? 'Unassigned') . ' (no project yet)'),
            'component'  => e($row->component->name ?? '—'),
            'template'   => e($row->templateType->name ?? '—'),
            'version'    => $row->version,
            'status'     => $row->status === 'issued'
                ? '<span class="badge bg-success">ISSUED</span>'
                : '<span class="badge bg-secondary">DRAFT</span>',
            'actions'    => '
                <a href="'.route('admin.measurement_schedules.edit', $row->id).'" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                <a href="'.route('admin.measurement_schedules.pdf', $row->id).'" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-pdf"></i></a>
                <a href="'.route('admin.measurement_schedules.excel', $row->id).'" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i></a>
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
        $presetProject = null;
        if ($request->filled('project_id')) {
            $presetProject = $this->authorizedProjectOrNull((int) $request->project_id);
        }

        $presetCustomer = null;
        if ($request->filled('customer_id')) {
            $presetCustomer = $this->authorizedCustomerOrNull((int) $request->customer_id);
        }

        return view('projects.measurement_schedules.create', [
            'presetProject'  => $presetProject,
            'presetCustomer' => $presetCustomer,
            'templateTypes'  => MeasurementTemplateType::whereIn('company_id', current_company_ids())->where('is_active', true)->with('company:id,name')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        [$project, $customer] = $this->resolveSubject($request->only(['project_id', 'customer_id']));
        $companyId = $project?->company_id ?? $customer?->company_id ?? current_company_id();
        $templateType = $this->authorizedTemplateType((int) $request->input('template_type_id'));
        $data = $this->validateSchedule($request, $templateType);

        $schedule = DB::transaction(function () use ($data, $project, $customer, $companyId, $templateType, $request) {
            $schedule = MeasurementSchedule::create([
                'company_id'            => $companyId,
                'project_id'            => $project?->id,
                'customer_id'           => $customer?->id,
                'project_component_id'  => $project ? ($data['project_component_id'] ?? null) : null,
                'template_type_id'      => $templateType->id,
                'title'                 => $data['title'],
                'drawing_no'            => $data['drawing_no'] ?? null,
                'client_name'           => $data['client_name'] ?? ($project?->client->name ?? $customer?->name),
                'location'              => $data['location'] ?? ($project?->location->name ?? null),
                'version'               => 1,
                'is_latest'             => true,
                'status'                => 'draft',
                'visit_date'            => $data['visit_date'] ?? null,
                'prepared_by_name'      => $data['prepared_by_name'] ?? null,
                'checked_by_name'       => $data['checked_by_name'] ?? null,
                'approved_by_name'      => $data['approved_by_name'] ?? null,
                'notes'                 => $data['notes'] ?? $this->defaultNotes(),
                'created_by'            => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            $this->saveRows($schedule, $data['rows'], $templateType, $request);

            return $schedule;
        });

        $this->audit('projects.measurement_schedules', 'created', "Measurement schedule '{$schedule->title}' created.", $schedule);

        return redirect()->route('admin.measurement_schedules.edit', $schedule->id)->with('success', 'Measurement schedule created.');
    }

    /**
     * Lenient first-save for the create page: fires from the browser's
     * autosave timer before the user has ever clicked "Save Draft", so it
     * cannot require the things a real submit requires (rows present, a
     * required column filled in) - it just needs to not lose typed-in
     * work. Only template_type_id is irreducible (nothing can be saved
     * against no schema), matching the UI, which hides the rows card
     * until a template is picked. Once this creates the draft, the
     * create page's own submit handler points subsequent requests -
     * further autosaves and the eventual real "Save Draft" click alike -
     * at this same record instead of creating a second one.
     */
    public function autosaveCreate(Request $request)
    {
        $templateTypeId = (int) $request->input('template_type_id');
        abort_if($templateTypeId === 0, 422, 'Pick a template before autosave can start.');
        $templateType = $this->authorizedTemplateType($templateTypeId);

        [$project, $customer] = $this->resolveSubject($request->only(['project_id', 'customer_id']));
        $companyId = $project?->company_id ?? $customer?->company_id ?? current_company_id();
        $data = $this->sanitizeAutosaveInput($request);

        $schedule = DB::transaction(function () use ($data, $project, $customer, $companyId, $templateType) {
            $schedule = MeasurementSchedule::create([
                'company_id'            => $companyId,
                'project_id'            => $project?->id,
                'customer_id'           => $customer?->id,
                'project_component_id'  => $project ? $data['project_component_id'] : null,
                'template_type_id'      => $templateType->id,
                'title'                 => $data['title'] !== '' ? $data['title'] : 'Untitled schedule',
                'drawing_no'            => $data['drawing_no'],
                'client_name'           => $data['client_name'] ?? ($project?->client->name ?? $customer?->name),
                'location'              => $data['location'] ?? ($project?->location->name ?? null),
                'version'               => 1,
                'is_latest'             => true,
                'status'                => 'draft',
                'visit_date'            => $data['visit_date'],
                'prepared_by_name'      => $data['prepared_by_name'],
                'checked_by_name'       => $data['checked_by_name'],
                'approved_by_name'      => $data['approved_by_name'],
                'notes'                 => $data['notes'] ?? $this->defaultNotes(),
                'created_by'            => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            $this->saveRowsLenient($schedule, $data['rows']);

            return $schedule;
        });

        $this->audit('projects.measurement_schedules', 'autosaved', "Measurement schedule '{$schedule->title}' autosaved (draft created).", $schedule);

        return response()->json(['id' => $schedule->id, 'updated_at' => $schedule->updated_at->toIso8601String()]);
    }

    public function edit(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);
        $schedule->load(['rows', 'templateType', 'project:id,project_name', 'customer:id,name', 'component:id,name']);

        $imageKeys = collect($schedule->templateType->columns ?? [])->where('data_type', 'image')->pluck('key');

        return view('projects.measurement_schedules.edit', [
            'schedule'      => $schedule,
            'templateTypes' => MeasurementTemplateType::whereIn('company_id', current_company_ids())->where('is_active', true)->orderBy('name')->get(),
            'rowsPrefill'   => $schedule->rows->map(function ($r) use ($imageKeys) {
                $imageUrls = [];
                foreach ($imageKeys as $key) {
                    if (!empty($r->values[$key]) && Storage::disk('uploads')->exists($r->values[$key])) {
                        $imageUrls[$key] = Storage::disk('uploads')->url($r->values[$key]);
                    }
                }

                return ['values' => $r->values, 'image_urls' => $imageUrls];
            })->values(),
        ]);
    }

    public function update(Request $request, MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);
        abort_unless($schedule->status === 'draft', 422, 'Only a draft schedule can be edited.');

        // the template type (and therefore the column schema) is fixed at
        // creation - editing only ever touches this same schedule's rows
        $templateType = $this->authorizedTemplateType($schedule->template_type_id);
        $data = $this->validateSchedule($request, $templateType);

        // the subject (project or customer) can be reassigned from here,
        // not just set once while unassigned - the edit form always
        // submits project_id/customer_id now, so whatever's submitted wins
        [$project, $customer] = $this->resolveSubject($request->only(['project_id', 'customer_id']));
        $companyId = $project?->company_id ?? $customer?->company_id ?? $schedule->company_id;

        $componentId = $project ? ($data['project_component_id'] ?? null) : null;

        DB::transaction(function () use ($data, $schedule, $templateType, $request, $componentId, $project, $customer, $companyId) {
            $schedule->update([
                'company_id'            => $companyId,
                'project_id'            => $project?->id,
                'customer_id'           => $customer?->id,
                'project_component_id'  => $componentId,
                'title'                 => $data['title'],
                'drawing_no'            => $data['drawing_no'] ?? null,
                'client_name'           => $data['client_name'] ?? null,
                'location'              => $data['location'] ?? null,
                'visit_date'            => $data['visit_date'] ?? null,
                'prepared_by_name'      => $data['prepared_by_name'] ?? null,
                'checked_by_name'       => $data['checked_by_name'] ?? null,
                'approved_by_name'      => $data['approved_by_name'] ?? null,
                'notes'                 => $data['notes'] ?? null,
                'updated_by'            => auth()->id(),
            ]);

            // image files referenced by the old rows that aren't carried
            // forward (via each row's hidden existing-value path) need
            // cleaning up, same orphan-handling as SalesQuoteController
            $oldImagePaths = $this->imagePathsIn($schedule->rows, $templateType);

            $schedule->rows()->delete();
            $this->saveRows($schedule, $data['rows'], $templateType, $request);

            $newImagePaths = $this->imagePathsIn($schedule->rows()->get(), $templateType);
            foreach (array_diff($oldImagePaths, $newImagePaths) as $orphaned) {
                Storage::disk('uploads')->delete($orphaned);
            }
        });

        $this->audit('projects.measurement_schedules', 'updated', "Measurement schedule '{$schedule->title}' updated.", $schedule);

        return redirect()->route('admin.measurement_schedules.edit', $schedule->id)->with('success', 'Measurement schedule updated.');
    }

    /**
     * Lenient periodic save for an existing draft - same reasoning as
     * autosaveCreate() but against a record that already exists, so the
     * template type is already fixed and never re-read from the request
     * (mirrors update()). Never touches uploaded files: the row-builder's
     * image columns always carry their existing stored path forward as a
     * plain hidden value regardless, so skipping file handling here
     * doesn't lose anything already saved - new uploads only commit on a
     * real "Save", which is also the only place orphaned image files get
     * cleaned up from disk.
     */
    public function autosave(Request $request, MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);
        abort_unless($schedule->status === 'draft', 422, 'Only a draft schedule can be autosaved.');

        [$project, $customer] = $this->resolveSubject($request->only(['project_id', 'customer_id']));
        $companyId = $project?->company_id ?? $customer?->company_id ?? $schedule->company_id;
        $data = $this->sanitizeAutosaveInput($request);
        $componentId = $project ? $data['project_component_id'] : null;
        $knownUpdatedAt = $request->input('known_updated_at');

        // Autosave is a best-effort background save and must never win a
        // race against something newer - a real manual Save, or a later
        // autosave tick that already landed - since the browser gives no
        // guarantee requests are applied in the order they were sent. A
        // slow autosave request that started BEFORE a Save but finishes
        // AFTER it commits would otherwise silently overwrite the user's
        // just-saved data with its own older/incomplete snapshot, with no
        // error ever shown (this is the exact bug reported: Door/Window
        // schedules have the most rows, so the real Save's request takes
        // longest, widening this window). lockForUpdate + a fresh re-read
        // inside the transaction (same TOCTOU-safe pattern as
        // WorkOrderService's transitions) closes the gap: if what's
        // actually in the DB right now doesn't match what the client last
        // saw, something newer already won, so this write is skipped
        // rather than applied.
        $result = DB::transaction(function () use ($data, $schedule, $componentId, $project, $customer, $companyId, $knownUpdatedAt) {
            $locked = DB::table('measurement_schedules')->where('id', $schedule->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== 'draft') {
                return ['skipped' => true, 'reason' => 'not_draft'];
            }

            if ($knownUpdatedAt && $locked->updated_at && !\Carbon\Carbon::parse($locked->updated_at)->equalTo(\Carbon\Carbon::parse($knownUpdatedAt))) {
                return ['skipped' => true, 'reason' => 'stale', 'updated_at' => (string) $locked->updated_at];
            }

            $schedule->update([
                'company_id'            => $companyId,
                'project_id'            => $project?->id,
                'customer_id'           => $customer?->id,
                'project_component_id'  => $componentId,
                'title'                 => $data['title'] !== '' ? $data['title'] : $schedule->title,
                'drawing_no'            => $data['drawing_no'],
                'client_name'           => $data['client_name'],
                'location'              => $data['location'],
                'visit_date'            => $data['visit_date'],
                'prepared_by_name'      => $data['prepared_by_name'],
                'checked_by_name'       => $data['checked_by_name'],
                'approved_by_name'      => $data['approved_by_name'],
                'notes'                 => $data['notes'],
                'updated_by'            => auth()->id(),
            ]);

            $schedule->rows()->delete();
            $this->saveRowsLenient($schedule, $data['rows']);

            return ['skipped' => false];
        });

        if ($result['skipped']) {
            return response()->json($result);
        }

        $this->audit('projects.measurement_schedules', 'autosaved', "Measurement schedule '{$schedule->title}' autosaved.", $schedule);

        return response()->json(['saved_at' => now()->toIso8601String(), 'updated_at' => $schedule->fresh()->updated_at->toIso8601String()]);
    }

    /**
     * Copy-and-bump: flips is_latest off on every existing version of this
     * schedule, inserts a new row (parent_schedule_id = root, version =
     * max+1) with the previous version's rows copied forward as an
     * editable starting point - same pattern as Document's own versioning.
     */
    public function newVersion(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);

        $newSchedule = DB::transaction(function () use ($schedule) {
            $rootId = $schedule->rootId();
            $allVersions = MeasurementSchedule::where('id', $rootId)->orWhere('parent_schedule_id', $rootId)->get();
            $maxVersion = (int) $allVersions->max('version');

            MeasurementSchedule::where('id', $rootId)->orWhere('parent_schedule_id', $rootId)->update(['is_latest' => false]);

            $new = $schedule->replicate(['status', 'is_latest', 'version', 'parent_schedule_id', 'created_at', 'updated_at']);
            $new->parent_schedule_id = $rootId;
            $new->version = $maxVersion + 1;
            $new->is_latest = true;
            $new->status = 'draft';
            $new->created_by = auth()->id();
            $new->updated_by = auth()->id();
            $new->save();

            foreach ($schedule->rows as $row) {
                $new->rows()->create(['values' => $row->values, 'sort_order' => $row->sort_order]);
            }

            return $new;
        });

        $this->audit('projects.measurement_schedules', 'version_created', "New version (v{$newSchedule->version}) created of '{$newSchedule->title}'.", $newSchedule);

        return response()->json([
            'message'  => "Version {$newSchedule->version} created.",
            'redirect' => route('admin.measurement_schedules.edit', $newSchedule->id),
        ]);
    }

    public function issue(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);
        abort_unless($schedule->status === 'draft', 422, 'Only a draft schedule can be issued.');

        $schedule->update(['status' => 'issued', 'updated_by' => auth()->id()]);
        $this->audit('projects.measurement_schedules', 'issued', "Measurement schedule '{$schedule->title}' (v{$schedule->version}) issued.", $schedule);

        return response()->json(['message' => 'Schedule issued.']);
    }

    public function destroy(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);
        abort_unless($schedule->status === 'draft', 422, 'Only a draft schedule can be deleted.');

        $this->audit('projects.measurement_schedules', 'deleted', "Measurement schedule '{$schedule->title}' deleted.", $schedule);
        $schedule->delete();

        return response()->json(['message' => 'Schedule deleted.']);
    }

    public function pdf(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);

        $viewModel = $this->buildViewModel($schedule);

        // Door Schedule only, PDF only - a pictorial swing/mechanism
        // diagram per row so a printed copy reads at a glance instead of
        // needing "Double Swing" parsed as text. Appended here (not in
        // buildViewModel()) so the Excel export - which shares that same
        // view-model - is unaffected.
        if (($schedule->templateType->name ?? null) === 'Door Schedule') {
            $viewModel['columns'][] = [
                'key' => '__door_diagram__',
                'label' => 'Swing Diagram',
                'data_type' => 'diagram',
                'unit' => null,
            ];
            $viewModel['columnWidths'] = $this->columnWidths($viewModel['columns'], $schedule->rows);
        }

        // landscape, not portrait - a template can have 20+ admin-defined
        // columns, and dompdf badly inflates row height when a table is
        // forced into a page narrower than its content (see table-layout:
        // fixed + word-wrap in pdf.blade.php for the other half of this fix)
        $pdf = Pdf::loadView('projects.measurement_schedules.pdf', $viewModel)->setPaper('a4', 'landscape');

        $this->audit('projects.measurement_schedules', 'download_pdf', "Schedule '{$schedule->title}' PDF downloaded.", $schedule);

        return $pdf->download(($schedule->title ?: 'schedule-'.$schedule->id).' v'.$schedule->version.'.pdf');
    }

    public function excel(MeasurementSchedule $schedule)
    {
        $this->authorize($schedule);

        $this->audit('projects.measurement_schedules', 'download_excel', "Schedule '{$schedule->title}' Excel downloaded.", $schedule);

        return Excel::download(new MeasurementScheduleExport($this->buildViewModel($schedule)), ($schedule->title ?: 'schedule-'.$schedule->id).' v'.$schedule->version.'.xlsx');
    }

    /**
     * One view-model, two renderers (pdf.blade.php for dompdf,
     * export.blade.php for the Excel FromView export) - same technique as
     * BoqController::buildBoqViewModel(), kept as two separate Blade views
     * (not one shared template) since PhpSpreadsheet's HTML-to-cells reader
     * can't render the PDF's CSS watermark/signature-box layout.
     */
    private function buildViewModel(MeasurementSchedule $schedule): array
    {
        $schedule->load(['templateType', 'rows', 'project:id,project_name', 'customer:id,name', 'component:id,name']);
        $columns = $schedule->templateType->columns ?? [];

        return [
            'schedule'      => $schedule,
            'company'       => pdf_company_branding(),
            'columns'       => $columns,
            'columnWidths'  => $this->columnWidths($columns, $schedule->rows),
        ];
    }

    /**
     * Content-driven column widths (percentages summing to ~100) for the
     * PDF's items table. Template columns are admin-defined and arbitrary
     * (any future template, not just Door Schedule) - an equal split per
     * column starves a long free-text column like "Description" of room,
     * forcing dompdf to wrap a whole paragraph across dozens of lines
     * while every numeric column (Qty, Width...) sits mostly empty. Sizing
     * each column off the actual longest value it holds in this schedule
     * (sqrt-dampened so one outlier paragraph doesn't eat the whole page)
     * fixes that without hardcoding anything template-specific.
     */
    private function columnWidths(array $columns, $rows): array
    {
        $weights = [];

        foreach ($columns as $col) {
            if ($col['data_type'] === 'image') {
                $weights[] = 10;

                continue;
            }

            $maxLen = strlen($col['label']);
            foreach ($rows as $row) {
                $maxLen = max($maxLen, strlen((string) data_get($row->values, $col['key'], '')));
            }

            $weights[] = max(6, sqrt($maxLen) * 3);
        }

        $total = array_sum($weights) ?: 1;

        return array_map(fn ($w) => round($w / $total * 100, 2), $weights);
    }

    /** ---------------- Helpers ---------------- */

    private function authorizedProject(int $projectId): Project
    {
        $visibleIds = visible_project_ids();

        return Project::visibleToCompanies(current_company_ids())
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($projectId);
    }

    private function authorizedProjectOrNull(int $projectId): ?Project
    {
        try {
            return $this->authorizedProject($projectId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function authorizedTemplateType(int $id): MeasurementTemplateType
    {
        return MeasurementTemplateType::whereIn('company_id', current_company_ids())->findOrFail($id);
    }

    private function defaultNotes(): string
    {
        return implode("\n", [
            '1. All dimensions are in CENTIMETERS (CM) unless otherwise stated.',
            '2. Verify all opening sizes on site before fabrication or installation.',
            '3. Confirm door handing, swing direction, ironmongery set and fire-rating requirements against the architectural drawings and applicable codes.',
            '4. Do not scale drawings. Report discrepancies to the Architect / Project Consultant before proceeding.',
        ]);
    }

    private function validateSchedule(Request $request, MeasurementTemplateType $templateType): array
    {
        $rules = [
            'project_component_id'  => ['nullable', 'integer', 'exists:project_components,id'],
            'title'                 => ['required', 'string', 'max:255'],
            'drawing_no'            => ['nullable', 'string', 'max:100'],
            'client_name'           => ['nullable', 'string', 'max:255'],
            'location'              => ['nullable', 'string', 'max:255'],
            'visit_date'            => ['nullable', 'date'],
            'prepared_by_name'      => ['nullable', 'string', 'max:255'],
            'checked_by_name'       => ['nullable', 'string', 'max:255'],
            'approved_by_name'      => ['nullable', 'string', 'max:255'],
            'notes'                 => ['nullable', 'string'],
            'rows'                  => ['required', 'array', 'min:1'],
        ];

        foreach ($templateType->columns as $col) {
            if ($col['data_type'] === 'image') {
                // the actual upload travels separately as rows.*.image_values.{key}
                // (validated below) - values.{key} here is just the carried-forward
                // existing path string, never itself "required" at this layer
                $rules["rows.*.values.{$col['key']}"] = ['nullable', 'string'];
                $rules["rows.*.image_values.{$col['key']}"] = ['nullable', 'image', 'max:2048'];
                continue;
            }

            $colRules = [$col['data_type'] === 'number' ? 'numeric' : 'string'];
            $colRules[] = !empty($col['is_required']) ? 'required' : 'nullable';
            $rules["rows.*.values.{$col['key']}"] = $colRules;
        }

        $v = Validator::make($request->all(), $rules)->validate();

        // a required image column needs EITHER a new upload OR a carried-
        // forward existing path - can't express that as a single Laravel rule
        // since the two live in different top-level request fields
        foreach (array_keys($v['rows'] ?? []) as $i) {
            foreach ($templateType->columns as $col) {
                if ($col['data_type'] !== 'image' || empty($col['is_required'])) {
                    continue;
                }
                $hasUpload = $request->hasFile("rows.{$i}.image_values.{$col['key']}");
                $hasExisting = !empty($v['rows'][$i]['values'][$col['key']] ?? null);
                if (!$hasUpload && !$hasExisting) {
                    throw ValidationException::withMessages([
                        "rows.{$i}.image_values.{$col['key']}" => "Row ".($i + 1).": {$col['label']} is required.",
                    ]);
                }
            }
        }

        ksort($v['rows']);
        $rows = [];
        foreach (array_keys($v['rows']) as $originalIndex) {
            $row = $v['rows'][$originalIndex];
            $rows[] = ['values' => $row['values'] ?? [], 'original_index' => $originalIndex];
        }
        foreach ($rows as $i => &$row) {
            $row['sort_order'] = $i;
        }
        unset($row);
        $v['rows'] = $rows;

        return $v;
    }

    /**
     * Persists each row, resolving every image column to a stored file path:
     * a freshly uploaded file wins, otherwise the row's carried-forward
     * existing path (already sitting in values.{key} from a hidden field)
     * is kept as-is - same "re-upload replaces, otherwise keep" rule
     * SalesQuoteController already uses for its own line images.
     */
    private function saveRows(MeasurementSchedule $schedule, array $rows, MeasurementTemplateType $templateType, Request $request): void
    {
        $imageKeys = collect($templateType->columns)->where('data_type', 'image')->pluck('key');

        foreach ($rows as $row) {
            $values = $row['values'];
            $originalIndex = $row['original_index'];

            foreach ($imageKeys as $key) {
                $fileField = "rows.{$originalIndex}.image_values.{$key}";
                if ($request->hasFile($fileField)) {
                    $values[$key] = $request->file($fileField)->store('measurement-schedule-images', 'uploads');
                }
                // else: keep whatever existing path was already in values[$key]
            }

            $schedule->rows()->create(['values' => $values, 'sort_order' => $row['sort_order']]);
        }
    }

    /**
     * No validation beyond basic shaping - deliberately looser than
     * validateSchedule(), since autosave must succeed on whatever
     * incomplete state the user happens to be mid-typing.
     */
    private function sanitizeAutosaveInput(Request $request): array
    {
        $rows = [];
        foreach ((array) $request->input('rows', []) as $i => $row) {
            $rows[] = ['values' => (array) ($row['values'] ?? []), 'sort_order' => (int) $i];
        }

        return [
            'title'                 => trim((string) $request->input('title', '')),
            'drawing_no'            => $request->input('drawing_no') ?: null,
            'client_name'           => $request->input('client_name') ?: null,
            'location'              => $request->input('location') ?: null,
            'visit_date'            => $request->input('visit_date') ?: null,
            'prepared_by_name'      => $request->input('prepared_by_name') ?: null,
            'checked_by_name'       => $request->input('checked_by_name') ?: null,
            'approved_by_name'      => $request->input('approved_by_name') ?: null,
            'notes'                 => $request->input('notes') ?: null,
            'project_component_id'  => $request->input('project_component_id') ?: null,
            'rows'                  => $rows,
        ];
    }

    /** Row persistence for autosave: no image file handling, no required-column enforcement. */
    private function saveRowsLenient(MeasurementSchedule $schedule, array $rows): void
    {
        foreach ($rows as $row) {
            $schedule->rows()->create(['values' => $row['values'], 'sort_order' => $row['sort_order']]);
        }
    }

    /** Every stored image-column file path across a set of rows, for orphan cleanup on update(). */
    private function imagePathsIn($rows, MeasurementTemplateType $templateType): array
    {
        $imageKeys = collect($templateType->columns)->where('data_type', 'image')->pluck('key');

        $paths = [];
        foreach ($rows as $row) {
            foreach ($imageKeys as $key) {
                $path = $row->values[$key] ?? null;
                if ($path) {
                    $paths[] = $path;
                }
            }
        }

        return $paths;
    }

    private function authorizedCustomer(int $customerId): Customer
    {
        return Customer::whereIn('company_id', current_company_ids())->findOrFail($customerId);
    }

    private function authorizedCustomerOrNull(int $customerId): ?Customer
    {
        try {
            return $this->authorizedCustomer($customerId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * A schedule is built against a Project, a Customer, or neither - a
     * schedule can be recorded before either exists yet (e.g. a sample/
     * reference schedule to be assigned once the project is set up) and
     * assigned later via update().
     * @return array{0: ?Project, 1: ?Customer}
     */
    private function resolveSubject(array $data): array
    {
        $project = !empty($data['project_id']) ? $this->authorizedProject((int) $data['project_id']) : null;
        $customer = !empty($data['customer_id']) ? $this->authorizedCustomer((int) $data['customer_id']) : null;

        return [$project, $customer];
    }

    /** Authorizes an existing schedule via whichever subject it was created against. */
    private function authorize(MeasurementSchedule $schedule): void
    {
        if ($schedule->project_id) {
            $this->authorizedProject($schedule->project_id);

            return;
        }

        if ($schedule->customer_id) {
            $this->authorizedCustomer($schedule->customer_id);

            return;
        }

        abort_unless(in_array((int) $schedule->company_id, current_company_ids(), true), 404);
    }
}
