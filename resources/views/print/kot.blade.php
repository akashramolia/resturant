<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KOT {{ $k->number }}</title>
    <style>
        body { font-family: "Courier New", monospace; font-size: 14px; margin: 0; background: #f1f5f9; }
        .paper { width: 80mm; max-width: 100%; margin: 12px auto; background: #fff; padding: 10px 12px; }
        .c { text-align: center; } .b { font-weight: bold; } .line { border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; } td { padding: 3px 0; vertical-align: top; } .q { width: 40px; font-weight: bold; font-size: 16px; }
        .note { font-size: 12px; font-style: italic; }
        .actions { text-align: center; margin: 12px; } .actions button { padding: 8px 18px; font-size: 14px; }
        @media print { body { background: #fff; } .paper { margin: 0; } .actions { display: none; } }
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print</button></div>
<div class="paper">
    <div class="c b">KOT #{{ $k->number }}</div>
    @if ($k->order->token_number)<div class="c b" style="font-size:20px">TOKEN {{ $k->order->token_number }}</div>@endif
    <div class="c">{{ $k->order->type?->label() }}@if ($k->order->diningTable) · Table {{ $k->order->diningTable->name }}@endif · Order #{{ $k->order->number }}</div>
    <div class="c">{{ $k->created_at?->format('d-m-Y h:i A') }}</div>
    <div class="line"></div>
    <table>
        @foreach ($items as $i)
            <tr>
                <td class="q">{{ $i->qtyLabel() }}</td>
                <td>{{ $i->name }}@if ($i->status->value === 'cancelled') <b>(CANCELLED)</b>@endif
                    @if ($i->notes)<div class="note">{{ $i->notes }}</div>@endif</td>
            </tr>
        @endforeach
    </table>
    @if ($k->order->notes)<div class="line"></div><div class="note">{{ $k->order->notes }}</div>@endif
</div>
</body>
</html>
