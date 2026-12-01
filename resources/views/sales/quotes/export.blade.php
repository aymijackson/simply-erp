<table border="1">
<tr><td colspan="7" style="font-size:16px; font-weight:bold;">{{ $company['name'] }}</td></tr>
<tr><td colspan="7" style="font-style:italic;">{{ $company['tagline'] ?? '' }}</td></tr>
<tr><td colspan="7" style="background-color:#2e5339; color:#ffffff; font-weight:bold; font-size:14px;" align="center">QUOTATION</td></tr>
<tr><td colspan="7" style="background-color:#444444; color:#ffffff; font-weight:bold;">BILL TO:</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">CLIENT NAME</td><td colspan="6">{{ strtoupper($quote->customer->name ?? '') }}</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">SITE LOCATION</td><td colspan="6">{{ $quote->site_location ?? '' }}</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">STATE</td><td colspan="6">{{ $quote->site_state ?? '' }}</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">QUOTE #</td><td colspan="6">{{ $quote->quote_no }}</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">DATE</td><td colspan="6">{{ optional($quote->quote_date)->format('jS F Y') }}</td></tr>
<tr><td style="font-weight:bold; background-color:#f2f2f2;">PREPARED BY</td><td colspan="6">{{ $preparedBy ?? '' }}</td></tr>
<tr style="background-color:#444444; color:#ffffff; font-weight:bold;">
    <td>S/N</td><td>DESCRIPTION</td><td>QTY</td><td>UOM</td><td>UNIT PRICE</td><td>TOTAL AMOUNT</td><td>IMAGE</td>
</tr>
@php $sn = 1; @endphp
@foreach($ungroupedLines as $line)
<tr>
    <td align="center">{{ $sn++ }}</td>
    <td>{{ strtoupper($line->display_description) }}</td>
    <td align="right">{{ number_format((float)$line->qty, 2) }}</td>
    <td align="center">{{ $line->uom ?? '' }}</td>
    <td align="right">{{ number_format((float)$line->unit_price, 2) }}</td>
    <td align="right">{{ number_format((float)$line->line_total, 2) }}</td>
    <td></td>
</tr>
@endforeach
@foreach($sections as $group)
<tr style="background-color:#e8e8e8; font-weight:bold;"><td colspan="7">{{ $group['section']->code ? $group['section']->code.' — ' : '' }}{{ strtoupper($group['section']->title) }}</td></tr>
@foreach($group['lines'] as $line)
<tr>
    <td align="center">{{ $sn++ }}</td>
    <td>{{ strtoupper($line->display_description) }}</td>
    <td align="right">{{ number_format((float)$line->qty, 2) }}</td>
    <td align="center">{{ $line->uom ?? '' }}</td>
    <td align="right">{{ number_format((float)$line->unit_price, 2) }}</td>
    <td align="right">{{ number_format((float)$line->line_total, 2) }}</td>
    <td></td>
</tr>
@endforeach
@endforeach
@if($itemSegmentationSummary->isNotEmpty())
<tr><td colspan="7" align="center" style="font-weight:bold; font-size:14px;">ITEM SEGMENTATION SUMMARY</td></tr>
<tr style="background-color:#444444; color:#ffffff; font-weight:bold;">
    <td colspan="4">ITEM</td><td>UOM</td><td>TOTAL QTY</td><td>TOTAL AMOUNT</td>
</tr>
@foreach($itemSegmentationSummary as $row)
<tr>
    <td colspan="4">{{ strtoupper($row['label']) }}{{ $row['lines'] > 1 ? ' ('.$row['lines'].' lines)' : '' }}</td>
    <td align="center">{{ $row['uom'] ?? '' }}</td>
    <td align="right">{{ number_format($row['qty'], 2) }}</td>
    <td align="right">{{ number_format($row['amount'], 2) }}</td>
</tr>
@endforeach
<tr><td colspan="7"></td></tr>
@endif

<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#f2f2f2;">TOTAL</td><td align="right">{{ number_format($goodsSubtotal, 2) }}</td><td></td></tr>
<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#f2f2f2;">VAT {{ number_format($vatRate, 2) }}%</td><td align="right">{{ number_format($vatAmount, 2) }}</td><td></td></tr>
@foreach($costLines as $costLine)
<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#f2f2f2;">{{ strtoupper($costLine->label) }}</td><td align="right">{{ number_format((float) $costLine->amount, 2) }}</td><td></td></tr>
@endforeach
<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#d9ead3;">GRAND TOTAL</td><td align="right" style="font-weight:bold; background-color:#d9ead3;">{{ number_format($grandTotal, 2) }}</td><td></td></tr>
<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#f2f2f2;">{{ number_format($upfrontPercent, 0) }}% upfront payment</td><td align="right">{{ number_format($upfrontAmount, 2) }}</td><td></td></tr>
<tr><td colspan="5" align="right" style="font-weight:bold; background-color:#f2f2f2;">{{ number_format(100 - $upfrontPercent, 0) }}% Balance upon job completion before delivery</td><td align="right">{{ number_format($balanceAmount, 2) }}</td><td></td></tr>
<tr><td colspan="7" align="center" style="background-color:#d9ead3; font-weight:bold;">TOTAL AMOUNT IN WORDS: {{ $amountInWords }}</td></tr>
<tr><td colspan="7" style="background-color:#d9ead3; font-weight:bold;">LEAD TIME: <span style="font-weight:normal;">{{ $quote->lead_time ?? '' }}</span></td></tr>
<tr><td colspan="7" style="background-color:#d9ead3; font-weight:bold;">QUOTE VALIDITY: <span style="font-weight:normal;">{{ $quote->valid_until ? 'Valid until '.$quote->valid_until->format('jS F Y') : '' }}</span></td></tr>
<tr><td colspan="7" style="background-color:#d9ead3; font-weight:bold;">OTHER COMMENTS: <span style="font-weight:normal;">{{ $quote->other_comments ?? '' }}</span></td></tr>
<tr><td colspan="7" style="background-color:#d9ead3; font-weight:bold;">PAYMENT DETAILS: <span style="font-weight:normal;">BANK: {{ $company['bank_name'] ?? '' }} — BENEFICIARY: {{ $company['name'] }} — ACCOUNT NUMBER: {{ $company['bank_account_number'] ?? '' }}</span></td></tr>
<tr><td colspan="7" align="center">{{ $company['address'] ?? '' }}</td></tr>
<tr><td colspan="7" align="center">Email: {{ $company['email'] ?? '' }} | Tel: {{ $company['phone'] ?? '' }}</td></tr>
</table>
