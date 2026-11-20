<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\{StockIssue, StockTransaction};
use Modules\Production\Models\BomItem;
use Modules\Projects\Models\ProjectCost;
use Modules\Projects\Services\ProjectCostRollupService;
use Modules\Sales\Models\SalesDeliveryLine;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Modules\Production\Services\BomDeficitService;

class StockIssueService
{
    public function __construct(protected ProjectCostRollupService $rollup)
    {
    }

        public function post(StockIssue $hdr): void
    {
        // better guard message (optional):
        abort_if($hdr->status === 'posted', 400, 'Issue already posted');
        abort_if($hdr->status !== 'approved', 422, 'Only approved issues can be posted');

        DB::transaction(function () use ($hdr) {
            // 0) Create/link bom_items & sales_delivery_lines (and update BOM qty if needed)
            $this->ensureLinks($hdr);

            // 0b) Reconcile BOM deficits now (only if posting to a BOM)
            if ((int) $hdr->bom_header_id > 0) {
                $svc = app(BomDeficitService::class);
                $hdr->loadMissing('lines');
                foreach ($hdr->lines as $ln) {
                    $svc->reconcileOnIssue(
                        (int) $hdr->bom_header_id,
                        (int) $ln->product_variant_id,
                        (float) $ln->qty,
                        (float) $ln->unit_cost,
                        $hdr
                    );
                }
            }

            // 1) Availability check
            $this->guardAvailability($hdr);

            // 2) Post each line (transactions + decrement on-hand)
            foreach ($hdr->lines as $ln) {
                $cost = $this->currentUnitCost($ln->product_variant_id, $hdr->from_store_id);
                $ln->update(['unit_cost' => $cost]);

                StockTransaction::create([
                    'product_variant_id' => $ln->product_variant_id,
                    'location_store_id'  => $hdr->from_store_id,
                    'tx_type'            => 'ISSUE',
                    'qty'                => $ln->qty,
                    'unit_cost'          => $cost,
                    'txable_type'        => StockIssue::class,
                    'txable_id'          => $hdr->id,
                    'tx_date'            => now(),
                ]);

                Log::info('Stock issued', [
                    'issue_id'   => $hdr->id,
                    'line_id'    => $ln->id,
                    'variant_id' => $ln->product_variant_id,
                    'qty'        => $ln->qty,
                    'unit_cost'  => $cost,
                ]);

                \Modules\Inventory\Services\StockService::recalculateVariantOnHand($ln->product_variant_id);
            }

            // 3) Mark posted
            $hdr->update([
                'status'    => 'posted',
                'posted_at' => now(),
                'posted_by' => auth()->id(),
            ]);

            // 4) Project cost tracking: if this issue is tagged to a project,
            // mirror each line into the project cost ledger so materials
            // issued to a project show up automatically. Uses the just
            // recalculated weighted-average $cost rather than the line's
            // stored `value` snapshot, since that snapshot is taken at
            // create/edit time from a user-entered unit_cost estimate and
            // is never refreshed here when $ln->unit_cost is updated above.
            if ($hdr->project_id) {
                $hdr->loadMissing(['lines.variant.product', 'project']);

                foreach ($hdr->lines as $ln) {
                    $cost = (float) $ln->unit_cost;
                    $variantLabel = trim(($ln->variant?->sku ?? '') . ' — ' . ($ln->variant?->product?->product_name ?? ''));

                    ProjectCost::create([
                        'company_id'            => $hdr->project->company_id,
                        'project_id'             => $hdr->project_id,
                        'project_component_id'   => $hdr->project_component_id,
                        'cost_date'              => $hdr->issue_date ?? now(),
                        'cost_category'          => 'materials',
                        'source_type'            => 'stock_issue',
                        'source_id'              => $hdr->id,
                        'reference_no'           => $hdr->issue_no,
                        'description'            => $variantLabel,
                        'quantity'               => $ln->qty,
                        'unit_cost'              => $cost,
                        'amount'                 => round((float) $ln->qty * $cost, 2),
                        'status'                 => 'posted',
                        'created_by'             => auth()->id(),
                        'updated_by'             => auth()->id(),
                    ]);
                }

                $this->rollup->syncProjectActualCost($hdr->project_id);
                if ($hdr->project_component_id) {
                    $this->rollup->syncComponentActualCost($hdr->project_component_id);
                }
            }
        });
    }

