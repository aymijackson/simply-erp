<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>BoQ {{ $boq->boq_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 6px; }
        .title-bar { text-align: center; font-weight: bold; font-size: 11px; margin: 10px 0 4px; }
        .items-table th, .items-table td { border: 1px solid #999; }
        .items-table th { background: #444; color: #fff; text-align: left; }
        .section-row td { font-weight: bold; }
        .subtotal-row td { font-weight: bold; color: #b30000; border-top: 2px solid #333; }
        .right { text-align: right; }
        .center { text-align: center; }
        .summary-title { text-align: center; font-weight: bold; font-size: 12px; margin: 16px 0 10px; }
        .summary-table td { padding: 6px 4px; }
        .grand-total td { font-weight: bold; color: #b30000; border-top: 2px solid #333; }
        .letterhead-name { font-size: 16px; font-weight: bold; }
        img.line-image { max-width: 50px; max-height: 50px; }

        /* dompdf renders position:fixed elements on every page - the
           standard dompdf watermark technique. Sits behind body content
           (negative z-index), large/rotated/low-opacity. */
        .watermark {
            position: fixed;
            top: 40%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 60px;
            font-weight: bold;
            color: #000000;
            opacity: 0.06;
            transform: rotate(-30deg);
            z-index: -1000;
        }
    </style>
</head>
<body>

<div class="watermark">{{ $company['name'] }}</div>

<table style="margin-bottom:6px;">
    <tr>
        <td style="width:25%; vertical-align:top;">@include('partials.pdf.logo', ['company' => $company])</td>
        <td style="width:75%; vertical-align:top;">
            <div class="letterhead-name">{{ $company['name'] }}</div>
            @if(!empty($company['tagline']))<div style="font-style:italic; color:#444;">{{ $company['tagline'] }}</div>@endif
            @if(!empty($company['rc_number']))<div>RC NO: {{ $company['rc_number'] }}</div>@endif
        </td>
    </tr>
</table>

@foreach($groups as $group)
    <div class="title-bar">BOQ FOR SCOPE OF WORK FOR {{ strtoupper($boq->project_name) }}</div>
    <table class="items-table" style="margin-bottom:8px;">
        <thead>
            <tr>
                <th style="width:6%;">CODE</th>
                <th>DESCRIPTION</th>
                <th style="width:8%;">UoM</th>
                <th class="right" style="width:8%;">QTY</th>
                <th class="right" style="width:14%;">UNIT PRICE</th>
                <th class="right" style="width:14%;">AMOUNT</th>
                <th class="center" style="width:10%;">IMAGE</th>
            </tr>
        </thead>
        <tbody>
            <tr class="section-row">
                <td>{{ $group['code'] }}</td>
                <td colspan="6">{{ $group['title'] }} @if($group['note'])<span style="font-weight:normal;">{{ $group['note'] }}</span>@endif</td>
            </tr>
            @foreach($group['lines'] as $i => $l)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>
                        {{ $l->display_description }}
                        @if($boq->show_cost_breakdown && $l->cost_breakdown_visible && $l->cost_breakdown)
                            <div style="font-size:9px; color:#666; font-style:italic;">{{ collect($l->cost_breakdown)->map(fn ($b) => $b['label'].': '.number_format($b['amount'], 2))->implode(', ') }}</div>
                        @endif
                    </td>
                    <td>{{ $l->uom ?: '' }}</td>
                    <td class="right">{{ $l->is_lump_sum ? '' : number_format((float)$l->qty, 2) }}</td>
                    <td class="right">{{ $l->is_lump_sum ? '' : number_format((float)$l->unit_price, 2) }}</td>
                    <td class="right">{{ number_format((float)$l->amount, 2) }}</td>
                    <td class="center">@include('partials.pdf.line-image-cell', ['line' => $l])</td>
                </tr>
            @endforeach
            <tr class="subtotal-row">
                <td colspan="5" class="right">&#8358; {{ number_format($group['subtotal'], 2) }}</td>
                <td class="right">&#8358; {{ number_format($group['subtotal'], 2) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
@endforeach

<div style="page-break-before: always;"></div>

@if($boq->show_item_segmentation && $itemSegmentationSummary->isNotEmpty())
<div class="summary-title">ITEM SEGMENTATION SUMMARY</div>
<table class="items-table" style="margin-bottom:16px;">
    <thead>
        <tr>
            <th>ITEM</th>
            <th style="width:8%;">UoM</th>
            <th class="right" style="width:12%;">TOTAL QTY</th>
            <th class="right" style="width:18%;">TOTAL AMOUNT</th>
        </tr>
    </thead>
    <tbody>
        @foreach($itemSegmentationSummary as $row)
            <tr>
                <td>{{ $row['label'] }}@if($row['lines'] > 1) <span style="color:#666;">({{ $row['lines'] }} lines)</span>@endif</td>
                <td>{{ $row['uom'] ?: '' }}</td>
                <td class="right">{{ $row['qty'] !== null ? number_format($row['qty'], 2) : '—' }}</td>
                <td class="right">&#8358; {{ number_format($row['amount'], 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="summary-title">SUMMARY FOR SCOPE OF WORK FOR {{ strtoupper($boq->project_name) }}</div>
<table class="summary-table">
    @foreach($groups as $group)
        <tr>
            <td>{{ $group['title'] }} @if($group['note'])<span style="font-weight:normal;">{{ $group['note'] }}</span>@endif</td>
            <td class="right" style="width:160px;">&#8358; {{ number_format($group['subtotal'], 2) }}</td>
        </tr>
    @endforeach
    <tr class="grand-total">
        <td>GRAND TOTAL</td>
        <td class="right">&#8358; {{ number_format($grandTotal, 2) }}</td>
    </tr>
</table>

</body>
</html>
