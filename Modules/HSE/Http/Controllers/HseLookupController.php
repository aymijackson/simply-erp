<?php

namespace Modules\HSE\Http\Controllers;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Modules\Production\Models\WorkOrder;

class HseLookupController extends BaseController
{
    /** Select2 AJAX source for the optional Work Order link on an Incident/Inspection. */
    public function workOrders(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $rows = WorkOrder::query()
            ->whereIn('company_id', current_company_ids())
            ->when($q !== '', fn ($query) => $query->where('work_order_number', 'like', "%{$q}%"))
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'work_order_number'])
            ->map(fn ($wo) => ['id' => $wo->id, 'text' => $wo->work_order_number]);

        return response()->json(['results' => $rows]);
    }
}
