<tr>
    <td>
        <div class="fw-semibold">{{ $l->display_description }}</div>
        @if($l->product_variant_id)
            <div class="text-muted small">{{ $l->variant?->sku ?? ('Variant #'.$l->product_variant_id) }}</div>
        @elseif($l->catalog_item_id)
            <div class="text-muted small">Catalog{{ $l->catalogItem?->code ? ' · '.$l->catalogItem->code : '' }}</div>
        @endif
    </td>
    <td>{{ $l->uom ?: '—' }}</td>
    <td class="text-end">{{ number_format((float)$l->qty, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->unit_price, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->discount_percent, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->tax_amount, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->line_total, 2) }}</td>
    <td>
        @if($l->image_path)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('uploads')->url($l->image_path) }}" style="max-height:36px; max-width:50px;">
        @endif
    </td>
</tr>
