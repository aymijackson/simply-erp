<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\BaseController;
use Modules\CRM\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Document\Models\DocumentLink;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectTask;

class ProjectController extends BaseController
{
    public function __construct()
    {
        $this->middleware('permission:projects.projects.view')
            ->only(['index', 'datatable', 'show', 'analytics', 'lookupClients', 'lookupManagers', 'lookupLocations']);
        $this->middleware('permission:projects.projects.create')->only(['store', 'createFromQuote']);
        $this->middleware('permission:projects.projects.edit')->only(['update']);
        $this->middleware('permission:projects.projects.delete')->only(['destroy']);
    }

    public function index()
    {
        return view('projects.index');
    }

    public function datatable(Request $request)
    {
        $query = Project::query()
            ->with(['client:id,name', 'projectManager:id,name', 'location:id,name', 'company:id,name', 'members:id,name', 'companies:id,name'])
            ->visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', $request->priority))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('start_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('start_date', '<=', $request->date_to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($sub) use ($term) {
                    $sub->where('project_code', 'like', "%{$term}%")
                        ->orWhere('project_name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereHas('client', fn($c) => $c->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('projectManager', fn($m) => $m->where('name', 'like', "%{$term}%"));
                });
            });

        $start  = (int) ($request->start ?? 0);
        $length = (int) ($request->length ?? 10);
        $draw   = (int) ($request->draw ?? 1);

        $recordsTotal = (clone $query)->count();

        $rows = $query
            ->orderByDesc('id')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = $rows->map(function ($row) {
            $statusBadge = match ($row->status) {
                'planned'   => '<span class="badge bg-info">PLANNED</span>',
                'active'    => '<span class="badge bg-success">ACTIVE</span>',
                'on_hold'   => '<span class="badge bg-warning text-dark">ON HOLD</span>',
                'completed' => '<span class="badge bg-primary">COMPLETED</span>',
                'cancelled' => '<span class="badge bg-danger">CANCELLED</span>',
                default     => '<span class="badge bg-secondary">DRAFT</span>',
            };

            $priorityBadge = match ($row->priority) {
                'low'      => '<span class="badge bg-light text-dark border">LOW</span>',
                'high'     => '<span class="badge bg-warning text-dark">HIGH</span>',
                'critical' => '<span class="badge bg-danger">CRITICAL</span>',
                default    => '<span class="badge bg-info">MEDIUM</span>',
            };

            $json = [
                'id'                 => $row->id,
                'project_code'       => $row->project_code,
                'project_name'       => $row->project_name,
                'company_id'         => $row->company_id,
                'company_label'      => $row->company->name ?? null,
                'company_ids'        => $row->companies->pluck('id'),
                'company_labels'     => $row->companies->pluck('name'),
                'client_id'          => $row->client_id,
                'client_label'       => $row->client->name ?? null,
                'location_id'        => $row->location_id,
                'location_label'     => $row->location->name ?? null,
                'project_manager_id' => $row->project_manager_id,
                'project_manager_label' => $row->projectManager->name ?? null,
                'member_ids'         => $row->members->pluck('id'),
                'member_labels'      => $row->members->pluck('name'),
                'status'             => $row->status,
                'priority'           => $row->priority,
                'start_date'         => optional($row->start_date)->format('Y-m-d'),
                'end_date'           => optional($row->end_date)->format('Y-m-d'),
                'budget'             => (float) $row->budget,
                'actual_cost'        => (float) $row->actual_cost,
                'description'        => $row->description,
                'notes'              => $row->notes,
            ];

            $actions = view('projects.partials.actions', [
                'row'  => $row,
                'json' => $json,
            ])->render();

            $progress = $row->progress_percent;
            $progressCell = $progress === null
                ? '<span class="text-muted">—</span>'
                : '<div class="progress" style="height:16px;min-width:80px;"><div class="progress-bar '
                    . ($progress >= 100 ? 'bg-success' : 'bg-primary')
                    . '" style="width:' . min(100, $progress) . '%">' . number_format($progress, 0) . '%</div></div>';

            return [
                'id'             => $row->id,
                'project_code'   => e($row->project_code),
                'project_name'   => e($row->project_name),
                'company'        => e($row->company->name ?? '—'),
                'client'         => e($row->client->name ?? '—'),
                'location'       => e($row->location->name ?? '—'),
                'project_manager'=> e($row->projectManager->name ?? '—'),
                'start_date'     => optional($row->start_date)->format('d-m-Y') ?: '—',
                'end_date'       => optional($row->end_date)->format('d-m-Y') ?: '—',
                'budget'         => number_format((float) $row->budget, 2),
                'actual_cost'    => number_format((float) $row->actual_cost, 2),
                'progress'       => $progressCell,
                'priority'       => $priorityBadge,
                'status'         => $statusBadge,
                'actions'        => $actions,
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsTotal,
            'data' => $data,
        ]);
    }

