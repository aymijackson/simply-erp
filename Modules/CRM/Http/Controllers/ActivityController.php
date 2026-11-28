<?php

namespace Modules\CRM\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\CRM\Models\Activity;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Opportunity;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ActivityController extends Controller
{
    /**
     * Same restricted set as Notes/Interactions - the "Related" field is
     * free-text in the schema (nullableMorphs, no enum) but nothing in the
     * app has ever linked an Activity to anything outside these three, and
     * there's no search endpoint for anything else anyway.
     */
    private const RELATABLE_TYPES = [Customer::class, Lead::class, Opportunity::class];

    public function index()
    {
        return view('crm.activities.index');
    }

    /**
     * Select2 AJAX source for the owner picker - Users (this app's real
     * "who can own this" pool, see [[LeadController::lookupUsers]]),
     * scoped to the companies the current user can see.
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

    /**
     * Same shape as InteractionsController::fetchInteractables() /
     * NotesController::fetchNotables() - Customer reuses CustomerController@select2
     * instead (see activities/index.blade.php), same as those two.
     */
    public function fetchRelatables(Request $request)
    {
        $request->validate([
            'type' => ['required', Rule::in([Lead::class, Opportunity::class])],
        ]);

        $model = $request->type;
        $q = trim((string) $request->get('q', ''));

        $query = (new $model)->query();

        switch ($model) {
            case Lead::class:
                $query->select('id', DB::raw("CONCAT(lead_name, IFNULL(CONCAT(' - ', email), '')) AS text"))
                    ->whereIn('company_id', current_company_ids())
                    ->when($q !== '', function ($qq) use ($q) {
                        $qq->where('lead_name', 'like', "%{$q}%")
                           ->orWhere('email', 'like', "%{$q}%")
                           ->orWhere('phone', 'like', "%{$q}%");
                    });
                break;

            case Opportunity::class:
                $query->select('id', DB::raw("CONCAT(title, ' (', FORMAT(value,2), ')') AS text"))
                    ->whereHas('customer', fn ($c) => $c->whereIn('company_id', current_company_ids()))
                    ->when($q !== '', function ($qq) use ($q) {
                        $qq->where('title', 'like', "%{$q}%");
                    });
                break;
        }

        return response()->json($query->limit(50)->get());
    }

    protected function authorizeCompany(Activity $activity): void
    {
        abort_unless(in_array((int) $activity->owner?->company_id, current_company_ids(), true), 404);
    }

    /** Same shape as InteractionsController - Opportunity has no own company_id. */
    private function relatedCompanyId($related): ?int
    {
        return $related instanceof Opportunity
            ? $related->customer?->company_id
            : $related?->company_id;
    }

    private function relatedLabel(?string $type, $related): string
    {
        if (!$related) return '—';

        return match (class_basename($type)) {
            'Customer'    => $related->name ?? '—',
            'Lead'        => $related->lead_name ?? '—',
            'Opportunity' => $related->title ?? '—',
            default       => '—',
        };
    }

    /**
     * Legacy data can carry a related_type that predates the allow-list
     * (the old UI was a free-text input that accepted literally anything,
     * e.g. someone once typed "furniture") - resolving those via a real
     * morphTo eager load crashes with "Class not found" the moment any row
     * in the result set has one. Only ever instantiate a known-safe class;
     * everything else falls back to the old "Type #id" display untouched.
     */
    private function describeRelated(?string $type, ?int $id): string
    {
        if (!$type) return '—';

        if (!in_array($type, self::RELATABLE_TYPES, true)) {
            return class_basename($type).' #'.$id;
        }

        $related = $id ? $type::find($id) : null;

        return class_basename($type).': '.$this->relatedLabel($type, $related);
    }

    /** Same existence + company-scope check as InteractionsController::store(). */
    private function assertRelatedExistsAndVisible(array $data): void
    {
        if (empty($data['related_type']) || empty($data['related_id'])) {
            return;
        }

        $model = $data['related_type'];
        $related = (new $model)->whereKey($data['related_id'])->first();
        abort_unless($related, 422, 'Selected record not found.');
        abort_unless(in_array((int) $this->relatedCompanyId($related), current_company_ids(), true), 422, 'Selected record not found.');
    }

