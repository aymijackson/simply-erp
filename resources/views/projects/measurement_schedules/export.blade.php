<table border="1">
<tr><td colspan="{{ max(count($columns), 1) }}" style="font-size:16px; font-weight:bold;">{{ $company['name'] }}</td></tr>
<tr><td colspan="{{ max(count($columns), 1) }}" style="font-style:italic;">{{ $company['tagline'] ?? '' }}</td></tr>
<tr><td colspan="{{ max(count($columns), 1) }}"></td></tr>

<tr><td colspan="{{ max(count($columns), 1) }}" align="center" style="font-weight:bold; background-color:#2e5339; color:#ffffff;">{{ strtoupper($schedule->templateType->name ?? 'MEASUREMENT SCHEDULE') }} - {{ strtoupper($schedule->project->project_name ?? '') }} (v{{ $schedule->version }})</td></tr>

<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Project</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ $schedule->project->project_name ?? '' }}</td>
</tr>
<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Component</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ $schedule->component->name ?? '—' }}</td>
</tr>
<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Client</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ $schedule->client_name ?: '—' }}</td>
</tr>
<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Drawing No.</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ $schedule->drawing_no ?: '—' }}</td>
</tr>
<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Location</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ $schedule->location ?: '—' }}</td>
</tr>
<tr>
    <td style="font-weight:bold; background-color:#f2f2f2;">Date / Version</td><td colspan="{{ max(count($columns) - 1, 1) }}">{{ optional($schedule->visit_date)->format('d-m-Y') ?: '—' }} / v{{ $schedule->version }}</td>
</tr>
<tr><td colspan="{{ max(count($columns), 1) }}"></td></tr>

<tr style="background-color:#444444; color:#ffffff; font-weight:bold;">
    @foreach($columns as $col)
        <td>{{ $col['label'] }}{{ $col['unit'] ? ' ('.$col['unit'].')' : '' }}</td>
    @endforeach
</tr>
@forelse($schedule->rows as $row)
<tr>
    @foreach($columns as $col)
        @if($col['data_type'] === 'image')
            @php $imgPath = data_get($row->values, $col['key']); @endphp
            <td>
                @if($imgPath && \Illuminate\Support\Facades\Storage::disk('uploads')->exists($imgPath))
                    <img src="data:{{ \Illuminate\Support\Facades\Storage::disk('uploads')->mimeType($imgPath) }};base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::disk('uploads')->get($imgPath)) }}" width="60" height="60">
                @endif
            </td>
        @else
            <td>{{ data_get($row->values, $col['key'], '') }}</td>
        @endif
    @endforeach
</tr>
@empty
<tr><td colspan="{{ max(count($columns), 1) }}">No rows recorded.</td></tr>
@endforelse
<tr><td colspan="{{ max(count($columns), 1) }}"></td></tr>

@if($schedule->notes)
<tr><td colspan="{{ max(count($columns), 1) }}" style="font-weight:bold;">GENERAL NOTES</td></tr>
@foreach(explode("\n", $schedule->notes) as $line)
    @continue(trim($line) === '')
    <tr><td colspan="{{ max(count($columns), 1) }}">{{ $line }}</td></tr>
@endforeach
@endif

<tr><td colspan="{{ max(count($columns), 1) }}"></td></tr>
<tr>
    <td>Prepared By: {{ $schedule->prepared_by_name ?: '—' }}</td>
    <td>Checked By: {{ $schedule->checked_by_name ?: '—' }}</td>
    <td>Approved By: {{ $schedule->approved_by_name ?: '—' }}</td>
</tr>
</table>