    public function show($id)
    {
        $project = Project::with([
            'client:id,name', 'projectManager:id,name', 'location:id,name', 'company:id,name',
            'components' => fn ($q) => $q->withCount(['tasks', 'costs']),
            'tasks' => fn ($q) => $q->with('assignees:id,name')->latest()->limit(10),
            'budgets', 'costs' => fn ($q) => $q->latest('cost_date')->limit(10),
            'milestones' => fn ($q) => $q->orderBy('target_date'),
            'invoices' => fn ($q) => $q->latest('invoice_date')->limit(10),
            'boqs' => fn ($q) => $q->latest(),
            'quotes' => fn ($q) => $q->latest(),
            'documentLinks.document',
            'members:id,name',
            'companies:id,name',
        ])->visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($id);

        // The Documents tab's own "tasks" relation above is limited to the
        // 10 most recent (for the task list widget elsewhere on the page) -
        // task document links need every task, not just those 10, so this
        // is deliberately a separate, unbounded query rather than reusing
        // $project->tasks.
        $taskIds = ProjectTask::where('project_id', $project->id)->pluck('id');

        $taskDocumentLinks = DocumentLink::with(['document.category', 'document.type', 'document.uploader', 'linkable:id,task_name'])
            ->where('linkable_type', ProjectTask::class)
            ->whereIn('linkable_id', $taskIds)
            ->latest()
            ->get();

        $galleryImages = $this->buildGalleryImages($project->documentLinks, $taskDocumentLinks);

        // For the inline task-management modal (projects.tasks.partials.modal
        // + .detail), embedded directly on this page so tasks never require
        // navigating to the standalone Project Tasks page - same data the
        // standalone page itself passes.
        $documentCategories = \Modules\Document\Models\DocumentCategory::active()->orderBy('name')->get();
        $documentTypes = \Modules\Document\Models\DocumentType::active()->orderBy('name')->get();

        return view('projects.show', compact('project', 'taskDocumentLinks', 'galleryImages', 'documentCategories', 'documentTypes'));
    }

    /**
     * The Gallery tab's dataset: every image (by mime type, not extension -
     * a mislabeled .jpg with the wrong extension still won't show up here,
     * which is the safer failure direction for a gallery) attached either
     * directly to the project or to one of its tasks, flattened into one
     * list the view can search/group/zoom-navigate client-side without
     * another round trip. "Group" is the document's own category - no new
     * grouping concept was introduced since one already exists and this
     * reuses it rather than adding a second, parallel way to tag a file.
     */
    private function buildGalleryImages($projectLinks, $taskLinks): array
    {
        return $projectLinks->concat($taskLinks)
            ->filter(fn ($link) => $link->document && str_starts_with((string) $link->document->mime_type, 'image/'))
            ->map(function ($link) {
                $doc = $link->document;

                return [
                    'id' => $doc->id,
                    'caption' => $doc->title ?: $doc->original_file_name,
                    'group' => $doc->category->name ?? 'Ungrouped',
                    'source' => $link->linkable_type === ProjectTask::class
                        ? 'Task: '.($link->linkable->task_name ?? '—')
                        : 'Project',
                    'thumbnail_url' => route('admin.documents.thumbnail', $doc->id),
                    'full_url' => route('admin.documents.preview', $doc->id),
                    'show_url' => route('admin.documents.show', $doc->id),
                ];
            })
            ->values()
            ->all();
    }

    public function analytics($id)
    {
        $project = Project::visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($id);

        $taskStatusCounts = $project->tasks()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $overdueTasks = $project->tasks()
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $milestoneProgress = $project->milestones()->avg('progress_percent');

        $data = [
            'task_status_counts' => $taskStatusCounts,
            'overdue_tasks' => $overdueTasks,
            'milestone_progress_avg' => $milestoneProgress ? round((float) $milestoneProgress, 2) : null,
        ];

        // Cost/budget and invoice figures are only computed and returned for
        // users who can actually see those sections - the show page's
        // @can-wrapped KPI cards and charts rely on these keys simply being
        // absent, not just hidden client-side (the raw JSON is otherwise
        // visible via devtools regardless of what gets rendered).
        if (auth()->user()?->can('projects.projects.costs.view')) {
            $data['budget'] = (float) $project->budget;
            $data['actual_cost'] = (float) $project->actual_cost;
            $data['cost_variance'] = (float) $project->actual_cost - (float) $project->budget;
            $data['cost_by_component'] = $project->components()
                ->get()
                ->map(fn ($c) => ['name' => $c->name, 'estimated_cost' => (float) $c->estimated_cost, 'actual_cost' => (float) $c->actual_cost]);
        }

        if (auth()->user()?->can('projects.projects.invoices.view')) {
            $invoiceTotals = $project->invoices()->selectRaw(
                'COALESCE(SUM(total_amount),0) as invoiced, COALESCE(SUM(amount_paid),0) as collected, COALESCE(SUM(balance_due),0) as outstanding'
            )->first();

            $data['invoiced'] = (float) $invoiceTotals->invoiced;
            $data['collected'] = (float) $invoiceTotals->collected;
            $data['outstanding'] = (float) $invoiceTotals->outstanding;
        }

        return response()->json($data);
    }

