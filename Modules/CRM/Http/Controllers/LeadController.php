<?php

namespace Modules\CRM\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\LeadSource;
use App\Models\Company;
use App\Models\User;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\CRM\Exports\LeadExport;

class LeadController extends Controller
{
    public function index()
    {
        $companies = Company::select('id','name')->whereIn('id', user_company_ids())->orderBy('name')->get();
        $leadSources = LeadSource::active()->whereIn('company_id', current_company_ids())->orderBy('name')->get();

        return view('crm.leads.index', compact('companies','leadSources'));
    }

    /**
     * Select2 AJAX source for the assignee picker - Users, not Employee
     * records (this app's Employee/HRM table is sparsely populated; Users
     * are the real "who can this be assigned to" pool), scoped to the
     * companies the current user can see.
     */
    public function lookupUsers(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = User::query()
            ->inCompanies(user_company_ids())
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($u) => ['id' => $u->id, 'text' => $u->name]);

        return response()->json($rows);
    }

    public function datatable(Request $request)
    {
        $query = Lead::query()
            ->with(['company:id,name', 'assignedUser:id,name'])
            ->whereIn('company_id', current_company_ids())
            ->select('leads.*');

        // optional filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }
    
        return datatables()->eloquent($query)
            ->addColumn('checkbox', fn($l) => '<input type="checkbox" class="row-checkbox" value="'.$l->id.'">')
    
            ->addColumn('company_name', fn($l) => e($l->company?->name ?? '—'))
            ->addColumn('assigned_to_name', fn($l) => e($l->assignedUser?->name ?? '—'))
            ->addColumn('follow_up_date', function ($row) {
                return $row->follow_up_date
                    ? \Carbon\Carbon::parse($row->follow_up_date)->format('d-m-Y')
                    : '—';
            })
            ->addColumn('actions', function ($l) {
                $record = htmlspecialchars(json_encode([
                    'id' => $l->id,
                    'lead_name' => $l->lead_name,
                    'email' => $l->email,
                    'phone' => $l->phone,
                    'company_id' => $l->company_id,
                    'company_name' => $l->company?->name,
                    'position' => $l->position,
                    'source' => $l->source,
                    'status' => $l->status,
                    'notes' => $l->notes,
                    'follow_up_date' => optional($l->follow_up_date)->format('d-m-Y'),
                    'assigned_to' => $l->assigned_to,
                    'assigned_to_name' => $l->assignedUser?->name,
                ]), ENT_QUOTES, 'UTF-8');
    
                $btns = '';
                if (auth()->user()->can('crm.leads.edit')) {
                    $btns .= '<button class="btn btn-sm btn-info edit-lead" data-record="'.$record.'">Edit</button> ';
                }
                if ($l->status !== 'converted' && auth()->user()->can('crm.leads.edit')) {
                    $btns .= '<button class="btn btn-sm btn-success convert-lead" data-id="'.$l->id.'">Convert</button> ';
                }
                if (auth()->user()->can('crm.leads.delete')) {
                    $btns .= '<button class="btn btn-sm btn-danger delete-lead" data-id="'.$l->id.'">Delete</button>';
                }
                return $btns;
            })
    
            ->rawColumns(['checkbox', 'actions'])
            ->toJson();
    }
    

    public function store(Request $request)
    {
        // store/update validation rules
        $data = $request->validate([
            'lead_name'      => ['required', 'string', 'max:255'],
            'email'          => ['nullable', 'email', 'max:255'],
            'phone'          => ['nullable', 'string', 'max:50'],
            'company_id'     => ['required', Rule::in(user_company_ids())],
            'position'       => ['nullable', 'string', 'max:100'],
            'source'         => ['nullable', 'string', 'max:100', Rule::in($this->sourceNames())],
            'status'         => ['required', 'string', Rule::in(['new','contacted','qualified','converted','closed'])],
            'follow_up_date' => ['nullable', 'date'],
            'assigned_to'    => ['nullable', 'exists:users,id'],
            'notes'          => ['nullable', 'string'],
        ]);

        $lead = Lead::create($data);

        $this->audit(
            action: 'created',
            description: 'Created lead '.$lead->lead_name.($lead->email ? ' ('.$lead->email.')' : ''),
            subject: $lead,
            meta: [
                'id' => $lead->id,
                'lead_name' => $lead->lead_name,
                'email' => $lead->email,
                'status' => $lead->status,
                'company_id' => $lead->company_id,
                'company' => $lead->company,
                'assigned_to' => $lead->assigned_to,
                'follow_up_date' => optional($lead->follow_up_date)->toDateString(),
                'created_by' => $lead->created_by,
            ]
        );

        return response()->json(['message' => 'Lead created successfully.', 'lead' => $lead]);
    }

    public function update(Request $request, Lead $lead)
    {
        $this->authorizeCompany($lead);

        $data = $request->validate([
            'lead_name'       => ['required','string','max:255'],
            'email'           => ['nullable','email','max:255'],
            'phone'           => ['nullable','string','max:50'],
            'company_id'     =>  ['required', Rule::in(user_company_ids())],
            'position'        => ['nullable','string','max:100'],
            'source'          => ['nullable','string','max:100', Rule::in($this->sourceNames($lead->source))],
            'status'          => ['required', Rule::in(['new','contacted','qualified','converted','closed'])],
            'notes'           => ['nullable','string'],
            'follow_up_date'  => ['nullable','date'],
            'assigned_to'     => ['nullable','exists:users,id'],
        ]);

        $before = $lead->only([
            'lead_name','email','phone','company_id','company','position','source','status','notes','follow_up_date','assigned_to',
            'created_by','updated_by','status_changed_at'
        ]);

        $lead->update($data);

        $after = $lead->fresh()->only([
            'lead_name','email','phone','company_id','company','position','source','status','notes','follow_up_date','assigned_to',
            'created_by','updated_by','status_changed_at'
        ]);

        $this->audit(
            action: 'updated',
            description: 'Updated lead '.$lead->lead_name.($lead->email ? ' ('.$lead->email.')' : ''),
            subject: $lead,
            meta: [
                'id' => $lead->id,
                'before' => $before,
                'after' => $after,
            ]
        );

        return response()->json(['message' => 'Lead updated successfully.', 'lead' => $lead->fresh()]);
    }

    /**
     * Dedicated endpoint for the one Lead transition worth tagging
     * specifically rather than riding through update()'s generic
     * "updated" action - status is already settable via update(), this
     * just gives the conversion its own audit action + a notification.
     */
    public function convert(Lead $lead)
    {
        $this->authorizeCompany($lead);

        if ($lead->status === 'converted') {
            return response()->json(['message' => 'Lead is already converted.'], 422);
        }

        $beforeStatus = $lead->status;

        $lead->update([
            'status' => 'converted',
            'status_changed_at' => now(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit(
            action: 'converted',
            description: 'Converted lead '.$lead->lead_name.($lead->email ? ' ('.$lead->email.')' : ''),
            subject: $lead,
            meta: ['before_status' => $beforeStatus, 'after_status' => 'converted']
        );

        $this->notifyAssignedUser($lead, 'Lead converted', "Lead '{$lead->lead_name}' has been converted.");

        return response()->json(['message' => 'Lead converted successfully.', 'lead' => $lead->fresh()]);
    }

    public function destroy(Lead $lead)
    {
        $this->authorizeCompany($lead);

        $meta = $lead->only([
            'id','lead_name','email','status','company_id','company','assigned_to','follow_up_date','created_by','updated_by'
        ]);

        $lead->delete();

        $this->audit(
            action: 'deleted',
            description: 'Deleted lead '.$meta['lead_name'].($meta['email'] ? ' ('.$meta['email'].')' : ''),
            subject: null,
            meta: $meta
        );

        return response()->json(['message' => 'Lead deleted successfully.']);
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:leads,id'],
        ]);

        $rows = Lead::whereIn('id', $data['ids'])->whereIn('company_id', current_company_ids())->get(['id','lead_name','email','status','assigned_to','company_id']);

        Lead::whereIn('id', $rows->pluck('id'))->delete();

        $this->audit(
            action: 'bulk_deleted',
            description: 'Bulk deleted leads',
            subject: null,
            meta: [
                'count' => $rows->count(),
                'ids' => $rows->pluck('id')->all(),
                'items' => $rows->map(fn($r) => $r->toArray())->all(),
            ]
        );

        return response()->json(['message' => 'Selected leads deleted successfully.']);
    }

    /**
     * Report export (PDF/Excel) of the current Leads list, honouring the
     * same company/status/assigned_to filters as the datatable.
     */
    public function export(Request $request)
    {
        $leads = Lead::query()
            ->with(['company:id,name', 'assignedUser:id,name'])
            ->whereIn('company_id', current_company_ids())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->company_id))
            ->when($request->filled('assigned_to'), fn ($q) => $q->where('assigned_to', $request->assigned_to))
            ->orderBy('lead_name')
            ->get();

        $type = $request->get('type');

        if ($type === 'excel') {
            $this->audit(
                action: 'export.excel',
                description: 'Exported leads to Excel',
                meta: ['filters' => $request->only(['company_id', 'status', 'assigned_to']), 'count' => $leads->count()]
            );

            return Excel::download(new LeadExport($leads), 'leads.xlsx');
        }

        if ($type === 'pdf') {
            $this->audit(
                action: 'export.pdf',
                description: 'Exported leads to PDF',
                meta: ['filters' => $request->only(['company_id', 'status', 'assigned_to']), 'count' => $leads->count()]
            );

            $pdf = Pdf::loadView('crm.leads.pdf', [
                'leads' => $leads,
                'company' => pdf_company_branding(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download('leads.pdf');
        }

        return back()->with('error', 'Unknown export type.');
    }

   protected function authorizeCompany(Lead $lead): void
    {
        abort_unless(in_array((int) $lead->company_id, current_company_ids(), true), 404);
    }

    /**
     * Only constrains NEW/changed source values - a lead keeps whatever
     * free-text source it already had (legacy data from before this list
     * existed, or a since-renamed/deactivated LeadSource) unless the user
     * actually picks something else, via the optional $keepExisting value.
     */
    protected function sourceNames(?string $keepExisting = null): array
    {
        $names = LeadSource::active()->whereIn('company_id', current_company_ids())->pluck('name')->all();

        if ($keepExisting) {
            $names[] = $keepExisting;
        }

        return array_values(array_unique($names));
    }

   private function audit(string $action, ?string $description = null, $subject = null, array $meta = []): void
    {
        $module = 'crm.leads';

        auth()->user()?->audit(
            module: $module,
            action: $action,
            description: $description,
            subject: $subject,
            meta: $meta
        );
    }

    /**
     * Tells the lead's assigned user when it's converted - skipped when
     * the actor is the assignee themselves.
     */
    private function notifyAssignedUser(Lead $lead, string $title, string $message): void
    {
        if (empty($lead->assigned_to) || (int) $lead->assigned_to === (int) auth()->id()) {
            return;
        }

        $user = User::find($lead->assigned_to);
        if (!$user) {
            return;
        }

        \App\Services\EventNotifier::notify([[
            'email' => $user->email,
            'name' => $user->name,
            'user_id' => $user->id,
        ]], [
            'subject' => $title,
            'heading' => $title,
            'title' => $title,
            'message' => $message,
            'lines' => ['Lead' => $lead->lead_name],
            'type' => 'crm',
            'reference_type' => 'lead',
            'reference_id' => $lead->id,
        ]);
    }
}
