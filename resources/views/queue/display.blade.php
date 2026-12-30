<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $restaurantName }} · Token queue</title>
    <style>
        :root { --brand: #EA8B0F; --ready: #16a34a; --ink: #0f172a; --muted: #94a3b8; }
        * { box-sizing: border-box; }
        html, body { height: 100%; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #fff; display: flex; flex-direction: column; overflow: hidden; }
        header { display: flex; justify-content: space-between; align-items: center; padding: 1.2vh 2.5vw; background: var(--brand); }
        header h1 { margin: 0; font-size: clamp(20px, 3.2vh, 44px); }
        header .right { display: flex; align-items: center; gap: 1vw; font-size: clamp(16px, 2.6vh, 36px); font-weight: 600; }
        header button { font: inherit; font-size: clamp(12px, 1.6vh, 18px); background: rgba(255,255,255,.2); color: #fff; border: 0; border-radius: 8px; padding: .4em .8em; cursor: pointer; }
        main { flex: 1; display: grid; grid-template-columns: 1fr 1.25fr; gap: 1.5vw; padding: 2vh 2vw; min-height: 0; }
        section { background: #1e293b; border-radius: 18px; padding: 1.5vh 1.5vw; display: flex; flex-direction: column; min-height: 0; }
        section h2 { margin: 0 0 1.5vh; font-size: clamp(22px, 4vh, 56px); text-align: center; letter-spacing: .04em; }
        section.prep h2 { color: #fbbf24; } section.ready h2 { color: #4ade80; }
        .grid { flex: 1; display: grid; grid-template-columns: repeat(auto-fill, minmax(clamp(90px, 12vw, 220px), 1fr)); grid-auto-rows: min-content; gap: 1.2vh 1vw; align-content: start; overflow: hidden; }
        .tok { text-align: center; font-weight: 800; border-radius: 14px; padding: 1vh 0; font-variant-numeric: tabular-nums; }
        .prep .tok { font-size: clamp(32px, 7vh, 110px); background: #334155; color: #fde68a; }
        .ready .tok { font-size: clamp(40px, 9.5vh, 150px); background: var(--ready); color: #fff; }
        .ready .tok.new { animation: flash 1s ease-in-out 6; }
        @keyframes flash { 50% { background: #fff; color: var(--ready); } }
        .empty { color: var(--muted); text-align: center; font-size: clamp(16px, 2.6vh, 32px); margin-top: 4vh; }
        footer { text-align: center; color: var(--muted); font-size: clamp(12px, 1.8vh, 22px); padding: 0 0 1.2vh; }
        .offline { color: #fca5a5; }
    </style>
</head>
<body>
<header>
    <h1>{{ $restaurantName }}</h1>
    <div class="right">
        <span id="clock"></span>
        <button type="button" id="sound">Sound on</button>
        <button type="button" id="fs">Full screen</button>
    </div>
</header>
<main>
    <section class="prep"><h2>PREPARING</h2><div class="grid" id="preparing"></div></section>
    <section class="ready"><h2>READY · PLEASE COLLECT</h2><div class="grid" id="ready"></div></section>
</main>
<footer id="foot">Please collect your order when your token number shows under Ready.</footer>
<script>
(function () {
    var dataUrl = @json($dataUrl);
    var board = @json($board);
    var seenReady = null;
    var audio = null;
    var failures = 0;

    function render(list, el, isReady, fresh) {
        el.textContent = '';
        if (!list.length) {
            var e = document.createElement('div');
            e.className = 'empty';
            e.textContent = isReady ? 'No orders ready yet' : 'No orders in the kitchen';
            el.appendChild(e);
            return;
        }
        list.forEach(function (n) {
            var d = document.createElement('div');
            d.className = 'tok' + (isReady && fresh.indexOf(n) !== -1 ? ' new' : '');
            d.textContent = String(n);
            el.appendChild(d);
        });
    }

    function chime() {
        if (!audio) return;
        try {
            [0, 0.25].forEach(function (offset, i) {
                var o = audio.createOscillator(), g = audio.createGain();
                o.frequency.value = i ? 1046 : 784;
                g.gain.setValueAtTime(0.0001, audio.currentTime + offset);
                g.gain.exponentialRampToValueAtTime(0.4, audio.currentTime + offset + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + offset + 0.6);
                o.connect(g); g.connect(audio.destination);
                o.start(audio.currentTime + offset); o.stop(audio.currentTime + offset + 0.65);
            });
        } catch (e) {}
    }

    function show(b) {
        var fresh = seenReady === null ? [] : b.ready.filter(function (n) { return seenReady.indexOf(n) === -1; });
        render(b.preparing, document.getElementById('preparing'), false, fresh);
        render(b.ready, document.getElementById('ready'), true, fresh);
        if (fresh.length) chime();
        seenReady = b.ready.slice();
    }

    function poll() {
        fetch(dataUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) {
                if (r.status === 404) { location.reload(); throw new Error('gone'); }
                if (!r.ok) throw new Error('http');
                return r.json();
            })
            .then(function (j) { failures = 0; document.getElementById('foot').className = ''; show(j.data); })
            .catch(function () {
                failures++;
                if (failures >= 3) {
                    var f = document.getElementById('foot');
                    f.className = 'offline';
                    f.textContent = 'Connection lost. Trying again…';
                }
            });
    }

    function tick() {
        var d = new Date();
        document.getElementById('clock').textContent = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    document.getElementById('sound').addEventListener('click', function () {
        if (!audio) {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (Ctx) { audio = new Ctx(); chime(); }
            this.textContent = 'Sound is on';
        }
    });
    document.getElementById('fs').addEventListener('click', function () {
        if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen();
    });

    show(board);
    tick();
    setInterval(tick, 15000);
    setInterval(poll, 5000);
})();
</script>
</body>
</html>
