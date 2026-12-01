<?php

namespace Modules\Production\Services;

use Illuminate\Support\Facades\DB;
use Modules\Production\Services\WorkOrderPostingService;
use Modules\Inventory\Models\StockTransaction;
use Modules\Inventory\Models\Product\ProductVariant;
use Modules\Inventory\Services\StockService;
use Modules\Projects\Models\ProjectCost;
use Modules\Projects\Services\ProjectCostRollupService;

/**
 * Orchestrates WO lifecycle: release → start → complete → close.
 * Assumes table names:
 *   work_orders, bom_items, work_order_materials, work_order_steps, work_order_cost_lines, routing_steps
 * Adjust where needed.
 */
class WorkOrderService
{
    public function __construct(private ProjectCostRollupService $rollup)
    {
    }

    private const COST_TYPE_CATEGORY_MAP = [
        'labour'    => 'labour',
        'logistics' => 'logistics',
        'overhead'  => 'overhead',
    ];

    public function release(object $wo): void
    {
        DB::transaction(function () use ($wo) {
            // Re-fetch and lock the row inside the transaction rather than
            // trusting the $wo the caller fetched before this call started -
            // two near-simultaneous release requests could otherwise both
            // pass the status check before either commits and double-insert
            // the BOM/routing snapshot rows below.
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || $current->status !== 'draft') {
                abort(422, 'Only draft Work Orders can be released.');
            }

            if (empty($current->store_id)) {
                abort(422, 'Set a store on this Work Order before releasing it - it\'s where materials are issued from and finished goods are received into.');
            }

            // --- Snapshot BOM -> work_order_materials ---
            $items = DB::table('bom_items')
                ->select('id as bom_item_id', 'product_variant_id', 'qty_per_parent')
                ->where('bom_header_id', $wo->bom_header_id)
                ->get();

            foreach ($items as $it) {
                DB::table('work_order_materials')->insert([
                    'work_order_id'      => $wo->id,
                    'bom_item_id'        => $it->bom_item_id,
                    'product_variant_id' => $it->product_variant_id,
                    'planned_qty'        => (float)$it->qty_per_parent * (float)$wo->quantity_to_produce,
                    'issued_qty'         => 0,
                    'returned_qty'       => 0,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ]);
            }

            // --- Snapshot Routing -> work_order_steps ---
            // work_order_steps has 'description' (not 'instructions') and no
            // 'instructions' column at all - this insert used to reference
            // both a non-existent routing_step_id and instructions column,
            // so release() failed with an "Unknown column" SQL error on
            // every single call.
            $steps = DB::table('routing_steps')
                ->select('id as routing_step_id', 'sequence', 'step_name', 'instructions')
                ->where('routing_id', $wo->routing_id)
                ->orderBy('sequence')
                ->get();

            foreach ($steps as $st) {
                DB::table('work_order_steps')->insert([
                    'work_order_id'   => $wo->id,
                    'routing_step_id' => $st->routing_step_id,
                    'sequence'        => (int)$st->sequence,
                    'step_name'       => $st->step_name,
                    'description'     => $st->instructions,
                    'status'          => 'pending',
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
            }

            DB::table('work_orders')->where('id', $wo->id)->update([
                'status'     => 'released',
                'released_at'=> now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function start(object $wo): void
    {
        DB::transaction(function () use ($wo) {
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || !in_array($current->status, ['released', 'paused'], true)) {
                abort(422, 'Work Order must be released or paused to start.');
            }

            DB::table('work_orders')->where('id', $wo->id)->update([
                'status'    => 'in_progress',
                'start_date'=> DB::raw('COALESCE(start_date, NOW())'),
                'updated_at'=> now(),
            ]);
        });
    }

    public function pause(object $wo): void
    {
        DB::transaction(function () use ($wo) {
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || $current->status !== 'in_progress') {
                abort(422, 'Only an in-progress Work Order can be paused.');
            }

            DB::table('work_orders')->where('id', $wo->id)->update([
                'status'     => 'paused',
                'paused_at'  => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Abort a Work Order before completion. Deliberately does not attempt
     * to reverse a *completed* WO (GL postings, stock receipt, and
     * ProjectCost rollup already landed - unwinding all three safely is a
     * separate, larger piece of work than this). Once released, materials
     * may already be issued into WIP, so this blocks cancellation until
     * they're returned via the existing materials.return flow rather than
     * silently reversing stock/GL here itself.
     */
    public function cancel(object $wo, ?string $reason = null): void
    {
        DB::transaction(function () use ($wo, $reason) {
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current) {
                abort(404, 'Work Order not found.');
            }

            if (in_array($current->status, ['completed', 'closed', 'cancelled'], true)) {
                abort(422, 'A completed, closed, or already-cancelled Work Order cannot be cancelled.');
            }

            $outstanding = DB::table('work_order_materials')
                ->where('work_order_id', $current->id)
                ->whereRaw('issued_qty > returned_qty')
                ->exists();
            if ($outstanding) {
                abort(422, 'Return all issued materials before cancelling this Work Order.');
            }

            DB::table('work_orders')->where('id', $current->id)->update([
                'status'        => 'cancelled',
                'cancelled_at'  => now(),
                'cancel_reason' => $reason,
                'updated_at'    => now(),
            ]);
        });
    }

    public function complete(object $wo, ?float $goodQty = null, ?float $scrapQty = null): array
    {
        return DB::transaction(function () use ($wo, $goodQty, $scrapQty) {
            // Lock + re-check status inside the transaction - without this,
            // two near-simultaneous completion requests could both pass the
            // status guard before either commits, double-posting GL/stock/
            // ProjectCost for the same Work Order.
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || $current->status !== 'in_progress') {
                abort(422, 'Work Order must be in progress to complete.');
            }

            if (empty($current->store_id)) {
                abort(422, 'This Work Order has no store set - cannot receive finished goods.');
            }

            // 1) Ensure all steps done (optional strictness)
            $left = DB::table('work_order_steps')
                ->where('work_order_id', $wo->id)
                ->whereIn('status', ['pending','in_progress','blocked'])
                ->count();
            if ($left > 0) {
                abort(422, 'Not all routing steps are finished.');
            }

            // 2) Compute total extra cost (labour, logistics, fuel, etc.)
            $extraCost = (float) DB::table('work_order_cost_lines')
                ->where('work_order_id', $wo->id)
                ->sum(DB::raw('qty * rate'));

            // 3) Material cost: the running total actually posted to WIP as materials were
            // issued (issued - returned, at the unit cost snapshotted on first issue). This is
            // the same number WorkOrderPostingService::postMaterialIssue/Return debited/credited
            // WIP with, so it's what has to be cleared out of WIP below - not a separate estimate.
            $materialCost = (float) DB::table('work_order_materials')
                ->where('work_order_id', $wo->id)
                ->selectRaw('SUM((issued_qty - returned_qty) * COALESCE(unit_cost, 0)) as total')
                ->value('total');

            $totalCost  = (float)$materialCost + (float)$extraCost;
            // Good/scrap split: defaults reproduce the pre-existing behaviour
            // exactly (full planned qty received, zero scrap) when the
            // caller doesn't supply a real count.
            $qtyOutput  = $goodQty ?? (float) $wo->quantity_to_produce;
            $scrapOut   = $scrapQty ?? 0.0;
            $yieldPercent = ($qtyOutput + $scrapOut) > 0
                ? round(($qtyOutput / ($qtyOutput + $scrapOut)) * 100, 2)
                : null;
            $unitCostFG = $qtyOutput > 0 ? ($totalCost / $qtyOutput) : 0.0;

            $companyId = (int) ($wo->company_id ?? 1);

            $journalEntryId = WorkOrderPostingService::postCompletion(
                $companyId,
                $wo->id,
                $materialCost,
                $extraCost,
                'WO#'.$wo->id.' completion'
            );

            // 4) Physical stock: receive the finished goods produced. This
            // was the actual gap - completing a Work Order posted GL
            // entries claiming finished goods were produced, but never
            // created a stock_transactions row or moved on-hand qty at
            // all, so the real inventory ledger never agreed with the
            // accounting. Raw material consumption is handled separately,
            // at the moment materials are issued
            // (WorkOrderMaterialsLifecycleController::issue()) rather than
            // bulk-consumed here, since work_order_materials already
            // tracks issued/returned qty incrementally and that's what
            // material_cost above is computed from.
            if ($qtyOutput > 0) {
                StockTransaction::create([
                    'product_variant_id' => $wo->product_variant_id,
                    'location_store_id'  => $wo->store_id,
                    'tx_type'            => 'ENTRY',
                    'qty'                => $qtyOutput,
                    'unit_cost'          => round($unitCostFG, 4),
                    'txable_type'        => \Modules\Production\Models\WorkOrder::class,
                    'txable_id'          => $wo->id,
                    'tx_date'            => now(),
                ]);

                StockService::recalculateVariantOnHand($wo->product_variant_id);
            }

            // 5) Mark WO completed
            DB::table('work_orders')->where('id', $wo->id)->update([
                'status'       => 'completed',
                'end_date'     => now(),
                'material_cost'=> round($materialCost, 2),
                'total_cost'   => round($totalCost, 2),
                'costs_materials' => round($materialCost, 2),
                'costs_total'  => round($totalCost, 2),
                'good_qty'     => round($qtyOutput, 4),
                'scrap_qty'    => round($scrapOut, 4),
                'yield_percent'=> $yieldPercent,
                'updated_at'   => now(),
            ]);

            // 6) Project cost tracking: mirror the finalized material/extra
            // cost into the project cost ledger when this WO is tagged to a
            // project, same idea as the Stock Issue -> Project linkage.
            $projectCostCreated = false;
            $projectId = $wo->project_id ?? null;
            $componentId = $wo->project_component_id ?? null;

            if ($projectId) {
                $companyId = (int) ($wo->company_id ?? 1);

                if ($materialCost > 0) {
                    ProjectCost::create([
                        'company_id'   => $companyId,
                        'project_id'   => $projectId,
                        'project_component_id' => $componentId,
                        'cost_date'    => now(),
                        'cost_category'=> 'materials',
                        'source_type'  => 'work_order',
                        'source_id'    => $wo->id,
                        'reference_no' => $wo->work_order_number ?? null,
                        'description'  => "Materials consumed — WO#{$wo->id}",
                        'quantity'     => $qtyOutput,
                        'unit_cost'    => round($unitCostFG, 4),
                        'amount'       => round($materialCost, 2),
                        'status'       => 'posted',
                        'created_by'   => auth()->id(),
                        'updated_by'   => auth()->id(),
                    ]);
                    $projectCostCreated = true;
                }

                if ($extraCost > 0) {
                    $byCategory = DB::table('work_order_cost_lines as l')
                        ->join('work_order_cost_types as t', 't.id', '=', 'l.work_order_cost_type_id')
                        ->where('l.work_order_id', $wo->id)
                        ->selectRaw('t.category, t.name, SUM(l.qty * l.rate) as amount')
                        ->groupBy('t.category', 't.name')
                        ->get();

                    foreach ($byCategory as $row) {
                        $amount = round((float) $row->amount, 2);
                        if ($amount <= 0) {
                            continue;
                        }

                        ProjectCost::create([
                            'company_id'   => $companyId,
                            'project_id'   => $projectId,
                            'project_component_id' => $componentId,
                            'cost_date'    => now(),
                            'cost_category'=> self::COST_TYPE_CATEGORY_MAP[$row->category] ?? 'other',
                            'source_type'  => 'work_order',
                            'source_id'    => $wo->id,
                            'reference_no' => $wo->work_order_number ?? null,
                            'description'  => $row->name,
                            'quantity'     => 1,
                            'unit_cost'    => $amount,
                            'amount'       => $amount,
                            'status'       => 'posted',
                            'created_by'   => auth()->id(),
                            'updated_by'   => auth()->id(),
                        ]);
                        $projectCostCreated = true;
                    }
                }

                if ($projectCostCreated) {
                    $this->rollup->syncProjectActualCost($projectId);
                    if ($componentId) {
                        $this->rollup->syncComponentActualCost($componentId);
                    }
                }
            }

            return [
                'material_cost' => round($materialCost, 2),
                'extra_cost'    => round($extraCost, 2),
                'total_cost'    => round($totalCost, 2),
                'unit_cost'     => round($unitCostFG, 4),
                'journal_entry_id' => $journalEntryId,
                'project_cost_created' => $projectCostCreated,
                'good_qty'      => round($qtyOutput, 4),
                'scrap_qty'     => round($scrapOut, 4),
                'yield_percent' => $yieldPercent,
            ];
        });
    }

    /**
     * Mirror image of complete(): puts the Work Order back to in_progress
     * and unwinds exactly what complete() wrote - the finished-goods stock
     * receipt, the GL posting, and any ProjectCost rows - nothing else
     * (complete() never touches work_order_materials or Task rows, so
     * neither does this). Re-completing afterward runs complete() fresh,
     * producing brand-new GL/stock/ProjectCost entries.
     */
    public function uncomplete(object $wo, string $reason): array
    {
        return DB::transaction(function () use ($wo, $reason) {
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || $current->status !== 'completed') {
                abort(422, 'Only a completed Work Order can be reversed.');
            }

            $goodQty = (float) ($current->good_qty ?? 0);

            // Stock has no "reserved" concept and nothing stops on_hand
            // going negative - if some of what this WO produced has
            // already been consumed/sold/transferred elsewhere, refuse
            // rather than silently going negative.
            if ($goodQty > 0) {
                $variant = ProductVariant::find($current->product_variant_id);
                $onHand = (float) ($variant->stock_quantity ?? 0);

                if ($onHand < $goodQty) {
                    abort(422, "Cannot reverse: only {$onHand} of the {$goodQty} units this Work Order produced remain in stock - some has already moved elsewhere.");
                }

                StockTransaction::create([
                    'product_variant_id' => $current->product_variant_id,
                    'location_store_id'  => $current->store_id,
                    'tx_type'            => 'ADJUST',
                    'qty'                => -$goodQty,
                    'unit_cost'          => $goodQty > 0 ? round((float) $current->total_cost / $goodQty, 4) : 0,
                    'txable_type'        => \Modules\Production\Models\WorkOrder::class,
                    'txable_id'          => $current->id,
                    'tx_date'            => now(),
                ]);

                StockService::recalculateVariantOnHand($current->product_variant_id);
            }

            $reversalJournalEntryId = null;
            if ($current->completion_journal_entry_id) {
                $reversalJournalEntryId = WorkOrderPostingService::reverseCompletion(
                    (int) $current->company_id,
                    $current->id,
                    (int) $current->completion_journal_entry_id,
                    'WO#'.$current->id.' completion reversal'
                );
            }

            $projectCostVoided = false;
            if ($current->project_id) {
                $projectCostVoided = ProjectCost::where('source_type', 'work_order')
                    ->where('source_id', $current->id)
                    ->where('status', 'posted')
                    ->update(['status' => 'cancelled', 'updated_by' => auth()->id()]) > 0;

                if ($projectCostVoided) {
                    $this->rollup->syncProjectActualCost($current->project_id);
                    if ($current->project_component_id) {
                        $this->rollup->syncComponentActualCost($current->project_component_id);
                    }
                }
            }

            DB::table('work_orders')->where('id', $current->id)->update([
                'status'          => 'in_progress',
                'end_date'        => null,
                'good_qty'        => null,
                'scrap_qty'       => null,
                'yield_percent'   => null,
                'material_cost'   => null,
                'total_cost'      => null,
                'costs_materials' => 0,
                'costs_total'     => 0,
                'completion_journal_entry_id' => null,
                'completion_reversed_at'      => now(),
                'completion_reversed_by'      => auth()->id(),
                'completion_reversal_reason'  => $reason,
                'completion_reversal_journal_entry_id' => $reversalJournalEntryId,
                'updated_at'      => now(),
            ]);

            return [
                'reversed_good_qty' => $goodQty,
                'reversal_journal_entry_id' => $reversalJournalEntryId,
                'project_cost_voided' => $projectCostVoided,
            ];
        });
    }

    public function close(object $wo): void
    {
        DB::transaction(function () use ($wo) {
            $current = DB::table('work_orders')->where('id', $wo->id)->lockForUpdate()->first();

            if (!$current || $current->status !== 'completed') {
                abort(422, 'Only completed Work Orders can be closed.');
            }

            DB::table('work_orders')->where('id', $wo->id)->update([
                'status'     => 'closed',
                'updated_at' => now(),
            ]);
        });
    }
}
