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
<h2>Stock Issue Report</h2>
<p>Generated: {{ now()->format('Y-m-d H:i') }}</p>

<table>
    <thead>
        <tr>
            <th>#</th><th>Issue No</th><th>Date</th><th>Store</th><th>Type</th>
            <th>Status</th><th>Posted At</th><th>Reference</th><th>Reason</th>
            <th style="text-align:right;">Lines</th>
            <th style="text-align:right;">Qty</th>
            <th style="text-align:right;">Value</th>
        </tr>
    </thead>
    <tbody>
        @foreach($issues as $i => $s)
            <tr>
                <td>{{ $i+1 }}</td>
                <td>{{ $s->issue_no }}</td>
                <td>{{ optional($s->created_at)->format('d-m-Y') }}</td>
                <td>{{ $s->fromStore->name ?? '' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $s->issue_type)) }}</td>
                <td>{{ ucfirst($s->status) }}</td>
                <td>{{ optional($s->posted_at)->format('d-m-Y H:i') }}</td>
                <td>{{ $s->reference }}</td>
                <td>{{ $s->reason }}</td>
                <td style="text-align:right;">{{ $s->lines->count() }}</td>
                <td style="text-align:right;">{{ $s->lines->sum('qty') }}</td>
                <td style="text-align:right;">{{ number_format($s->lines->sum(fn ($l) => $l->qty * $l->unit_cost), 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
