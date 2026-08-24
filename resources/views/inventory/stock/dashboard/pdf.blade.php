<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body{ font-family: DejaVu Sans, sans-serif; font-size: 12px; }
    h2{ margin:0 0 10px; }
    table{ width:100%; border-collapse: collapse; margin-bottom: 18px; }
    th,td{ border:1px solid #ddd; padding:6px; vertical-align: top; }
    th{ background:#f3f3f3; text-align: left; }
    .text-end{ text-align: right; }
    .muted{ color:#777; }
    .kpi-box{ display:inline-block; width:32%; border:1px solid #ddd; padding:10px; margin-right:1%; box-sizing:border-box; }
    .kpi-label{ color:#777; font-size:11px; }
    .kpi-value{ font-size:18px; font-weight:bold; }
  </style>
</head>
<body>
  <div style="margin-bottom: 12px;">@include('partials.pdf.logo', ['company' => $company ?? []])</div>
  <h2>Stock Dashboard</h2>
  <p class="muted">
    From: {{ $filters['from'] ?? ($payload['meta']['from'] ?? 'N/A') }},
    To: {{ $filters['to'] ?? ($payload['meta']['to'] ?? 'N/A') }}
    @if(!empty($filters['store_id'])) &middot; Store #{{ $filters['store_id'] }} @endif
  </p>

  <div style="margin-bottom: 16px;">
    <div class="kpi-box">
      <div class="kpi-label">Total Variants</div>
      <div class="kpi-value">{{ $payload['kpis']['total_variants'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Total Qty On Hand</div>
      <div class="kpi-value">{{ number_format((float)($payload['kpis']['total_qty_on_hand'] ?? 0), 2) }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Total Stock Value</div>
      <div class="kpi-value">{{ number_format((float)($payload['kpis']['total_stock_value'] ?? 0), 2) }}</div>
    </div>
  </div>

  <h3>On Hand by Store</h3>
  <table>
    <thead><tr><th>Store</th><th class="text-end">Qty</th><th class="text-end">Value</th></tr></thead>
    <tbody>
      @php
        $byQty = collect($payload['charts']['by_store_qty'] ?? [])->keyBy('label');
        $byValue = collect($payload['charts']['by_store_value'] ?? [])->keyBy('label');
        $storeLabels = $byQty->keys()->merge($byValue->keys())->unique();
      @endphp
      @forelse($storeLabels as $label)
        <tr>
          <td>{{ $label }}</td>
          <td class="text-end">{{ number_format((float)($byQty[$label]['value'] ?? 0), 2) }}</td>
          <td class="text-end">{{ number_format((float)($byValue[$label]['value'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>Top Movers (last 7 days)</h3>
  <table>
    <thead><tr><th>SKU</th><th>Name</th><th class="text-end">Qty Moved</th></tr></thead>
    <tbody>
      @forelse(($payload['tables']['top_movers'] ?? []) as $m)
        <tr>
          <td>{{ $m['sku'] ?? '' }}</td>
          <td>{{ $m['name'] ?? '' }}</td>
          <td class="text-end">{{ number_format((float)($m['moved'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>Low Stock</h3>
  <table>
    <thead><tr><th>SKU</th><th class="text-end">Reorder Point</th><th class="text-end">On Hand</th></tr></thead>
    <tbody>
      @forelse(($payload['tables']['low_stock'] ?? []) as $l)
        <tr>
          <td>{{ $l['sku'] ?? '' }}</td>
          <td class="text-end">{{ $l['reorder_point'] ?? 0 }}</td>
          <td class="text-end">{{ number_format((float)($l['on_hand'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
