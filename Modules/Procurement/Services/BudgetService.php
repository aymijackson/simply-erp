<?php

namespace Modules\Procurement\Services;

use Illuminate\Support\Facades\DB;

/**
 * Department-level spend budgets. A budget is opt-in per
 * company/department/fiscal year (proc_department_budgets) - departments
 * with no row configured are never checked. "Used" is always computed live
 * from already-committed Purchase Orders (status not in draft/cancelled),
 * attributed to a department via the PO's originating Purchase
 * Requisition, rather than a stored running total - so cancelling a PO
 * automatically frees the budget back up with no extra bookkeeping.
 */
class BudgetService
{
    public function allocation(int $companyId, int $departmentId, int $fiscalYear): ?float
    {
        $row = DB::table('proc_department_budgets')
            ->where('company_id', $companyId)
            ->where('department_id', $departmentId)
            ->where('fiscal_year', $fiscalYear)
            ->first(['amount']);

        return $row ? (float) $row->amount : null;
    }

    public function used(int $companyId, int $departmentId, int $fiscalYear, ?int $excludePoId = null): float
    {
        return (float) DB::table('proc_purchase_orders as po')
            ->join('proc_purchase_requisitions as pr', 'pr.id', '=', 'po.purchase_requisition_id')
            ->where('po.company_id', $companyId)
            ->where('pr.department_id', $departmentId)
            ->whereYear('po.po_date', $fiscalYear)
            ->whereNotIn('po.status', ['draft', 'cancelled'])
            ->whereNull('po.deleted_at')
            ->when($excludePoId, fn ($q) => $q->where('po.id', '!=', $excludePoId))
            ->sum('po.total_amount');
    }

    /**
     * Resolves the department a Purchase Order should be attributed to via
     * its originating requisition. Returns null for standalone POs with no
     * requisition (or a requisition with no department set) - these are
     * simply not budget-checked.
     */
    public function departmentForPurchaseOrder($po): ?int
    {
        if (empty($po->purchase_requisition_id)) {
            return null;
        }

        return DB::table('proc_purchase_requisitions')
            ->where('id', $po->purchase_requisition_id)
            ->value('department_id');
    }

    public function statusFor(int $companyId, int $departmentId, int $fiscalYear, ?int $excludePoId = null): array
    {
        $allocated = $this->allocation($companyId, $departmentId, $fiscalYear);
        $used = $this->used($companyId, $departmentId, $fiscalYear, $excludePoId);

        return [
            'configured' => $allocated !== null,
            'department_id' => $departmentId,
            'fiscal_year' => $fiscalYear,
            'allocated' => $allocated,
            'used' => $used,
            'remaining' => $allocated !== null ? round($allocated - $used, 2) : null,
        ];
    }

    /**
     * Checks whether approving this Purchase Order would exceed its
     * department's budget for the PO's year. Returns ok=true when there is
     * no department context or no budget configured (not an endorsement,
     * just "not checked").
     *
     * Deliberately does NOT exclude this PO's own id from "used": while
     * still draft it's already excluded by used()'s own status filter, so
     * excluding by id here would be a no-op before approval but would wrongly
     * zero out its own contribution when called for display on an
     * already-approved PO (e.g. from details()) - this keeps that number
     * consistent with the Department Budgets list, which never excludes.
     */
    public function checkPurchaseOrderApproval($po): array
    {
        $departmentId = $this->departmentForPurchaseOrder($po);

        if (!$departmentId) {
            return ['ok' => true, 'checked' => false, 'reason' => 'No department linked to this purchase order.'];
        }

        $fiscalYear = (int) date('Y', strtotime($po->po_date));
        $status = $this->statusFor((int) $po->company_id, (int) $departmentId, $fiscalYear);

        if (!$status['configured']) {
            return ['ok' => true, 'checked' => false, 'reason' => 'No budget configured for this department/year.'] + $status;
        }

        $poAmount = (float) $po->total_amount;
        $wouldExceed = $poAmount > $status['remaining'];

        return [
            'ok' => !$wouldExceed,
            'checked' => true,
            'po_amount' => $poAmount,
        ] + $status;
    }
}
