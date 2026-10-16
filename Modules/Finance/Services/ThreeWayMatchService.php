<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * 3-way match: for each Supplier Bill line that traces back to a Purchase
 * Order line (directly via purchase_order_line_id, or indirectly via a
 * goods_receipt_line_id whose own GRN line names the PO line), checks that
 * billing this line wouldn't push the PO line's running billed_qty past
 * what was actually received or past what was ordered, and that the unit
 * cost isn't off from the PO's agreed unit_price by more than a small
 * tolerance (rounding noise, not a real price change).
 *
 * A bill line with no PO/GRN trail at all (freeform, or sourced from a
 * Requisition/RFQ/Quotation only) is simply not checked - this is a
 * per-line opt-in match, not a blanket requirement that every bill must
 * trace to a PO.
 */
class ThreeWayMatchService
{
    private const QTY_TOLERANCE = 0.001;
    private const PRICE_TOLERANCE_PCT = 0.02; // 2%

    public function checkBill(int $billId): array
    {
        $lines = DB::table('finance_supplier_bill_lines')
            ->where('bill_id', $billId)
            ->get();

        $results = [];

        foreach ($lines as $line) {
            $poLineId = $line->purchase_order_line_id;

            if (!$poLineId && $line->goods_receipt_line_id) {
                $poLineId = DB::table('proc_goods_receipt_lines')
                    ->where('id', $line->goods_receipt_line_id)
                    ->value('purchase_order_line_id');
            }

            if (!$poLineId) {
                continue;
            }

            $poLine = DB::table('proc_purchase_order_lines')->where('id', $poLineId)->first();

            if (!$poLine) {
                continue;
            }

            $issues = [];

            $billQty = (float) $line->qty;
            $orderedQty = (float) $poLine->qty;
            $receivedQty = (float) ($poLine->received_qty ?? 0);
            $billedSoFar = (float) ($poLine->billed_qty ?? 0);
            $projectedBilled = $billedSoFar + $billQty;

            if ($projectedBilled > $receivedQty + self::QTY_TOLERANCE) {
                $issues[] = sprintf(
                    'Billing %s would bring total billed to %s, more than the %s actually received for this line.',
                    number_format($billQty, 4),
                    number_format($projectedBilled, 4),
                    number_format($receivedQty, 4)
                );
            }

            if ($projectedBilled > $orderedQty + self::QTY_TOLERANCE) {
                $issues[] = sprintf(
                    'Billing %s would bring total billed to %s, more than the %s ordered on this PO line.',
                    number_format($billQty, 4),
                    number_format($projectedBilled, 4),
                    number_format($orderedQty, 4)
                );
            }

            $unitCost = (float) $line->unit_cost;
            $unitPrice = (float) $poLine->unit_price;
            $priceTolerance = max($unitPrice * self::PRICE_TOLERANCE_PCT, 0.01);

            if (abs($unitCost - $unitPrice) > $priceTolerance) {
                $issues[] = sprintf(
                    'Unit cost %s differs from the PO unit price %s by more than %.0f%%.',
                    number_format($unitCost, 4),
                    number_format($unitPrice, 4),
                    self::PRICE_TOLERANCE_PCT * 100
                );
            }

            $results[] = [
                'bill_line_id' => $line->id,
                'purchase_order_line_id' => $poLineId,
                'ok' => empty($issues),
                'issues' => $issues,
                'bill_qty' => $billQty,
                'bill_unit_cost' => $unitCost,
                'po_ordered_qty' => $orderedQty,
                'po_received_qty' => $receivedQty,
                'po_billed_qty_before' => $billedSoFar,
                'po_unit_price' => $unitPrice,
            ];
        }

        return [
            'checked' => !empty($results),
            'ok' => collect($results)->every(fn ($r) => $r['ok']),
            'lines' => $results,
        ];
    }

    /**
     * Increments each matched line's PO line billed_qty by the bill's own
     * qty - called once, right after a bill is posted (never on draft
     * save), so billed_qty always reflects only committed bills.
     */
    public function applyBilledQty(int $billId): void
    {
        $lines = DB::table('finance_supplier_bill_lines')
            ->where('bill_id', $billId)
            ->get();

        foreach ($lines as $line) {
            $poLineId = $line->purchase_order_line_id;

            if (!$poLineId && $line->goods_receipt_line_id) {
                $poLineId = DB::table('proc_goods_receipt_lines')
                    ->where('id', $line->goods_receipt_line_id)
                    ->value('purchase_order_line_id');
            }

            if (!$poLineId) {
                continue;
            }

            DB::table('proc_purchase_order_lines')
                ->where('id', $poLineId)
                ->update([
                    'billed_qty' => DB::raw('COALESCE(billed_qty, 0) + ' . (float) $line->qty),
                    'updated_at' => now(),
                ]);
        }
    }
}
