<tr>
    <td>{{ $i }}</td>
    <td>{{ $l->display_description }}</td>
    <td>{{ $l->uom ?: '—' }}</td>
    <td class="text-end">{{ $l->is_lump_sum ? '—' : number_format((float)$l->qty, 2) }}</td>
    <td class="text-end">{{ $l->is_lump_sum ? '—' : number_format((float)$l->unit_price, 2) }}</td>
    <td class="text-end">{{ number_format((float)$l->amount, 2) }}</td>
</tr>
