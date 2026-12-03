/**
 * Contul: „Panou” (/cont), după macheta aprobată 02.12.2026.
 * Aceleași surse de date ca vechea pagină (puncte, badge-uri, favorite, statistici, bilete,
 * recomandări, artiști) plus „De făcut” și blocul „Următorul tău eveniment”.
 */
const UserDashboard = {
    user: null,
    MONTHS: ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'],
    // Doar culorile brandului, amestecate între ele
    TONES: [['#C41E3A', '#8B1728'], ['#E67E22', '#A51C30'], ['#334155', '#1E293B'], ['#A51C30', '#4A0D17'], ['#E67E22', '#8B1728']],

    icon(name, style) {
        if (typeof ambIcon !== 'function') return '';
        const svg = ambIcon(name, 'i');
        return style ? svg.replace('<svg ', '<svg style="' + style + '" ') : svg;
    },

    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    tone(i) {
        const [a, b] = this.TONES[Math.abs(i) % this.TONES.length];
        return `linear-gradient(135deg, ${a}, ${b})`;
    },

    initials(name) {
        return String(name || '').trim().split(/\s+/).map((w) => w[0] || '').slice(0, 2).join('').toUpperCase() || '--';
    },

    formatNumber(n) {
        return new Intl.NumberFormat('ro-RO').format(n || 0);
    },

    async init() {
        if (!AmbiletAuth.isLoggedIn()) {
            window.location.href = '/autentificare?redirect=/cont';
            return;
        }
        this.user = AmbiletAuth.getCurrentUser();
        this.renderUser();
        await Promise.all([
            this.loadStats(),
            this.loadUpcoming(),
            this.loadRecommended(),
            this.loadBadges(),
            this.loadArtists(),
            this.loadTodo(),
            this.loadYear(),
        ]);
    },

    renderUser() {
        if (!this.user) return;
        const first = (this.user.first_name || String(this.user.name || '').trim().split(/\s+/)[0] || '').trim();
        document.getElementById('welcome-name').textContent = first ? `Bună, ${first}` : 'Bună';
    },

    // ───────────────── nivel + cifre
    async loadStats() {
        const s = { events: 0, points: 0, badges: 0, favorites: 0, level: 1, levelName: 'Bronze', xp: 0, xpNext: 500 };
        try {
            const [rewardsRes, badgesRes, watchlistRes, statsRes] = await Promise.all([
                AmbiletAPI.customer.getPoints().catch(() => ({})),
                AmbiletAPI.customer.getBadges().catch(() => ({})),
                AmbiletAPI.customer.getWatchlist({ limit: 1 }).catch(() => ({})),
                AmbiletAPI.customer.getDashboardStats().catch(() => ({})),
            ]);
            if (rewardsRes.success && rewardsRes.data) {
                const d = rewardsRes.data;
                const pointsData = d.points || d;
                const levelData = d.level || {};
                s.points = pointsData.balance || 0;
                s.xp = levelData.total_xp || d.total_xp || 0;
                s.level = levelData.current || (typeof d.level === 'number' ? d.level : 1);
                s.levelName = levelData.name || d.level_name || 'Bronze';
                s.xpNext = s.xp + (levelData.xp_to_next || d.xp_to_next_level || 500);
            }
            if (badgesRes.success && badgesRes.data) s.badges = (badgesRes.data.earned || []).length;
            if (watchlistRes.success && watchlistRes.data) {
                s.favorites = watchlistRes.meta?.total || watchlistRes.data?.total || (Array.isArray(watchlistRes.data) ? watchlistRes.data.length : 0);
            }
            if (statsRes.success && statsRes.data) s.events = statsRes.data.events?.past || statsRes.data.events_attended || 0;
        } catch (e) {
            console.warn('Failed to load stats:', e.message);
        }

        document.getElementById('stat-badges').textContent = this.formatNumber(s.badges);
        document.getElementById('tile-points').textContent = `${this.formatNumber(s.points)} disponibile`;

        const pct = Math.max(0, Math.min(100, s.xpNext ? (s.xp / s.xpNext) * 100 : 0));
        document.getElementById('user-level').textContent = s.level;
        document.getElementById('user-badge').textContent = s.levelName;
        document.getElementById('level-pill').setAttribute('aria-label', `Nivel ${s.level} · ${s.levelName}, ${this.formatNumber(s.xp)} din ${this.formatNumber(s.xpNext)} XP`);
        document.getElementById('level-progress').style.width = pct + '%';
        document.getElementById('level-bar').setAttribute('aria-valuenow', String(Math.round(pct)));
        document.getElementById('level-remaining').textContent = `${this.formatNumber(Math.max(0, s.xpNext - s.xp))} XP până la nivelul ${s.level + 1}`;
    },

    // ───────────────── bilete viitoare (bloc mare + listă)
    async loadUpcoming() {
        let events = [];
        try {
            const res = await AmbiletAPI.customer.getAllTickets('upcoming');
            const tickets = (res.data?.tickets || []).filter((t) => t.event && t.event.is_upcoming !== false);
            const byEvent = new Map();
            tickets.forEach((t) => {
                const k = t.event.id ?? t.event.name;
                if (!byEvent.has(k)) byEvent.set(k, { event: t.event, n: 0 });
                byEvent.get(k).n++;
            });
            events = [...byEvent.values()].sort((a, b) => String(a.event.date || '9999').localeCompare(String(b.event.date || '9999')));
        } catch (e) {
            console.warn('Tickets failed, trying upcoming events:', e.message);
            try {
                const r = await AmbiletAPI.customer.getUpcomingEvents(5);
                const list = r.data?.upcoming_events || r.data || [];
                if (Array.isArray(list)) events = list.map((x) => ({ event: x.event || x, n: x.tickets_count || x.ticket_count || 0 }));
            } catch (e2) { /* listă goală */ }
        }
        this.renderSummary(events);
        this.renderNext(events[0]);
        // primul e deja în blocul mare; aici rămân celelalte
        this.renderUpcomingList(events.slice(1, 6), events.length);
    },

    startsAt(ev) {
        if (!ev?.date) return null;
        const d = String(ev.date).slice(0, 10);
        const t = ev.time ? String(ev.time).slice(0, 5) : '00:00';
        const dt = new Date(d + 'T' + t);
        return isNaN(dt) ? null : dt;
    },

    daysTo(ev) {
        const s = this.startsAt(ev);
        if (!s) return null;
        const a = new Date(); a.setHours(0, 0, 0, 0);
        const b = new Date(s); b.setHours(0, 0, 0, 0);
        return Math.max(0, Math.round((b - a) / 864e5));
    },

    inDays(n) {
        return n === 0 ? 'Azi' : n === 1 ? 'Mâine' : `în ${n} zile`;
    },

    place(ev) {
        const venue = typeof ev.venue === 'object' ? (ev.venue?.name || '') : (ev.venue || '');
        const city = typeof ev.city === 'object' ? (ev.city?.name || '') : (ev.city || '');
        return [venue, city].filter(Boolean).join(', ');
    },

    dayLabel(ev) {
        const s = this.startsAt(ev);
        if (!s) return ev.date_formatted || '';
        return s.toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' });
    },

    poster(ev, cls = '') {
        const img = ev.image ? (typeof getStorageUrl === 'function' ? getStorageUrl(ev.image) : ev.image) : '';
        return `<div class="ab-poster ${cls}">${img ? `<img src="${this.esc(img)}" alt="" loading="lazy">` : `<span>${this.esc(ev.name || ev.title || '')}</span>`}</div>`;
    },

    renderNext(item) {
        const box = document.getElementById('next-event');
        if (!item) { box.hidden = true; return; }
        const ev = item.event;
        const start = this.startsAt(ev);
        const ms = start ? Math.max(0, start - new Date()) : 0;
        const days = Math.floor(ms / 864e5), hours = Math.floor(ms / 36e5) % 24;
        const time = ev.time ? String(ev.time).slice(0, 5) : '';
        const n = item.n || 0;
        box.innerHTML = this.poster(ev) +
            '<div class="body">' +
            '<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">' +
            `<div style="min-width:0"><p class="ab-eyebrow">Următorul tău eveniment</p><h2 id="next-title">${this.esc(ev.name || ev.title || 'Eveniment')}</h2></div>` +
            (start ? `<div class="ab-count num" aria-label="Începe în ${days} zile și ${hours} ore"><div><b>${days}</b><small>zile</small></div><div><b>${hours}</b><small>ore</small></div></div>` : '') +
            '</div>' +
            '<div class="ab-meta">' +
            `<span>${this.icon('calendar')}${this.esc(this.dayLabel(ev))}</span>` +
            (time ? `<span>${this.icon('clock')}${this.esc(time)}</span>` : '') +
            (this.place(ev) ? `<span>${this.icon('map-pin')}${this.esc(this.place(ev))}</span>` : '') +
            '</div>' +
            '<div class="ab-actions">' +
            `<a class="ab-btn primary" href="/cont/bilete#intrare">${this.icon('qr-code')}Arată ${n === 1 ? 'biletul' : 'biletele'} la intrare</a>` +
            `<a class="ab-btn" href="/cont/bilete">${n ? n + (n === 1 ? ' bilet' : ' bilete') + ' · ' : ''}vezi toate</a>` +
            '</div></div>';
        box.hidden = false;
    },

    renderSummary(events) {
        const tickets = events.reduce((a, x) => a + (x.n || 0), 0);
        const sub = document.getElementById('welcome-sub');
        if (!events.length) {
            sub.textContent = 'Nu ai bilete la evenimente care urmează.';
        } else {
            const ev = events.length === 1 ? 'un eveniment' : `${events.length} evenimente`;
            sub.innerHTML = tickets
                ? `Ai <b class="num">${tickets} ${tickets === 1 ? 'bilet' : 'bilete'}</b> la ${ev} care ${events.length === 1 ? 'urmează' : 'urmează'}.`
                : `Ai bilete la ${ev} care urmează.`;
        }
        document.getElementById('tile-tickets').textContent = tickets ? `${tickets} ${tickets === 1 ? 'bilet' : 'bilete'}, PDF` : 'PDF';
    },

    renderUpcomingList(items, total) {
        const box = document.getElementById('upcoming-events');
        if (!items.length) {
            // cu un singur eveniment, blocul mare spune tot; fără niciunul, îndemnăm spre evenimente
            if (total) { document.getElementById('upcoming-card').hidden = true; return; }
            box.innerHTML = '<div class="ab-empty" style="padding:20px"><p style="color:#64748B">Nu ai evenimente programate</p><a href="/evenimente" class="ab-btn primary sm">Descoperă evenimente</a></div>';
            document.getElementById('up-title').textContent = 'Evenimentele tale';
            return;
        }
        box.innerHTML = items.map(({ event: ev, n }) => {
            const s = this.startsAt(ev);
            const k = this.daysTo(ev);
            const time = ev.time ? ', ' + String(ev.time).slice(0, 5) : '';
            return `<a class="ab-up" href="/bilete/${this.esc(ev.slug || ev.id || '')}">` +
                `<div class="ab-date"><b class="num">${s ? s.getDate() : '–'}</b><small>${s ? this.MONTHS[s.getMonth()] : ''}</small></div>` +
                `<div style="min-width:0"><h3>${this.esc(ev.name || ev.title || '')}</h3><p class="s">${this.esc(this.dayLabel(ev) + time)}${this.place(ev) ? ' · ' + this.esc(this.place(ev)) : ''}</p></div>` +
                '<div class="chips">' +
                (k !== null ? `<span class="ab-chip ${k <= 7 ? 'ok' : 'warn'} dot num">${this.inDays(k)}</span>` : '') +
                (n ? `<span class="ab-chip red num">${n} ${n === 1 ? 'bilet' : 'bilete'}</span>` : '') +
                '</div></a>';
        }).join('');
    },

    // ───────────────── recomandări
    async loadRecommended() {
        // Promovatele întâi, completate până la 6 cu evenimentele obișnuite
        let events = [];
        const seen = new Set();
        for (const params of [{ limit: 6, promoted: true }, { limit: 12 }]) {
            if (events.length >= 6) break;
            try {
                const res = await AmbiletAPI.get('/events', params);
                const list = res.data?.data || res.data || [];
                (Array.isArray(list) ? list : []).forEach((ev) => {
                    const k = ev.id ?? ev.slug;
                    if (events.length < 6 && !seen.has(k)) { seen.add(k); events.push(ev); }
                });
            } catch (e) { /* încearcă lista simplă */ }
        }
        const box = document.getElementById('recommended-events');
        if (!events.length || typeof AmbiletEventCard === 'undefined') {
            box.innerHTML = '<p style="grid-column:1/-1;color:#64748B;padding:8px 0"><a href="/evenimente" style="color:#A51C30;font-weight:700">Descoperă evenimente noi</a></p>';
            return;
        }
        box.innerHTML = events.slice(0, 6).map((raw) => {
            const e = AmbiletEventCard.normalizeEvent(raw);
            const url = e.redirectUrl || '/bilete/' + (e.slug || e.id);
            const img = e.posterImage || e.image;
            const src = img ? (typeof getStorageUrl === 'function' ? getStorageUrl(img) : img) : '';
            const when = e.isDateRange ? (e.dateRangeFormatted || '') : (e.day ? `${e.day} ${String(e.month || '').toLowerCase()}` : '');
            const price = e.isSoldOut ? 'Sold out' : (e.minPrice > 0 ? `de la ${e.minPrice} lei` : '');
            const meta = [when, e.venueCity || e.venueName, price].filter(Boolean).join(' · ');
            return `<a href="${this.esc(url)}"><div class="ab-poster">${src ? `<img src="${this.esc(src)}" alt="" loading="lazy">` : `<span>${this.esc(e.title)}</span>`}</div>` +
                `<div><b>${this.esc(e.title)}</b><small class="num">${this.esc(meta)}</small></div></a>`;
        }).join('');
    },

    // ───────────────── anul în cifre (aceleași date ca pagina de profil)
    async loadYear() {
        let d = null;
        try {
            const res = await AmbiletAPI.customer.getProfileData();
            d = res?.data || null;
        } catch (e) { /* rămâne cu zero */ }
        const y = d?.year_summary || {};
        const year = y.year || d?.activity_year || new Date().getFullYear();
        const months = Array.from({ length: 12 }, (_, i) => Number((d?.activity_data || [])[i]?.count) || 0);
        const events = Number(y.events) || months.reduce((a, b) => a + b, 0);
        const max = Math.max(...months);
        document.getElementById('year-label').textContent = year;
        document.getElementById('year-events').textContent = this.formatNumber(events);
        document.getElementById('year-events-label').textContent = `${events === 1 ? 'eveniment' : 'evenimente'} în ${year}`;
        document.getElementById('year-cities').textContent = y.cities != null ? this.formatNumber(y.cities) : '–';
        document.getElementById('year-month').textContent = y.top_month || (max ? this.MONTHS[months.indexOf(max)] : '–');
        document.getElementById('year-spark').innerHTML = months.map((v) =>
            `<i class="${v && v === max ? 'mx' : v ? '' : 'z'}" style="height:${v ? Math.round(8 + (v / (max || 1)) * 30) : 4}px"></i>`).join('');
    },

    // ───────────────── badge-uri
    async loadBadges() {
        let badges = [];
        try {
            const res = await AmbiletAPI.customer.getBadges();
            badges = (res.data?.earned || []).slice(0, 3);
        } catch (e) { /* gol */ }
        const box = document.getElementById('recent-badges');
        if (!badges.length) {
            box.innerHTML = '<p style="color:#64748B;font-size:13px">Nu ai badge-uri încă. <a href="/cont/puncte" style="color:#A51C30;font-weight:700">Vezi cum le obții</a></p>';
            return;
        }
        box.innerHTML = badges.map((b, i) => {
            const icon = String(b.icon || b.icon_url || '');
            const isImg = /^(https?:)?\/\//.test(icon) || icon.startsWith('/');
            const when = b.earned_at ? new Date(b.earned_at).toLocaleDateString('ro-RO', { month: 'short', year: 'numeric' }) : '';
            return `<div class="ab-badge"><div class="medal" style="background:${this.tone(i)}">${isImg ? `<img src="${this.esc(icon)}" alt="">` : this.icon('trophy')}</div>` +
                `<div style="min-width:0"><b>${this.esc(b.name || b.title || 'Badge')}</b><small>${this.esc(b.description || (when ? 'Obținut în ' + when : ''))}</small></div></div>`;
        }).join('');
    },

    // ───────────────── artiști preferați
    async loadArtists() {
        let artists = [];
        try {
            const res = await AmbiletAPI.getFavoriteArtists();
            artists = Array.isArray(res.data) ? res.data : [];
        } catch (e) { /* gol */ }
        const box = document.getElementById('favorite-artists');
        if (!artists.length) {
            box.innerHTML = '<span style="color:#64748B;font-size:13px">Nu ai artiști preferați încă.</span>';
            return;
        }
        const shown = artists.slice(0, 6);
        box.innerHTML = shown.map((a, i) => {
            const img = a.image || a.image_url || '';
            return `<a href="/artist/${this.esc(a.slug || a.id)}"><span class="ab-dot-ava" style="background:${this.tone(i)}">${img ? `<img src="${this.esc(img)}" alt="">` : this.esc(this.initials(a.name))}</span>${this.esc(a.name)}</a>`;
        }).join('') + (artists.length > shown.length ? `<a class="more" href="/cont/favorite">+${artists.length - shown.length} alții</a>` : '');
    },

    // ───────────────── de făcut
    dismissed(key) {
        try { return localStorage.getItem('amb_todo_' + key) === '1'; } catch (e) { return false; }
    },

    async loadTodo() {
        const items = [];
        try {
            const [profile, twofa] = await Promise.all([
                AmbiletAPI.customer.getProfile().catch(() => null),
                AmbiletAPI.get('/customer/2fa/status').catch(() => null),
            ]);
            const c = profile?.data?.customer;
            if (c && c.email_verified === false && !this.dismissed('email')) {
                items.push({ key: 'email', icon: 'mail', title: 'Confirmă adresa de email', text: `Ți-am trimis un link pe ${c.email}. Fără el nu poți recupera contul.`, btn: 'Retrimite emailul', email: c.email });
            }
            if (twofa?.data && twofa.data.two_factor_active === false && !this.dismissed('twofa')) {
                items.push({ key: 'twofa', icon: 'shield-check', title: 'Protejează contul cu doi pași', text: 'La autentificare îți cerem și un cod din aplicația de pe telefon.', btn: 'Activează', href: '/cont/setari#securitate' });
            }
        } catch (e) { /* fără listă */ }
        this.todo = items;
        this.renderTodo();
    },

    renderTodo() {
        const section = document.getElementById('todo-section');
        const list = document.getElementById('todo-list');
        const items = (this.todo || []).filter((x) => !this.dismissed(x.key));
        if (!items.length) { section.hidden = true; return; }
        list.innerHTML = items.map((x) => `<div class="ab-alert">
            ${this.icon(x.icon)}
            <div class="tx"><b>${this.esc(x.title)}</b> <span>${this.esc(x.text)}</span></div>
            ${x.href ? `<a class="ab-btn sm" href="${x.href}">${this.esc(x.btn)}</a>` : `<button type="button" class="ab-btn sm" data-todo-go="${x.key}">${this.esc(x.btn)}</button>`}
            <button type="button" class="x" data-todo-x="${x.key}" aria-label="Ascunde: ${this.esc(x.title)}">${this.icon('x')}</button>
        </div>`).join('');
        section.hidden = false;
    },

    async resendVerification(btn) {
        const item = (this.todo || []).find((x) => x.key === 'email');
        if (!item) return;
        btn.setAttribute('aria-busy', 'true');
        btn.textContent = 'Se trimite…';
        try {
            await AmbiletAPI.customer.resendVerification(item.email);
            btn.textContent = 'Email retrimis';
        } catch (e) {
            btn.removeAttribute('aria-busy');
            btn.textContent = 'Retrimite emailul';
            AmbiletNotifications.error(e.message || 'Nu am putut trimite emailul. Încearcă mai târziu.');
        }
    },

    bind() {
        document.getElementById('dashboard-root').addEventListener('click', (e) => {
            const x = e.target.closest('[data-todo-x]');
            if (x) {
                try { localStorage.setItem('amb_todo_' + x.dataset.todoX, '1'); } catch (err) { /* doar pentru sesiunea asta */ }
                this.todo = (this.todo || []).filter((t) => t.key !== x.dataset.todoX);
                this.renderTodo();
                return;
            }
            const go = e.target.closest('[data-todo-go="email"]');
            if (go) this.resendVerification(go);
        });
    },
};

document.addEventListener('DOMContentLoaded', () => { UserDashboard.bind(); UserDashboard.init(); });