    public function store(Request $request)
    {
        $data = $this->validateProject($request);

        $project = Project::create([
            'company_id'         => $data['company_id'] ?? current_company_id(),
            'project_code'       => ($data['project_code'] ?? null) ?: $this->generateProjectCode(),
            'project_name'       => $data['project_name'],
            'client_id'          => $data['client_id'] ?? null,
            'location_id'        => $data['location_id'] ?? null,
            'project_manager_id' => $data['project_manager_id'] ?? null,
            'status'             => $data['status'],
            'priority'           => $data['priority'],
            'start_date'         => $data['start_date'] ?? null,
            'end_date'           => $data['end_date'] ?? null,
            'budget'             => $data['budget'] ?? 0,
            'actual_cost'        => $data['actual_cost'] ?? 0,
            'description'        => $data['description'] ?? null,
            'notes'              => $data['notes'] ?? null,
            'created_by'         => auth()->id(),
            'updated_by'         => auth()->id(),
        ]);

        $project->members()->sync($data['member_ids'] ?? []);
        $project->companies()->sync(array_unique([$project->company_id, ...($data['company_ids'] ?? [])]));

        $this->audit('projects.projects', 'created', "Project '{$project->project_name}' created.", $project);

        return response()->json([
            'message' => 'Project created successfully.',
            'id'      => $project->id,
        ]);
    }

    public function update(Request $request, $id)
    {
        $project = Project::visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($id);

        $data = $this->validateProject($request, $project->id);

        $project->update([
            'company_id'         => $data['company_id'] ?? $project->company_id,
            'project_code'       => $data['project_code'] ?? $project->project_code,
            'project_name'       => $data['project_name'],
            'client_id'          => $data['client_id'] ?? null,
            'location_id'        => $data['location_id'] ?? null,
            'project_manager_id' => $data['project_manager_id'] ?? null,
            'status'             => $data['status'],
            'priority'           => $data['priority'],
            'start_date'         => $data['start_date'] ?? null,
            'end_date'           => $data['end_date'] ?? null,
            'budget'             => $data['budget'] ?? 0,
            'actual_cost'        => $data['actual_cost'] ?? 0,
            'description'        => $data['description'] ?? null,
            'notes'              => $data['notes'] ?? null,
            'updated_by'         => auth()->id(),
        ]);

        $project->members()->sync($data['member_ids'] ?? []);
        $project->companies()->sync(array_unique([$project->company_id, ...($data['company_ids'] ?? [])]));

        $this->audit('projects.projects', 'updated', "Project '{$project->project_name}' updated.", $project);

        return response()->json([
            'message' => 'Project updated successfully.',
        ]);
    }

