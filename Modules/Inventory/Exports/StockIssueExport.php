<?php

namespace Modules\Inventory\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StockIssueExport implements FromCollection, WithHeadings
{
    protected Collection $issues;

    public function __construct(Collection $issues)
    {
        $this->issues = $issues;
    }

    public function collection(): Enumerable
    {
        return $this->issues->map(function ($i) {
            return [
                'Issue No'    => $i->issue_no,
                'Date'        => optional($i->created_at)->format('Y-m-d'),
                'Store'       => $i->fromStore->name ?? '',
                'Type'        => ucfirst(str_replace('_', ' ', $i->issue_type)),
                'Status'      => ucfirst($i->status),
                'Posted At'   => optional($i->posted_at)->format('Y-m-d H:i'),
                'Reference'   => $i->reference,
                'Reason'      => $i->reason,
                'Line count'  => $i->lines->count(),
                'Total Qty'   => $i->lines->sum('qty'),
                'Total Value' => $i->lines->sum(fn ($l) => $l->qty * $l->unit_cost),
            ];
        });
    }

    public function headings(): array
    {
        return ['Issue No', 'Date', 'Store', 'Type', 'Status', 'Posted At',
                'Reference', 'Reason', 'Lines', 'Qty', 'Value'];
    }
}
