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
  <h2>Stock Entry Analytics Report</h2>
  <p class="muted">Range: {{ $payload['meta']['range_label'] ?? 'N/A' }}</p>

  <div style="margin-bottom: 16px;">
    <div class="kpi-box">
      <div class="kpi-label">Total Entries</div>
      <div class="kpi-value">{{ $payload['kpis']['total'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Draft</div>
      <div class="kpi-value">{{ $payload['kpis']['draft'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Approved</div>
      <div class="kpi-value">{{ $payload['kpis']['approved'] ?? 0 }}</div>
    </div>
    <div class="kpi-box">
      <div class="kpi-label">Posted</div>
      <div class="kpi-value">{{ $payload['kpis']['posted'] ?? 0 }}</div>
    </div>
  </div>

  <h3>By Store</h3>
  <table>
    <thead><tr><th>Store</th><th class="text-end">Entries</th></tr></thead>
    <tbody>
      @php
        $byStoreLabels = $payload['by_store']['labels'] ?? [];
        $byStoreValues = $payload['by_store']['values'] ?? [];
      @endphp
      @forelse($byStoreLabels as $i => $label)
        <tr><td>{{ $label }}</td><td class="text-end">{{ $byStoreValues[$i] ?? 0 }}</td></tr>
      @empty
        <tr><td colspan="2" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>Top Variants</h3>
  <table>
    <thead><tr><th>Variant</th><th class="text-end">Qty</th></tr></thead>
    <tbody>
      @php
        $topLabels = $payload['top_variants']['labels'] ?? [];
        $topValues = $payload['top_variants']['values'] ?? [];
      @endphp
      @forelse($topLabels as $i => $label)
        <tr><td>{{ $label }}</td><td class="text-end">{{ $topValues[$i] ?? 0 }}</td></tr>
      @empty
        <tr><td colspan="2" class="muted">No data.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
