<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Quotation {{ $quote->quote_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 6px; }
        .band { background: #d9ead3; font-weight: bold; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .title-bar { background: #2e5339; color: #fff; font-size: 16px; font-weight: bold; text-align: center; padding: 6px; }
        .billto-bar { background: #444; color: #fff; font-weight: bold; padding: 4px 6px; }
        .kv-table td { border: 1px solid #999; }
        .kv-label { width: 32%; font-weight: bold; background: #f2f2f2; }
        .items-table th, .items-table td { border: 1px solid #999; }
        .items-table th { background: #444; color: #fff; text-align: left; }
        .section-row td { background: #e8e8e8; font-weight: bold; }
        .totals-table td { border: 1px solid #999; }
        .totals-label { font-weight: bold; background: #f2f2f2; width: 70%; }
        .words-band { background: #d9ead3; font-weight: bold; padding: 6px; text-align: center; }
        .footer-band { background: #d9ead3; padding: 4px 6px; }
        img.line-image { max-width: 70px; max-height: 70px; }
        .letterhead-name { font-size: 18px; font-weight: bold; }
        .letterhead-tagline { font-style: italic; color: #444; }
    </style>
</head>
<body>

<table style="margin-bottom:8px;">
    <tr>
        <td style="width:25%; vertical-align:top;">@include('partials.pdf.logo', ['company' => $company])</td>
        <td style="width:50%; vertical-align:top;">
            <div class="letterhead-name">{{ $company['name'] }}</div>
            @if(!empty($company['tagline']))<div class="letterhead-tagline">{{ $company['tagline'] }}</div>@endif
            @if(!empty($company['rc_number']))<div>RC NO: {{ $company['rc_number'] }}</div>@endif
        </td>
        <td style="width:25%; vertical-align:top; text-align:right;">
            <div class="bold">QUOTE #: {{ $quote->quote_no }}</div>
            <div>{{ optional($quote->quote_date)->format('jS F Y') }}</div>
        </td>
    </tr>
</table>

<div class="title-bar">QUOTATION</div>
<div class="billto-bar">BILL TO:</div>

<table class="kv-table" style="margin-bottom:10px;">
    <tr><td class="kv-label">CLIENT NAME</td><td>{{ strtoupper($quote->customer->name ?? '—') }}</td></tr>
    <tr><td class="kv-label">SITE LOCATION</td><td>{{ $quote->site_location ?? '—' }}</td></tr>
    <tr><td class="kv-label">STATE</td><td>{{ $quote->site_state ?? '—' }}</td></tr>
    <tr><td class="kv-label">QUOTE #</td><td>{{ $quote->quote_no }}</td></tr>
    <tr><td class="kv-label">DATE</td><td>{{ optional($quote->quote_date)->format('jS F Y') }}</td></tr>
    <tr><td class="kv-label">PREPARED BY</td><td>{{ $preparedBy ?? '—' }}</td></tr>
</table>

@php $sn = 1; @endphp
<table class="items-table" style="margin-bottom:10px;">
    <thead>
        <tr>
            <th style="width:5%;">S/N</th>
            <th>DESCRIPTION</th>
            <th class="right" style="width:8%;">QTY</th>
            <th style="width:8%;">UOM</th>
            <th class="right" style="width:15%;">UNIT PRICE</th>
            <th class="right" style="width:15%;">TOTAL AMOUNT</th>
            <th style="width:12%;">IMAGE</th>
        </tr>
    </thead>
    <tbody>
        @foreach($ungroupedLines as $line)
            <tr>
                <td class="center">{{ $sn++ }}</td>
                <td>
                    {{ strtoupper($line->display_description) }}
                    @if($quote->show_cost_breakdown && $line->cost_breakdown_visible && $line->cost_breakdown)
                        <div style="font-size:9px; color:#666; font-style:italic;">{{ collect($line->cost_breakdown)->map(fn ($b) => $b['label'].': '.number_format($b['amount'], 2))->implode(', ') }}</div>
                    @endif
                </td>
                <td class="right">{{ number_format((float)$line->qty, 2) }}</td>
                <td class="center">{{ $line->uom ?? '—' }}</td>
                <td class="right">{{ number_format((float)$line->unit_price, 2) }}</td>
                <td class="right">{{ number_format((float)$line->line_total, 2) }}</td>
                <td class="center">@include('partials.pdf.line-image-cell', ['line' => $line])</td>
            </tr>
        @endforeach

        @foreach($sections as $group)
            <tr class="section-row"><td colspan="7">{{ $group['section']->code ? $group['section']->code.' — ' : '' }}{{ strtoupper($group['section']->title) }}</td></tr>
            @foreach($group['lines'] as $line)
                <tr>
                    <td class="center">{{ $sn++ }}</td>
                    <td>
                        {{ strtoupper($line->display_description) }}
                        @if($quote->show_cost_breakdown && $line->cost_breakdown_visible && $line->cost_breakdown)
                            <div style="font-size:9px; color:#666; font-style:italic;">{{ collect($line->cost_breakdown)->map(fn ($b) => $b['label'].': '.number_format($b['amount'], 2))->implode(', ') }}</div>
                        @endif
                    </td>
                    <td class="right">{{ number_format((float)$line->qty, 2) }}</td>
                    <td class="center">{{ $line->uom ?? '—' }}</td>
                    <td class="right">{{ number_format((float)$line->unit_price, 2) }}</td>
                    <td class="right">{{ number_format((float)$line->line_total, 2) }}</td>
                    <td class="center">@include('partials.pdf.line-image-cell', ['line' => $line])</td>
                </tr>
            @endforeach
        @endforeach

        @if($ungroupedLines->isEmpty() && $sections->isEmpty())
            <tr><td colspan="7" class="center">No lines on this quote</td></tr>
        @endif
    </tbody>
</table>

@if($quote->show_item_segmentation && $itemSegmentationSummary->isNotEmpty())
<div class="band center" style="padding:6px; margin-bottom:4px;">ITEM SEGMENTATION SUMMARY</div>
<table class="items-table" style="margin-bottom:10px;">
    <thead>
        <tr>
            <th>ITEM</th>
            <th style="width:8%;">UOM</th>
            <th class="right" style="width:12%;">TOTAL QTY</th>
            <th class="right" style="width:18%;">TOTAL AMOUNT</th>
        </tr>
    </thead>
    <tbody>
        @foreach($itemSegmentationSummary as $row)
            <tr>
                <td>{{ strtoupper($row['label']) }}@if($row['lines'] > 1) <span style="font-weight:normal; color:#666;">({{ $row['lines'] }} lines)</span>@endif</td>
                <td class="center">{{ $row['uom'] ?: '—' }}</td>
                <td class="right">{{ number_format($row['qty'], 2) }}</td>
                <td class="right">{{ number_format($row['amount'], 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endif

<table class="totals-table" style="width:55%; margin-left:auto; margin-bottom:10px;">
    <tr><td class="totals-label">TOTAL</td><td class="right">{{ number_format($goodsSubtotal, 2) }}</td></tr>
    <tr><td class="totals-label">VAT {{ number_format($vatRate, 2) }}%</td><td class="right">{{ number_format($vatAmount, 2) }}</td></tr>
    @foreach($costLines as $costLine)
    <tr><td class="totals-label">{{ strtoupper($costLine->label) }}</td><td class="right">{{ number_format((float) $costLine->amount, 2) }}</td></tr>
    @endforeach
    <tr><td class="totals-label band">GRAND TOTAL</td><td class="right band">{{ number_format($grandTotal, 2) }}</td></tr>
    <tr><td class="totals-label">{{ number_format($upfrontPercent, 0) }}% upfront payment</td><td class="right">{{ number_format($upfrontAmount, 2) }}</td></tr>
    <tr><td class="totals-label">{{ number_format(100 - $upfrontPercent, 0) }}% Balance upon job completion before delivery</td><td class="right">{{ number_format($balanceAmount, 2) }}</td></tr>
</table>

<div class="words-band">TOTAL AMOUNT IN WORDS: {{ $amountInWords }}</div>

<table style="margin-top:8px;">
    @if(!empty($quote->lead_time))
    <tr><td class="footer-band bold" style="width:25%;">LEAD TIME:</td><td class="footer-band">{{ $quote->lead_time }}</td></tr>
    @endif
    @if($quote->valid_until)
    <tr><td class="footer-band bold">QUOTE VALIDITY:</td><td class="footer-band">Valid until {{ $quote->valid_until->format('jS F Y') }}</td></tr>
    @endif
    @if(!empty($quote->other_comments))
    <tr><td class="footer-band bold">OTHER COMMENTS:</td><td class="footer-band">{{ $quote->other_comments }}</td></tr>
    @endif
</table>

<div class="footer-band" style="margin-top:6px; text-align:center;">Please reference the Quote number on your payment</div>

@if(!empty($company['bank_name']) || !empty($company['bank_account_number']))
<table class="footer-band" style="margin-top:2px;">
    <tr>
        <td class="bold" style="width:25%;">PAYMENT DETAILS:</td>
        <td><span class="bold">BANK:</span> {{ $company['bank_name'] ?? '—' }} &nbsp; <span class="bold">BENEFICIARY:</span> {{ $company['name'] }}</td>
    </tr>
    @if(!empty($company['bank_account_number']))
    <tr><td></td><td class="center">ACCOUNT NUMBER: {{ $company['bank_account_number'] }}</td></tr>
    @endif
</table>
@endif

<div class="center" style="margin-top:10px;">
    @if(!empty($company['address']))<div>{{ $company['address'] }}</div>@endif
    <div>
        @if(!empty($company['email'])) Email: {{ $company['email'] }} @endif
        @if(!empty($company['phone'])) &nbsp;|&nbsp; Tel: {{ $company['phone'] }} @endif
    </div>
</div>

</body>
</html>
