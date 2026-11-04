<?php

namespace Modules\Inventory\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StockTransferDashboardExport implements Export, WithMultipleSheets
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
                ['Total Transfers', $kpis['total_transfers'] ?? 0],
                ['Posted', $kpis['posted_transfers'] ?? 0],
                ['Draft', $kpis['draft_transfers'] ?? 0],
                ['Total Lines', $kpis['total_lines'] ?? 0],
                ['Total Qty Moved', $kpis['total_qty_moved'] ?? 0],
                ['Total Value Moved', $kpis['total_value_moved'] ?? 0],
            ]),
            new ArraySheet(
                'Top Routes',
                collect($charts['top_routes'] ?? [])
                    ->map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? 0])
                    ->prepend(['Route', 'Qty'])
                    ->toArray()
            ),
            new ArraySheet(
                'By From Store',
                collect($charts['by_from_store'] ?? [])
                    ->map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? 0])
                    ->prepend(['Store', 'Qty Out'])
                    ->toArray()
            ),
            new ArraySheet(
                'By To Store',
                collect($charts['by_to_store'] ?? [])
                    ->map(fn ($r) => [$r['label'] ?? '', $r['value'] ?? 0])
                    ->prepend(['Store', 'Qty In'])
                    ->toArray()
            ),
            new ArraySheet(
                'Top SKUs',
                collect($tables['top_skus'] ?? [])
                    ->map(fn ($r) => [$r['sku'] ?? '', $r['name'] ?? '', $r['moved'] ?? 0])
                    ->prepend(['SKU', 'Name', 'Moved'])
                    ->toArray()
            ),
        ];
    }
}
