/**
 * Abonamentele valabile la eveniment, sub tipurile de bilete.
 * Independent de event-single.js: dacă ceva nu răspunde, blocul nu apare.
 */
(function () {
    'use strict';

    var boxes = document.querySelectorAll('[data-pass-offers]');
    var slug = new URLSearchParams(window.location.search).get('slug') ||
        (window.location.pathname.split('/bilete/')[1] || '').split('?')[0].replace(/\/$/, '');

    if (!boxes.length || !slug) return;

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function money(value, currency) {
        return Number(value).toLocaleString('ro-RO', { maximumFractionDigits: 2 }) + ' ' + (currency === 'RON' ? 'lei' : esc(currency));
    }

    function card(pass) {
        var entries = Number(pass.entries_total) + ' intrări' +
            (pass.entries_bonus ? ' (' + Number(pass.entries_paid) + ' + ' + Number(pass.entries_bonus) + ' cadou)' : '');

        var rows = pass.variants.map(function (v) {
            var href = '/abonamente?pachet=' + encodeURIComponent(pass.slug) + '&categorie=' + encodeURIComponent(v.id);

            return '<a href="' + href + '" class="flex items-center justify-between gap-3 p-4 border-t border-border hover:bg-surface">' +
                '<span class="text-sm font-medium text-secondary">' + esc(v.category) + '</span>' +
                '<span class="flex items-center gap-3">' +
                '<span class="font-bold text-secondary">' + money(v.total, pass.currency) + '</span>' +
                '<span class="text-sm font-semibold text-primary">Alege</span>' +
                '</span></a>';
        }).join('');

        return '<div class="overflow-hidden bg-white border rounded-2xl border-border">' +
            '<div class="p-4">' +
            '<p class="font-bold text-secondary">' + esc(pass.name) + '</p>' +
            '<p class="text-xs text-muted">' + entries + ' · maximum ' + Number(pass.max_entries_per_event) + ' pe spectacol</p>' +
            '</div>' + rows + '</div>';
    }

    fetch('/api/proxy.php?action=passes.event&event=' + encodeURIComponent(slug), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (res) {
            var passes = res && res.data && res.data.passes;
            if (!passes || !passes.length) return;

            var html = '<p class="text-sm font-bold text-secondary">' +
                (res.data.test ? 'Abonamente (mod test)' : 'Abonamente') + '</p>' +
                passes.map(card).join('');

            boxes.forEach(function (box) { box.innerHTML = html; });
        })
        .catch(function () {});
})();
