/** Pagina „Abonamentele mele” din contul de client. */
(function () {
    'use strict';

    var list = document.getElementById('passes-list');
    if (!list) return;

    if (typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) {
        window.location.href = '/autentificare?redirect=' + encodeURIComponent('/cont/abonamente');
        return;
    }

    var ICONS = {
        qr: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v7h-4M14 21h.01"/>',
        ticket: '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/>',
        cal: '<path d="M8 3v3M16 3v3M4 9h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/>',
        hourglass: '<path d="M6 3h12M6 21h12M7 3c0 5 10 5 10 9s-10 4-10 9M17 3c0 5-10 5-10 9s10 4 10 9"/>',
        users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M18 20a6 6 0 00-2.5-4.9"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        ban: '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        seat: '<path d="M6 11V6a2 2 0 012-2h8a2 2 0 012 2v5M4 11h16v5H4zM6 16v4M18 16v4"/>',
        check: '<path d="M5 12l5 5L20 7"/>',
        x: '<path d="M6 6l12 12M18 6L6 18"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'
    };
    var MONTHS = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    var MONTHS_LONG = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
    var DAYS = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];

    var S = { data: null, passId: null, city: 'Toate', confirm: null, message: '' };

    function ic(name, style) {
        return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"' + (style ? ' style="' + style + '"' : '') + '>' + ICONS[name] + '</svg>';
    }
    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function parts(iso) {
        var p = String(iso || '').split('-');
        return p.length === 3 ? { y: +p[0], m: +p[1] - 1, d: +p[2] } : null;
    }
    function dateBox(iso) {
        var p = parts(iso);
        return '<div class="ab-date"><b class="num">' + (p ? String(p.d).padStart(2, '0') : '–') + '</b><small>' + (p ? MONTHS[p.m] : '') + '</small></div>';
    }
    function when(e) {
        var p = parts(e.date);
        var day = p ? DAYS[new Date(p.y, p.m, p.d).getDay()] : '';
        var place = [e.venue, e.city].filter(Boolean).join(', ');
        return [day + (e.time ? ', ' + String(e.time).slice(0, 5) : ''), place].filter(Boolean).join(' · ');
    }
    function fmtDate(iso) {
        var p = parts(iso);
        return p ? String(p.d).padStart(2, '0') + '.' + String(p.m + 1).padStart(2, '0') + '.' + p.y : '';
    }
    function cancelUntil(iso) {
        if (!iso) return '';
        var d = new Date(iso);
        return DAYS[d.getDay()].toLowerCase() + ', ' + d.getDate() + ' ' + MONTHS[d.getMonth()] + ', ' +
            String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    function daysLeft(iso) {
        var p = parts(iso);
        if (!p) return 0;
        return Math.max(0, Math.ceil((new Date(p.y, p.m, p.d, 23, 59) - new Date()) / 864e5));
    }
    // QR drawn in the page by AmbiletQR (utils.js); the pass code never goes to a third party
    function qrAttrs(code) {
        return typeof AmbiletQR !== 'undefined' ? AmbiletQR.attrs(code) : 'alt="' + esc(code) + '"';
    }

    function request(action, method) {
        return fetch('/api/proxy.php?action=' + action, {
            method: method || 'GET',
            headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + AmbiletAuth.getToken() },
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        });
    }

    // ---------------------------------------------------------------- randare

    function reservationRow(r, k) {
        var e = r.event || {};
        var state = r.cancelled ? 'cancelled' : (r.past ? 'past' : 'active');
        var right;
        if (state === 'active') {
            right = S.confirm === r.id
                ? '<div class="ab-confirm"><span>Intrările se întorc în abonament.</span><button type="button" class="ab-btn sm" data-act="keep">Păstrez</button>' +
                  '<button type="button" class="ab-btn sm primary" data-cancel="' + Number(r.id) + '">Anulează rezervarea</button></div>'
                : '<div class="ab-confirm"><a class="ab-btn sm" href="/cont/bilete">' + ic('qr') + 'Biletele</a>' +
                  (r.can_cancel ? '<button type="button" class="ab-btn sm ghost" data-act="ask" data-id="' + Number(r.id) + '">Anulează</button>' : '') + '</div>';
        } else if (state === 'past') {
            right = r.checked_in ? '<span class="ab-chip ok">' + ic('check', 'width:14px;height:14px') + 'Ai participat</span>' : '<span class="ab-chip">Încheiat</span>';
        } else {
            right = '<span class="ab-chip">Anulată · intrări întoarse</span>';
        }

        return '<div class="ab-res ' + state + '">' + dateBox(e.date) +
            '<div style="min-width:0"><h3>' + esc(e.title || 'Spectacol') + '</h3>' +
            '<p class="s">' + esc(when(e)) + '</p>' +
            '<p class="s">' + Number(r.quantity) + (r.quantity === 1 ? ' intrare' : ' intrări') + (r.seats && r.seats.length ? ' · ' + esc(r.seats.join(', ')) : '') + '</p>' +
            (state === 'active' && e.postponed
                ? '<p class="s" style="color:#B45309">Spectacol amânat' + (e.new_date_known ? ' pe noua dată' : ', noua dată urmează să fie anunțată') + '. Poți anula oricând.</p>'
                : (state === 'active' && r.can_cancel && r.cancel_until ? '<p class="s" style="color:#B45309">Poți anula până ' + esc(cancelUntil(r.cancel_until)) + '</p>' : '')) +
            (state === 'active' && !r.can_cancel ? '<p class="s">Nu se mai poate anula.</p>' : '') +
            '</div>' + right + '</div>';
    }

    function showsSection(pass) {
        var cities = ['Toate'];
        pass.events.forEach(function (e) { if (e.city && cities.indexOf(e.city) === -1) cities.push(e.city); });
        if (cities.indexOf(S.city) === -1) S.city = 'Toate';
        var shows = pass.events.filter(function (e) { return S.city === 'Toate' || e.city === S.city; });
        var lastMonth = '';

        var rows = shows.map(function (e) {
            var p = parts(e.date);
            var month = p ? MONTHS_LONG[p.m] + ' ' + p.y : '';
            var head = '';
            if (month !== lastMonth) { lastMonth = month; head = '<div class="ab-month">' + esc(month) + '</div>'; }
            var right = e.state === 'booked'
                ? '<span class="ab-chip ok">' + ic('check', 'width:14px;height:14px') + 'Rezervat</span>'
                : e.state === 'open'
                    ? '<a class="ab-btn sm primary" href="' + esc(e.url || '/bilete/' + encodeURIComponent(e.slug)) + '">Rezervă</a>'
                    : '<span class="ab-chip">Indisponibil</span>';

            return head + '<div class="ab-show">' + dateBox(e.date) +
                '<div style="min-width:0"><h3>' + esc(e.title) + '</h3><p class="s">' + esc(when(e)) +
                (e.state === 'blocked' && e.reason ? ' · ' + esc(e.reason) : '') + '</p></div>' + right + '</div>';
        }).join('');

        return '<section class="ab-card" aria-labelledby="shows-title">' +
            '<div class="ab-title" style="padding:16px 16px 10px"><h2 id="shows-title">Unde îl poți folosi</h2>' +
            (cities.length > 2 ? '<div class="ab-filters" role="group" aria-label="Filtrează după oraș">' + cities.map(function (c) {
                return '<button type="button" aria-pressed="' + (S.city === c) + '" data-city="' + esc(c) + '">' + esc(c) + '</button>';
            }).join('') + '</div>' : '') + '</div>' +
            (rows || '<p class="ab-loading" style="padding:0 16px 16px">Momentan nu sunt spectacole programate.</p>') +
            '</section>';
    }

    function render() {
        var data = S.data;
        if (!data.passes.length) {
            list.innerHTML = '<div class="ab-card ab-empty"><div class="ico">' + ic('ticket') + '</div>' +
                '<b>Nu ai niciun abonament</b><p style="color:#64748B">Cu un abonament îți rezervi locuri la mai multe spectacole, fără să plătești de fiecare dată.</p>' +
                '<a class="ab-btn primary" href="/abonamente">Vezi abonamentele</a></div>';
            return;
        }
        var pass = data.passes.filter(function (p) { return p.id === S.passId; })[0] || data.passes[0];
        S.passId = pass.id;

        var left = Number(pass.entries_remaining);
        var total = Number(pass.entries_total) || 1;
        var circ = 2 * Math.PI * 56;
        var reservations = pass.reservations.filter(function (r) { return r.event; });
        var activeCount = reservations.filter(function (r) { return !r.cancelled && !r.past; }).length;
        var maxActive = Number(pass.max_active) || 0;
        var days = daysLeft(pass.valid_until);

        var html = '';
        if (S.message) html += '<p class="ab-note" role="status" style="border-style:solid;color:#047857">' + esc(S.message) + '</p>';

        if (data.passes.length > 1) {
            html += '<div class="ab-switch" role="group" aria-label="Alege abonamentul">' + data.passes.map(function (p) {
                return '<button type="button" aria-pressed="' + (p.id === pass.id) + '" data-pass="' + Number(p.id) + '"><b>' + esc(p.name) + ' · ' + esc(p.category) +
                    '</b><small class="num">' + Number(p.entries_remaining) + ' din ' + Number(p.entries_total) + ' intrări</small></button>';
            }).join('') + '</div>';
        }

        html += '<div class="ab-hero">' +
            '<div class="ab-pcard"><div style="position:relative;z-index:1">' +
            '<div class="org">' + esc(pass.organizer || '') + (pass.test ? '<span class="tag">probă</span>' : '') + '</div>' +
            '<h2>' + esc(pass.name) + '</h2><span class="cat">' + esc(pass.category) + '</span></div>' +
            '<div class="bottom"><div><div class="code">' + esc(pass.code) + '</div><div class="valid">Valabil până la ' + esc(fmtDate(pass.valid_until)) + '</div></div>' +
            '<button type="button" class="show" data-act="qr">' + ic('qr') + 'Codul la intrare</button></div></div>' +

            '<div class="ab-card ab-gauge"><div class="ab-ring" role="img" aria-label="' + left + ' din ' + total + ' intrări rămase">' +
            '<svg viewBox="0 0 132 132"><circle cx="66" cy="66" r="56" stroke="#F1F5F9" stroke-width="12" fill="none"/>' +
            '<circle cx="66" cy="66" r="56" stroke="' + (left ? '#A51C30' : '#CBD5E1') + '" stroke-width="12" fill="none" stroke-linecap="round" stroke-dasharray="' + circ +
            '" stroke-dashoffset="' + (circ * (1 - left / total)) + '"/></svg>' +
            '<div class="c"><div><b class="num">' + left + '</b><small class="num">din ' + total + ' intrări</small></div></div></div>' +
            '<div class="ab-facts">' +
            '<div class="ab-fact">' + ic('ticket') + '<div><b class="num">' + (total - left) + ' folosite sau rezervate</b><div class="k">Fiecare persoană la un spectacol consumă o intrare.</div></div></div>' +
            (maxActive ? '<div class="ab-fact">' + ic('cal') + '<div><b class="num">' + Number(pass.active_events) + ' din ' + maxActive + ' spectacole rezervate în avans</b>' +
                '<div class="ab-meter"><i style="width:' + Math.min(100, Number(pass.active_events) / maxActive * 100) + '%"></i></div></div></div>' : '') +
            '<div class="ab-fact">' + ic('hourglass') + '<div><b class="num">Încă ' + days + (days === 1 ? ' zi' : ' de zile') + '</b><div class="k">Intrările nefolosite până la ' +
            esc(fmtDate(pass.valid_until)) + ' se pierd.</div></div></div>' +
            '</div></div></div>';

        if (!data.open) {
            html += '<p class="ab-note">Rezervările din abonament se deschid în curând. Te anunțăm pe email.</p>';
        }

        if (reservations.length) {
            html += '<section class="ab-card" aria-labelledby="res-title"><div class="ab-title" style="padding:16px 16px 4px"><h2 id="res-title">Rezervările tale</h2>' +
                '<span class="hint num">' + activeCount + (activeCount === 1 ? ' activă' : ' active') + '</span></div>' +
                reservations.map(reservationRow).join('') + '</section>';
        }

        if (data.open && left > 0) {
            html += showsSection(pass);
        } else if (left === 0) {
            html += '<div class="ab-card ab-empty"><div class="ico">' + ic('check') + '</div><b>Ai folosit toate intrările acestui abonament</b>' +
                '<a class="ab-btn primary" href="/abonamente">Vezi abonamentele în vânzare</a></div>';
        }

        html += '<section class="ab-card ab-rules" aria-label="Regulile abonamentului">' +
            '<div class="ab-rule">' + ic('users') + '<div><b>Până la ' + Number(pass.max_per_event) + ' intrări pe spectacol</b><p>Pentru tine și cei care vin cu tine.</p></div></div>' +
            '<div class="ab-rule">' + ic('clock') + '<div><b>Anulezi cu ' + Number(pass.cancel_hours || 24) + ' de ore înainte</b><p>Intrările se întorc în abonament.</p></div></div>' +
            '<div class="ab-rule">' + ic('ban') + '<div><b>Neprezentat = intrare folosită</b><p>Dacă nu vii și nu anulezi, intrarea se pierde.</p></div></div>' +
            '<div class="ab-rule">' + ic('seat') + '<div><b>Locuri din ' + esc(pass.category) + '</b><p>Le alegi pe hartă când rezervi.</p></div></div>' +
            '</section>';

        list.innerHTML = html;
    }

    function showQr() {
        var pass = S.data.passes.filter(function (p) { return p.id === S.passId; })[0];
        if (!pass) return;
        var el = document.createElement('div');
        el.className = 'ab-entry';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'Codul abonamentului');
        el.innerHTML = '<button type="button" class="close" aria-label="Închide">' + ic('x') + '</button>' +
            '<h3>Abonamentul tău</h3><p class="s">' + esc(pass.name) + ' · ' + esc(pass.category) + ' · ' + Number(pass.entries_remaining) + ' intrări rămase</p>' +
            '<div class="big"><img ' + qrAttrs(pass.code) + ' alt="Cod QR ' + esc(pass.code) + '"></div>' +
            '<p class="s" style="font-family:ui-monospace,Menlo,Consolas,monospace">' + esc(pass.code) + '</p>' +
            '<p class="tip">' + ic('sun', 'width:14px;height:14px;vertical-align:-2px') + ' La spectacolele unde organizatorul permite intrarea fără rezervare, arăți acest cod la intrare.</p>';
        function close() { el.remove(); document.removeEventListener('keydown', onKey); }
        function onKey(e) { if (e.key === 'Escape') close(); }
        el.addEventListener('click', function (e) { if (e.target.closest('.close')) close(); });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(el);
        el.querySelector('.close').focus();
    }

    function load() {
        return request('passes.my').then(function (res) {
            if (!res.ok) throw new Error('load');
            S.data = { open: !!res.data.data.open, passes: res.data.data.passes || [] };
            render();
        });
    }

    list.addEventListener('click', function (e) {
        var t = e.target.closest('button');
        if (!t) return;
        if (t.dataset.pass) { S.passId = Number(t.dataset.pass); S.confirm = null; S.message = ''; render(); return; }
        if (t.dataset.city) { S.city = t.dataset.city; render(); return; }
        if (t.dataset.act === 'qr') { showQr(); return; }
        if (t.dataset.act === 'ask') { S.confirm = Number(t.dataset.id); render(); return; }
        if (t.dataset.act === 'keep') { S.confirm = null; render(); return; }
        if (t.dataset.cancel) {
            t.disabled = true;
            t.textContent = 'Se anulează...';
            request('passes.cancel&id=' + encodeURIComponent(t.dataset.cancel), 'POST').then(function (res) {
                S.confirm = null;
                S.message = res.ok ? 'Rezervarea a fost anulată. Intrările s-au întors în abonament.' : ((res.data && res.data.message) || 'Rezervarea nu a putut fi anulată.');
                return load();
            }).catch(function () {
                S.confirm = null;
                S.message = 'Conexiune întreruptă. Reîncarcă pagina ca să vezi starea rezervării.';
                render();
            });
        }
    });

    load().catch(function () {
        list.innerHTML = '<div class="ab-card ab-empty"><b>Abonamentele nu s-au putut încărca</b><p style="color:#64748B">Verifică conexiunea și reîncarcă pagina.</p>' +
            '<button type="button" class="ab-btn" onclick="location.reload()">Reîncarcă</button></div>';
    });
})();
