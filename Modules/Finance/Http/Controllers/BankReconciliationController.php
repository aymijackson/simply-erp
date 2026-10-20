<?php
// File: Modules/Finance/Http/Controllers/BankReconciliationController.php

namespace Modules\Finance\Http\Controllers;

use App\Http\Controllers\BaseController;
use App\Models\User;
use App\Services\EventNotifier;
use Illuminate\Http\Request;
use Modules\Finance\Http\Requests\StoreBankReconciliationRequest;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankReconciliation;
use Modules\Finance\Models\BankStatementLine;
use Modules\Finance\Services\BankReconciliationService;
use Yajra\DataTables\Facades\DataTables;

class BankReconciliationController extends BaseController
{
    public function index()
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.view'), 403);
        return view('finance.bank_reconciliations.index');
    }

    public function dt(Request $request)
    {
        abort_unless(auth()->user()->can('finance.budgets.view'), 403);

        $q = BankReconciliation::query()
            ->whereIn('company_id', current_company_ids())
            ->with('bankAccount:id,name')
            ->latest('id');

        // If you already use Yajra DataTables, swap this block accordingly.
        $rows = $q->paginate((int)($request->get('per_page', 25)));
    
        return DataTables::of($q)->make(true);

    }

    public function create()
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.create'), 403);

        $bankAccounts = BankAccount::query()
            ->whereIn('company_id', current_company_ids())
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['id','name']);

        return view('finance.bank_reconciliations.create', compact('bankAccounts'));
    }

    public function store(StoreBankReconciliationRequest $request, BankReconciliationService $svc)
    {
        $data = $request->validated();
        $companyId = current_company_id();

        $recon = BankReconciliation::query()->create([
            'company_id' => $companyId,
            'bank_account_id' => (int)$data['bank_account_id'],
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'statement_opening_balance' => (float)$data['statement_opening_balance'],
            'statement_closing_balance' => (float)$data['statement_closing_balance'],
            'status' => 'in_progress',
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        // Snapshot opening balance for reference
        $recon->system_opening_balance = $svc->computeSystemOpeningBalance($recon);
        $recon->save();

        $this->audit('finance.bank_reconciliations', 'created', "Bank reconciliation #{$recon->id} created.", $recon);

        return redirect()->route('admin.finance.bank_reconciliations.show', $recon->id)
            ->with('success', 'Reconciliation created.');
    }

    public function show($id, BankReconciliationService $svc)
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.view'), 403);

        $recon = BankReconciliation::query()->with('bankAccount')->whereIn('company_id', current_company_ids())->findOrFail($id);

        $systemClosing = $svc->computeSystemClosingBalance($recon);
        $difference = (float)$recon->statement_closing_balance - (float)$systemClosing;

        return view('finance.bank_reconciliations.show', compact('recon','systemClosing','difference'));
    }

    public function statementLinesDt(Request $request, $id)
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.view'), 403);

        $recon = BankReconciliation::query()->whereIn('company_id', current_company_ids())->findOrFail($id);

        $q = BankStatementLine::query()
            ->where('reconciliation_id', $recon->id)
            ->with('match')
            ->orderByRaw("FIELD(status,'unmatched','suggested','matched','excluded')")
            ->orderBy('txn_date');

        // Replace with your DataTables response if needed.
        $rows = $q->paginate((int)($request->get('per_page', 50)));

        return response()->json($rows);
    }

    public function suggestions($id, Request $request, BankReconciliationService $svc)
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.view'), 403);

        $recon = BankReconciliation::query()->whereIn('company_id', current_company_ids())->findOrFail($id);
        $lineId = (int)$request->get('statement_line_id');

        $line = BankStatementLine::query()
            ->where('reconciliation_id', $recon->id)
            ->findOrFail($lineId);

        return response()->json([
            'ok' => true,
            'suggestions' => $svc->suggestMatches($recon, $line, 5),
        ]);
    }

    public function close($id, BankReconciliationService $svc)
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.close'), 403);

        $recon = BankReconciliation::query()->whereIn('company_id', current_company_ids())->findOrFail($id);
        $res = $svc->close($recon);

        if ($res['ok'] ?? false) {
            $this->audit('finance.bank_reconciliations', 'closed', "Bank reconciliation #{$recon->id} closed.", $recon);
            $this->notifyPreparer($recon, 'Bank reconciliation closed', "Reconciliation #{$recon->id} has been closed.");
        }

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function undoClose($id, BankReconciliationService $svc)
    {
        abort_unless(auth()->user()->can('finance.bank_reconciliation.undo_close'), 403);

        $recon = BankReconciliation::query()->whereIn('company_id', current_company_ids())->findOrFail($id);
        $svc->undoClose($recon);

        $this->audit('finance.bank_reconciliations', 'undo_closed', "Bank reconciliation #{$recon->id} reopened.", $recon);
        $this->notifyPreparer($recon, 'Bank reconciliation reopened', "Reconciliation #{$recon->id} has been reopened for changes.");

        return response()->json(['ok' => true, 'message' => 'Reconciliation reopened.']);
    }

    /**
     * Tells whoever originally prepared the reconciliation when someone else
     * closes/reopens it - skipped when the actor is the preparer themselves
     * (no point notifying someone about their own action).
     */
    private function notifyPreparer(BankReconciliation $recon, string $title, string $message): void
    {
        if (empty($recon->created_by) || (int) $recon->created_by === (int) auth()->id()) {
            return;
        }

        $preparer = User::find($recon->created_by);
        if (!$preparer) {
            return;
        }

        EventNotifier::notify([[
            'email' => $preparer->email,
            'name' => $preparer->name,
            'user_id' => $preparer->id,
        ]], [
            'subject' => $title,
            'heading' => $title,
            'title' => $title,
            'message' => $message,
            'lines' => ['Reconciliation' => "#{$recon->id}"],
            'view_url' => url('/admin/finance/bank-reconciliations/' . $recon->id),
            'view_label' => 'View Reconciliation',
            'type' => 'finance',
            'reference_type' => 'bank_reconciliation',
            'reference_id' => $recon->id,
        ]);
    }
}