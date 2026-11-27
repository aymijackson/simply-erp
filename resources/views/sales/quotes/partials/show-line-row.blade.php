<tr>
    <td>
        <div class="fw-semibold">{{ $l->display_description }}</div>
        @if($l->product_variant_id)
            <div class="text-muted small">{{ $l->variant?->sku ?? ('Variant #'.$l->product_variant_id) }}</div>
        @elseif($l->catalog_item_id)
            <div class="text-muted small">Catalog{{ $l->catalogItem?->code ? ' · '.$l->catalogItem->code : '' }}</div>
        @endif
        @if(($quote->show_cost_breakdown ?? false) && $l->cost_breakdown_visible && $l->cost_breakdown)
            <div class="text-muted small">{{ collect($l->cost_breakdown)->map(fn ($b) => $b['label'].': '.number_format($b['amount'], 2))->implode(', ') }}</div>
        @endif
    </td>
    <td>{{ $l->uom ?: '—' }}</td>
    <td class="text-end">{{ number_format((float)$l->qty, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->unit_price, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->discount_percent, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->tax_amount, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->line_total, 2) }}</td>
    <td>
        @if($l->resolved_image_url)
            <img src="{{ $l->resolved_image_url }}" style="max-height:36px; max-width:50px; cursor:zoom-in;" data-zoomable data-zoom-src="{{ $l->resolved_image_url }}" data-zoom-caption="{{ $l->display_description }}">
        @endif
    </td>
</tr>