    public function destroy($id)
    {
        $project = Project::visibleToCompanies(current_company_ids())
            ->when(($visibleIds = visible_project_ids()) !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->findOrFail($id);

        $this->audit('projects.projects', 'deleted', "Project '{$project->project_name}' deleted.", $project);

        $project->delete();

        return response()->json([
            'message' => 'Project deleted successfully.',
        ]);
    }

    public function lookupClients(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = Customer::query()
            ->when($q !== '', fn($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'text' => $c->name,
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupManagers(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = User::query()
            ->inCompanies(user_company_ids())
            ->when($q !== '', fn($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn($u) => [
                'id' => $u->id,
                'text' => $u->name,
            ]);

        return response()->json(['results' => $rows]);
    }

    public function lookupLocations(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = \App\Models\Location::query()
            ->whereIn('company_id', current_company_ids())
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'text' => $l->name,
            ]);

        return response()->json(['results' => $rows]);
    }

    protected function validateProject(Request $request, ?int $id = null): array
    {
        return Validator::make($request->all(), [
            'project_code'       => ['nullable', 'string', 'max:50', 'unique:projects,project_code,' . ($id ?: 'NULL') . ',id,deleted_at,NULL'],
            'project_name'       => ['required', 'string', 'max:255'],
            'company_id'         => ['nullable', 'integer', \Illuminate\Validation\Rule::in(user_company_ids())],
            'company_ids'        => ['nullable', 'array'],
            'company_ids.*'      => ['integer', \Illuminate\Validation\Rule::in(user_company_ids())],
            'client_id'          => ['nullable', 'integer', 'exists:customers,id'],
            'location_id'        => ['nullable', 'integer', 'exists:locations,id'],
            'project_manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'member_ids'         => ['nullable', 'array'],
            'member_ids.*'       => ['integer', 'exists:users,id'],
            'status'             => ['required', 'in:draft,planned,active,on_hold,completed,cancelled'],
            'priority'           => ['required', 'in:low,medium,high,critical'],
            'start_date'         => ['nullable', 'date'],
            'end_date'           => ['nullable', 'date'],
            'budget'             => ['nullable', 'numeric', 'min:0'],
            'actual_cost'        => ['nullable', 'numeric', 'min:0'],
            'description'        => ['nullable', 'string'],
            'notes'              => ['nullable', 'string'],
        ])->validate();
    }

    protected function generateProjectCode(): string
    {
        $nextId = (Project::max('id') ?? 0) + 1;
        return 'PRJ-' . now()->format('Ymd') . '-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Seeds a Project (+ its initial ProjectBudget/ProjectBudgetLine rows)
     * from a won Sales Quote, so execution tracking (costs, timesheets,
     * milestones - all pre-existing, untouched here) starts against the
     * exact budget the client was quoted. Independent of, and composable
     * with, SalesQuoteController::convert() (quote -> Sales Order) - a job
     * can get either, both, or neither.
     */
    public function createFromQuote(\Modules\Sales\Models\SalesQuote $quote): Project
    {
        $quote->loadMissing(['sections', 'lines']);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($quote) {
            $grandTotal = $this->quoteGrandTotal($quote);

            $project = Project::create([
                'company_id'         => $quote->company_id,
                'project_code'       => $this->generateProjectCode(),
                'project_name'       => trim(($quote->site_location ? $quote->site_location.' — ' : '').$quote->quote_no),
                'client_id'          => $quote->customer_id,
                'sales_quote_id'     => $quote->id,
                'status'             => 'planned',
                'priority'           => 'medium',
                'start_date'         => now()->toDateString(),
                'budget'             => $grandTotal,
                'actual_cost'        => 0,
                'description'        => $quote->notes,
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            $budget = \Modules\Projects\Models\ProjectBudget::create([
                'company_id'           => $quote->company_id,
                'project_id'           => $project->id,
                'budget_code'          => $project->project_code.'-B1',
                'budget_name'          => 'Initial budget (from '.$quote->quote_no.')',
                'version_no'           => 1,
                'budget_start_date'    => now()->toDateString(),
                'currency_code'        => $quote->currency_code,
                'total_budget_amount'  => $grandTotal,
                'status'               => 'draft',
                'created_by'           => auth()->id(),
                'updated_by'           => auth()->id(),
            ]);

            $sectionTitles = $quote->sections->keyBy('id');

            foreach ($quote->lines as $line) {
                \Modules\Projects\Models\ProjectBudgetLine::create([
                    'company_id'          => $quote->company_id,
                    'project_budget_id'   => $budget->id,
                    'project_id'          => $project->id,
                    'sales_quote_line_id' => $line->id,
                    'cost_category'       => $line->section_id ? ($sectionTitles[$line->section_id]->title ?? 'General') : 'General',
                    'line_description'    => $line->display_description,
                    'quantity'            => $line->qty,
                    'unit_cost'           => $line->unit_price,
                    'budget_amount'       => $line->line_total,
                ]);
            }

            $this->audit('projects.projects', 'created_from_quote', "Project '{$project->project_name}' created from quote {$quote->quote_no}.", $project, ['quote_id' => $quote->id]);

            return $project;
        });
    }

    /**
     * Same VAT/delivery/grand-total math as
     * SalesQuoteController::buildQuoteViewModel() - duplicated rather than
     * shared across modules to avoid a cross-module controller dependency
     * for one small calculation; keep both in sync if the formula changes.
     */
    private function quoteGrandTotal(\Modules\Sales\Models\SalesQuote $quote): float
    {
        $goodsSubtotal = (float) $quote->subtotal - (float) $quote->discount_total;
        $vatRate = (float) ($quote->vat_rate ?? 7.5);
        $vatAmount = round($goodsSubtotal * $vatRate / 100, 2);
        $deliveryInstall = (float) $quote->delivery_installation_amount;

        return round($goodsSubtotal + $vatAmount + $deliveryInstall, 2);
    }
}