    /**
     * Reverse a posted issue back to 'approved': deletes its ledger rows and
     * recalculates on-hand for the affected variants. Deliberately refuses
     * BOM/Sales-linked issues (bom_header_id or sales_delivery_id set) -
     * posting one of those also increments BomItem.qty_per_parent, repays
     * BOM deficits, and creates/updates SalesDeliveryLine rows via
     * ensureLinks(), and correctly reversing all of that is a materially
     * bigger job than undoing a ledger entry. A plain stock-consumption
     * issue (normal/supp_return/scrap, no BOM or Sales link) has no such
     * side effects, so unposting it is a safe, pure ledger reversal.
     */
    public function unpost(StockIssue $hdr): void
    {
        abort_if($hdr->status !== 'posted', 422, 'Only posted issues can be unposted.');

        if ($hdr->bom_header_id || $hdr->sales_delivery_id) {
            abort(422, 'This issue is linked to a BOM or Sales Delivery and cannot be unposted automatically - it would also need to reverse the BOM/delivery side effects. Correct it with a Stock Adjustment instead.');
        }

        DB::transaction(function () use ($hdr) {
            $hdr->loadMissing('lines');

            StockTransaction::where('txable_type', StockIssue::class)
                ->where('txable_id', $hdr->id)
                ->delete();

            foreach ($hdr->lines->pluck('product_variant_id')->unique() as $variantId) {
                \Modules\Inventory\Services\StockService::recalculateVariantOnHand($variantId);
            }

            if ($hdr->project_id) {
                ProjectCost::where('source_type', 'stock_issue')
                    ->where('source_id', $hdr->id)
                    ->delete();

                $this->rollup->syncProjectActualCost($hdr->project_id);
                if ($hdr->project_component_id) {
                    $this->rollup->syncComponentActualCost($hdr->project_component_id);
                }
            }

            $hdr->update([
                'status'     => 'approved',
                'posted_at'  => null,
                'posted_by'  => null,
            ]);
        });
    }

    /* ------------------------------------------------------------------ */
    /* create/attach bom_items or sales_delivery_lines  (POST ONLY)       */
    /* ------------------------------------------------------------------ */
    private function ensureLinks(StockIssue $hdr): void
    {
        $hdr->loadMissing('lines');

        $isBom   = (int) $hdr->bom_header_id     > 0;
        $isSales = (int) $hdr->sales_delivery_id > 0;

        Log::info('ensureLinks (POST) start', [
            'issue_id'   => $hdr->id,
            'bom_header' => $hdr->bom_header_id,
            'delivery'   => $hdr->sales_delivery_id,
            'lines_cnt'  => $hdr->lines->count(),
        ]);

        if ($hdr->lines->isEmpty() || (!$isBom && !$isSales)) {
            Log::warning('ensureLinks: skipped (no lines or no header links).');
            return;
        }

        $linesTable   = $hdr->lines()->getModel()->getTable();
        $hasBomFk     = Schema::hasColumn($linesTable, 'bom_item_id');
        $hasDelLineFk = Schema::hasColumn($linesTable, 'sales_delivery_line_id');

        foreach ($hdr->lines as $ln) {
            // Deficit repayment for BOM-linked issues happens exactly once,
            // in post()'s own loop via BomDeficitService::reconcileOnIssue().
            // This method used to ALSO call repayIfOutstanding() here, for
            // the same lines, in the same transaction - applying the same
            // issued qty against bom_deficits.qty_outstanding twice (e.g.
            // issuing 5 against 10 outstanding cleared all 10, not 5).

            // --- BOM linking & update recipe qty (increment) ---
            if ($isBom) {
                $item = BomItem::firstOrCreate(
                    [
                        'bom_header_id'      => (int) $hdr->bom_header_id,
                        'product_variant_id' => (int) $ln->product_variant_id,
                    ],
                    ['qty_per_parent' => 0]
                );

                $issueQty = (float) $ln->qty;

                // Default behavior: INCREMENT the recipe by issue qty
                if ($item->wasRecentlyCreated) {
                    $item->qty_per_parent = $issueQty;
                    $item->save();
                } else {
                    $item->increment('qty_per_parent', $issueQty);
                    $item->refresh();
                }

                // (If you prefer REPLACE instead of increment, use:)
                // $item->update(['qty_per_parent' => $issueQty]);

                Log::info('BOM item ensured/updated (POST)', [
                    'issue_id'    => $hdr->id,
                    'line_id'     => $ln->id,
                    'bom_item_id' => $item->id,
                    'variant_id'  => $ln->product_variant_id,
                    'qty_now'     => $item->qty_per_parent,
                ]);

                if ($hasBomFk && (int)$ln->bom_item_id !== (int)$item->id) {
                    $ln->bom_item_id = $item->id;
                    $ln->save();
                }
            }

            // --- Sales Delivery linking ---
            if ($isSales) {
                $delLine = SalesDeliveryLine::firstOrCreate(
                    [
                        'sales_delivery_id'  => (int) $hdr->sales_delivery_id,
                        'product_variant_id' => (int) $ln->product_variant_id,
                    ],
                    [
                        'qty_delivered' => 0,
                        'unit_cost'     => (float) ($ln->unit_cost ?? 0),
                    ]
                );

                Log::info('Delivery line ensured (POST)', [
                    'issue_id'         => $hdr->id,
                    'line_id'          => $ln->id,
                    'delivery_line_id' => $delLine->id,
                    'variant_id'       => $ln->product_variant_id,
                ]);

                if ($hasDelLineFk && (int)$ln->sales_delivery_line_id !== (int)$delLine->id) {
                    $ln->sales_delivery_line_id = $delLine->id;
                    $ln->save();
                }
            }
        }
    }
        
