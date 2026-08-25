<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background: #f2f2f2; }
    </style>
</head>
<body>
<div style="margin-bottom: 12px;">@include('partials.pdf.logo', ['company' => $company ?? []])</div>
<h2>Stock Transfer Report</h2>
<p>Generated: {{ now()->format('Y-m-d H:i') }}</p>

<table>
    <thead>
        <tr>
            <th>#</th><th>Transfer No</th><th>Date</th><th>From Store</th><th>To Store</th>
            <th>Status</th><th>Posted At</th><th>Reason</th>
            <th style="text-align:right;">Lines</th>
            <th style="text-align:right;">Qty</th>
            <th style="text-align:right;">Value</th>
        </tr>
    </thead>
    <tbody>
        @foreach($transfers as $i => $t)
            <tr>
                <td>{{ $i+1 }}</td>
                <td>{{ $t->transfer_no }}</td>
                <td>{{ optional($t->created_at)->format('d-m-Y') }}</td>
                <td>{{ $t->fromStore->name ?? '' }}</td>
                <td>{{ $t->toStore->name ?? '' }}</td>
                <td>{{ ucfirst($t->status) }}</td>
                <td>{{ optional($t->posted_at)->format('d-m-Y H:i') }}</td>
                <td>{{ $t->reason }}</td>
                <td style="text-align:right;">{{ $t->lines->count() }}</td>
                <td style="text-align:right;">{{ $t->lines->sum('qty') }}</td>
                <td style="text-align:right;">{{ number_format($t->lines->sum(fn ($l) => $l->qty * $l->unit_cost), 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
