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
<h2>Work Order Report</h2>
<p>Generated: {{ now()->format('Y-m-d H:i') }}</p>

<table>
    <thead>
        <tr>
            <th>#</th><th>WO #</th><th>Status</th><th>Product</th><th>SKU</th>
            <th>BOM</th><th>Routing</th><th>Store</th>
            <th style="text-align:right;">Qty to Produce</th>
            <th>Start</th><th>End</th>
            <th style="text-align:right;">Material Cost</th>
            <th style="text-align:right;">Total Cost</th>
        </tr>
    </thead>
    <tbody>
        @foreach($workOrders as $i => $w)
            <tr>
                <td>{{ $i+1 }}</td>
                <td>{{ $w->work_order_number }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $w->status)) }}</td>
                <td>{{ $w->product_name }}</td>
                <td>{{ $w->variant_sku }}</td>
                <td>{{ $w->bom_code ? '#'.$w->bom_code : '' }}</td>
                <td>{{ $w->routing_name }}</td>
                <td>{{ $w->store_name }}</td>
                <td style="text-align:right;">{{ number_format((float) $w->quantity_to_produce, 4) }}</td>
                <td>{{ $w->start_date ? date('Y-m-d', strtotime($w->start_date)) : '' }}</td>
                <td>{{ $w->end_date ? date('Y-m-d', strtotime($w->end_date)) : '' }}</td>
                <td style="text-align:right;">{{ number_format((float) $w->material_cost, 2) }}</td>
                <td style="text-align:right;">{{ number_format((float) $w->total_cost, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
