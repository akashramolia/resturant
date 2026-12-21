<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Table QR codes · {{ $r->name }}</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; margin: 0; background: #f1f5f9; color: #0f172a; }
        .actions { text-align: center; margin: 14px; } .actions button { padding: 8px 18px; font-size: 14px; }
        .hint { text-align: center; font-size: 13px; color: #475569; margin: 0 12px 12px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(62mm, 1fr)); gap: 8mm; padding: 8mm; max-width: 210mm; margin: 0 auto; background: #fff; }
        .card { border: 1.5px dashed #94a3b8; border-radius: 10px; padding: 5mm; text-align: center; break-inside: avoid; }
        .card img { width: 48mm; height: 48mm; display: block; margin: 2mm auto; image-rendering: pixelated; }
        .rest { font-weight: 700; font-size: 15px; } .table { font-size: 26px; font-weight: 800; margin-top: 1mm; }
        .scan { font-size: 13px; color: #334155; }
        @media print { body { background: #fff; } .actions, .hint { display: none; } .grid { padding: 0; } }
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print</button></div>
<p class="hint">Cut out each card and stick it on its table. If you make new QR codes in the panel, these stop working and you need to print again.</p>
@if (count($tables) === 0)
    <p class="hint">No tables yet. Add them in Settings → Tables.</p>
@else
    <div class="grid">
        @foreach ($tables as $t)
            <div class="card">
                <div class="rest">{{ $r->name }}</div>
                <div class="table">Table {{ $t['name'] }}</div>
                <img src="{{ $t['qr'] }}" alt="QR code for table {{ $t['name'] }}">
                <div class="scan">Scan to see the menu and order</div>
            </div>
        @endforeach
    </div>
@endif
</body>
</html>