    /* ------------------------------------------------------------------ */
    /* availability / cost helpers (unchanged from original)              */
    /* ------------------------------------------------------------------ */
    private function guardAvailability(StockIssue $hdr): void
    {
        $short = collect($hdr->lines)
            ->groupBy('product_variant_id')
            ->map(function ($grp, $variantId) use ($hdr) {
                $need = $grp->sum('qty');
                $have = $this->onHand($variantId, $hdr->from_store_id);
                return $have < $need ? [
                    'sku'  => $grp->first()->variant->sku,
                    'need' => $need,
                    'have' => $have,
                ] : null;
            })->filter();

        if ($short->isNotEmpty()) {

            Log::warning('Stock shortage detected', [
                'issue_id'  => $hdr->id,
                'shortages' => $short->values(),
            ]);

            $msg = $short->map(fn ($s) =>
                "{$s['sku']} (have {$s['have']}, need {$s['need']})"
            )->implode(', ');

            throw ValidationException::withMessages([
                'qty' => "Insufficient stock for: $msg"
            ]);
        }
    }

    /**
     * Weighted-average cost = current value on hand / current qty on hand.
     * (Previously this picked the oldest ever-received layer's cost and kept
     * using it forever, even after that layer was fully consumed - see the
     * stock management audit for details. Weighted-average self-corrects on
     * every entry instead of drifting.)
     *
     * Public (not just used internally) so any other "post" action that
     * deducts stock - e.g. SalesDeliveryController::post() - reuses this one
     * authoritative costing formula instead of a second, drifting copy of it.
     */
    public function currentUnitCost(int $variantId, int $storeId): float
    {
        $level = DB::table('v_stock_levels')
            ->where('product_variant_id', $variantId)
            ->where('location_store_id', $storeId)
            ->first();

        if ($level && (float) $level->qty_on_hand > 0) {
            return round((float) $level->value_on_hand / (float) $level->qty_on_hand, 4);
        }

        return DB::table('stock_transactions')
            ->where('product_variant_id', $variantId)
            ->where('location_store_id', $storeId)
            ->whereIn('tx_type', ['ENTRY','TRANSFER_IN','RETURN_IN'])
            ->latest('created_at')
            ->value('unit_cost') ?? 0;
    }

    public function onHand(int $variantId, int $storeId): float
    {
        return DB::table('v_stock_levels')
            ->where('product_variant_id', $variantId)
            ->where('location_store_id', $storeId)
            ->value('qty_on_hand') ?? 0;
    }
}
