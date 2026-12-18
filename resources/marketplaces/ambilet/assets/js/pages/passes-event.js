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
        // butonul: un bilet închis la culoare, cu decupaje laterale și cotor
        '.pe-cta{position:relative;isolation:isolate;overflow:hidden;display:flex;align-items:center;gap:16px;width:100%;min-height:88px;padding:16px 18px 16px 20px;border:0;border-radius:20px;color:#fff;text-align:left;text-decoration:none;cursor:pointer;font:inherit;' +
            'background:linear-gradient(125deg,#0F172A 0%,#1E293B 52%,var(--pe-acc,#A51C30) 135%);' +
            '-webkit-mask:radial-gradient(circle 10px at 0 50%,#0000 97%,#000) left/51% 100% no-repeat,radial-gradient(circle 10px at 100% 50%,#0000 97%,#000) right/51% 100% no-repeat;' +
            'mask:radial-gradient(circle 10px at 0 50%,#0000 97%,#000) left/51% 100% no-repeat,radial-gradient(circle 10px at 100% 50%,#0000 97%,#000) right/51% 100% no-repeat;' +
            'transition:transform .3s cubic-bezier(.2,.8,.2,1)}' +
        // umbra pe înveliș: masca biletului ar tăia-o
        '.pe-sh{display:block;filter:drop-shadow(0 14px 18px rgba(15,23,42,.28));transition:filter .3s ease-out}' +
        '.pe-cta::before{content:"";position:absolute;z-index:-1;right:-40px;top:-60px;width:180px;height:180px;border-radius:50%;background:var(--pe-acc,#A51C30);opacity:.45;filter:blur(40px)}' +
        '.pe-cta::after{content:"";position:absolute;z-index:-1;inset:0;background:linear-gradient(105deg,transparent 35%,rgba(255,255,255,.14) 50%,transparent 65%);transform:translateX(-120%)}' +
        '.pe-deck{position:relative;flex:none;width:52px;height:60px}' +
        '.pe-deck span{position:absolute;left:8px;top:6px;width:36px;height:48px;border-radius:8px;background:var(--c);box-shadow:0 6px 14px -6px rgba(0,0,0,.6);border:1px solid rgba(255,255,255,.25);transition:transform .35s cubic-bezier(.2,.8,.2,1)}' +
        '.pe-deck span:nth-child(1){transform:rotate(-14deg) translateX(-6px)}' +
        '.pe-deck span:nth-child(2){transform:rotate(-2deg)}' +
        '.pe-deck span:nth-child(3){transform:rotate(11deg) translateX(6px)}' +
        '.pe-deck span:last-child::after{content:"";position:absolute;left:7px;right:7px;top:10px;height:3px;border-radius:2px;background:rgba(255,255,255,.75);box-shadow:0 7px 0 rgba(255,255,255,.45),0 14px 0 rgba(255,255,255,.3)}' +
        '.pe-cta .tx{flex:1;min-width:0;display:grid;gap:3px}' +
        '.pe-cta .ey{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.7)}' +
        '.pe-cta .ey em{font-style:normal;letter-spacing:0;text-transform:none;padding:1px 7px;border-radius:999px;background:rgba(255,255,255,.16);color:#fff}' +
        '.pe-cta .tx b{font-size:16px;font-weight:800;line-height:1.25;letter-spacing:-.01em}' +
        '.pe-cta .tx small{font-size:13px;color:rgba(255,255,255,.78);line-height:1.35}' +
        '.pe-cta .tx small strong{color:#fff;font-weight:800}' +
        '.pe-stub{flex:none;align-self:stretch;display:grid;place-items:center;padding-left:14px;margin:-4px 0;border-left:2px dashed rgba(255,255,255,.22)}' +
        '.pe-arrow{display:grid;place-items:center;width:40px;height:40px;border-radius:50%;background:#fff;color:#0F172A;transition:transform .3s cubic-bezier(.2,.8,.2,1)}' +
        '.pe-arrow svg{width:18px;height:18px;transition:transform .3s cubic-bezier(.2,.8,.2,1)}' +
        '.pe-cta[aria-expanded] .pe-arrow svg{transform:rotate(90deg)}' +
        '.pe-cta[aria-expanded="true"] .pe-arrow svg{transform:rotate(-90deg)}' +
        '@keyframes pe-nudge{0%,100%{transform:translateX(0)}50%{transform:translateX(4px)}}' +
        '@keyframes pe-shine{to{transform:translateX(120%)}}' +
        '@media (hover:hover){' +
            '.pe-cta:hover{transform:translateY(-2px)}' +
            '.pe-sh:hover{filter:drop-shadow(0 20px 22px rgba(15,23,42,.36))}' +
            '.pe-cta:hover::after{animation:pe-shine .9s ease-out}' +
            '.pe-cta:hover .pe-deck span:nth-child(1){transform:rotate(-22deg) translateX(-10px) translateY(2px)}' +
            '.pe-cta:hover .pe-deck span:nth-child(3){transform:rotate(18deg) translateX(10px) translateY(2px)}' +
            '.pe-cta:hover .pe-deck span:nth-child(2){transform:rotate(-2deg) translateY(-4px)}' +
            'a.pe-cta:hover .pe-arrow svg{animation:pe-nudge .8s ease-in-out infinite}' +
            '.pe-cta[aria-expanded="false"]:hover .pe-arrow{transform:translateY(2px)}' +
        '}' +
        '.pe-sh:has(.pe-cta:focus-visible){outline:2px solid var(--pe-p);outline-offset:3px;border-radius:20px}.pe-cta:focus-visible{outline:none}' +
        '.pe-item a:focus-visible,.pe-all:focus-visible{outline:2px solid var(--pe-p);outline-offset:2px}' +
        '.pe-list{display:grid;gap:8px;margin-top:10px}' +
        '.pe-list[hidden]{display:none}' +
        '.pe-item{display:grid;gap:10px;padding:14px;border:1px solid var(--pe-line);border-radius:16px;background:#fff;position:relative;overflow:hidden}' +
        '.pe-item::before{content:"";position:absolute;right:-28px;top:-28px;width:72px;height:72px;border-radius:50%;background:var(--pe-acc,#A51C30);opacity:.1}' +
        '.pe-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}' +
        '.pe-row .nm{min-width:0;display:grid;gap:2px}' +
        '.pe-row .nm b{font-size:14px;font-weight:800;color:var(--pe-ink);line-height:1.3}' +
        '.pe-row .nm small{font-size:12px;color:var(--pe-mu)}' +
        '.pe-row .pr{flex:none;display:grid;justify-items:end;gap:1px;text-align:right}' +
        '.pe-row .pr b{font-size:16px;font-weight:800;color:var(--pe-ink);font-variant-numeric:tabular-nums}' +
        '.pe-row .pr small{font-size:11px;color:var(--pe-mu);font-variant-numeric:tabular-nums}' +
        '.pe-acts{display:flex;gap:8px}' +
        '.pe-acts a{flex:1;display:inline-flex;align-items:center;justify-content:center;min-height:44px;border-radius:12px;font-size:14px;font-weight:700;text-decoration:none;transition:background-color .2s ease-out,color .2s ease-out,border-color .2s ease-out}' +
        '.pe-acts .dt{border:1px solid var(--pe-line);color:var(--pe-ink);background:#fff}' +
        '.pe-acts .by{background:var(--pe-p);color:#fff}' +
        '@media (hover:hover){.pe-acts .dt:hover{border-color:#CBD5E1;background:var(--pe-sf)}.pe-acts .by:hover{background:#8B1728}}' +
        '.pe-all{display:inline-flex;align-items:center;justify-content:center;min-height:44px;font-size:13px;font-weight:700;color:var(--pe-p);text-decoration:none}' +
        '.pe-note{font-size:11px;color:var(--pe-mu);text-align:center}' +
        '@media (prefers-reduced-motion:reduce){.pe-sh,.pe-cta,.pe-deck span,.pe-arrow,.pe-arrow svg{transition:none!important;animation:none!important}.pe-cta::after{display:none}}';

    var ARROW = '<span class="pe-stub" aria-hidden="true"><span class="pe-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span></span>';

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

    // cărțile mici din stânga, în culorile abonamentelor
    function deck(passes) {
        var cols = [];
        passes.forEach(function (p) { var c = color(p.accent_color); if (cols.indexOf(c) === -1) cols.push(c); });
        while (cols.length < 3) cols.unshift(cols[0]);
        return '<span class="pe-deck" aria-hidden="true">' + cols.slice(-3).map(function (c) {
            return '<span style="--c:' + c + '"></span>';
        }).join('') + '</span>';
    }

    function render(box, n, passes, data) {
        var org = passes[0].organizer || {};
        var minPrice = Math.min.apply(null, passes.map(function (p) { return Number(cheapest(p).price); }));
        var currency = passes[0].currency;
        var allHref = org.slug ? '/abonamente?organizator=' + encodeURIComponent(org.slug) : '/abonamente';
        var testTag = data.test ? '<em>test</em>' : '';
        var acc = color(passes[passes.length - 1].accent_color);

        // spectacolul e înainte de prima zi în care se pot rezerva locuri cu abonamentul
        var evDate = data.event && data.event.date;
        // „Valabil de la” sau, la abonamentele vechi, deschiderea rezervărilor
        var opens = passes.map(function (p) { return String(p.validity_starts_on || p.reservations_open_at || '').slice(0, 10); })
            .filter(Boolean).sort()[0];
        if (evDate && opens && evDate < opens) {
            var year = opens.slice(0, 4);
            box.innerHTML = '<div class="pe"><span class="pe-sh"><a class="pe-cta" href="' + allHref + '" style="--pe-acc:' + acc + '">' + deck(passes) +
                '<span class="tx"><span class="ey">Abonamente ' + esc(year) + testTag + '</span>' +
                '<b>Vino la spectacole tot anul ' + esc(year) + '</b>' +
                '<small>Pachete de la <strong>' + money(minPrice, currency) + '</strong>, valabile din ' +
                esc(opens.split('-').reverse().join('.')) + '</small></span>' + ARROW + '</a></span></div>';
            return;
        }

        var id = 'pe-list-' + n;
        box.innerHTML = '<div class="pe">' +
            '<span class="pe-sh"><button type="button" class="pe-cta" aria-expanded="false" aria-controls="' + id + '" style="--pe-acc:' + acc + '">' + deck(passes) +
            '<span class="tx"><span class="ey">Abonamente' + testTag + '</span>' +
            '<b>Vii des? Ia un abonament</b>' +
            '<small>' + (passes.length === 1 ? '1 abonament valabil' : passes.length + ' abonamente valabile') +
            ' aici, de la <strong>' + money(minPrice, currency) + '</strong></small></span>' + ARROW + '</button></span>' +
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
