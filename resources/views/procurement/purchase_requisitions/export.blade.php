<table border="1">
<tr><td colspan="{{ ($hasProjectTags ?? false) ? 9 : 8 }}" style="font-size:16px; font-weight:bold;">{{ $company['name'] ?? '' }}</td></tr>
<tr><td colspan="{{ ($hasProjectTags ?? false) ? 9 : 8 }}" style="font-weight:bold;">Purchase Requisition {{ $requisition->requisition_no ?? ('REQ-'.$requisition->id) }}</td></tr>
<tr><td colspan="{{ ($hasProjectTags ?? false) ? 9 : 8 }}"></td></tr>

<tr>
    <td style="font-weight:bold;">Date</td><td>{{ $requisition->requisition_date }}</td>
    <td style="font-weight:bold;">Needed By</td><td>{{ $requisition->needed_by_date ?? '' }}</td>
    <td style="font-weight:bold;">Priority</td><td>{{ ucfirst($requisition->priority ?? 'normal') }}</td>
</tr>
<tr>
    <td style="font-weight:bold;">Status</td><td>{{ ucfirst($requisition->status ?? 'draft') }}</td>
    <td style="font-weight:bold;">Requested By</td><td>{{ $requisition->requested_by_name ?? '' }}</td>
    <td style="font-weight:bold;">Approved By</td><td>{{ $requisition->approved_by_name ?? '' }}</td>
</tr>
<tr>
    <td style="font-weight:bold;">Reference</td><td colspan="5">{{ $requisition->reference ?? '' }}</td>
</tr>
<tr><td colspan="{{ ($hasProjectTags ?? false) ? 9 : 8 }}"></td></tr>

<tr style="background-color:#444444; color:#ffffff; font-weight:bold;">
    <td>Product</td>
    <td>Description</td>
    <td>Unit</td>
    <td>Qty</td>
    <td>Est. Unit Cost</td>
    <td>Tax Code</td>
    <td>Tax %</td>
    <td>Tax Amt</td>
    <td>Line Total</td>
    @if($hasProjectTags ?? false)
        <td>Project</td>
    @endif
</tr>
@forelse($lines as $line)
<tr>
    <td>{{ trim(($line->product_code ? $line->product_code.' - ' : '').($line->product_name ?? '')) }}</td>
    <td>{{ $line->description ?? '' }}</td>
    <td>{{ $line->unit_name ?? '' }}</td>
    <td align="right">{{ number_format((float)$line->qty, 2) }}</td>
    <td align="right">{{ number_format((float)$line->estimated_unit_cost, 2) }}</td>
    <td>{{ trim(($line->tax_code_code ? $line->tax_code_code.' - ' : '').($line->tax_code_name ?? '')) }}</td>
    <td align="right">{{ number_format((float)($line->tax_rate ?? 0), 2) }}</td>
    <td align="right">{{ number_format((float)$line->tax_amount, 2) }}</td>
    <td align="right">{{ number_format((float)$line->line_total, 2) }}</td>
    @if($hasProjectTags ?? false)
        <td>{{ $line->project_name ? $line->project_name.($line->component_name ? ' / '.$line->component_name : '') : '' }}</td>
    @endif
</tr>
@empty
<tr><td colspan="{{ ($hasProjectTags ?? false) ? 9 : 8 }}" align="center">No lines found</td></tr>
@endforelse

<tr>
    <td colspan="7" align="right" style="font-weight:bold;">Subtotal</td>
    <td align="right" style="font-weight:bold;">{{ number_format((float)$requisition->subtotal, 2) }}</td>
    @if($hasProjectTags ?? false)<td></td>@endif
</tr>
<tr>
    <td colspan="7" align="right" style="font-weight:bold;">Tax Total</td>
    <td align="right" style="font-weight:bold;">{{ number_format((float)$requisition->tax_total, 2) }}</td>
    @if($hasProjectTags ?? false)<td></td>@endif
</tr>
<tr>
    <td colspan="7" align="right" style="font-weight:bold;">Grand Total</td>
    <td align="right" style="font-weight:bold;">{{ number_format((float)$requisition->total_amount, 2) }}</td>
    @if($hasProjectTags ?? false)<td></td>@endif
</tr>
</table>
