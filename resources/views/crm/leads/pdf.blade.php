<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 5px; text-align: left; }
        th { background: #f2f2f2; }
    </style>
</head>
<body>
<div style="margin-bottom: 12px;">@include('partials.pdf.logo', ['company' => $company ?? []])</div>
<h2>Leads Report</h2>
<p>Generated: {{ now()->format('Y-m-d H:i') }}</p>

<table>
    <thead>
        <tr>
            <th>#</th><th>Lead Name</th><th>Email</th><th>Phone</th><th>Company</th>
            <th>Position</th><th>Source</th><th>Status</th><th>Follow-up Date</th><th>Assigned To</th>
        </tr>
    </thead>
    <tbody>
        @foreach($leads as $i => $l)
            <tr>
                <td>{{ $i+1 }}</td>
                <td>{{ $l->lead_name }}</td>
                <td>{{ $l->email }}</td>
                <td>{{ $l->phone }}</td>
                <td>{{ $l->company?->name }}</td>
                <td>{{ $l->position }}</td>
                <td>{{ $l->source }}</td>
                <td>{{ ucfirst($l->status) }}</td>
                <td>{{ optional($l->follow_up_date)->format('Y-m-d') }}</td>
                <td>{{ $l->assignedUser?->name }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
