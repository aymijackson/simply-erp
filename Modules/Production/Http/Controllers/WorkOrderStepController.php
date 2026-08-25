<?php

namespace Modules\Production\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;
use Modules\Production\Models\WorkOrder;

class WorkOrderStepController extends Controller
{
    private function companyId(Request $r): int
    {
        return (int) ($r->user()->company_id ?? 1);
    }

    public function datatable(Request $r, int $wo)
    {
        $workOrder = WorkOrder::findOrFail($wo);
        abort_unless($workOrder->company_id == $this->companyId($r), 404);

        $q = DB::table('work_order_steps')
            ->where('work_order_id', $wo)
            ->orderBy('sequence');

        return DataTables::of($q)
            ->addIndexColumn()
            ->addColumn('status_badge', function($x){
                $map = ['pending'=>'secondary','in_progress'=>'warning','completed'=>'success'];
                $c = $map[$x->status] ?? 'secondary';
                return '<span class="badge bg-'.$c.'">'.ucfirst($x->status).'</span>';
            })
            ->addColumn('actions', function($x){
                $btns = [];
                if ($x->status === 'pending') {
                    $btns[] = '<button class="btn btn-sm btn-outline-primary step-start" data-id="'.$x->id.'">Start</button>';
                } elseif ($x->status === 'in_progress') {
                    $btns[] = '<button class="btn btn-sm btn-outline-success step-finish" data-id="'.$x->id.'">Finish</button>';
                }
                return implode(' ', $btns);
            })
            ->rawColumns(['status_badge','actions'])
            ->make(true);
    }

    public function start(Request $r, int $step)
    {
        $row = DB::table('work_order_steps')->where('id',$step)->firstOrFail();
        $workOrder = WorkOrder::findOrFail($row->work_order_id);
        abort_unless($workOrder->company_id == $this->companyId($r), 404);

        if ($row->status !== 'pending') abort(422,'Step must be pending.');
        DB::table('work_order_steps')->where('id',$step)->update([
            'status'    => 'in_progress',
            'started_at'=> now(),
            'updated_at'=> now(),
        ]);
        return response()->json(['message'=>'Step started.']);
    }

    public function finish(Request $r, int $step)
    {
        $row = DB::table('work_order_steps')->where('id',$step)->firstOrFail();
        $workOrder = WorkOrder::findOrFail($row->work_order_id);
        abort_unless($workOrder->company_id == $this->companyId($r), 404);

        if ($row->status !== 'in_progress') abort(422,'Step must be in progress.');
        // 'done'/'ended_at'/'actual_minutes' were never real - the enum is
        // pending/in_progress/completed and the column is completed_at;
        // there's no column to store actual duration in (derivable from
        // started_at/completed_at when needed instead of storing it twice).
        DB::table('work_order_steps')->where('id',$step)->update([
            'status'       => 'completed',
            'completed_at' => now(),
            'updated_at'   => now(),
        ]);
        return response()->json(['message'=>'Step finished.']);
    }
}
