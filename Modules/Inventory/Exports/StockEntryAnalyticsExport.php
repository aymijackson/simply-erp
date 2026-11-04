<?php

namespace Modules\Inventory\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StockEntryAnalyticsExport implements Export, WithMultipleSheets
{
    public function __construct(public array $data) {}

    public function sheets(): array
    {
        $kpis = $this->data['kpis'] ?? [];
        $meta = $this->data['meta'] ?? [];
        $trend = $this->data['trend'] ?? ['labels' => [], 'values' => []];
        $byStore = $this->data['by_store'] ?? ['labels' => [], 'values' => []];
        $topVariants = $this->data['top_variants'] ?? ['labels' => [], 'values' => []];

        return [
            new ArraySheet('KPIs', [
                ['Metric', 'Value'],
                ['Total Entries', $kpis['total'] ?? 0],
                ['Draft', $kpis['draft'] ?? 0],
                ['Approved', $kpis['approved'] ?? 0],
                ['Posted', $kpis['posted'] ?? 0],
                ['Range', $meta['range_label'] ?? ''],
            ]),
            new ArraySheet(
                'Trend',
                collect($trend['labels'] ?? [])
                    ->zip($trend['values'] ?? [])
                    ->map(fn ($pair) => $pair->toArray())
                    ->prepend(['Date', 'Count'])
                    ->toArray()
            ),
            new ArraySheet(
                'By Store',
                collect($byStore['labels'] ?? [])
                    ->zip($byStore['values'] ?? [])
                    ->map(fn ($pair) => $pair->toArray())
                    ->prepend(['Store', 'Count'])
                    ->toArray()
            ),
            new ArraySheet(
                'Top Variants',
                collect($topVariants['labels'] ?? [])
                    ->zip($topVariants['values'] ?? [])
                    ->map(fn ($pair) => $pair->toArray())
                    ->prepend(['Variant', 'Qty'])
                    ->toArray()
            ),
        ];
    }
}
