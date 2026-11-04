<?php

namespace Modules\Inventory\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StockDashboardExport implements Export, WithMultipleSheets
{
    public function __construct(public array $data) {}

    public function sheets(): array
    {
        $kpis = $this->data['kpis'] ?? [];
        $charts = $this->data['charts'] ?? [];
        $tables = $this->data['tables'] ?? [];

        return [
            new ArraySheet('KPIs', [
                ['Metric', 'Value'],
                ['Total Variants', $kpis['total_variants'] ?? 0],
                ['Total Qty On Hand', $kpis['total_qty_on_hand'] ?? 0],
                ['Total Stock Value', $kpis['total_stock_value'] ?? 0],
            ]),
            new ArraySheet(
                'By Store (Qty)',
                collect($charts['by_store_qty'] ?? [])
                    ->map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? 0])
                    ->prepend(['Store', 'Qty'])
                    ->toArray()
            ),
            new ArraySheet(
                'By Store (Value)',
                collect($charts['by_store_value'] ?? [])
                    ->map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? 0])
                    ->prepend(['Store', 'Value'])
                    ->toArray()
            ),
            new ArraySheet(
                'Top Movers',
                collect($tables['top_movers'] ?? [])
                    ->map(fn ($r) => [$r['sku'] ?? '', $r['name'] ?? '', $r['moved'] ?? 0])
                    ->prepend(['SKU', 'Name', 'Moved'])
                    ->toArray()
            ),
            new ArraySheet(
                'Low Stock',
                collect($tables['low_stock'] ?? [])
                    ->map(fn ($r) => [$r['sku'] ?? '', $r['reorder_point'] ?? 0, $r['on_hand'] ?? 0])
                    ->prepend(['SKU', 'Reorder Point', 'On Hand'])
                    ->toArray()
            ),
        ];
    }
}
