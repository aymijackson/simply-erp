<?php

namespace Modules\CRM\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\CRM\Models\Opportunity;
use App\Models\User;
use App\Http\Controllers\BaseController;

class OpportunityController extends BaseController
{
    public function index()
    {
        $stages = [
            'prospecting'   => 'Prospecting',
            'qualification' => 'Qualification',
            'proposal'      => 'Proposal',
            'negotiation'   => 'Negotiation',
            'won'           => 'Won',
            'lost'          => 'Lost',
        ];

        return view('crm.opportunities.index', compact('stages'));
    }

    /**
     * opportunities has no company_id of its own - scoping is via the
     * customer relation, same as SupportTicketsController::authorizeCompany().
     * Was missing on update/markStage/destroy, letting any user with the
     * permission string act on any company's opportunity by guessing the id.
     */
    protected function authorizeCompany(Opportunity $opportunity): void
    {
        abort_unless(in_array((int) $opportunity->customer?->company_id, current_company_ids(), true), 404);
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

    public function datatable(Request $request)
    {
        $q = Opportunity::query()
            ->with(['customer:id,name,email', 'owner:id,name'])
            ->whereHas('customer', fn ($c) => $c->whereIn('company_id', current_company_ids()))
            ->select('opportunities.*');

        if ($request->filled('customer_id')) $q->where('customer_id', $request->customer_id);
        if ($request->filled('stage'))       $q->where('stage', $request->stage);
        if ($request->filled('owner_id'))    $q->where('owner_id', $request->owner_id);

        return datatables()->eloquent($q)
            ->addColumn('checkbox', fn($o) =>
                '<input type="checkbox" class="row-checkbox" value="'.$o->id.'">')

            ->addColumn('customer_name', fn($o) => e($o->customer?->name ?? '—'))

            ->addColumn('value_fmt', fn($o) =>
                is_null($o->value) ? '—' : 'NGN '.number_format((float)$o->value, 2))

            ->addColumn('probability_fmt', fn($o) =>
                is_null($o->probability) ? '—' : ((int)$o->probability).'%')

            ->addColumn('close_date_fmt', fn($o) =>
                $o->close_date ? \Carbon\Carbon::parse($o->close_date)->format('d-m-Y') : '—')

            ->addColumn('owner_name', fn ($o) => e($o->owner?->name ?? '—'))

            ->addColumn('actions', function ($o) {
                $payload = [
                    'id' => $o->id,
                    'title' => $o->title,
                    'customer_id' => $o->customer_id,
                    'customer_name' => $o->customer?->name,
                    'value' => $o->value,
                    'stage' => $o->stage,
                    'probability' => $o->probability,
                    'close_date' => $o->close_date ? \Carbon\Carbon::parse($o->close_date)->format('Y-m-d') : null,
                    'owner_id' => $o->owner_id,
                    'owner_name' => $o->owner?->name,
                    'notes' => $o->notes,
                ];
                $record = htmlspecialchars(json_encode($payload), ENT_QUOTES, 'UTF-8');

                $stageBtns = '';
                if (!in_array($o->stage, ['won', 'lost'], true)) {
                    $stageBtns = '
                        <button class="btn btn-sm btn-success mark-won-opportunity" data-id="'.$o->id.'" title="Mark Won">
                            <i class="fas fa-check"></i>
                        </button>
                        <button class="btn btn-sm btn-warning mark-lost-opportunity" data-id="'.$o->id.'" title="Mark Lost">
                            <i class="fas fa-times"></i>
                        </button>
                    ';
                }

                return '
                    <button class="btn btn-sm btn-info edit-opportunity" data-record="'.$record.'">
                        <i class="fas fa-edit"></i>
                    </button>
                    '.$stageBtns.'
                    <button class="btn btn-sm btn-danger delete-opportunity" data-id="'.$o->id.'">
                        <i class="fas fa-trash"></i>
                    </button>
                ';
            })

            ->rawColumns(['checkbox','actions'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => 'required|string|max:255',
            'customer_id' => ['required', Rule::exists('customers', 'id')->whereIn('company_id', user_company_ids())],
            'value'       => 'required|numeric',
            'stage'       => 'required|string|max:255',
            'probability' => 'nullable|numeric|min:0|max:100',
            'close_date'  => 'nullable|date',
            'owner_id'    => 'required|exists:users,id',
            'notes'       => 'nullable|string',
        ]);

        $opportunity = Opportunity::create($data);

        // AUDIT: created
        $this->audit(
            module: 'crm.opportunities',
            action: 'created',
            description: 'Created opportunity '.($opportunity->title ? "\"{$opportunity->title}\"" : '#'.$opportunity->id),
            subject: $opportunity,
            meta: [
                'id'          => $opportunity->id,
                'title'       => $opportunity->title,
                'customer_id' => $opportunity->customer_id,
                'value'       => $opportunity->value,
                'stage'       => $opportunity->stage,
                'probability' => $opportunity->probability,
                'close_date'  => $opportunity->close_date,
                'owner_id'    => $opportunity->owner_id,
            ]
        );

        return response()->json(['message' => 'Opportunity created successfully', 'data' => $opportunity]);
    }

    public function update(Request $request, $id)
    {
        $opportunity = Opportunity::findOrFail($id);
        $this->authorizeCompany($opportunity);

        // BEFORE snapshot
        $before = [
            'title'       => $opportunity->title,
            'customer_id' => $opportunity->customer_id,
            'value'       => $opportunity->value,
            'stage'       => $opportunity->stage,
            'probability' => $opportunity->probability,
            'close_date'  => $opportunity->close_date,
            'owner_id'    => $opportunity->owner_id,
            'notes'       => $opportunity->notes,
        ];

        $data = $request->validate([
            'title'       => 'required|string|max:255',
            'customer_id' => ['required', Rule::exists('customers', 'id')->whereIn('company_id', user_company_ids())],
            'value'       => 'required|numeric',
            'stage'       => 'required|string|max:255',
            'probability' => 'nullable|numeric|min:0|max:100',
            'close_date'  => 'nullable|date',
            'owner_id'    => 'required|exists:users,id',
            'notes'       => 'nullable|string',
        ]);

        $opportunity->update($data);

        // AFTER snapshot
        $after = [
            'title'       => $opportunity->title,
            'customer_id' => $opportunity->customer_id,
            'value'       => $opportunity->value,
            'stage'       => $opportunity->stage,
            'probability' => $opportunity->probability,
            'close_date'  => $opportunity->close_date,
            'owner_id'    => $opportunity->owner_id,
            'notes'       => $opportunity->notes,
        ];

        // only log actual changes
        $changes = [];
        foreach ($after as $k => $v) {
            if (($before[$k] ?? null) != $v) $changes[] = $k;
        }

        // AUDIT: updated (with before/after)
        $this->audit(
            module: 'crm.opportunities',
            action: 'updated',
            description: 'Updated opportunity '.($opportunity->title ? "\"{$opportunity->title}\"" : '#'.$opportunity->id),
            subject: $opportunity,
            meta: [
                'changes' => $changes,
                'before'  => $before,
                'after'   => $after,
            ]
        );

        return response()->json(['message' => 'Opportunity updated successfully', 'data' => $opportunity]);
    }

    /**
     * Dedicated won/lost endpoints - stage is already settable via
     * update(), these just tag the transition with its own audit action
     * (not generic "updated") and notify the owner.
     */
    public function markWon($id)
    {
        return $this->markStage($id, 'won', 'Opportunity won', 'Opportunity marked as won.');
    }

    public function markLost($id)
    {
        return $this->markStage($id, 'lost', 'Opportunity lost', 'Opportunity marked as lost.');
    }

    private function markStage($id, string $stage, string $notifyTitle, string $message)
    {
        $opportunity = Opportunity::findOrFail($id);
        $this->authorizeCompany($opportunity);

        if ($opportunity->stage === $stage) {
            return response()->json(['message' => "Opportunity is already {$stage}."], 422);
        }

        $beforeStage = $opportunity->stage;
        $opportunity->update(['stage' => $stage]);

        $this->audit(
            module: 'crm.opportunities',
            action: $stage,
            description: 'Marked opportunity '.($opportunity->title ? "\"{$opportunity->title}\"" : '#'.$opportunity->id)." as {$stage}.",
            subject: $opportunity,
            meta: ['before_stage' => $beforeStage, 'after_stage' => $stage]
        );

        $this->notifyOwner($opportunity, $notifyTitle, $message);

        return response()->json(['message' => "Opportunity marked as {$stage}.", 'data' => $opportunity->fresh()]);
    }

    /**
     * Tells the opportunity's owner when it's marked won/lost - skipped
     * when the actor is the owner themselves.
     */
    private function notifyOwner(Opportunity $opportunity, string $title, string $message): void
    {
        if (empty($opportunity->owner_id) || (int) $opportunity->owner_id === (int) auth()->id()) {
            return;
        }

        $user = User::find($opportunity->owner_id);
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
            'lines' => ['Opportunity' => $opportunity->title],
            'type' => 'crm',
            'reference_type' => 'opportunity',
            'reference_id' => $opportunity->id,
        ]);
    }

    public function destroy($id)
    {
        $opportunity = Opportunity::findOrFail($id);
        $this->authorizeCompany($opportunity);

        $before = [
            'id'          => $opportunity->id,
            'title'       => $opportunity->title,
            'customer_id' => $opportunity->customer_id,
            'value'       => $opportunity->value,
            'stage'       => $opportunity->stage,
            'probability' => $opportunity->probability,
            'close_date'  => $opportunity->close_date,
            'owner_id'    => $opportunity->owner_id,
        ];

        $opportunity->delete();

        // AUDIT: deleted
        $this->audit(
            module: 'crm.opportunities',
            action: 'deleted',
            description: 'Deleted opportunity '.($before['title'] ? "\"{$before['title']}\"" : '#'.$before['id']),
            subject: null,
            meta: [
                'before' => $before,
            ]
        );

        return response()->json(['message' => 'Opportunity deleted']);
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:opportunities,id',
        ]);

        $scoped = Opportunity::whereIn('id', $data['ids'])
            ->whereHas('customer', fn ($c) => $c->whereIn('company_id', current_company_ids()));

        $rows = $scoped->get(['id','title','customer_id','value','stage','probability','close_date','owner_id'])->toArray();
        $ids = array_column($rows, 'id');

        Opportunity::whereIn('id', $ids)->delete();

        // AUDIT: bulk deleted
        $this->audit(
            module: 'crm.opportunities',
            action: 'deleted',
            description: 'Bulk deleted opportunities ('.count($ids).')',
            subject: null,
            meta: [
                'ids'  => $ids,
                'rows' => $rows,
            ]
        );

        return response()->json(['message' => 'Selected opportunities deleted']);
    }
}
