<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>QR Labels</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 16px; }

        .toolbar { margin-bottom: 16px; }
        .toolbar button {
            padding: 8px 16px; font-size: 14px; cursor: pointer;
            background: #2e5339; color: #fff; border: none; border-radius: 4px;
        }

        .label-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .label {
            border: 1px solid #ccc;
            border-radius: 6px;
            padding: 10px;
            text-align: center;
            page-break-inside: avoid;
        }

        .label img { width: 140px; height: 140px; }
        .label .code { font-weight: bold; font-size: 13px; margin-top: 4px; }
        .label .name { font-size: 11px; color: #555; margin-top: 2px; word-wrap: break-word; }

        @media print {
            .toolbar { display: none; }
            body { padding: 0; }
            .label { border: 1px dashed #999; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button onclick="window.print()">Print</button>
    </div>

    <div class="label-grid">
        @forelse($labels as $item)
            <div class="label">
                <img src="{{ $item['qr'] }}" alt="QR code for {{ $item['product']->product_name }}">
                <div class="code">{{ $item['product']->product_code }}</div>
                <div class="name">{{ $item['product']->product_name }}</div>
            </div>
        @empty
            <div>No products selected.</div>
        @endforelse
    </div>
</body>
</html>
