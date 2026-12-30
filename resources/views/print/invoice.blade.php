@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bill {{ $inv->number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Courier New", monospace; font-size: 12px; margin: 0; background: #f1f5f9; }
        .paper { width: 80mm; max-width: 100%; margin: 12px auto; background: #fff; padding: 10px 12px; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
        h1 { font-size: 16px; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2px 0; vertical-align: top; }
        th { text-align: left; border-bottom: 1px dashed #000; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        .total td { font-size: 14px; font-weight: bold; }
        .actions { text-align: center; margin: 12px; }
        .actions button { padding: 8px 18px; font-size: 14px; }
        @media print { body { background: #fff; } .paper { margin: 0; width: 80mm; } .actions { display: none; } }
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print</button></div>
<div class="paper">
    <div class="c">
        <h1>{{ $r->name }}</h1>
        @if ($r->legal_name)<div>{{ $r->legal_name }}</div>@endif
        @if ($r->address)<div>{{ $r->address }}@if ($r->city), {{ $r->city }}@endif</div>@endif
        @if ($r->phone)<div>Ph: {{ $r->phone }}</div>@endif
        @if ($r->gstin)<div>GSTIN: {{ $r->gstin }}</div>@endif
        @if ($r->fssai)<div>FSSAI: {{ $r->fssai }}</div>@endif
        <div class="b" style="margin-top:4px">TAX INVOICE</div>
    </div>
    <div class="line"></div>
    <table>
        <tr><td>Bill: {{ $inv->number }}</td><td class="r">{{ $inv->invoice_date->format('d-m-Y h:i A') }}</td></tr>
        <tr><td>{{ $inv->order->type?->label() }}@if ($inv->order->diningTable) · Table {{ $inv->order->diningTable->name }}@endif</td><td class="r">Order #{{ $inv->order->number }}</td></tr>
        @if ($inv->order->token_number)<tr><td colspan="2" class="c" style="font-size:20px; font-weight:700; padding:4px 0">TOKEN {{ $inv->order->token_number }}</td></tr>@endif
        @if ($inv->customer_name || $inv->customer_phone)<tr><td colspan="2">Customer: {{ $inv->customer_name }} {{ $inv->customer_phone }}</td></tr>@endif
        @if ($inv->customer_gstin)<tr><td colspan="2">Customer GSTIN: {{ $inv->customer_gstin }}</td></tr>@endif
    </table>
    <div class="line"></div>
    <table>
        <tr><th>Item</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr>
        @foreach ($items as $i)
            <tr>
                <td>{{ $i->name }}</td>
                <td class="r">{{ $i->qtyLabel() }}</td>
                <td class="r">{{ Money::str($i->price) }}</td>
                <td class="r">{{ Money::str(Money::of($i->price)->multipliedBy(Money::of($i->quantity))) }}</td>
            </tr>
        @endforeach
    </table>
    <div class="line"></div>
    <table>
        <tr><td>Item total{{ $inv->prices_include_gst ? ' (incl. GST)' : '' }}</td><td class="r">{{ Money::str($inv->item_total) }}</td></tr>
        @if ((float) $inv->manualDiscount() > 0)<tr><td>Discount{{ $inv->discount_type === 'percent' ? ' ('.rtrim(rtrim((string) $inv->discount_value, '0'), '.').'%)' : '' }}</td><td class="r">-{{ $inv->manualDiscount() }}</td></tr>@endif
        @if ((float) $inv->coupon_discount > 0)<tr><td>Coupon {{ $inv->coupon_code }}</td><td class="r">-{{ Money::str($inv->coupon_discount) }}</td></tr>@endif
        @if ((float) $inv->service_charge > 0)<tr><td>Service charge ({{ rtrim(rtrim((string) $inv->service_charge_percent, '0'), '.') }}%)</td><td class="r">{{ Money::str($inv->service_charge) }}</td></tr>@endif
        <tr><td>Taxable value</td><td class="r">{{ Money::str($inv->taxable_value) }}</td></tr>
        @foreach ((array) $inv->tax_breakup as $t)
            @php $half = rtrim(rtrim((string) \Brick\Math\BigDecimal::of($t['rate'])->dividedBy(2, 2, \Brick\Math\RoundingMode::HalfUp), '0'), '.'); @endphp
            <tr><td>CGST @ {{ $half }}%</td><td class="r">{{ Money::str($t['cgst']) }}</td></tr>
            <tr><td>SGST @ {{ $half }}%</td><td class="r">{{ Money::str($t['sgst']) }}</td></tr>
        @endforeach
        @if ((float) $inv->round_off != 0)<tr><td>Round off</td><td class="r">{{ Money::str($inv->round_off) }}</td></tr>@endif
        <tr class="total"><td>TOTAL</td><td class="r">{{ Money::format($inv->grand_total) }}</td></tr>
    </table>
    <div class="line"></div>
    <div>Paid: @foreach ($inv->payments as $p){{ strtoupper($p->mode) }} {{ Money::str($p->amount) }}@if (! $loop->last), @endif @endforeach</div>
    @if ($inv->status === 'cancelled')<div class="c b">*** CANCELLED ***</div>@endif
    @php
        $earned = (int) $inv->loyaltyTransactions->where('type', 'earn')->sum('points');
        $redeemed = - (int) $inv->loyaltyTransactions->where('type', 'redeem')->sum('points');
    @endphp
    @if ($inv->customer && ($earned || $redeemed))
        <div class="line"></div>
        <div>Loyalty points: @if ($redeemed)used {{ $redeemed }}, @endif @if ($earned)earned {{ $earned }}, @endif balance {{ $inv->customer->points_balance }}</div>
    @endif
    @if ($inv->feedback && ! $inv->feedback->submitted_at && $inv->status !== 'cancelled')
        <div class="line"></div>
        <div class="c">How was your meal? Tell us:<br>{{ $inv->feedback->url() }}</div>
    @endif
    <div class="line"></div>
    <div class="c">{{ $r->bill_footer ?: 'Thank you! Visit again.' }}</div>
</div>
</body>
</html>
