<?php

namespace Modules\Production\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class WorkOrderExport implements FromCollection, WithHeadings
{
    protected Collection $workOrders;

    public function __construct(Collection $workOrders)
    {
        $this->workOrders = $workOrders;
    }

    public function collection(): Enumerable
    {
        return $this->workOrders->map(function ($w) {
            return [
                'WO #'          => $w->work_order_number,
                'Status'        => ucfirst(str_replace('_', ' ', $w->status)),
                'Product'       => $w->product_name,
                'SKU'           => $w->variant_sku,
                'BOM'           => $w->bom_code ? '#'.$w->bom_code : '',
                'Routing'       => $w->routing_name,
                'Store'         => $w->store_name,
                'Qty to Produce'=> number_format((float) $w->quantity_to_produce, 4),
                'Start'         => $w->start_date ? date('Y-m-d', strtotime($w->start_date)) : '',
                'End'           => $w->end_date ? date('Y-m-d', strtotime($w->end_date)) : '',
                'Material Cost' => number_format((float) $w->material_cost, 2),
                'Total Cost'    => number_format((float) $w->total_cost, 2),
                'Created At'    => $w->created_at ? date('Y-m-d', strtotime($w->created_at)) : '',
            ];
        });
    }

    public function headings(): array
    {
        return ['WO #', 'Status', 'Product', 'SKU', 'BOM', 'Routing', 'Store',
                'Qty to Produce', 'Start', 'End', 'Material Cost', 'Total Cost', 'Created At'];
    }
}
