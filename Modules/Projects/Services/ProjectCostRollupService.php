<?php

namespace Modules\Projects\Services;

use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectComponent;
use Modules\Projects\Models\ProjectCost;

class ProjectCostRollupService
{
    public function syncProjectActualCost(int $projectId): void
    {
        $total = (float) ProjectCost::query()
            ->where('project_id', $projectId)
            ->where('status', 'posted')
            ->sum('amount');

        Project::query()
            ->where('id', $projectId)
            ->update([
                'actual_cost' => round($total, 2),
                'updated_at'  => now(),
            ]);
    }

    public function syncComponentActualCost(int $componentId): void
    {
        $total = (float) ProjectCost::query()
            ->where('project_component_id', $componentId)
            ->where('status', 'posted')
            ->sum('amount');

        ProjectComponent::query()
            ->where('id', $componentId)
            ->update([
                'actual_cost' => round($total, 2),
                'updated_at'  => now(),
            ]);
    }
}
