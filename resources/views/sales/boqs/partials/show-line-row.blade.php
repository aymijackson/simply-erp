<tr>
    <td>{{ $i }}</td>
    <td>
        {{ $l->display_description }}
        @if(($boq->show_cost_breakdown ?? false) && $l->cost_breakdown_visible && $l->cost_breakdown)
            <div class="text-muted small">{{ collect($l->cost_breakdown)->map(fn ($b) => $b['label'].': '.number_format($b['amount'], 2))->implode(', ') }}</div>
        @endif
    </td>
    <td>{{ $l->uom ?: '—' }}</td>
    <td class="text-end">{{ $l->is_lump_sum ? '—' : number_format((float)$l->qty, 2) }}</td>
    <td class="text-end">{{ $l->is_lump_sum ? '—' : number_format((float)$l->unit_price, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->amount, 2) }}</td>
    <td>
        @if($l->resolved_image_url)
            <img src="{{ $l->resolved_image_url }}" style="max-height:36px; max-width:50px; cursor:zoom-in;" data-zoomable data-zoom-src="{{ $l->resolved_image_url }}" data-zoom-caption="{{ $l->display_description }}">
        @endif
    </td>
</tr>
