/**
 * Contul: „Favorite” (/cont/favorite), după macheta aprobată 02.12.2026.
 * Aceleași date ca vechea pagină (evenimente urmărite, artiști, locații) plus ordonare,
 * filtrul „doar cu bilete disponibile”, „Ultimele bilete”, următorul eveniment al artistului
 * și ștergere cu anulare.
 */
const FavoritesPage = {
    events: [],
    artists: [],
    venues: [],
    ui: { tab: 'events', sort: 'soon', onlyAvailable: false },
    MONTHS: ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'],
    TONES: [['#C41E3A', '#8B1728'], ['#E67E22', '#A51C30'], ['#334155', '#1E293B'], ['#A51C30', '#4A0D17'], ['#E67E22', '#8B1728']],

    icon(name) {
        return typeof ambIcon === 'function' ? ambIcon(name, 'i') : '';
    },

    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    tone(i) {
        const [a, b] = this.TONES[Math.abs(i) % this.TONES.length];
        return `linear-gradient(135deg, ${a}, ${b})`;
    },

    initials(name) {
        return String(name || '').trim().split(/\s+/).map((w) => w[0] || '').slice(0, 2).join('').toUpperCase() || '?';
    },

    img(src) {
        if (!src) return '';
        return typeof getStorageUrl === 'function' ? getStorageUrl(src) : src;
    },

    heartSvg() {
        return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
    },

    async init() {
        if (!AmbiletAuth.isAuthenticated()) {
            window.location.href = '/autentificare?redirect=/cont/favorite';
            return;
        }
        this.bind();
        await Promise.all([this.loadEvents(), this.loadArtists(), this.loadVenues()]);
        this.render();
    },

    // Toate paginile listei (API-ul dă câte cel mult 50); pagina veche arăta doar primele 12
    async loadEvents() {
        const items = [];
        try {
            for (let page = 1; page <= 10; page++) {
                const res = await AmbiletAPI.customer.getWatchlist({ per_page: 50, page });
                const list = Array.isArray(res.data) ? res.data : [];
                items.push(...list);
                if (!res.meta || page >= (res.meta.last_page || 1)) break;
            }
        } catch (e) {
            console.error('Watchlist API error:', e);
        }
        this.events = items.map((item, i) => {
            const ev = item.event || item;
            return {
                id: ev.id || item.id,
                title: ev.name || item.title || 'Eveniment',
                slug: ev.slug || item.slug,
                image: ev.image || item.image,
                date: ev.date || '',
                dateFormatted: ev.date_formatted || item.date || '',
                time: ev.time || '',
                venue: ev.venue || item.venue || '',
                city: ev.city || item.city || '',
                category: ev.category || item.category || ev.genre || item.genre || 'Eveniment',
                price: Number(ev.min_price ?? item.price ?? 0) || 0,
                soldOut: !!(ev.is_sold_out || item.sold_out),
                lowStock: !!ev.is_low_stock,
                upcoming: ev.is_upcoming !== false,
                daysUntil: typeof ev.days_until === 'number' ? Math.max(0, Math.round(ev.days_until)) : null,
                notify: item.notify_on_sale !== false,
                addedOrder: i, // API-ul le dă de la cel mai recent adăugat
            };
        });
    },

    async loadArtists() {
        try {
            const res = await AmbiletAPI.getFavoriteArtists();
            this.artists = Array.isArray(res.data) ? res.data : [];
        } catch (e) {
            console.error('Artists load error:', e);
            this.artists = [];
        }
    },

    async loadVenues() {
        try {
            const res = await AmbiletAPI.getFavoriteVenues();
            this.venues = Array.isArray(res.data) ? res.data : [];
        } catch (e) {
            console.error('Venues load error:', e);
            this.venues = [];
        }
    },

    // ───────────────── afișare
    render() {
        document.getElementById('events-count').textContent = this.events.length;
        document.getElementById('artists-count').textContent = this.artists.length;
        document.getElementById('venues-count').textContent = this.venues.length;

        ['events', 'artists', 'venues'].forEach((t) => {
            document.getElementById('tab-' + t).hidden = this.ui.tab !== t;
            document.getElementById('tab-btn-' + t).setAttribute('aria-selected', String(this.ui.tab === t));
        });

        const notifying = this.events.filter((e) => e.notify && e.upcoming).length;
        document.getElementById('notification-count').textContent = notifying;
        document.getElementById('notif-banner').hidden = notifying === 0;
        document.getElementById('events-toolbar').hidden = this.events.length === 0;
        this.renderHot();
        document.querySelectorAll('[data-sort]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.sort === this.ui.sort)));
        const only = document.querySelector('[data-only-available]');
        only.setAttribute('aria-pressed', String(this.ui.onlyAvailable));
        only.innerHTML = (this.ui.onlyAvailable ? this.icon('check') : '') + 'Doar cu bilete disponibile';

        this.renderEvents();
        this.renderArtists();
        this.renderVenues();
    },

    // Primul favorit viitor cu ultimele bilete, pus în față cu „Cumpără”
    renderHot() {
        const box = document.getElementById('fav-hot');
        const e = this.events.filter((x) => x.lowStock && x.upcoming && !x.soldOut && x.price)
            .sort((a, b) => String(a.date || '9999').localeCompare(String(b.date || '9999')))[0];
        if (!e) { box.hidden = true; box.innerHTML = ''; return; }
        const url = '/bilete/' + encodeURIComponent(e.slug || e.id);
        const d = e.date ? new Date(String(e.date).replace(' ', 'T')) : null;
        const when = [d && !isNaN(d) ? d.toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' }) : e.dateFormatted, [e.venue, e.city].filter(Boolean).join(', ')].filter(Boolean).join(' · ');
        const src = this.img(e.image);
        box.innerHTML = `<a href="${url}" tabindex="-1" aria-hidden="true"><div class="ab-poster">${src ? `<img src="${this.esc(src)}" alt="" loading="lazy">` : ''}</div></a>` +
            `<div class="tx"><span class="ab-chip warn dot">Ultimele bilete</span><b><a href="${url}">${this.esc(e.title)}</a></b><span>${this.esc(when)}</span></div>` +
            `<a class="ab-btn primary" href="${url}">Cumpără · <span class="num">${e.price}</span> lei</a>`;
        box.hidden = false;
    },

    empty(what) {
        return `<div class="ab-card ab-empty" style="grid-column:1/-1"><div class="ico">${this.icon('heart')}</div><b>Nu ai ${what} în favorite</b>` +
            '<p style="color:#64748B;max-width:380px">Apasă inima de pe pagina unui eveniment, artist sau locații și le găsești aici.</p>' +
            '<a class="ab-btn primary" href="/evenimente">Descoperă evenimente</a></div>';
    },

    sortedEvents() {
        const list = this.events.filter((e) => !this.ui.onlyAvailable || (!e.soldOut && e.price > 0 && e.upcoming));
        const byDate = (a, b) => String(a.date || '9999').localeCompare(String(b.date || '9999'));
        if (this.ui.sort === 'added') return list.sort((a, b) => a.addedOrder - b.addedOrder);
        if (this.ui.sort === 'price') return list.sort((a, b) => (a.price || Infinity) - (b.price || Infinity) || byDate(a, b));
        // Viitoarele întâi, în ordinea datei; cele trecute la final
        return list.sort((a, b) => (b.upcoming - a.upcoming) || byDate(a, b));
    },

    renderEvents() {
        const grid = document.getElementById('events-grid');
        if (!this.events.length) { grid.innerHTML = this.empty('evenimente'); return; }
        const list = this.sortedEvents();
        if (!list.length) {
            grid.innerHTML = `<div class="ab-card ab-empty" style="grid-column:1/-1"><div class="ico">${this.icon('ticket')}</div><b>Niciun favorit cu bilete disponibile acum</b><button type="button" class="ab-btn sm" data-only-available>Arată toate favoritele</button></div>`;
            return;
        }
        grid.innerHTML = list.map((e) => {
            const url = '/bilete/' + encodeURIComponent(e.slug || e.id);
            const d = e.date ? new Date(String(e.date).replace(' ', 'T')) : null;
            const validDate = d && !isNaN(d);
            const src = this.img(e.image);
            const k = e.daysUntil;
            let flag;
            if (!e.upcoming) flag = '<span class="ab-chip">Încheiat</span>';
            else if (e.soldOut) flag = '<span class="ab-chip">Sold out</span>';
            else if (e.lowStock) flag = '<span class="ab-chip warn dot">Ultimele bilete</span>';
            else if (!e.price) flag = '<span class="ab-chip">Bilete în curând</span>';
            else if (k !== null) flag = `<span class="ab-chip ok dot num">${k === 0 ? 'Azi' : k === 1 ? 'Mâine' : 'în ' + k + ' zile'}</span>`;
            else flag = '';
            const foot = e.soldOut
                ? (e.price ? `<div class="ab-price"><s class="num">${e.price} lei</s></div>` : '<div></div>') + '<span class="ab-btn sm" style="color:#64748B;background:#F8FAFC" aria-disabled="true">Sold out</span>'
                : (e.price && e.upcoming)
                    ? `<div class="ab-price"><small>de la</small><b class="num">${e.price} lei</b></div><a class="ab-btn sm primary" href="${url}">Cumpără</a>`
                    : `<div class="ab-price"><small style="margin:0">${e.upcoming ? 'Bilete în curând' : 'Eveniment încheiat'}</small></div><a class="ab-btn sm" href="${url}">Vezi detalii</a>`;
            const whenTxt = [validDate ? d.toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' }) : e.dateFormatted, [e.venue, e.city].filter(Boolean).join(', ')].filter(Boolean).join(' · ');
            return `<article class="ab-evc ${e.soldOut || !e.upcoming ? 'is-sold' : ''}">
                <div class="media">
                    <a href="${url}" tabindex="-1" aria-hidden="true"><div class="ab-poster">${src ? `<img src="${this.esc(src)}" alt="" loading="lazy">` : `<span>${this.esc(e.title)}</span>`}</div></a>
                    ${validDate ? `<div class="when" aria-hidden="true"><b class="num">${d.getDate()}</b><small>${this.MONTHS[d.getMonth()]}</small></div>` : ''}
                    <button type="button" class="ab-heart" data-unfav="event:${this.esc(e.id)}" aria-label="Scoate din favorite: ${this.esc(e.title)}">${this.heartSvg()}</button>
                </div>
                <div class="bd">
                    <div class="row"><span class="ab-chip red">${this.esc(e.category)}</span>${flag}</div>
                    <h3><a href="${url}">${this.esc(e.title)}</a></h3>
                    <p class="s">${this.esc(whenTxt)}</p>
                    <div class="foot">${foot}</div>
                </div>
            </article>`;
        }).join('');
    },

    renderArtists() {
        const grid = document.getElementById('artists-grid');
        if (!this.artists.length) { grid.innerHTML = this.empty('artiști'); return; }
        grid.innerHTML = this.artists.map((a, i) => {
            const url = '/artist/' + encodeURIComponent(a.slug || a.id);
            const n = Number(a.events || 0);
            const nx = a.next_event;
            let next = '';
            if (nx && nx.date) {
                const d = new Date(nx.date + 'T12:00');
                const when = isNaN(d) ? nx.date : d.toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' });
                const where = [nx.venue, nx.city].filter(Boolean).join(', ');
                next = `<a class="nx" href="/bilete/${this.esc(nx.slug || nx.id)}">${this.icon('calendar')}<span><b>Următorul concert</b>${this.esc(when + (where ? ' · ' + where : ''))}</span></a>`;
            }
            return `<article class="ab-card ab-arc">
                <button type="button" class="ab-heart" data-unfav="artist:${this.esc(a.id)}" aria-label="Scoate din favorite: ${this.esc(a.name)}">${this.heartSvg()}</button>
                <a class="ab-arc-ava" href="${url}" style="background:${this.tone(i)}" aria-hidden="true" tabindex="-1">${a.image ? `<img src="${this.esc(a.image)}" alt="" loading="lazy">` : this.esc(this.initials(a.name))}</a>
                <h3><a href="${url}">${this.esc(a.name)}</a></h3>
                ${a.genre ? `<p class="s">${this.esc(a.genre)}</p>` : ''}
                <a href="${url}" class="ab-chip ${n ? 'ok' : ''} num" style="text-decoration:none">${n ? n + (n === 1 ? ' eveniment' : ' evenimente') : 'Niciun eveniment anunțat'}</a>
                ${next}
            </article>`;
        }).join('');
    },

    renderVenues() {
        const grid = document.getElementById('venues-grid');
        if (!this.venues.length) { grid.innerHTML = this.empty('locații'); return; }
        grid.innerHTML = this.venues.map((v) => {
            const url = '/locatie/' + encodeURIComponent(v.slug || v.id);
            const n = Number(v.events || 0);
            return `<article class="ab-card ab-vnc">
                <a href="${url}" tabindex="-1" aria-hidden="true"><div class="ab-poster">${v.image ? `<img src="${this.esc(v.image)}" alt="" loading="lazy">` : `<span>${this.esc(v.name)}</span>`}</div></a>
                <button type="button" class="ab-heart" data-unfav="venue:${this.esc(v.id)}" aria-label="Scoate din favorite: ${this.esc(v.name)}">${this.heartSvg()}</button>
                <div class="bd">
                    <h3><a href="${url}">${this.esc(v.name)}</a></h3>
                    ${v.city ? `<p class="s">${this.icon('map-pin')}${this.esc(v.city)}</p>` : ''}
                    <span class="ab-chip red num" style="align-self:flex-start">${n} ${n === 1 ? 'eveniment' : 'evenimente'}</span>
                </div>
            </article>`;
        }).join('');
    },

    // ───────────────── scoatere din favorite, cu anulare
    async unfav(key) {
        const [type, rawId] = key.split(':');
        const list = type === 'event' ? 'events' : type === 'artist' ? 'artists' : 'venues';
        const idx = this[list].findIndex((x) => String(x.id) === rawId);
        if (idx < 0) return;
        const [item] = this[list].splice(idx, 1);
        this.render();
        const name = item.title || item.name || '';
        try {
            const res = await AmbiletAPI.customer.removeFromWatchlist(type, item.id);
            if (res && res.success === false) throw new Error(res.message || '');
        } catch (e) {
            this[list].splice(idx, 0, item);
            this.render();
            AmbiletNotifications.error('Nu am putut scoate din favorite. Încearcă din nou.');
            return;
        }
        this.toast(`„${name}” a fost scos din favorite`, async () => {
            try {
                if (type === 'event') await AmbiletAPI.customer.addToWatchlist(item.event_id || item.id);
                else await AmbiletAPI.customer.removeFromWatchlist(type, item.id); // aceeași comutare îl adaugă la loc
                this[list].splice(Math.min(idx, this[list].length), 0, item);
                this.render();
            } catch (e) {
                AmbiletNotifications.error('Nu am putut readăuga la favorite.');
            }
        });
    },

    toast(msg, undo) {
        const slot = document.getElementById('ab-toast-slot');
        clearTimeout(this._toastTimer);
        slot.innerHTML = `<div class="ab-toast ${undo ? '' : 'solo'}" role="status"><span>${this.esc(msg)}</span>${undo ? '<button type="button" data-undo>Anulează</button>' : ''}</div>`;
        if (undo) {
            slot.querySelector('[data-undo]').onclick = () => { slot.innerHTML = ''; clearTimeout(this._toastTimer); undo(); };
        }
        this._toastTimer = setTimeout(() => { slot.innerHTML = ''; }, undo ? 6000 : 2500);
    },

    bind() {
        document.getElementById('favorites-root').addEventListener('click', (e) => {
            const t = e.target.closest('button');
            if (!t) return;
            if (t.dataset.tab) { this.ui.tab = t.dataset.tab; this.render(); return; }
            if (t.dataset.sort) { this.ui.sort = t.dataset.sort; this.render(); return; }
            if (t.hasAttribute('data-only-available')) { this.ui.onlyAvailable = !this.ui.onlyAvailable; this.render(); return; }
            if (t.dataset.unfav) { this.unfav(t.dataset.unfav); }
        });
        // Săgeți stânga/dreapta între tab-uri
        document.querySelector('#favorites-root .ab-tabs').addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            const tabs = ['events', 'artists', 'venues'];
            const i = tabs.indexOf(this.ui.tab) + (e.key === 'ArrowRight' ? 1 : -1);
            this.ui.tab = tabs[(i + tabs.length) % tabs.length];
            this.render();
            document.getElementById('tab-btn-' + this.ui.tab).focus();
        });
    },
};

document.addEventListener('DOMContentLoaded', () => FavoritesPage.init());
