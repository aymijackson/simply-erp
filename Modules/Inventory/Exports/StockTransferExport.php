<?php

namespace Modules\Inventory\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StockTransferExport implements FromCollection, WithHeadings
{
    protected Collection $transfers;

    public function __construct(Collection $transfers)
    {
        $this->transfers = $transfers;
    }

    public function collection(): Enumerable
    {
        return $this->transfers->map(function ($t) {
            return [
                'Transfer No' => $t->transfer_no,
                'Date'        => optional($t->created_at)->format('Y-m-d'),
                'From Store'  => $t->fromStore->name ?? '',
                'To Store'    => $t->toStore->name ?? '',
                'Status'      => ucfirst($t->status),
                'Posted At'   => optional($t->posted_at)->format('Y-m-d H:i'),
                'Reason'      => $t->reason,
                'Line count'  => $t->lines->count(),
                'Total Qty'   => $t->lines->sum('qty'),
                'Total Value' => $t->lines->sum(fn ($l) => $l->qty * $l->unit_cost),
            ];
        });
    }

    public function headings(): array
    {
        return ['Transfer No', 'Date', 'From Store', 'To Store', 'Status',
                'Posted At', 'Reason', 'Lines', 'Qty', 'Value'];
    }
}
