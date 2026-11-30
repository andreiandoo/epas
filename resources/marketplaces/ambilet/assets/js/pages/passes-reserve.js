/**
 * „Folosește abonamentul”, pentru clientul autentificat.
 * Pe pagina evenimentului citește selecția din pagină; în coș (unde ajung
 * locurile alese pe hartă) citește liniile din coș.
 */
(function () {
    'use strict';

    var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-pass-mine]'));
    if (!boxes.length || typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) return;

    var onCartPage = boxes.some(function (b) { return b.hasAttribute('data-pass-cart'); });
    var pageSlug = new URLSearchParams(window.location.search).get('slug') ||
        (window.location.pathname.split('/bilete/')[1] || '').split('?')[0].replace(/\/$/, '');

    var contexts = []; // { ref, title, passes: [] }
    var busy = false;

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function request(action, options) {
        options = options || {};
        var headers = { 'Accept': 'application/json', 'Authorization': 'Bearer ' + AmbiletAuth.getToken() };
        if (options.body) headers['Content-Type'] = 'application/json';

        return fetch('/api/proxy.php?action=' + action, {
            method: options.method || 'GET',
            headers: headers,
            body: options.body,
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        });
    }

    function cartItems() {
        return typeof AmbiletCart !== 'undefined' ? AmbiletCart.getItems() : [];
    }

    function belongsTo(item, context) {
        return onCartPage
            ? String(item.eventId) === String(context.ref)
            : !!(item.event && item.event.slug === context.ref);
    }

    /** Ce a ales clientul din tipurile de bilet ale categoriei abonamentului. */
    function selection(context, pass) {
        var page = onCartPage ? null : window.EventPage;
        var items = cartItems().filter(function (i) { return belongsTo(i, context); });

        return pass.ticket_type_ids.map(function (id) {
            var seats = (page && page.selectedSeats && page.selectedSeats[id]) || [];
            var quantity = seats.length || (page && page.quantities && page.quantities[id]) || 0;
            var seatingId = page && page.seatingLayout ? page.seatingLayout.event_seating_id : null;
            var cartKey = null;

            // locurile alese pe hartă sunt deja în coș, ținute pentru acest vizitator
            var line = items.filter(function (i) { return String(i.ticketTypeId) === String(id); })[0];
            if (line && (!quantity || (line.seat_uids && line.seat_uids.length))) {
                seats = line.seats || [];
                quantity = line.quantity;
                seatingId = line.event_seating_id || null;
                cartKey = line.key;
            }
            if (!quantity) return null;

            var uids = (cartKey && line.seat_uids) || seats.map(function (s) { return s.seat_uid; }).filter(Boolean);

            return {
                cartKey: cartKey,
                ticket_type_id: id,
                quantity: quantity,
                seat_uids: uids,
                event_seating_id: uids.length ? seatingId : null
            };
        }).filter(Boolean);
    }

    function card(context, pass, ci) {
        var blocked = pass.refusal || (pass.left_here < 1 ? 'Ai folosit deja intrările permise la acest spectacol.' : '');
        var hint = onCartPage
            ? 'Se folosesc locurile din coș care sunt în categoria abonamentului. Pentru ele nu plătești nimic; totalul coșului e doar pentru plata cu cardul.'
            : 'Alege locurile mai sus, ca la un bilet, apoi apasă butonul.';

        return '<div class="overflow-hidden bg-white border rounded-2xl border-border">' +
            '<div class="p-4">' +
            '<p class="font-bold text-secondary">Abonamentul tău: ' + esc(pass.name) + '</p>' +
            (context.title ? '<p class="text-sm text-secondary">' + esc(context.title) + '</p>' : '') +
            '<p class="text-xs text-muted">' + esc(pass.category) + ' · ' + Number(pass.entries_remaining) + ' intrări rămase' +
            (blocked ? '' : ' · aici poți folosi ' + Number(pass.left_here)) + '</p>' +
            '</div>' +
            (blocked
                ? '<p class="px-4 pb-4 text-sm text-muted">' + esc(blocked) + '</p>'
                : '<div class="px-4 pb-4"><p class="mb-3 text-xs text-muted">' + hint + '</p>' +
                  '<button type="button" data-pass-use="' + ci + ':' + Number(pass.id) + '" class="w-full py-3 font-bold text-white rounded-xl bg-primary">Folosește abonamentul</button></div>') +
            '</div>';
    }

    function render() {
        var html = contexts.map(function (context, ci) {
            return context.passes.map(function (pass) { return card(context, pass, ci); }).join('');
        }).join('');

        boxes.forEach(function (box) {
            box.innerHTML = html ? html + '<p data-pass-message class="text-sm font-medium text-primary" role="status"></p>' : '';
        });
    }

    function message(text) {
        boxes.forEach(function (box) {
            var node = box.querySelector('[data-pass-message]');
            if (node) node.textContent = text;
        });
    }

    function reserve(context, pass, button) {
        var items = selection(context, pass);
        if (!items.length) {
            message('Alege întâi locurile din categoria „' + pass.category + '”.');
            return;
        }

        var count = items.reduce(function (sum, i) { return sum + i.quantity; }, 0);

        // a doua apăsare confirmă
        if (button.getAttribute('data-confirm') !== String(count)) {
            button.setAttribute('data-confirm', String(count));
            button.textContent = 'Confirmă: ' + count + (count === 1 ? ' intrare' : ' intrări') + ' din abonament';
            return;
        }

        busy = true;
        button.disabled = true;
        button.textContent = 'Se rezervă...';

        var usedKeys = items.map(function (i) { return i.cartKey; }).filter(Boolean);
        var payload = items.map(function (i) {
            return { ticket_type_id: i.ticket_type_id, quantity: i.quantity, seat_uids: i.seat_uids, event_seating_id: i.event_seating_id };
        });

        request('passes.reserve', {
            method: 'POST',
            body: JSON.stringify({ pass_id: pass.id, event: String(context.ref), items: payload })
        }).then(function (res) {
            if (!res.ok) {
                busy = false;
                render();
                message((res.data && (res.data.message || res.data.error)) || 'Rezervarea nu a putut fi făcută.');
                return;
            }

            // liniile rezervate ies din coș fără să elibereze locurile (sunt deja ale clientului)
            if (usedKeys.length && typeof AmbiletCart !== 'undefined') {
                AmbiletCart.save(cartItems().filter(function (i) { return usedKeys.indexOf(i.key) === -1; }));
            }

            boxes.forEach(function (box) {
                box.innerHTML = '<div class="p-4 bg-white border rounded-2xl border-border">' +
                    '<p class="font-bold text-secondary">Rezervare făcută</p>' +
                    '<p class="text-sm text-muted">Biletele au plecat pe email.</p>' +
                    '<a href="/cont/abonamente" class="inline-block mt-2 text-sm font-semibold text-primary">Vezi abonamentul</a></div>';
            });
            setTimeout(function () { window.location.reload(); }, 3500);
        }).catch(function () {
            busy = false;
            render();
            message('Conexiune întreruptă. Verifică în contul tău înainte să încerci din nou.');
        });
    }

    // orice altă apăsare (de ex. schimbarea biletelor) anulează confirmarea începută
    function disarm(except) {
        boxes.forEach(function (box) {
            box.querySelectorAll('[data-pass-use][data-confirm]').forEach(function (b) {
                if (b === except) return;
                b.removeAttribute('data-confirm');
                b.textContent = 'Folosește abonamentul';
            });
        });
    }

    document.addEventListener('click', function (e) {
        var button = e.target.closest && e.target.closest('[data-pass-use]');
        if (!busy) disarm(button);
        if (!button || busy) return;

        var ref = button.getAttribute('data-pass-use').split(':');
        var context = contexts[Number(ref[0])];
        var pass = context && context.passes.filter(function (p) { return String(p.id) === ref[1]; })[0];
        if (pass) reserve(context, pass, button);
    });

    function load() {
        if (onCartPage) {
            var seen = {};
            cartItems().forEach(function (item) {
                if (!item.eventId || !item.ticketTypeId || seen[item.eventId]) return;
                seen[item.eventId] = true;
                var title = item.event && item.event.title;
                contexts.push({ ref: item.eventId, title: typeof title === 'string' ? title : '', passes: [] });
            });
        } else if (pageSlug) {
            contexts.push({ ref: pageSlug, title: '', passes: [] });
        }

        return Promise.all(contexts.slice(0, 5).map(function (context) {
            return request('passes.my.event&event=' + encodeURIComponent(context.ref)).then(function (res) {
                context.passes = (res.ok && res.data && res.data.data && res.data.data.passes) || [];
            });
        })).then(render);
    }

    load().catch(function () {});
})();
