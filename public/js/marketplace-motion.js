/*
 * Marketplace panel motion layer, small JS part (plans/mds/MARKETPLACE_MOTION_PLAN.md, stage 2).
 * Loaded only when the layer is on for the admin. html.ep-motion is set by the inline head script.
 */
(function () {
    'use strict';

    if (window.EP_MOTION) return;

    var root = document.documentElement;
    var full = root.classList.contains('ep-motion');
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var ICON_CHECK = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';

    function parseSnapshot(s) {
        if (!s) return null;
        if (typeof s === 'string') {
            try { return JSON.parse(s); } catch (e) { return null; }
        }
        return s;
    }

    /* Save succeeded only when the response carries no validation errors (used by sticky-actions). */
    function saveOk(arg) {
        var snap = parseSnapshot(arg && arg.snapshot);
        var errors = snap && snap.memo && snap.memo.errors;
        if (errors && typeof errors === 'object' && Object.keys(errors).length) return false;
        return true;
    }

    window.EP_MOTION = { saveOk: saveOk };

    if (!full) return;

    /* ── 1. Sliding indicator under the active tab ─────────────────── */
    var tabsQueued = false;
    // The list views row is replaced on each update: remember where its pill was, per page.
    var pillLast = null;

    // Filament tabs get a line under (or beside) the active tab; our list views (.ep-qv) a sliding pill.
    function placeIndicator(tabs, forced) {
        var pill = tabs.classList.contains('ep-qv');
        if (forced && pill) {
            // Clicked view: hold it until the server answers (or give up after a few seconds).
            tabs._epForced = forced;
            clearTimeout(tabs._epForcedT);
            tabs._epForcedT = setTimeout(function () { tabs._epForced = null; queueTabs(); }, 5000);
        }
        if (!forced && pill && tabs._epForced && tabs._epForced.isConnected) forced = tabs._epForced;
        var active = forced || (pill
            ? tabs.querySelector(':scope > .ep-view.on')
            : tabs.querySelector(':scope > .fi-tabs-item.fi-active, :scope > * > .fi-tabs-item.fi-active'));
        var ind = tabs.querySelector(':scope > .ep-tab-ind');
        if (!active) {
            if (ind) ind.style.opacity = '0';
            return;
        }
        if (!tabs.classList.contains('ep-has-ind')) tabs.classList.add('ep-has-ind');
        var vertical = tabs.classList.contains('fi-vertical');
        var pos = pill
            ? { x: active.offsetLeft, y: active.offsetTop, w: active.offsetWidth, h: active.offsetHeight }
            : vertical
            ? { x: 0, y: active.offsetTop, w: 2, h: active.offsetHeight }
            : { x: active.offsetLeft, y: active.offsetTop + active.offsetHeight - 2, w: active.offsetWidth, h: 2 };
        if (!pos.w || !pos.h) return;

        if (!ind) {
            ind = document.createElement('span');
            ind.className = 'ep-tab-ind' + (pill ? ' ep-pill-ind' : (vertical ? ' ep-v' : ''));
            ind.setAttribute('aria-hidden', 'true');
            tabs.appendChild(ind);
            // Morph may have removed the old one: start from the last known place, then slide.
            // First time on the page: just appear under the active tab.
            var start = tabs._epTab || (pill && pillLast && pillLast.path === location.pathname ? pillLast.pos : null) || pos;
            ind.style.transition = 'none';
            ind.style.translate = start.x + 'px ' + start.y + 'px';
            ind.style.width = start.w + 'px';
            ind.style.height = start.h + 'px';
            void ind.offsetWidth;
            ind.style.transition = '';
        }
        ind.style.opacity = '1';
        ind.style.translate = pos.x + 'px ' + pos.y + 'px';
        ind.style.width = pos.w + 'px';
        ind.style.height = pos.h + 'px';
        tabs._epTab = pos;
        if (pill) pillLast = { path: location.pathname, pos: pos };
    }

    function updateTabs() {
        tabsQueued = false;
        document.querySelectorAll('.fi-tabs, .ep-qv').forEach(function (tabs) {
            if (tabs.offsetParent === null) return;
            placeIndicator(tabs);
        });
    }

    function queueTabs() {
        if (tabsQueued) return;
        tabsQueued = true;
        requestAnimationFrame(updateTabs);
    }

    /* ── 2. Copy → check (copyable columns and data-ep-copy) ──────── */
    function showCopied(el) {
        if (el._epCopied) return;
        var mark = document.createElement('span');
        mark.className = 'ep-copied';
        mark.setAttribute('aria-hidden', 'true');
        mark.innerHTML = ICON_CHECK;
        el.appendChild(mark);
        el._epCopied = true;
        setTimeout(function () {
            mark.classList.add('ep-out');
            setTimeout(function () {
                mark.remove();
                el._epCopied = false;
            }, 200);
        }, 1400);
    }

    /* ── Dropdown origin follows the side it opens from (B11) ──────── */
    function setOrigin(trigger) {
        var dd = trigger.closest('.fi-dropdown');
        if (!dd) return;
        var panel = dd.querySelector(':scope > .fi-dropdown-panel');
        if (!panel) return;
        var placement = '';
        for (var i = 0; i < panel.attributes.length; i++) {
            var m = /^x-float\.placement\.([a-z-]+)/.exec(panel.attributes[i].name);
            if (m) { placement = m[1]; break; }
        }
        var vert = placement.indexOf('top') === 0 ? 'bottom' : 'top';
        var horiz = /-end$/.test(placement) ? 'right' : (/-start$/.test(placement) ? 'left' : 'center');
        if (document.dir === 'rtl' && horiz !== 'center') horiz = horiz === 'right' ? 'left' : 'right';
        panel.style.setProperty('--ep-origin', vert + ' ' + horiz);
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!(t instanceof Element)) return;

        // Views of a list: move the pill right away, the server confirms with the new list.
        var view = t.closest('.ep-qv > .ep-view');
        if (view && !reduced) placeIndicator(view.parentElement, view);

        var copy = t.closest('.fi-copyable, [data-ep-copy]');
        if (copy && !reduced) setTimeout(function () { showCopied(copy); }, 0);
    }, true);

    // Filament dropdowns open on mousedown (and Enter/Space keyup): set the origin before that.
    function originFrom(e) {
        var trigger = e.target instanceof Element ? e.target.closest('.fi-dropdown-trigger') : null;
        if (trigger) setOrigin(trigger);
    }
    document.addEventListener('mousedown', originFrom, true);
    document.addEventListener('keyup', originFrom, true);

    /* ── 3. "Salvează" → "Salvat" on header save buttons ──────────── */
    var SAVE_METHODS = ['save', 'create', 'saveAndGoBack', 'saveAndCreateAnother'];

    function headerSaveButtons() {
        return Array.prototype.filter.call(
            document.querySelectorAll('.fi-header .fi-btn[wire\\:click], .fi-sc-actions .fi-btn[wire\\:click], .fi-header button[type="submit"].fi-btn, .fi-sc-actions button[type="submit"].fi-btn'),
            function (b) {
                var wc = b.getAttribute('wire:click') || '';
                return b.getAttribute('type') === 'submit' || SAVE_METHODS.some(function (m) { return wc === m || wc.indexOf(m + '(') === 0; });
            }
        );
    }

    function markSaved() {
        headerSaveButtons().forEach(function (btn) {
            var label = btn.querySelector('.fi-btn-label') || btn;
            if (btn._epSaved || !label.firstChild) return;
            var original = label.innerHTML;
            btn._epSaved = true;
            label.textContent = (window.EP_MOTION_LABELS && window.EP_MOTION_LABELS.saved) || 'Salvat';
            btn.classList.add('ep-saved-pulse');
            setTimeout(function () {
                if (btn.isConnected) {
                    label.innerHTML = original;
                    btn.classList.remove('ep-saved-pulse');
                }
                btn._epSaved = false;
            }, 1600);
        });
    }

    function hookLivewire() {
        if (typeof Livewire === 'undefined' || !Livewire.hook) return;
        Livewire.hook('commit', function (p) {
            var calls = (p.commit && p.commit.calls) || [];
            var isSave = calls.some(function (c) { return SAVE_METHODS.indexOf(c.method) !== -1; });
            p.succeed(function (arg) {
                queueTabs();
                // a create redirects away; nothing to relabel then
                if (isSave && saveOk(arg) && !(arg && arg.effects && arg.effects.redirect)) {
                    setTimeout(markSaved, 30);
                }
            });
        });
    }

    /* ── 4. Recent searches in the top search bar (A12) ───────────── */
    function setupRecentSearches() {
        var input = document.getElementById('epas-global-search-input');
        var box = document.getElementById('epas-search-results');
        if (!input || !box || input._epRecent) return;
        input._epRecent = true;

        var key = 'ep-recent-search:' + (input.dataset.panel || '') + ':' + (input.dataset.marketplace || '');
        var labels = window.EP_MOTION_LABELS || {};

        function read() {
            try {
                var v = JSON.parse(localStorage.getItem(key) || '[]');
                return Array.isArray(v) ? v.filter(function (s) { return typeof s === 'string'; }) : [];
            } catch (e) { return []; }
        }
        function write(list) {
            try { localStorage.setItem(key, JSON.stringify(list.slice(0, 5))); } catch (e) {}
        }
        function remember() {
            var q = input.value.trim();
            if (q.length < 3) return;
            var list = read().filter(function (s) { return s.toLowerCase() !== q.toLowerCase(); });
            list.unshift(q);
            write(list);
        }
        function esc(s) {
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }
        function showRecent() {
            if (input.value.trim() !== '') return;
            var list = read();
            if (!list.length) return;
            var html = '<div class="ep-recent-head"><span>' + esc(labels.recent || 'Căutări recente') + '</span>'
                + '<button type="button" data-ep-recent-clear>' + esc(labels.clear || 'Șterge') + '</button></div>';
            list.forEach(function (q) {
                html += '<a href="#" data-ep-recent="' + esc(q) + '" class="flex items-center gap-3 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 focus:bg-gray-100 dark:focus:bg-gray-700 focus:outline-none">'
                    + '<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                    + '<span class="truncate">' + esc(q) + '</span></a>';
            });
            box.innerHTML = html;
            box.classList.remove('hidden');
        }

        input.addEventListener('focus', showRecent);
        input.addEventListener('input', function () {
            if (input.value.trim() === '') setTimeout(showRecent, 0);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') remember();
        });
        box.addEventListener('mousedown', function (e) {
            var t = e.target instanceof Element ? e.target : null;
            if (!t) return;
            if (t.closest('[data-ep-recent-clear]')) {
                e.preventDefault();
                write([]);
                box.classList.add('hidden');
                return;
            }
            var recent = t.closest('[data-ep-recent]');
            if (recent) {
                e.preventDefault();
                input.value = recent.getAttribute('data-ep-recent');
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus();
                return;
            }
            if (t.closest('a[href]')) remember();
        });
        box.addEventListener('click', function (e) {
            var t = e.target instanceof Element ? e.target : null;
            if (t && t.closest('[data-ep-recent], [data-ep-recent-clear]')) e.preventDefault();
        });
        // Enter on a focused result (keyboard navigation of epas-skin.js)
        box.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target instanceof Element && e.target.closest('a[href]:not([data-ep-recent])')) remember();
        });
    }

    /* ── Boot ──────────────────────────────────────────────────────── */
    function boot() {
        queueTabs();
        setupRecentSearches();
        if (window.MutationObserver) {
            new MutationObserver(queueTabs).observe(document.body, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ['class'],
            });
        }
        window.addEventListener('resize', queueTabs);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
    if (typeof Livewire !== 'undefined' && Livewire.hook) {
        hookLivewire();
    } else {
        document.addEventListener('livewire:init', hookLivewire);
    }
    document.addEventListener('livewire:navigated', function () {
        setupRecentSearches();
        queueTabs();
    });
})();
