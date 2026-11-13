/**
 * Graphiques de la page compte : évolution du solde (courbe + aire, réticule
 * et infobulle) et dépenses par catégorie (barres horizontales triées).
 * Données fournies par le serveur dans data-charts (90 derniers jours).
 */
(function () {
    var root = document.querySelector('.acct-charts');
    if (!root) return;

    var data = JSON.parse(root.dataset.charts);
    var cur = root.dataset.currency;
    var nf = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var nfShort = new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 });
    var df = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
    var dfLong = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
    var SVGNS = 'http://www.w3.org/2000/svg';
    var $ = function (role) { return root.querySelector('[data-role="' + role + '"]'); };
    var el = function (name, attrs) {
        var n = document.createElementNS(SVGNS, name);
        for (var k in attrs) n.setAttribute(k, attrs[k]);
        return n;
    };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
    var parse = function (d) { var p = d.split('-'); return new Date(+p[0], p[1] - 1, +p[2]); };

    function niceTicks(min, max, count) {
        if (min === max) { min -= 1; max += 1; }
        var step = Math.pow(10, Math.floor(Math.log10((max - min) / count)));
        var err = (max - min) / count / step;
        step *= err >= 7.5 ? 10 : err >= 3.5 ? 5 : err >= 1.5 ? 2 : 1;
        var ticks = [];
        for (var v = Math.floor(min / step) * step; v <= max + step * 0.5; v += step) ticks.push(+v.toFixed(10));
        return ticks;
    }

    function drawBalance(points) {
        var host = $('balance-plot');
        host.innerHTML = '';
        var W = host.clientWidth || 600, H = 220, padL = 52, padR = 12, padT = 12, padB = 26;
        var vals = points.map(function (p) { return p.b; });
        var ticks = niceTicks(Math.min.apply(null, vals.concat([0])), Math.max.apply(null, vals), 4);
        var yMin = ticks[0], yMax = ticks[ticks.length - 1];
        var x = function (i) { return padL + (i / Math.max(1, points.length - 1)) * (W - padL - padR); };
        var y = function (v) { return padT + (1 - (v - yMin) / (yMax - yMin)) * (H - padT - padB); };

        var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', height: H, role: 'img',
            'aria-label': 'Solde de ' + nf.format(vals[0]) + ' à ' + nf.format(vals[vals.length - 1]) + ' ' + cur + ' sur ' + points.length + ' jours' });

        ticks.forEach(function (t) {
            svg.appendChild(el('line', { x1: padL, x2: W - padR, y1: y(t), y2: y(t), class: t === 0 ? 'chart__zero' : 'chart__grid' }));
            var lab = el('text', { x: padL - 8, y: y(t) + 4, class: 'chart__axis', 'text-anchor': 'end' });
            lab.textContent = nfShort.format(t);
            svg.appendChild(lab);
        });
        var every = Math.ceil(points.length / (W < 480 ? 3 : 5));
        points.forEach(function (p, i) {
            if (i % every !== 0 && i !== points.length - 1) return;
            var lab = el('text', { x: x(i), y: H - 6, class: 'chart__axis', 'text-anchor': i === 0 ? 'start' : i === points.length - 1 ? 'end' : 'middle' });
            lab.textContent = df.format(parse(p.d));
            svg.appendChild(lab);
        });

        var line = points.map(function (p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(p.b).toFixed(1); }).join(' ');
        var base = y(Math.max(yMin, Math.min(0, yMax)));
        svg.appendChild(el('path', { d: line + ' L' + x(points.length - 1) + ' ' + base + ' L' + x(0) + ' ' + base + ' Z', class: 'chart__area' }));
        svg.appendChild(el('path', { d: line, class: 'chart__line' }));

        // Couche de survol : réticule + point + infobulle
        var cross = el('line', { y1: padT, y2: H - padB, class: 'chart__cross', visibility: 'hidden' });
        var dot = el('circle', { r: 5, class: 'chart__dot', visibility: 'hidden' });
        svg.appendChild(cross); svg.appendChild(dot);
        var hit = el('rect', { x: padL, y: 0, width: W - padL - padR, height: H, fill: 'transparent', tabindex: 0,
            'aria-label': 'Parcourir les valeurs du solde avec les flèches' });
        svg.appendChild(hit);
        host.appendChild(svg);

        var tip = document.createElement('div');
        tip.className = 'chart__tip';
        tip.hidden = true;
        host.appendChild(tip);
        var idx = points.length - 1;

        function show(i) {
            idx = Math.max(0, Math.min(points.length - 1, i));
            var p = points[idx], cx = x(idx), cy = y(p.b);
            cross.setAttribute('x1', cx); cross.setAttribute('x2', cx); cross.setAttribute('visibility', 'visible');
            dot.setAttribute('cx', cx); dot.setAttribute('cy', cy); dot.setAttribute('visibility', 'visible');
            tip.innerHTML = '<span>' + esc(dfLong.format(parse(p.d))) + '</span><strong>' + nf.format(p.b) + ' ' + esc(cur) + '</strong>';
            tip.hidden = false;
            var scale = host.clientWidth / W;
            var left = cx * scale + 12;
            if (left + tip.offsetWidth > host.clientWidth) left = cx * scale - tip.offsetWidth - 12;
            tip.style.left = left + 'px';
            tip.style.top = Math.max(0, cy * scale - 20) + 'px';
        }
        function hide() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); tip.hidden = true; }
        hit.addEventListener('pointermove', function (e) {
            var r = svg.getBoundingClientRect();
            var px = (e.clientX - r.left) * (W / r.width);
            show(Math.round((px - padL) / (W - padL - padR) * (points.length - 1)));
        });
        hit.addEventListener('pointerleave', hide);
        hit.addEventListener('focus', function () { show(idx); });
        hit.addEventListener('blur', hide);
        hit.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { show(idx - 1); e.preventDefault(); }
            if (e.key === 'ArrowRight') { show(idx + 1); e.preventDefault(); }
        });

        var delta = vals[vals.length - 1] - vals[0];
        $('balance-delta').textContent = (delta >= 0 ? '+' : '−') + nf.format(Math.abs(delta)) + ' ' + cur;
        $('balance-delta').className = 'chart__sub ' + (delta >= 0 ? 'text-success' : 'text-danger');
        $('balance-rows').innerHTML = points.slice().reverse().map(function (p) {
            return '<tr><td>' + esc(dfLong.format(parse(p.d))) + '</td><td class="amount">' + nf.format(p.b) + '</td></tr>';
        }).join('');
    }

    function drawExpenses(since) {
        var totals = {};
        data.expenses.forEach(function (r) { if (r.d >= since) totals[r.category] = (totals[r.category] || 0) + r.total; });
        var rows = Object.keys(totals).map(function (k) { return { c: k, v: totals[k] }; }).sort(function (a, b) { return b.v - a.v; });
        // Au-delà de 6 catégories : regroupement dans « Autres »
        if (rows.length > 7) {
            var rest = rows.slice(6).reduce(function (s, r) { return s + r.v; }, 0);
            rows = rows.slice(0, 6).concat([{ c: 'Autres', v: rest }]);
        }
        var sum = rows.reduce(function (s, r) { return s + r.v; }, 0);
        var max = rows.length ? rows[0].v : 1;
        $('expense-empty').hidden = rows.length > 0;
        $('expense-total').textContent = rows.length ? nf.format(sum) + ' ' + cur : '';
        $('expense-bars').innerHTML = rows.map(function (r) {
            var pct = Math.round(r.v / sum * 100);
            return '<li class="bars__row" title="' + esc(r.c) + ' : ' + nf.format(r.v) + ' ' + esc(cur) + ' (' + pct + ' %)">' +
                '<span class="bars__label">' + esc(r.c) + '</span>' +
                '<span class="bars__track"><span class="bars__fill" style="width:' + Math.max(1.5, r.v / max * 100).toFixed(1) + '%"></span></span>' +
                '<span class="bars__value">' + nf.format(r.v) + '<small>' + pct + ' %</small></span></li>';
        }).join('');
    }

    function render(period) {
        var pts = data.balance.slice(-period);
        drawBalance(pts);
        drawExpenses(pts[0].d);
        root.querySelectorAll('[data-period]').forEach(function (b) {
            b.setAttribute('aria-pressed', String(+b.dataset.period === period));
        });
        root.dataset.period = period;
    }

    root.querySelectorAll('[data-period]').forEach(function (b) {
        b.addEventListener('click', function () { render(+b.dataset.period); });
    });
    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { render(+root.dataset.period || 30); }, 150); });
    render(30);
})();
