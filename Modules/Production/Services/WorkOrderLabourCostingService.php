<?php

namespace Modules\Production\Services;

use Modules\Production\Models\WorkOrderCostLine;
use Modules\Production\Models\WorkOrderCostType;
use Modules\Production\Models\WorkOrderTask;

class WorkOrderLabourCostingService
{
    /**
     * Mirrors a task's logged time into a single auto-maintained
     * work_order_cost_lines row, keyed by (work_order_id, LABOUR type,
     * ref_type=WorkOrderTask, ref_id=task id) - that ref pair is otherwise
     * unused by manual cost-line entry, so it never collides with a
     * user-entered LABOUR line for the same Work Order.
     */
    public function syncTaskLabourCost(WorkOrderTask $task): void
    {
        $task->loadMissing('timeLogs.employee.activeContract');

        $totalMinutes = 0;
        $totalCost = 0.0;

        foreach ($task->timeLogs as $log) {
            $minutes = (int) $log->minutes;
            if ($minutes <= 0) {
                continue;
            }
            $totalMinutes += $minutes;
            $rate = (float) ($log->employee?->activeContract?->hourly_rate ?? 0);
            $totalCost += ($minutes / 60) * $rate;
        }

        $existing = WorkOrderCostLine::where('work_order_id', $task->work_order_id)
            ->where('ref_type', WorkOrderTask::class)
            ->where('ref_id', $task->id)
            ->first();

        if ($totalMinutes <= 0) {
            $existing?->delete();
            return;
        }

        $labourTypeId = WorkOrderCostType::where('code', 'LABOUR')->value('id');
        if (!$labourTypeId) {
            return;
        }

        $totalHours = round($totalMinutes / 60, 4);
        $blendedRate = $totalCost > 0 ? round($totalCost / $totalHours, 4) : 0;

        $attrs = [
            'work_order_id' => $task->work_order_id,
            'work_order_cost_type_id' => $labourTypeId,
            'qty' => $totalHours,
            'rate' => $blendedRate,
            'ref_type' => WorkOrderTask::class,
            'ref_id' => $task->id,
            'note' => "Auto-calculated from time logs — {$task->title}",
            'created_by' => auth()->id(),
        ];

        if ($existing) {
            $existing->update($attrs);
        } else {
            WorkOrderCostLine::create($attrs);
        }
    }
}
