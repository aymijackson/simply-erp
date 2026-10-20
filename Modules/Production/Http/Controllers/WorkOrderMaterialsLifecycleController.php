<?php
// Modules/Production/Http/Controllers/WorkOrderMaterialsLifecycleController.php
namespace Modules\Production\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Production\Models\WorkOrderMaterial;
use Modules\Production\Services\WorkOrderPostingService;
use Modules\Inventory\Models\StockTransaction;
use Modules\Inventory\Services\StockService;

class WorkOrderMaterialsLifecycleController extends BaseController
{
    // POST: work-orders/materials/{material}/issue
    public function issue(Request $r, WorkOrderMaterial $material)
    {
        abort_unless(in_array((int) $material->workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate([
            'qty'  => 'required|numeric|min:0.000001',
            'note' => 'nullable|string|max:255',
        ]);

        // Remaining that can be issued
        $remaining = (float)$material->planned_qty - (float)$material->issued_qty + (float)$material->returned_qty;
        if ($data['qty'] > $remaining + 1e-9) {
            return response()->json(['success'=>false,'message'=>'Quantity exceeds remaining planned'], 422);
        }

        $storeId = $material->workOrder->store_id;
        if (!$storeId) {
            return response()->json(['success'=>false,'message'=>'This Work Order has no store set - cannot issue material.'], 422);
        }

        $available = (float) DB::table('v_stock_levels')
            ->where('product_variant_id', $material->product_variant_id)
            ->where('location_store_id', $storeId)
            ->value('qty_on_hand');
        if ((float) $data['qty'] > $available + 1e-9) {
            return response()->json(['success'=>false,'message'=>"Insufficient stock: only {$available} available at this store."], 422);
        }

        $companyId = $material->workOrder->company_id;

        try {
            DB::transaction(function () use ($material, $data, $companyId, $storeId) {
                // Snapshot the unit cost the first time this line is ever issued, so every
                // issue/return on this line - and the WIP total at completion - uses the same cost.
                if ($material->unit_cost === null) {
                    $material->unit_cost = (float) ($material->product_variant->price ?? 0);
                }

                $material->issued_qty  = (float)$material->issued_qty + (float)$data['qty'];
                // optionally append note
                if (!empty($data['note'])) {
                    $material->notes= trim(($material->notes? $material->note."\n" : '').'ISSUE: '.$data['note']);
                }
                $material->save();

                // Physical stock: this was never actually decremented for a
                // Work Order's own material issue before - only the GL side
                // (below) was posted. Now both happen together.
                StockTransaction::create([
                    'product_variant_id' => $material->product_variant_id,
                    'location_store_id'  => $storeId,
                    'tx_type'            => 'ISSUE',
                    'qty'                => (float) $data['qty'],
                    'unit_cost'          => (float) $material->unit_cost,
                    'txable_type'        => \Modules\Production\Models\WorkOrder::class,
                    'txable_id'          => $material->work_order_id,
                    'tx_date'            => now(),
                ]);
                StockService::recalculateVariantOnHand($material->product_variant_id);

                WorkOrderPostingService::postMaterialIssue(
                    $companyId,
                    $material->work_order_id,
                    (float) $data['qty'],
                    (float) $material->unit_cost,
                    'WO#'.$material->work_order_id.' material issue (line '.$material->id.')'
                );
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success'=>false,'message'=>$e->getMessage()], 422);
        }

        $this->audit('production.work_order_materials', 'issued', "Issued {$data['qty']} of material line #{$material->id} on work order #{$material->work_order_id}.", $material);

        return response()->json(['success'=>true,'message'=>'Material issued']);
    }

    // POST: work-orders/materials/{material}/return
    public function return(Request $r, WorkOrderMaterial $material)
    {
        abort_unless(in_array((int) $material->workOrder->company_id, current_company_ids(), true), 404);

        $data = $r->validate([
            'qty'  => 'required|numeric|min:0.000001',
            'note' => 'nullable|string|max:255',
        ]);

        // Maximum allowable return = issued - returned
        $canReturn = (float)$material->issued_qty - (float)$material->returned_qty;
        if ($data['qty'] > $canReturn + 1e-9) {
            return response()->json(['success'=>false,'message'=>'Quantity exceeds available to return'], 422);
        }

        $storeId = $material->workOrder->store_id;
        if (!$storeId) {
            return response()->json(['success'=>false,'message'=>'This Work Order has no store set - cannot return material.'], 422);
        }

        $companyId = $material->workOrder->company_id;

        try {
            DB::transaction(function () use ($material, $data, $companyId, $storeId) {
                $material->returned_qty = (float)$material->returned_qty + (float)$data['qty'];
                if (!empty($data['note'])) {
                    $material->notes= trim(($material->notes ? $material->notes."\n" : '').'RETURN: '.$data['note']);
                }
                $material->save();

                // Physical stock: material coming back into the store from
                // WIP, same treatment as any other return-to-stock.
                StockTransaction::create([
                    'product_variant_id' => $material->product_variant_id,
                    'location_store_id'  => $storeId,
                    'tx_type'            => 'RETURN_IN',
                    'qty'                => (float) $data['qty'],
                    'unit_cost'          => (float) ($material->unit_cost ?? 0),
                    'txable_type'        => \Modules\Production\Models\WorkOrder::class,
                    'txable_id'          => $material->work_order_id,
                    'tx_date'            => now(),
                ]);
                StockService::recalculateVariantOnHand($material->product_variant_id);

                WorkOrderPostingService::postMaterialReturn(
                    $companyId,
                    $material->work_order_id,
                    (float) $data['qty'],
                    (float) ($material->unit_cost ?? 0),
                    'WO#'.$material->work_order_id.' material return (line '.$material->id.')'
                );
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success'=>false,'message'=>$e->getMessage()], 422);
        }

        $this->audit('production.work_order_materials', 'returned', "Returned {$data['qty']} of material line #{$material->id} on work order #{$material->work_order_id}.", $material);

        return response()->json(['success'=>true,'message'=>'Material returned']);
    }
}
