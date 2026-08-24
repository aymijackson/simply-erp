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
    .kpi-box{ display:inline-block; width:23%; border:1px solid #ddd; padding:8px; margin-right:1%; box-sizing:border-box; }
    .kpi-label{ color:#777; font-size:10px; }
    .kpi-value{ font-size:16px; font-weight:bold; }
  </style>
</head>
<body>
  <div style="margin-bottom: 12px;">@include('partials.pdf.logo', ['company' => $company ?? []])</div>
  <h2>Stock Transfer Dashboard</h2>
  <p class="muted">
    From: {{ $filters['from'] ?? ($payload['meta']['from'] ?? 'N/A') }},
    To: {{ $filters['to'] ?? ($payload['meta']['to'] ?? 'N/A') }}
    @if(!empty($filters['status'])) &middot; Status: {{ ucfirst($filters['status']) }} @endif
  </p>

  <div style="margin-bottom: 16px;">
    <div class="kpi-box">
      <div class="kpi-label">Total Transfers</div>
      <div class="kpi-value">{{ $payload['kpis']['total_transfers'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Posted</div>
      <div class="kpi-value">{{ $payload['kpis']['posted_transfers'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Draft</div>
      <div class="kpi-value">{{ $payload['kpis']['draft_transfers'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Qty Moved</div>
      <div class="kpi-value">{{ number_format((float)($payload['kpis']['total_qty_moved'] ?? 0), 2) }}</div>
    </div>
  </div>

  <h3>Top Routes</h3>
  <table>
    <thead><tr><th>Route</th><th class="text-end">Qty</th></tr></thead>
    <tbody>
      @forelse(($payload['charts']['top_routes'] ?? []) as $r)
        <tr><td>{{ $r['label'] ?? '' }}</td><td class="text-end">{{ number_format((float)($r['value'] ?? 0), 2) }}</td></tr>
      @empty
        <tr><td colspan="2" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>Top Moved SKUs</h3>
  <table>
    <thead><tr><th>SKU</th><th>Name</th><th class="text-end">Qty Moved</th></tr></thead>
    <tbody>
      @forelse(($payload['tables']['top_skus'] ?? []) as $s)
        <tr>
          <td>{{ $s['sku'] ?? '' }}</td>
          <td>{{ $s['name'] ?? '' }}</td>
          <td class="text-end">{{ number_format((float)($s['moved'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>Draft Age</h3>
  <table>
    <thead><tr><th>Bucket</th><th class="text-end">Count</th></tr></thead>
    <tbody>
      @forelse(($payload['charts']['draft_buckets'] ?? []) as $b)
        <tr><td>{{ $b['label'] ?? '' }}</td><td class="text-end">{{ $b['value'] ?? 0 }}</td></tr>
      @empty
        <tr><td colspan="2" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
