/** Pagina „Abonamentele mele” din contul de client. */
(function () {
    'use strict';

    var list = document.getElementById('passes-list');
    var note = document.getElementById('passes-message');
    if (!list) return;

    if (typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) {
        window.location.href = '/autentificare?redirect=' + encodeURIComponent('/cont/abonamente');
        return;
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function date(value) {
        return value ? String(value).split('-').reverse().join('.') : '';
    }

    function when(event) {
        return date(event.date) + (event.time ? ', ' + String(event.time).slice(0, 5) : '');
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

    function reservation(r) {
        var event = r.event || {};

        return '<li class="flex flex-wrap items-center justify-between gap-3 py-3 border-t border-border">' +
            '<div><p class="text-sm font-semibold text-secondary">' + esc(event.title) + '</p>' +
            '<p class="text-xs text-muted">' + esc(when(event)) + ' · ' + Number(r.quantity) + (r.quantity === 1 ? ' intrare' : ' intrări') +
            (r.seats.length ? ' · ' + esc(r.seats.join('; ')) : '') +
            (r.cancelled ? ' · anulată' : '') + '</p></div>' +
            (r.can_cancel
                ? '<button type="button" data-cancel="' + Number(r.id) + '" class="px-4 py-2 text-sm font-semibold border rounded-xl text-primary border-border">Anulează</button>'
                : '') +
            '</li>';
    }

    function card(pass, open) {
        var events = pass.events.map(function (e) {
            return '<li class="flex items-center justify-between gap-3 py-2 border-t border-border">' +
                '<span class="text-sm text-secondary">' + esc(e.title) + ' <span class="text-muted">· ' + esc(when(e)) + '</span></span>' +
                '<a href="' + esc(e.url || '/bilete/' + encodeURIComponent(e.slug)) + '" class="text-sm font-semibold text-primary">Rezervă</a></li>';
        }).join('');

        var used = pass.entries_total ? Math.round(pass.entries_used / pass.entries_total * 100) : 0;

        return '<section class="p-5 bg-white border rounded-2xl border-border">' +
            '<p class="text-sm font-semibold text-primary">' + esc(pass.organizer) + (pass.test ? ' · probă' : '') + '</p>' +
            '<h2 class="text-xl font-bold text-secondary">' + esc(pass.name) + ' · ' + esc(pass.category) + '</h2>' +
            '<p class="text-sm text-muted">Cod ' + esc(pass.code) + ' · valabil până la ' + esc(date(pass.valid_until)) + '</p>' +
            '<p class="mt-4 text-lg font-bold text-secondary">' + Number(pass.entries_remaining) + ' din ' + Number(pass.entries_total) + ' intrări rămase</p>' +
            '<div class="w-full h-2 mt-1 overflow-hidden rounded-full bg-surface"><div class="h-2 bg-primary" style="width:' + used + '%"></div></div>' +
            '<p class="mt-2 text-xs text-muted">Maximum ' + Number(pass.max_per_event) + ' intrări pe spectacol. Anulare cu cel puțin ' +
            Number(pass.cancel_hours) + ' de ore înainte; o rezervare la care nu participi se pierde.</p>' +
            (pass.reservations.length
                ? '<h3 class="mt-5 font-semibold text-secondary">Rezervările tale</h3><ul class="mt-1">' + pass.reservations.map(reservation).join('') + '</ul>'
                : '') +
            (!open
                ? '<p class="mt-4 text-sm text-muted">Rezervările se deschid în curând. Te anunțăm pe email.</p>'
                : (events
                    ? '<details class="mt-4"><summary class="font-semibold cursor-pointer text-secondary">Spectacole unde îl poți folosi (' + pass.events.length + ')</summary><ul class="mt-2">' + events + '</ul></details>'
                    : '<p class="mt-4 text-sm text-muted">Momentan nu sunt spectacole programate.</p>')) +
            '<details class="mt-4"><summary class="font-semibold cursor-pointer text-secondary">Codul QR al abonamentului</summary>' +
            '<img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' + encodeURIComponent(pass.code) + '" width="180" height="180" alt="' + esc(pass.code) + '" class="mt-3" loading="lazy">' +
            '<p class="mt-2 text-xs text-muted">La spectacolele unde organizatorul permite intrarea la ușă, îl arăți la intrare. Fiecare persoană care intră consumă o intrare.</p></details>' +
            '</section>';
    }

    function load() {
        return request('passes.my').then(function (res) {
            if (!res.ok) throw new Error('load');
            var data = res.data.data;

            list.innerHTML = data.passes.length
                ? data.passes.map(function (p) { return card(p, data.open); }).join('')
                : '<p class="p-5 text-sm bg-white border rounded-2xl text-muted border-border">Nu ai niciun abonament activ. <a href="/abonamente" class="font-semibold text-primary">Vezi abonamentele</a></p>';
        });
    }

    list.addEventListener('click', function (e) {
        var button = e.target.closest('[data-cancel]');
        if (!button) return;

        if (!button.hasAttribute('data-sure')) {
            button.setAttribute('data-sure', '1');
            button.textContent = 'Sigur anulezi?';
            return;
        }

        button.disabled = true;
        request('passes.cancel&id=' + encodeURIComponent(button.getAttribute('data-cancel')), 'POST').then(function (res) {
            note.textContent = res.ok
                ? 'Rezervarea a fost anulată. Intrările s-au întors în abonament.'
                : ((res.data && (res.data.message || res.data.error)) || 'Anularea nu a reușit.');
            return load();
        }).catch(function () {
            note.textContent = 'Anularea nu a reușit. Reîncarcă pagina.';
        });
    });

    load().catch(function () {
        list.innerHTML = '<p class="text-sm text-primary">Nu am putut încărca abonamentele. Reîncarcă pagina.</p>';
    });
})();
