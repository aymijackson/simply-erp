<table border="1">
<tr><td colspan="6" style="font-size:16px; font-weight:bold;">{{ $company['name'] }}</td></tr>
<tr><td colspan="6" style="font-style:italic;">{{ $company['tagline'] ?? '' }}</td></tr>
<tr><td colspan="6"></td></tr>
@foreach($groups as $group)
<tr><td colspan="6" align="center" style="font-weight:bold; background-color:#2e5339; color:#ffffff;">BOQ FOR SCOPE OF WORK FOR {{ strtoupper($boq->project_name) }}</td></tr>
<tr style="background-color:#444444; color:#ffffff; font-weight:bold;">
    <td>CODE</td><td>DESCRIPTION</td><td>UoM</td><td>QTY</td><td>UNIT PRICE</td><td>AMOUNT</td>
</tr>
<tr style="font-weight:bold;">
    <td>{{ $group['code'] }}</td>
    <td colspan="5">{{ $group['title'] }}{{ $group['note'] ? ' '.$group['note'] : '' }}</td>
</tr>
@foreach($group['lines'] as $i => $l)
<tr>
    <td align="center">{{ $i + 1 }}</td>
    <td>{{ $l->display_description }}</td>
    <td>{{ $l->uom ?: '' }}</td>
    <td align="right">{{ $l->is_lump_sum ? '' : number_format((float)$l->qty, 2) }}</td>
    <td align="right">{{ $l->is_lump_sum ? '' : number_format((float)$l->unit_price, 2) }}</td>
    <td align="right">{{ number_format((float)$l->amount, 2) }}</td>
</tr>
@endforeach
<tr style="font-weight:bold; color:#b30000; border-top:2px solid #333333;">
    <td colspan="5" align="right">Subtotal</td>
    <td align="right">{{ number_format($group['subtotal'], 2) }}</td>
</tr>
<tr><td colspan="6"></td></tr>
@endforeach

@if($itemTypeSummary->isNotEmpty())
<tr><td colspan="6" align="center" style="font-weight:bold; font-size:14px;">ITEM TYPE BREAKDOWN</td></tr>
@foreach($itemTypeSummary as $row)
<tr>
    <td colspan="5">{{ $row['label'] }} ({{ $row['count'] }} {{ \Illuminate\Support\Str::plural('line', $row['count']) }})</td>
    <td align="right">{{ number_format($row['amount'], 2) }}</td>
</tr>
@endforeach
<tr><td colspan="6"></td></tr>
@endif

<tr><td colspan="6" align="center" style="font-weight:bold; font-size:14px;">SUMMARY FOR SCOPE OF WORK FOR {{ strtoupper($boq->project_name) }}</td></tr>
@foreach($groups as $group)
<tr>
    <td colspan="5">{{ $group['title'] }}{{ $group['note'] ? ' '.$group['note'] : '' }}</td>
    <td align="right">{{ number_format($group['subtotal'], 2) }}</td>
</tr>
@endforeach
<tr style="font-weight:bold; color:#b30000; border-top:2px solid #333333;">
    <td colspan="5">GRAND TOTAL</td>
    <td align="right">{{ number_format($grandTotal, 2) }}</td>
</tr>
</table>
