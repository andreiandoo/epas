/**
 * Abonamentele valabile la eveniment, sub tipurile de bilete.
 * Spectacol înainte de deschiderea rezervărilor: doar un buton spre abonamente.
 * Altfel: un buton care deschide lista, cu prețul abonamentului și totalul cu taxa.
 * Independent de event-single.js: dacă ceva nu răspunde, blocul nu apare.
 */
(function () {
    'use strict';

    var boxes = document.querySelectorAll('[data-pass-offers]');
    var slug = new URLSearchParams(window.location.search).get('slug') ||
        (window.location.pathname.split('/bilete/')[1] || '').split('?')[0].replace(/\/$/, '');

    if (!boxes.length || !slug) return;

    var CSS = '' +
        '.pe{--pe-p:#A51C30;--pe-ps:#FBEFF1;--pe-ink:#1E293B;--pe-mu:#64748B;--pe-line:#E2E8F0;--pe-sf:#F8FAFC;font-family:inherit}' +
        '.pe-cta{display:flex;align-items:center;gap:14px;width:100%;min-height:72px;padding:14px 16px;border-radius:18px;border:1px solid var(--pe-line);background:#fff;color:var(--pe-ink);text-align:left;text-decoration:none;cursor:pointer;font:inherit;transition:border-color .2s ease-out,box-shadow .2s ease-out}' +
        '.pe-cta .ic{flex:none;display:grid;place-items:center;width:44px;height:44px;border-radius:14px;background:var(--pe-ps);color:var(--pe-p)}' +
        '.pe-cta .ic svg{width:22px;height:22px}' +
        '.pe-cta .tx{flex:1;min-width:0;display:grid;gap:2px}' +
        '.pe-cta .tx b{font-size:15px;font-weight:800;line-height:1.25}' +
        '.pe-cta .tx small{font-size:13px;color:var(--pe-mu);line-height:1.35}' +
        '.pe-cta .ch{flex:none;width:20px;height:20px;color:var(--pe-mu);transition:transform .2s ease-out}' +
        '.pe-cta[aria-expanded="true"] .ch{transform:rotate(180deg)}' +
        '.pe-cta:focus-visible,.pe-item a:focus-visible,.pe-all:focus-visible{outline:2px solid var(--pe-p);outline-offset:2px}' +
        '@media (hover:hover){.pe-cta:hover{border-color:var(--pe-p);box-shadow:0 10px 24px -16px rgba(165,28,48,.55)}}' +
        '.pe-dark{background:linear-gradient(135deg,#0F172A,#1E293B 60%,var(--pe-acc,#A51C30));border-color:transparent;color:#fff}' +
        '.pe-dark .ic{background:rgba(255,255,255,.12);color:#fff}' +
        '.pe-dark .tx small{color:rgba(255,255,255,.75)}' +
        '.pe-dark .ch{color:#fff;transform:rotate(-90deg)}' +
        '.pe-list{display:grid;gap:8px;margin-top:8px}' +
        '.pe-list[hidden]{display:none}' +
        '.pe-item{display:grid;gap:10px;padding:14px;border:1px solid var(--pe-line);border-radius:16px;background:#fff;position:relative;overflow:hidden}' +
        '.pe-item::before{content:"";position:absolute;right:-28px;top:-28px;width:72px;height:72px;border-radius:50%;background:var(--pe-acc,#A51C30);opacity:.08}' +
        '.pe-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}' +
        '.pe-row .nm{min-width:0;display:grid;gap:2px}' +
        '.pe-row .nm b{font-size:14px;font-weight:800;color:var(--pe-ink);line-height:1.3}' +
        '.pe-row .nm small{font-size:12px;color:var(--pe-mu)}' +
        '.pe-row .pr{flex:none;display:grid;justify-items:end;gap:1px;text-align:right}' +
        '.pe-row .pr b{font-size:16px;font-weight:800;color:var(--pe-ink);font-variant-numeric:tabular-nums}' +
        '.pe-row .pr small{font-size:11px;color:var(--pe-mu);font-variant-numeric:tabular-nums}' +
        '.pe-acts{display:flex;gap:8px}' +
        '.pe-acts a{flex:1;display:inline-flex;align-items:center;justify-content:center;min-height:44px;border-radius:12px;font-size:14px;font-weight:700;text-decoration:none}' +
        '.pe-acts .dt{border:1px solid var(--pe-line);color:var(--pe-ink);background:#fff}' +
        '.pe-acts .by{background:var(--pe-p);color:#fff}' +
        '@media (hover:hover){.pe-acts .dt:hover{border-color:var(--pe-p);color:var(--pe-p)}.pe-acts .by:hover{background:#8B1728}}' +
        '.pe-all{display:inline-flex;align-items:center;justify-content:center;min-height:44px;font-size:13px;font-weight:700;color:var(--pe-p);text-decoration:none}' +
        '.pe-note{font-size:11px;color:var(--pe-mu);text-align:center}' +
        '@media (prefers-reduced-motion:reduce){.pe-cta,.pe-cta .ch{transition:none}}';

    var ICON_PASS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9V7a2 2 0 012-2h14a2 2 0 012 2v2a2 2 0 000 6v2a2 2 0 01-2 2H5a2 2 0 01-2-2v-2a2 2 0 000-6z"/><path d="M14 5v2M14 11v2M14 17v2"/></svg>';
    var ICON_CHEV = '<svg class="ch" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function money(value, currency) {
        return Number(value).toLocaleString('ro-RO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (currency === 'RON' ? 'lei' : esc(currency));
    }

    function intrari(n) {
        n = Number(n);
        return n === 1 ? '1 intrare' : n + (n % 100 >= 20 || n % 100 === 0 ? ' de intrări' : ' intrări');
    }

    function cheapest(pass) {
        return pass.variants.slice().sort(function (a, b) { return a.price - b.price; })[0];
    }

    function color(value) {
        return /^#[0-9a-f]{3,8}$/i.test(String(value || '')) ? value : '#A51C30';
    }

    function item(pass) {
        var v = cheapest(pass);
        var from = pass.variants.length > 1 ? 'de la ' : '';
        var href = '/abonamente?pachet=' + encodeURIComponent(pass.slug);
        var meta = intrari(pass.entries_total) +
            (pass.entries_bonus ? ' (' + Number(pass.entries_paid) + ' + ' + Number(pass.entries_bonus) + ' cadou)' : '') +
            ', max. ' + Number(pass.max_entries_per_event) + ' pe spectacol';
        var total = Number(v.total) > Number(v.price)
            ? '<small>' + from + money(v.total, pass.currency) + ' cu taxa ticketing</small>' : '';

        return '<div class="pe-item" style="--pe-acc:' + color(pass.accent_color) + '">' +
            '<div class="pe-row"><div class="nm"><b>' + esc(pass.name) + '</b><small>' + meta + '</small></div>' +
            '<div class="pr"><b>' + from + money(v.price, pass.currency) + '</b>' + total + '</div></div>' +
            '<div class="pe-acts"><a class="dt" href="' + href + '">Detalii</a>' +
            '<a class="by" href="' + href + '#pass-buy">Cumpără</a></div>' +
            '</div>';
    }

    function render(box, n, passes, data) {
        var org = passes[0].organizer || {};
        var minPrice = Math.min.apply(null, passes.map(function (p) { return Number(cheapest(p).price); }));
        var currency = passes[0].currency;
        var allHref = org.slug ? '/abonamente?organizator=' + encodeURIComponent(org.slug) : '/abonamente';
        var testTag = data.test ? ' (mod test)' : '';

        // spectacolul e înainte de prima zi în care se pot rezerva locuri cu abonamentul
        var evDate = data.event && data.event.date;
        var opens = passes.map(function (p) { return String(p.reservations_open_at || '').slice(0, 10); })
            .filter(Boolean).sort()[0];
        if (evDate && opens && evDate < opens) {
            var year = opens.slice(0, 4);
            box.innerHTML = '<a class="pe pe-cta pe-dark" href="' + allHref + '" style="--pe-acc:' + color(passes[0].accent_color) + '">' +
                '<span class="ic">' + ICON_PASS + '</span>' +
                '<span class="tx"><b>Abonamente ' + esc(year) + testTag + '</b>' +
                '<small>Mergi des la ' + esc(org.name || 'spectacole') + '? Pachete de la ' + money(minPrice, currency) +
                ', valabile din ' + esc(opens.split('-').reverse().join('.')) + '.</small></span>' + ICON_CHEV + '</a>';
            return;
        }

        var id = 'pe-list-' + n;
        box.innerHTML = '<div class="pe">' +
            '<button type="button" class="pe-cta" aria-expanded="false" aria-controls="' + id + '">' +
            '<span class="ic">' + ICON_PASS + '</span>' +
            '<span class="tx"><b>Mergi des? Cumpără un abonament' + testTag + '</b>' +
            '<small>' + (passes.length === 1 ? '1 abonament valabil' : passes.length + ' abonamente valabile') +
            ' la acest spectacol, de la ' + money(minPrice, currency) + '</small></span>' + ICON_CHEV + '</button>' +
            '<div class="pe-list" id="' + id + '" hidden>' + passes.map(item).join('') +
            '<p class="pe-note">Prețul abonamentului, apoi totalul cu taxa ticketing.</p>' +
            '<a class="pe-all" href="' + allHref + '">Toate abonamentele</a></div></div>';

        var btn = box.querySelector('.pe-cta');
        var list = box.querySelector('.pe-list');
        btn.addEventListener('click', function () {
            var open = btn.getAttribute('aria-expanded') !== 'true';
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            list.hidden = !open;
        });
    }

    fetch('/api/proxy.php?action=passes.event&event=' + encodeURIComponent(slug), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (res) {
            var data = res && res.data;
            var passes = data && data.passes;
            if (!passes || !passes.length) return;

            if (!document.getElementById('pe-css')) {
                var st = document.createElement('style');
                st.id = 'pe-css';
                st.textContent = CSS;
                document.head.appendChild(st);
            }
            boxes.forEach(function (box, n) { render(box, n, passes, data); });
        })
        .catch(function () {});
})();
