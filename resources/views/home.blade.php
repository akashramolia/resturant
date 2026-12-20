<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aristo Restaurant</title>
    <style>
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 0; color: #0f172a; background: #f8fafc; }
        header { background: #1B27C1; color: #fff; padding: 48px 24px; text-align: center; }
        header h1 { margin: 0 0 8px; font-size: 2rem; }
        header p { margin: 0; opacity: .9; }
        main { max-width: 960px; margin: 0 auto; padding: 32px 24px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; }
        .card h3 { margin: 0 0 6px; color: #1B27C1; }
        .cta { text-align: center; margin: 32px 0; }
        .btn { display: inline-block; padding: 12px 24px; border-radius: 8px; background: #EA8B0F; color: #fff; text-decoration: none; font-weight: 600; margin: 4px; }
        .btn.alt { background: #1B27C1; }
        footer { text-align: center; color: #64748b; padding: 24px; font-size: .9rem; }
    </style>
</head>
<body>
<header>
    <h1>Aristo Restaurant</h1>
    <p>Menu, tables, kitchen tickets and GST billing for your restaurant.</p>
</header>
<main>
    <div class="cta">
        <a class="btn" href="{{ url('app/login') }}">Restaurant login</a>
        <a class="btn alt" href="{{ url('admin/login') }}">Admin login</a>
    </div>
    <div class="grid">
        <div class="card"><h3>Menu</h3>Categories, items, veg / non-veg, GST rate and out-of-stock in one tap.</div>
        <div class="card"><h3>Tables &amp; orders</h3>Dine-in, takeaway and delivery orders with a live table board.</div>
        <div class="card"><h3>Kitchen (KOT)</h3>Send items to the kitchen, print the KOT and track preparing and ready.</div>
        <div class="card"><h3>GST billing</h3>CGST and SGST bills, discounts, service charge, cash, UPI and card.</div>
        <div class="card"><h3>Reports</h3>Daily sales, item-wise sales, GST summary and payment modes.</div>
    </div>
</main>
<footer>&copy; {{ date('Y') }} Aristo</footer>
</body>
</html>
