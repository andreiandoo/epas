/** Pagina „Carduri cadou” din contul de client. */
(function () {
    'use strict';

    var list = document.getElementById('gc-list');
    var note = document.getElementById('gc-msg');
    if (!list) return;

    if (typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) {
        window.location.href = '/autentificare?redirect=' + encodeURIComponent('/cont/carduri-cadou');
        return;
    }

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function lei(n) { return Number(n || 0).toLocaleString('ro-RO', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' lei'; }
    function day(iso) {
        var d = new Date(iso);
        return isNaN(d) ? '' : d.toLocaleDateString('ro-RO', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }
    function when(iso) {
        var d = new Date(iso);
        return isNaN(d) ? '' : d.toLocaleString('ro-RO', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    }
    function request(action, method) {
        return fetch('/api/proxy.php?action=' + action, {
            method: method || 'GET',
            headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + AmbiletAuth.getToken() },
            credentials: 'same-origin'
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); });
    }
    function say(text, ok) {
        note.hidden = !text;
        note.textContent = text || '';
        note.style.color = ok ? '#047857' : '';
        note.style.borderStyle = 'solid';
    }

    // același prag ca pe /card-cadou și în core: designul vine din suma inițială
    var TIERS = [['bilet', 25], ['scena', 100], ['concert', 250], ['premiera', 500], ['gala', 1000]];
    function cardArt(amount) {
        var tier = 'bilet';
        TIERS.forEach(function (t) { if (amount >= t[1]) tier = t[0]; });
        var tpl = document.querySelector('template[data-gc-tier="' + tier + '"]');
        if (!tpl) return '';
        var el = tpl.content.firstElementChild.cloneNode(true);
        var txt = String(Math.round(amount)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        var amt = el.querySelector('.gcd__amt');
        if (amt) amt.textContent = txt + ' LEI';
        el.setAttribute('aria-label', 'Card cadou AmBilet de ' + txt + ' lei');
        return el.outerHTML;
    }

    function received(c) {
        var pct = c.amount > 0 ? Math.max(0, Math.min(100, c.balance / c.amount * 100)) : 0;
        var state = c.status === 'expired' ? 'Expirat' : (c.status === 'used' ? 'Folosit integral' : (c.status === 'cancelled' || c.status === 'revoked' ? 'Anulat' : 'Activ'));
        var usable = c.is_usable && Number(c.balance) > 0;
        return '<section class="ab-hero">' +
            '<div class="gc-acc' + (usable ? '' : ' gc-acc--off') + '">' +
            '<div class="gc-acc__from">Card cadou' + (c.purchaser_name ? ' de la ' + esc(c.purchaser_name) : '') + ' <span class="ab-chip' + (usable ? ' ok' : '') + '">' + esc(state) + '</span></div>' +
            cardArt(Number(c.amount)) +
            '<div class="gc-acc__meta"><div><div class="gc-acc__code">' + esc(c.code) + '</div><div class="gc-acc__valid">PIN <b>' + esc(c.pin || '') + '</b> · valabil până la ' + esc(day(c.expires_at)) + '</div></div>' +
            '<button type="button" class="ab-btn sm ghost" data-copy="' + esc(c.code) + '">Copiază codul</button></div></div>' +
            '<div class="ab-card" style="padding:20px;display:grid;gap:12px;align-content:center">' +
            '<div><b class="num">' + esc(lei(c.balance)) + '</b> rămași din ' + esc(lei(c.amount)) + '</div>' +
            '<div class="ab-meter"><i style="width:' + pct + '%"></i></div>' +
            (c.personal_message ? '<p style="font-style:italic;color:#334155">„' + esc(c.personal_message) + '”</p>' : '') +
            (usable
                ? '<p style="color:#64748B;font-size:14px">La plată, scrii codul și PIN-ul la „Ai un card cadou?”. Ce nu folosești rămâne pe card.</p><a class="ab-btn primary" href="/evenimente">Alege un eveniment</a>'
                : '<p style="color:#64748B;font-size:14px">Cardul nu mai poate fi folosit.</p>') +
            '</div></section>';
    }

    function gifted(c) {
        var status;
        if (c.status === 'cancelled' || c.status === 'revoked') status = '<span class="ab-chip">Anulat</span>';
        else if (c.send_at && new Date(c.send_at) > new Date()) status = '<span class="ab-chip warn">Pleacă pe ' + esc(when(c.send_at)) + '</span>';
        else if (c.reveal_path) status = '<span class="ab-chip ok">Prin link</span>';
        else if (c.is_delivered) status = '<span class="ab-chip ok">Trimis</span>';
        else status = '<span class="ab-chip warn">Se trimite</span>';
        var used = Number(c.amount) - Number(c.balance);
        var canResend = !!c.recipient_email && (c.status === 'active' || c.status === 'used') && !(c.send_at && new Date(c.send_at) > new Date());
        var link = c.reveal_path ? location.origin + c.reveal_path : '';

        return '<div class="ab-res">' +
            '<div class="ab-date"><b class="num" style="font-size:15px">' + esc(Math.round(c.amount)) + '</b><small>lei</small></div>' +
            '<div style="min-width:0"><h3>Pentru ' + esc(c.recipient_name || c.recipient_email || 'cineva drag') + '</h3>' +
            '<p class="s">' + (c.recipient_email ? esc(c.recipient_email) + ' · ' : '') + 'cod ' + esc(c.code) + '</p>' +
            '<p class="s">' + (used > 0 ? 'Folosit ' + esc(lei(used)) + ' · ' : '') + 'valabil până la ' + esc(day(c.expires_at)) + '</p></div>' +
            '<div class="ab-confirm">' + status + (canResend ? '<button type="button" class="ab-btn sm ghost" data-resend="' + Number(c.id) + '">Retrimite</button>' : '') +
            (link ? '<button type="button" class="ab-btn sm ghost" data-copy="' + esc(link) + '" data-copy-label="Copiază linkul">Copiază linkul</button>' +
                '<a class="ab-btn sm ghost" href="https://wa.me/?text=' + encodeURIComponent('Ți-am pregătit un cadou: ' + link) + '" target="_blank" rel="noopener">WhatsApp</a>' : '') + '</div>' +
            '</div>';
    }

    function render(cards) {
        var mine = cards.filter(function (c) { return c.type === 'received'; });
        var given = cards.filter(function (c) { return c.type === 'purchased'; });
        if (!cards.length) {
            list.innerHTML = '<div class="ab-card ab-empty"><div class="ico"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12v8H4v-8M2 7h20v5H2zM12 22V7M12 7a3 3 0 10-3-3c0 2 3 3 3 3zm0 0a3 3 0 113-3c0 2-3 3-3 3z"/></svg></div>' +
                '<b>Nu ai încă niciun card cadou</b><p style="color:#64748B">Un card cadou e biletul perfect atunci când nu știi ce spectacol să alegi.</p>' +
                '<a class="ab-btn primary" href="/card-cadou">Cumpără un card cadou</a></div>';
            return;
        }
        var html = '';
        if (mine.length) {
            html += '<div class="ab-title"><h2>Primite</h2></div>' + mine.map(received).join('');
        }
        if (given.length) {
            html += '<section class="ab-card"><div class="ab-title" style="padding:16px 16px 4px"><h2>Dăruite de tine</h2></div>' + given.map(gifted).join('') + '</section>';
        }
        list.innerHTML = html;
    }

    function load() {
        return request('gift-cards.my').then(function (res) {
            if (!res.ok) throw new Error('load');
            render((res.data && res.data.data && res.data.data.gift_cards) || []);
        });
    }

    list.addEventListener('click', function (e) {
        var copy = e.target.closest('[data-copy]');
        if (copy) {
            var code = copy.getAttribute('data-copy');
            if (navigator.clipboard) {
                var back = copy.getAttribute('data-copy-label') || 'Copiază codul';
                navigator.clipboard.writeText(code).then(function () { copy.textContent = 'Copiat'; setTimeout(function () { copy.textContent = back; }, 1500); }, function () {});
            }
            return;
        }
        var btn = e.target.closest('[data-resend]');
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = 'Se trimite...';
        request('gift-cards.resend&id=' + encodeURIComponent(btn.getAttribute('data-resend')), 'POST').then(function (res) {
            say((res.data && res.data.message) || (res.ok ? 'Cardul a fost retrimis.' : 'Nu s-a putut retrimite.'), res.ok);
            btn.textContent = 'Retrimite';
            btn.disabled = false;
        }).catch(function () {
            say('Conexiune întreruptă. Încearcă din nou.');
            btn.textContent = 'Retrimite';
            btn.disabled = false;
        });
    });

    load().catch(function () {
        list.innerHTML = '<div class="ab-card ab-empty"><b>Cardurile nu s-au putut încărca</b><p style="color:#64748B">Verifică conexiunea și reîncarcă pagina.</p></div>';
    });
})();
