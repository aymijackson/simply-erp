<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $schedule->title }} v{{ $schedule->version }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 6px; }
        .letterhead-name { font-size: 16px; font-weight: bold; }
        .title-bar { text-align: center; font-weight: bold; font-size: 13px; margin: 10px 0 4px; }
        .subtitle-bar { text-align: center; color: #555; margin-bottom: 10px; }
        .info-table td { border: 1px solid #999; }
        .info-label { font-weight: bold; background: #f2f2f2; width: 18%; }
        /* table-layout: fixed forces every column to its allotted share of
           the page width and wraps content inside it - without this, a
           template with many admin-defined columns (20+) lets dompdf's
           auto-sizing give a text-heavy column (e.g. Description) a sliver
           of width, which badly inflates that row's height instead of
           just wrapping the text */
        .items-table { table-layout: fixed; font-size: 7px; }
        .items-table th, .items-table td {
            border: 1px solid #999;
            padding: 3px 4px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }
        .items-table th { background: #444; color: #fff; text-align: left; }
        .center { text-align: center; }
        img.row-image { max-width: 60px; max-height: 60px; }
        .notes-title { font-weight: bold; margin-top: 16px; }
        .notes-list { margin: 4px 0 0 0; padding-left: 18px; }
        .sign-box { width: 30%; display: inline-block; text-align: center; margin-top: 40px; }
        .sign-line { border-top: 1px solid #000; margin-top: 40px; padding-top: 5px; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 9px; text-align: center; color: #777; }

        .watermark {
            position: fixed;
            top: 40%; left: 10%; width: 80%;
            text-align: center; font-size: 60px; font-weight: bold;
            color: #000000; opacity: 0.06; transform: rotate(-30deg); z-index: -1000;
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
        </td>
    </tr>
</table>

<div class="title-bar">{{ strtoupper($schedule->templateType->name ?? 'MEASUREMENT SCHEDULE') }}</div>
<div class="subtitle-bar">PROJECT DOCUMENTATION &bull; VERSION {{ $schedule->version }}@if($schedule->status === 'issued') &bull; ISSUED @else &bull; DRAFT @endif</div>

<table class="info-table" style="margin-bottom:10px;">
    <tr>
        <td class="info-label">Project</td><td>{{ $schedule->project->project_name ?? '' }}</td>
        <td class="info-label">Client</td><td>{{ $schedule->client_name ?: '—' }}</td>
    </tr>
    <tr>
        <td class="info-label">Component</td><td>{{ $schedule->component->name ?? '—' }}</td>
        <td class="info-label">Drawing No.</td><td>{{ $schedule->drawing_no ?: '—' }}</td>
    </tr>
    <tr>
        <td class="info-label">Location</td><td>{{ $schedule->location ?: '—' }}</td>
        <td class="info-label">Date / Version</td><td>{{ optional($schedule->visit_date)->format('d-m-Y') ?: '—' }} / v{{ $schedule->version }}</td>
    </tr>
</table>

<table class="items-table">
    <thead>
        <tr>
            @foreach($columns as $i => $col)
                <th style="width: {{ $columnWidths[$i] ?? 'auto' }}%;">{{ $col['label'] }}{{ $col['unit'] ? ' ('.$col['unit'].')' : '' }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($schedule->rows as $row)
            <tr>
                @foreach($columns as $col)
                    <td class="{{ in_array($col['data_type'], ['image', 'diagram']) ? 'center' : '' }}">
                        @if($col['data_type'] === 'image')
                            @php $imgPath = data_get($row->values, $col['key']); @endphp
                            @if($imgPath && \Illuminate\Support\Facades\Storage::disk('uploads')->exists($imgPath))
                                <img class="row-image" src="data:{{ \Illuminate\Support\Facades\Storage::disk('uploads')->mimeType($imgPath) }};base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::disk('uploads')->get($imgPath)) }}">
                            @endif
                        @elseif($col['data_type'] === 'diagram')
                            {!! \Modules\Projects\Services\DoorSwingDiagram::render($row->values) !!}
                        @else
                            {{ data_get($row->values, $col['key'], '') }}
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ max(count($columns), 1) }}" class="center">No rows recorded.</td></tr>
        @endforelse
    </tbody>
</table>

@if($schedule->notes)
<div class="notes-title">GENERAL NOTES</div>
<ol class="notes-list">
    @foreach(explode("\n", $schedule->notes) as $line)
        @continue(trim($line) === '')
        <li>{{ preg_replace('/^\s*\d+\.\s*/', '', $line) }}</li>
    @endforeach
</ol>
@endif

<div style="margin-top:30px;">
    <div class="sign-box"><div class="sign-line">Prepared By{{ $schedule->prepared_by_name ? ': '.$schedule->prepared_by_name : '' }}</div></div>
    <div class="sign-box"><div class="sign-line">Checked By{{ $schedule->checked_by_name ? ': '.$schedule->checked_by_name : '' }}</div></div>
    <div class="sign-box"><div class="sign-line">Approved By{{ $schedule->approved_by_name ? ': '.$schedule->approved_by_name : '' }}</div></div>
</div>

<div class="footer">
    {{ strtoupper($schedule->templateType->name ?? 'SCHEDULE') }} | PROJECT DOCUMENTATION | VERSION {{ $schedule->version }}
</div>

</body>
</html>
