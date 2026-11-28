<?php

namespace Modules\CRM\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class LeadExport implements FromCollection, WithHeadings
{
    protected Collection $leads;

    public function __construct(Collection $leads)
    {
        $this->leads = $leads;
    }

    public function collection(): Enumerable
    {
        return $this->leads->map(function ($l) {
            return [
                'Lead Name'   => $l->lead_name,
                'Email'       => $l->email,
                'Phone'       => $l->phone,
                'Company'     => $l->company?->name,
                'Position'    => $l->position,
                'Source'      => $l->source,
                'Status'      => ucfirst($l->status),
                'Follow-up Date' => optional($l->follow_up_date)->format('Y-m-d'),
                'Assigned To' => $l->assignedUser?->name,
                'Created At'  => optional($l->created_at)->format('Y-m-d'),
            ];
        });
    }

    public function headings(): array
    {
        return ['Lead Name', 'Email', 'Phone', 'Company', 'Position', 'Source',
                'Status', 'Follow-up Date', 'Assigned To', 'Created At'];
    }
}
