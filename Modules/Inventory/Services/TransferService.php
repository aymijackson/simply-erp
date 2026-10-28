<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\{StockTransfer, StockTransferLine, StockTransaction};

class TransferService
{
    /* ---------- public API ---------- */

    public function create(array $hdr, array $lines): StockTransfer
    {
        $this->assertNoDuplicateVariants($lines);

        return DB::transaction(function () use ($hdr, $lines) {
            $hdr += [
                'transfer_no' => $hdr['transfer_no'] ?? $this->nextNo(),
                'status'      => 'draft',
            ];

            $trf = StockTransfer::create($hdr);

            // Ensure unit_cost is set on each line (if not provided)
            $lines = $this->hydrateUnitCostLines(
                fromStoreId: (int) ($hdr['from_store_id'] ?? $trf->from_store_id),
                lines: $lines
            );

            $trf->lines()->createMany($lines);

            return $trf->load('lines.variant');
        });
    }

    public function updateDraft(StockTransfer $trf, array $hdr, array $lines): StockTransfer
    {
        abort_if($trf->status !== 'draft', 400, 'Only draft can be updated');

        $this->assertNoDuplicateVariants($lines);

        return DB::transaction(function () use ($trf, $hdr, $lines) {
            $trf->update($hdr);
    
            // Replace lines (simple + safe)
            $trf->lines()->delete();
            $trf->lines()->createMany($lines);
    
            return $trf->load('lines.variant');
        });
    }
    
    public function post(StockTransfer $trf): void
    {
        abort_if($trf->status !== 'draft', 400, 'Already posted');

        DB::transaction(function () use ($trf) {

            /* -------  A  check balances  --------
             * Grouped by variant, not per line: two lines for the same
             * variant would otherwise each independently pass against the
             * same on-hand figure and together request more than actually
             * exists (e.g. on-hand 10, two lines of qty 10 each both "fit"
             * checked separately, but not as a combined 20).
             */
            $requestedByVariant = $trf->lines
                ->groupBy('product_variant_id')
                ->map(fn ($lines) => $lines->sum('qty'));

            foreach ($requestedByVariant as $variantId => $requestedQty) {
                $onHand = DB::table('v_stock_levels')
                    ->where([
                        'product_variant_id' => $variantId,
                        'location_store_id'  => $trf->from_store_id,
                    ])
                    ->lockForUpdate()
                    ->value('qty_on_hand') ?? 0;

                if ($onHand < $requestedQty) {
                    $sku = $trf->lines->firstWhere('product_variant_id', $variantId)?->variant?->sku ?? "#{$variantId}";
                    throw new \RuntimeException(
                        "Insufficient stock for SKU {$sku} in {$trf->fromStore->name}. "
                        . "On-hand: {$onHand}, requested: {$requestedQty}"
                    );
                }
            }

            /* -------  B  write both legs  -------- */
            foreach ($trf->lines as $l) {
                // OUT
                $this->ledger('TRANSFER_OUT', $trf->from_store_id, $l, -1);
                // IN
                $this->ledger('TRANSFER_IN',  $trf->to_store_id,   $l, +1);
            }

            $trf->update([
                'status'      => 'posted',
                'posted_at'   => now(),
                'approved_by' => auth()->id(),
            ]);
        });
    }

    /* ---------- helpers ---------- */

    /**
     * A variant can only appear once per transfer. Two lines for the same
     * variant would each independently pass post()'s per-variant balance
     * check against the same on-hand figure, letting the pair together
     * request more than actually exists - simplest fix is to never allow
     * the duplicate to be saved in the first place.
     */
    protected function assertNoDuplicateVariants(array $lines): void
    {
        $variantIds = array_filter(array_map(
            fn ($l) => $l['product_variant_id'] ?? null,
            $lines
        ));

        if (count($variantIds) !== count(array_unique($variantIds))) {
            abort(422, 'The same variant appears in more than one line. Combine them into a single line instead.');
        }
    }

    /**
     * Fill missing unit_cost for lines using the FROM store's weighted-
     * average valuation - a preview only; post() recomputes authoritatively
     * via the same weightedAverageCost() so the two never disagree.
     */
    protected function hydrateUnitCostLines(int $fromStoreId, array $lines): array
    {
        if (!$fromStoreId || empty($lines)) return $lines;

        return array_map(function ($line) use ($fromStoreId) {
            // If unit_cost is already provided, keep it
            if (isset($line['unit_cost']) && $line['unit_cost'] !== null && $line['unit_cost'] !== '') {
                return $line;
            }

            $vid = (int) ($line['product_variant_id'] ?? 0);
            $line['unit_cost'] = $vid ? ($this->weightedAverageCost($vid, $fromStoreId) ?? 0.0) : 0.0;

            return $line;
        }, $lines);
    }

    /**
     * Write one ledger row
     */
    protected function ledger(string $type, int $storeId, StockTransferLine $l, int $sign): void
    {
        // Weighted-average cost of the FROM store's on-hand stock at post
        // time - both legs of the transfer move at this same cost (a
        // transfer never creates or destroys value, just relocates it).
        $unitCost = $this->weightedAverageCost($l->product_variant_id, $l->transfer->from_store_id);

        if ($unitCost === null) {
            throw new \RuntimeException(
                "No stock valuation found for SKU {$l->variant?->sku} in store {$storeId}"
            );
        }

        StockTransaction::create([
            'product_variant_id' => $l->product_variant_id,
            'location_store_id'  => $storeId,
            'tx_type'            => $type,
            'qty'                => $l->qty, // always positive
            'unit_cost'          => $unitCost ?? 0,
            'txable_type'        => StockTransfer::class,
            'txable_id'          => $l->stock_transfer_id,
            'tx_date'            => now(),
        ]);
    }

    /**
     * Weighted-average cost = current value on hand / current qty on hand
     * for a variant at a store, falling back to the last transaction's cost
     * (for a store that's never had any qty at all), then null.
     */
    protected function weightedAverageCost(int $variantId, int $storeId): ?float
    {
        $level = DB::table('v_stock_levels')
            ->where('product_variant_id', $variantId)
            ->where('location_store_id', $storeId)
            ->first();

        if ($level && (float) $level->qty_on_hand > 0) {
            return round((float) $level->value_on_hand / (float) $level->qty_on_hand, 4);
        }

        $lastCost = DB::table('stock_transactions')
            ->where('product_variant_id', $variantId)
            ->where('location_store_id', $storeId)
            ->whereNotNull('unit_cost')
            ->latest('id')
            ->value('unit_cost');

        return $lastCost !== null ? (float) $lastCost : null;
    }

    protected function nextNo(): string
    {
        $seq = StockTransfer::max('id') + 1;
        return 'TRF-' . date('Y') . '-' . sprintf('%05d', $seq);
    }
}