    public function datatable(Request $request)
    {
        $q = Activity::query()
            ->with([
                'owner:id,name',
                'creator:id,name',
                'updater:id,name',
            ])
            ->whereHas('owner', fn ($o) => $o->whereIn('company_id', current_company_ids()))
            ->select('activities.*')
            ->latest('activities.id');

        // Filters (optional but useful)
        if ($request->filled('owner_id')) $q->where('owner_id', $request->owner_id);
        if ($request->filled('status')) $q->where('status', $request->status);
        if ($request->filled('activity_type')) $q->where('activity_type', $request->activity_type);

        if ($request->filled('due_from')) $q->whereDate('due_date', '>=', $request->due_from);
        if ($request->filled('due_to'))   $q->whereDate('due_date', '<=', $request->due_to);

        return DataTables::of($q)
            ->addColumn('checkbox', fn($row) =>
                '<input type="checkbox" class="row-checkbox" value="'.$row->id.'">')

            ->addColumn('owner', fn($row) => $row->owner?->name ?? '—')

            ->addColumn('due_date', fn($row) =>
                $row->due_date ? $row->due_date->format('d-m-Y') : '—')

            ->addColumn('created_by', fn($row) => $row->creator?->name ?? '—')
            ->addColumn('updated_by', fn($row) => $row->updater?->name ?? '—')

            ->addColumn('related_to', fn ($row) => $this->describeRelated($row->related_type, $row->related_id))

            ->addColumn('actions', function ($row) {
                $record = htmlspecialchars(json_encode([
                    'id' => $row->id,
                    'subject' => $row->subject,
                    'description' => $row->description,
                    'activity_type' => $row->activity_type,
                    'due_date' => optional($row->due_date)->format('Y-m-d'),
                    'status' => $row->status,
                    'owner_id' => $row->owner_id,
                    'owner_name' => $row->owner?->name,
                    'related_type' => $row->related_type,
                    'related_id' => $row->related_id,
                    'related_label' => in_array($row->related_type, self::RELATABLE_TYPES, true)
                        ? $this->relatedLabel($row->related_type, $row->related_id ? $row->related_type::find($row->related_id) : null)
                        : '',
                ]), ENT_QUOTES, 'UTF-8');

                $btn = '';

                if (auth()->user()->can('crm.activities.edit')) {
                    $btn .= '<button class="btn btn-sm btn-info edit-activity" data-record="'.$record.'">Edit</button> ';
                }
                if (auth()->user()->can('crm.activities.delete')) {
                    $btn .= '<button class="btn btn-sm btn-danger delete-activity" data-id="'.$row->id.'">Delete</button>';
                }

                return $btn ?: '—';
            })

            ->rawColumns(['checkbox','actions'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject'       => ['required','string','max:255'],
            'description'   => ['nullable','string'],
            'activity_type' => ['required', Rule::in(['call','meeting','email','task'])],
            'due_date'      => ['required','date'],
            'status'        => ['required', Rule::in(['pending','completed','overdue'])],
            'owner_id'      => ['required', Rule::exists('users','id')->whereIn('company_id', user_company_ids())],
            'related_type'  => ['nullable', 'required_with:related_id', 'string', Rule::in(self::RELATABLE_TYPES)],
            'related_id'    => ['nullable', 'required_with:related_type', 'integer'],
        ]);

        $this->assertRelatedExistsAndVisible($data);

        $activity = Activity::create($data); // model booted() fills created_by/updated_by

        $this->audit(
            action: 'created',
            description: 'Created activity: '.$activity->subject,
            subject: $activity,
            meta: [
                'id' => $activity->id,
                'subject' => $activity->subject,
                'activity_type' => $activity->activity_type,
                'status' => $activity->status,
                'due_date' => optional($activity->due_date)->toDateString(),
                'owner_id' => $activity->owner_id,
                'related_type' => $activity->related_type,
                'related_id' => $activity->related_id,
                'created_by' => $activity->created_by,
            ]
        );

        return response()->json(['message' => 'Activity created successfully', 'data' => $activity]);
    }

    public function update(Request $request, Activity $activity)
    {
        $this->authorizeCompany($activity);

        $data = $request->validate([
            'subject'       => ['required','string','max:255'],
            'description'   => ['nullable','string'],
            'activity_type' => ['required', Rule::in(['call','meeting','email','task'])],
            'due_date'      => ['required','date'],
            'status'        => ['required', Rule::in(['pending','completed','overdue'])],
            'owner_id'      => ['required', Rule::exists('users','id')->whereIn('company_id', user_company_ids())],
            'related_type'  => ['nullable', 'required_with:related_id', 'string', Rule::in(self::RELATABLE_TYPES)],
            'related_id'    => ['nullable', 'required_with:related_type', 'integer'],
        ]);

        $this->assertRelatedExistsAndVisible($data);

        $before = $activity->only([
            'subject','description','activity_type','due_date','status','owner_id','related_type','related_id',
            'created_by','updated_by','status_changed_at'
        ]);

        $activity->update($data); // model sets updated_by + status_changed_at when status changes

        $after = $activity->fresh()->only([
            'subject','description','activity_type','due_date','status','owner_id','related_type','related_id',
            'created_by','updated_by','status_changed_at'
        ]);

        $this->audit(
            action: 'updated',
            description: 'Updated activity: '.$activity->subject,
            subject: $activity,
            meta: [
                'id' => $activity->id,
                'before' => $before,
                'after' => $after,
            ]
        );

        return response()->json(['message' => 'Activity updated successfully', 'data' => $activity->fresh()]);
    }

    public function destroy(Activity $activity)
    {
        $this->authorizeCompany($activity);

        $meta = $activity->only([
            'id','subject','activity_type','status','due_date','owner_id','related_type','related_id','created_by','updated_by'
        ]);

        $activity->delete();

        $this->audit(
            action: 'deleted',
            description: 'Deleted activity: '.$meta['subject'],
            subject: null,
            meta: $meta
        );

        return response()->json(['message' => 'Activity deleted']);
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required','array','min:1'],
            'ids.*' => ['integer','exists:activities,id'],
        ]);

        $ids = Activity::whereIn('id', $data['ids'])
            ->whereHas('owner', fn ($o) => $o->whereIn('company_id', current_company_ids()))
            ->pluck('id');

        $rows = Activity::whereIn('id', $ids)->get(['id','subject','status','activity_type','due_date']);

        Activity::whereIn('id', $ids)->delete();

        $this->audit(
            action: 'bulk_deleted',
            description: 'Bulk deleted activities',
            subject: null,
            meta: [
                'count' => $rows->count(),
                'ids' => $rows->pluck('id')->all(),
                'items' => $rows->map(fn($r) => $r->toArray())->all(),
            ]
        );

        return response()->json(['message' => 'Selected activities deleted']);
    }

    private function audit(string $action, ?string $description = null, $subject = null, array $meta = []): void
    {
        $module = 'crm.activities';

        auth()->user()?->audit(
            module: $module,
            action: $action,
            description: $description,
            subject: $subject,
            meta: $meta
        );
    }
}
