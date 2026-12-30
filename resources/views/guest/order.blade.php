<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#EA8B0F">
    <title>{{ $restaurantName }} · {{ $mode === 'kiosk' ? 'Order here' : 'Table '.$tableName }}</title>
    <style>
        :root { --brand: #EA8B0F; --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --bg: #f8fafc; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); -webkit-tap-highlight-color: transparent; }
        button { font: inherit; cursor: pointer; }
        header { background: var(--brand); color: #fff; padding: 14px 16px 12px; position: sticky; top: 0; z-index: 5; }
        header h1 { margin: 0; font-size: 19px; } header .sub { font-size: 14px; opacity: .92; margin-top: 2px; }
        header .top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .fs { background: rgba(255,255,255,.2); color: #fff; border: 0; border-radius: 8px; padding: 6px 10px; font-size: 13px; }
        nav.cats { display: flex; gap: 8px; overflow-x: auto; padding: 10px 12px; background: #fff; border-bottom: 1px solid var(--line); position: sticky; top: 62px; z-index: 4; scrollbar-width: none; }
        nav.cats::-webkit-scrollbar { display: none; }
        nav.cats button { white-space: nowrap; border: 1px solid var(--line); background: #fff; border-radius: 999px; padding: 6px 14px; font-size: 14px; }
        main { padding: 4px 12px 110px; max-width: 900px; margin: 0 auto; }
        h2 { font-size: 17px; margin: 18px 4px 8px; }
        .item { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 12px; margin-bottom: 10px; display: flex; gap: 12px; align-items: center; }
        .item .info { flex: 1; min-width: 0; }
        .item .name { font-weight: 600; font-size: 15px; display: flex; align-items: center; gap: 6px; }
        .item .desc { color: var(--muted); font-size: 13px; margin-top: 3px; }
        .item .price { font-weight: 600; margin-top: 4px; }
        .item.out { opacity: .55; }
        .dot { width: 14px; height: 14px; border: 1.5px solid #16a34a; display: inline-flex; align-items: center; justify-content: center; flex: none; border-radius: 3px; }
        .dot::after { content: ""; width: 7px; height: 7px; border-radius: 50%; background: #16a34a; }
        .dot.non_veg { border-color: #b91c1c; } .dot.non_veg::after { background: #b91c1c; }
        .dot.egg { border-color: #ca8a04; } .dot.egg::after { background: #ca8a04; }
        .add { border: 1.5px solid var(--brand); color: var(--brand); background: #fff7ed; border-radius: 10px; padding: 8px 18px; font-weight: 700; min-width: 92px; }
        .step { display: inline-flex; align-items: center; border: 1.5px solid var(--brand); border-radius: 10px; overflow: hidden; min-width: 92px; }
        .step button { border: 0; background: var(--brand); color: #fff; width: 32px; height: 36px; font-size: 18px; font-weight: 700; }
        .step span { flex: 1; text-align: center; font-weight: 700; min-width: 28px; }
        .soldout { font-size: 13px; color: var(--muted); font-weight: 600; }
        .bar { position: fixed; left: 0; right: 0; bottom: 0; padding: 10px 12px calc(10px + env(safe-area-inset-bottom)); background: #fff; border-top: 1px solid var(--line); z-index: 6; display: none; }
        .bar button { width: 100%; max-width: 900px; margin: 0 auto; display: flex; justify-content: space-between; border: 0; background: var(--brand); color: #fff; padding: 14px 16px; border-radius: 12px; font-size: 16px; font-weight: 700; }
        .sheet-bg { position: fixed; inset: 0; background: rgba(15,23,42,.45); z-index: 10; display: none; }
        .sheet { position: fixed; left: 0; right: 0; bottom: 0; max-height: 92vh; overflow-y: auto; background: #fff; border-radius: 16px 16px 0 0; padding: 16px 16px calc(16px + env(safe-area-inset-bottom)); z-index: 11; display: none; max-width: 700px; margin: 0 auto; }
        .sheet h3 { margin: 0 0 10px; font-size: 18px; display: flex; justify-content: space-between; align-items: center; }
        .sheet .close { border: 0; background: none; font-size: 26px; line-height: 1; color: var(--muted); }
        .line { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--line); }
        .line .n { flex: 1; font-size: 15px; }
        .total { display: flex; justify-content: space-between; font-weight: 700; font-size: 17px; padding: 12px 0 2px; }
        .gst { color: var(--muted); font-size: 12px; margin-bottom: 12px; }
        label { display: block; font-size: 14px; font-weight: 600; margin: 10px 0 4px; }
        input, textarea { width: 100%; font: inherit; font-size: 16px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; }
        .hp { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
        .primary { width: 100%; border: 0; background: var(--brand); color: #fff; padding: 15px; border-radius: 12px; font-size: 17px; font-weight: 700; margin-top: 16px; }
        .primary:disabled { opacity: .6; }
        .error { color: #b91c1c; font-size: 14px; margin-top: 10px; min-height: 1em; }
        .status { display: none; text-align: center; padding: 36px 20px 120px; max-width: 520px; margin: 0 auto; }
        .status .code { font-size: 56px; font-weight: 800; color: var(--brand); margin: 6px 0; }
        .status .msg { font-size: 18px; margin: 10px 0 18px; }
        .status ul { list-style: none; padding: 0; margin: 0 auto 20px; text-align: left; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
        .status li { padding: 10px 14px; border-bottom: 1px solid var(--line); } .status li:last-child { border-bottom: 0; }
        .secondary { border: 1.5px solid var(--brand); background: #fff; color: var(--brand); padding: 12px 20px; border-radius: 12px; font-weight: 700; font-size: 16px; }
        .empty { text-align: center; color: var(--muted); padding: 40px 10px; }
        body.kiosk .item { padding: 18px; } body.kiosk .item .name { font-size: 19px; } body.kiosk .item .price { font-size: 17px; }
        body.kiosk header h1 { font-size: 24px; } body.kiosk .add { padding: 12px 24px; font-size: 18px; }
        body.kiosk .step button { width: 44px; height: 48px; font-size: 22px; } body.kiosk .step span { font-size: 18px; }
        @media (min-width: 760px) { body.kiosk main .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; } }
    </style>
</head>
<body class="{{ $mode }}">
<header>
    <div class="top">
        <div>
            <h1>{{ $restaurantName }}</h1>
            <div class="sub">{{ $mode === 'kiosk' ? 'Order here and pay at the counter' : 'Table '.$tableName.' · order from your phone' }}</div>
        </div>
        @if ($mode === 'kiosk')
            <button class="fs" id="fsBtn" type="button">Full screen</button>
        @endif
    </div>
</header>
<div id="menuView">
    <nav class="cats" id="cats"></nav>
    <main id="menu"></main>
</div>
<section class="status" id="statusView" aria-live="polite">
    <div>Your order number</div>
    <div class="code" id="stCode"></div>
    <div class="msg" id="stMsg"></div>
    <ul id="stItems"></ul>
    <button class="secondary" id="stAgain" type="button"></button>
</section>
<div class="bar" id="bar"><button type="button" id="barBtn"><span id="barCount"></span><span id="barTotal"></span></button></div>
<div class="sheet-bg" id="sheetBg"></div>
<div class="sheet" id="sheet" role="dialog" aria-modal="true" aria-labelledby="sheetTitle">
    <h3><span id="sheetTitle">Your order</span><button class="close" id="sheetClose" type="button" aria-label="Close">&times;</button></h3>
    <div id="lines"></div>
    <div class="total"><span>Total</span><span id="sheetTotal"></span></div>
    <div class="gst">{{ $pricesIncludeGst ? 'Prices include GST.' : 'GST is added on the final bill.' }}</div>
    <label for="cName">Your name{{ $mode === 'kiosk' ? '' : ' (optional)' }}</label>
    <input id="cName" maxlength="80" autocomplete="name">
    @if ($mode === 'table')
        <label for="cPhone">Phone (optional)</label>
        <input id="cPhone" maxlength="20" inputmode="tel" autocomplete="tel">
    @endif
    <label for="cNotes">Anything for the kitchen? (optional)</label>
    <textarea id="cNotes" rows="2" maxlength="255" placeholder="Less spicy, no onion…"></textarea>
    <div class="hp" aria-hidden="true"><label for="cWebsite">Website</label><input id="cWebsite" tabindex="-1" autocomplete="off"></div>
    <button class="primary" id="placeBtn" type="button">Place order</button>
    <div class="error" id="err"></div>
</div>
<script>
(function () {
    'use strict';
    var MODE = @json($mode);
    var MENU = @json($menu);
    var PLACE_URL = @json($placeUrl);
    var STATUS_URL = @json($statusUrl);
    var STORE_KEY = 'aristo-qr:' + location.pathname;
    var cart = {}; // menu item id -> qty
    var byId = {};
    var pollTimer = null, idleTimer = null, resetTimer = null;

    MENU.forEach(function (c) { c.items.forEach(function (i) { byId[i.id] = i; }); });

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function paise(s) { var p = String(s).split('.'); return parseInt(p[0], 10) * 100 + parseInt(((p[1] || '') + '00').slice(0, 2), 10); }
    function rupees(n) {
        var r = Math.floor(n / 100), d = String(n % 100).padStart(2, '0');
        var s = String(r), last3 = s.slice(-3), rest = s.slice(0, -3);
        if (rest) last3 = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + last3;
        return '\u20B9' + last3 + (d === '00' ? '' : '.' + d);
    }
    function count() { var n = 0; for (var k in cart) n += cart[k]; return n; }
    function total() { var t = 0; for (var k in cart) t += paise(byId[k].price) * cart[k]; return t; }

    function stepper(id) {
        var q = cart[id] || 0;
        if (!q) {
            var b = el('button', 'add', 'Add');
            b.type = 'button';
            b.onclick = function () { setQty(id, 1); };
            return b;
        }
        var w = el('div', 'step');
        var minus = el('button', null, '\u2212'); minus.type = 'button'; minus.setAttribute('aria-label', 'Remove one');
        var plus = el('button', null, '+'); plus.type = 'button'; plus.setAttribute('aria-label', 'Add one');
        minus.onclick = function () { setQty(id, q - 1); };
        plus.onclick = function () { setQty(id, Math.min(20, q + 1)); };
        w.appendChild(minus); w.appendChild(el('span', null, String(q))); w.appendChild(plus);
        return w;
    }

    function setQty(id, q) {
        if (q <= 0) delete cart[id]; else cart[id] = q;
        renderMenu(); renderBar();
        if (document.getElementById('sheet').style.display === 'block') renderSheet();
        touch();
    }

    function renderMenu() {
        var main = document.getElementById('menu'), nav = document.getElementById('cats');
        main.textContent = ''; nav.textContent = '';
        if (!MENU.length) { main.appendChild(el('div', 'empty', 'The menu is not ready yet. Please ask a staff member.')); return; }
        MENU.forEach(function (c) {
            var chip = el('button', null, c.name); chip.type = 'button';
            chip.onclick = function () { var t = document.getElementById('cat-' + c.id); if (t) window.scrollTo({ top: t.offsetTop - 120, behavior: 'smooth' }); };
            nav.appendChild(chip);
            var h = el('h2', null, c.name); h.id = 'cat-' + c.id; main.appendChild(h);
            var grid = el('div', 'grid');
            c.items.forEach(function (i) {
                var row = el('div', 'item' + (i.available ? '' : ' out'));
                var info = el('div', 'info');
                var name = el('div', 'name'); name.appendChild(el('span', 'dot ' + i.food_type)); name.appendChild(el('span', null, i.name));
                info.appendChild(name);
                if (i.description) info.appendChild(el('div', 'desc', i.description));
                info.appendChild(el('div', 'price', rupees(paise(i.price))));
                row.appendChild(info);
                row.appendChild(i.available ? stepper(i.id) : el('span', 'soldout', 'Sold out'));
                grid.appendChild(row);
            });
            main.appendChild(grid);
        });
    }

    function renderBar() {
        var n = count();
        document.getElementById('bar').style.display = n ? 'block' : 'none';
        document.getElementById('barCount').textContent = n + (n === 1 ? ' item · View order' : ' items · View order');
        document.getElementById('barTotal').textContent = rupees(total());
    }

    function renderSheet() {
        var box = document.getElementById('lines'); box.textContent = '';
        Object.keys(cart).forEach(function (id) {
            var i = byId[id], line = el('div', 'line');
            line.appendChild(el('div', 'n', i.name + ' \u00B7 ' + rupees(paise(i.price) * cart[id])));
            line.appendChild(stepper(Number(id)));
            box.appendChild(line);
        });
        document.getElementById('sheetTotal').textContent = rupees(total());
        if (!count()) closeSheet();
    }
    function openSheet() { renderSheet(); document.getElementById('sheet').style.display = 'block'; document.getElementById('sheetBg').style.display = 'block'; document.getElementById('err').textContent = ''; }
    function closeSheet() { document.getElementById('sheet').style.display = 'none'; document.getElementById('sheetBg').style.display = 'none'; }

    function val(id) { var e = document.getElementById(id); return e ? e.value.trim() : ''; }

    function place() {
        var err = document.getElementById('err'), btn = document.getElementById('placeBtn');
        err.textContent = '';
        if (MODE === 'kiosk' && !val('cName')) { err.textContent = 'Please enter your name so we can call you.'; return; }
        var items = Object.keys(cart).map(function (id) { return { menu_item_id: Number(id), quantity: cart[id] }; });
        var body = { items: items, customer_name: val('cName') || null, customer_phone: val('cPhone') || null, notes: val('cNotes') || null, website: val('cWebsite') || null };
        btn.disabled = true; btn.textContent = 'Sending…';
        fetch(PLACE_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body) })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
            .then(function (res) {
                btn.disabled = false; btn.textContent = 'Place order';
                if (!res.ok) {
                    err.textContent = res.status === 429 ? 'Too many tries. Please wait a minute and try again.' : (res.j && res.j.message) || 'Could not send the order. Please ask a staff member.';
                    return;
                }
                cart = {}; closeSheet(); renderMenu(); renderBar();
                try { localStorage.setItem(STORE_KEY, JSON.stringify({ token: res.j.data.token, at: Date.now() })); } catch (e) {}
                showStatus(res.j.data);
            })
            .catch(function () { btn.disabled = false; btn.textContent = 'Place order'; err.textContent = 'No internet connection. Please try again.'; });
    }

    function showStatus(d) {
        document.getElementById('menuView').style.display = 'none';
        document.getElementById('bar').style.display = 'none';
        document.getElementById('statusView').style.display = 'block';
        document.getElementById('stCode').textContent = d.queue_token ? 'Token ' + d.queue_token : d.code;
        var msg = d.message;
        if (MODE === 'kiosk' && d.status === 'pending') msg = 'Please pay at the counter. We will call ' + d.code + ' when it is ready.';
        document.getElementById('stMsg').textContent = msg;
        var ul = document.getElementById('stItems'); ul.textContent = '';
        d.items.forEach(function (i) { ul.appendChild(el('li', null, i.quantity + ' \u00D7 ' + i.name)); });
        var again = document.getElementById('stAgain');
        again.textContent = MODE === 'kiosk' ? 'Start a new order' : 'Order more';
        again.onclick = backToMenu;
        clearTimeout(pollTimer); clearTimeout(resetTimer);
        if (MODE === 'kiosk') {
            resetTimer = setTimeout(backToMenu, 20000);
        } else if (d.status === 'pending') {
            pollTimer = setTimeout(function () { poll(d.token); }, 5000);
        }
        window.scrollTo(0, 0);
    }

    function poll(token) {
        fetch(STATUS_URL.replace('__TOKEN__', encodeURIComponent(token)), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j || document.getElementById('statusView').style.display !== 'block') return;
                showStatus(j.data);
            })
            .catch(function () { pollTimer = setTimeout(function () { poll(token); }, 10000); });
    }

    function backToMenu() {
        clearTimeout(pollTimer); clearTimeout(resetTimer);
        document.getElementById('statusView').style.display = 'none';
        document.getElementById('menuView').style.display = 'block';
        if (MODE === 'kiosk') { ['cName', 'cNotes'].forEach(function (id) { var e = document.getElementById(id); if (e) e.value = ''; }); cart = {}; renderMenu(); }
        renderBar(); window.scrollTo(0, 0);
    }

    // Kiosk: clear a forgotten basket after 2 minutes without a tap.
    function touch() {
        if (MODE !== 'kiosk') return;
        clearTimeout(idleTimer);
        idleTimer = setTimeout(function () { if (count()) { cart = {}; closeSheet(); renderMenu(); renderBar(); } }, 120000);
    }

    document.getElementById('barBtn').onclick = openSheet;
    document.getElementById('sheetClose').onclick = closeSheet;
    document.getElementById('sheetBg').onclick = closeSheet;
    document.getElementById('placeBtn').onclick = place;
    var fs = document.getElementById('fsBtn');
    if (fs) fs.onclick = function () { var d = document.documentElement; if (d.requestFullscreen) d.requestFullscreen(); };
    document.addEventListener('pointerdown', touch);

    renderMenu(); renderBar();

    // Table: after a reload, show the order placed in the last 2 hours.
    if (MODE === 'table') {
        try {
            var last = JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
            if (last && last.token && Date.now() - last.at < 7200000) poll(last.token);
        } catch (e) {}
    }
})();
</script>
</body>
</html>
