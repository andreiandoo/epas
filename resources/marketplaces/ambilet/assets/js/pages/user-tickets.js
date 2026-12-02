const UserTickets = {
    tickets: { upcoming: [], past: [] },
    qrCodes: {}, // Cache generated QR codes

    async init() {
        if (!AmbiletAuth.isAuthenticated()) {
            window.location.href = '/autentificare?redirect=/cont/bilete';
            return;
        }
        this.loadUserInfo();
        this.bindUi();
        await this.loadTickets();
    },

    loadUserInfo() {
        const user = AmbiletAuth.getUser();
        if (user) {
            const initials = user.name?.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() || 'U';
            const avatar = document.getElementById('header-user-avatar');
            if (avatar) avatar.innerHTML = `<span class="text-sm font-bold text-white">${initials}</span>`;
            const points = document.getElementById('header-user-points');
            if (points) points.textContent = (user.points || 0).toLocaleString();
        }
    },

    async loadTickets() {
        try {
            // Use getAllTickets to get all tickets (upcoming + past)
            const response = await AmbiletAPI.customer.getAllTickets('all');
            if (response.success && response.data) {
                const tickets = response.data.tickets || response.data || [];
                // API already provides is_upcoming flag
                this.tickets.upcoming = tickets.filter(t => t.event?.is_upcoming === true);
                this.tickets.past = tickets.filter(t => t.event?.is_upcoming === false);
                // Sort upcoming by date ASC (closest events first)
                this.tickets.upcoming.sort((a, b) => new Date(a.event?.date) - new Date(b.event?.date));
                // Sort past by date DESC (most recent first)
                this.tickets.past.sort((a, b) => new Date(b.event?.date) - new Date(a.event?.date));
            } else {
                console.warn('No ticket data in API response');
                this.tickets.upcoming = [];
                this.tickets.past = [];
            }
        } catch (error) {
            console.error('Error loading tickets:', error);
            this.tickets.upcoming = [];
            this.tickets.past = [];
        }

        document.getElementById('upcoming-count').textContent = this.tickets.upcoming.length;
        document.getElementById('past-count').textContent = this.tickets.past.length;

        this.renderUpcoming();
        this.renderPast();

        const sub = document.getElementById('tickets-summary');
        if (sub) {
            const events = this.group(this.tickets.upcoming).length;
            sub.textContent = events
                ? events + (events === 1 ? ' eveniment viitor' : ' evenimente viitoare') + ' · ' + this.tickets.upcoming.length + (this.tickets.upcoming.length === 1 ? ' bilet' : ' bilete')
                : 'Biletele tale, gata de arătat la intrare.';
        }

        if (this.tickets.upcoming.length === 0 && this.tickets.past.length === 0) {
            document.getElementById('tickets-tabs').hidden = true;
            document.getElementById('tab-upcoming').hidden = true;
            document.getElementById('empty-state').hidden = false;
        }
    },


    // Generate QR code using QRCode.js library (with fallback to external API)
    async generateQRCode(code, elementId) {
        const element = document.getElementById(elementId);
        if (!element) return;

        // Check cache first
        if (this.qrCodes[code]) {
            element.innerHTML = '';
            element.appendChild(this.qrCodes[code].cloneNode(true));
            return;
        }

        // Check if QRCode library is available
        if (typeof QRCode !== 'undefined' && QRCode.toCanvas) {
            try {
                const canvas = document.createElement('canvas');
                await QRCode.toCanvas(canvas, code, {
                    width: 120,
                    margin: 0,
                    color: { dark: '#181622', light: '#ffffff' }
                });
                this.qrCodes[code] = canvas;
                element.innerHTML = '';
                element.appendChild(canvas);
                return;
            } catch (error) {
                console.warn('QR canvas generation failed, using API fallback:', error.message);
            }
        }

        // Fallback to external API (always works, no JS library needed)
        const img = document.createElement('img');
        img.src = `https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=${encodeURIComponent(code)}&color=181622&margin=0`;
        img.alt = 'QR';
        img.className = 'w-full h-full';
        img.style.maxWidth = '120px';
        this.qrCodes[code] = img;
        element.innerHTML = '';
        element.appendChild(img);
    },

    // Format date display — handles festivals/multi-day (start - end), single day uses start only
    formatDateDisplay(event) {
        const start = event.date_formatted || (event.date ? this.formatDateShort(event.date) : '');
        if (event.end_date_formatted && event.end_date_formatted !== start) {
            return `${start} - ${event.end_date_formatted}`;
        }
        return start;
    },

    // Format time display with doors. Returns empty string for multi-day events
    // because a single start–end time across different dates is meaningless.
    formatTimeDisplay(event) {
        if (event.end_date && event.end_date !== event.date) {
            return ''; // multi-day: hide time, the date range tells the story
        }
        // The API sends "19:00:00"; only hours and minutes are shown.
        const hm = (t) => String(t).slice(0, 5);
        let timeStr = '';
        if (event.time) {
            timeStr = hm(event.time);
            if (event.doors_time) {
                timeStr += ` (Porți: ${hm(event.doors_time)})`;
            }
            if (event.end_time) {
                timeStr += ` - ${hm(event.end_time)}`;
            }
        } else if (event.doors_time) {
            timeStr = `Porți: ${hm(event.doors_time)}`;
        }
        return timeStr;
    },

    // ---------------------------------------------------------------- afișare (redesign 01.12.2026)

    ui: { query: '', open: {}, entry: null },

    icon(name, style) {
        const P = {
            cal: '<path d="M8 3v3M16 3v3M4 9h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/>',
            clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            pin: '<path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
            route: '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3 3 0 000-6H9a3 3 0 010-6h7"/>',
            qr: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v7h-4M14 21h.01"/>',
            send: '<path d="M4 12h12M12 6l6 6-6 6"/><path d="M20 5v14"/>',
            file: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 12v6M9 15l3 3 3-3"/>',
            print: '<path d="M7 8V3h10v5M7 17H5a2 2 0 01-2-2v-5a2 2 0 012-2h14a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="7" y="14" width="10" height="7" rx="1"/>',
            down: '<path d="M6 9l6 6 6-6"/>',
            up: '<path d="M18 15l-6-6-6 6"/>',
            x: '<path d="M6 6l12 12M18 6L6 18"/>',
            left: '<path d="M15 18l-6-6 6-6"/>',
            right: '<path d="M9 18l6-6-6-6"/>',
            search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
            star: '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
            check: '<path d="M5 12l5 5L20 7"/>',
            sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            ticket: '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/>'
        };
        return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"' + (style ? ' style="' + style + '"' : '') + '>' + (P[name] || '') + '</svg>';
    },

    esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    group(list) {
        const map = {};
        list.forEach((t) => {
            const id = t.event?.id || 'unknown';
            if (!map[id]) map[id] = { event: t.event || {}, tickets: [] };
            map[id].tickets.push(t);
        });
        return Object.values(map);
    },

    startsAt(event) {
        if (!event.date) return null;
        const d = new Date(String(event.date).slice(0, 10) + 'T' + (event.time ? String(event.time).slice(0, 5) : '00:00'));
        return isNaN(d.getTime()) ? null : d;
    },

    poster(event) {
        return event.image
            ? '<div class="ab-poster"><img src="' + getStorageUrl(event.image) + '" alt="" loading="lazy"></div>'
            : '<div class="ab-poster"><span>' + this.esc(event.name || 'Eveniment') + '</span></div>';
    },

    seatText(seat) {
        if (!seat) return '';
        return [seat.section_name, seat.row_label ? 'Rând ' + seat.row_label : '', seat.seat_number ? 'Loc ' + seat.seat_number : ''].filter(Boolean).join(' · ');
    },

    stub(t, gi, ti) {
        const used = t.status === 'used' || t.checked_in;
        const qrId = 'qr-' + gi + '-' + String(t.code).replace(/[^a-zA-Z0-9]/g, '');
        const status = used ? 'Folosit' : (t.status === 'valid' ? 'Valid' : this.esc(t.status || ''));
        return '<div class="ab-stub' + (used ? ' used' : '') + '" role="button" tabindex="0" data-entry="' + gi + ':' + ti + '" aria-label="Deschide biletul ' + this.esc(t.code) + ' pe tot ecranul">' +
            '<div class="qr" id="' + qrId + '" data-qr="' + this.esc(t.code) + '"></div>' +
            '<div style="min-width:0">' +
            '<div class="row"><span class="t">' + this.esc(t.type || 'Bilet') + '</span><span class="ab-chip' + (t.status === 'valid' && !used ? ' ok' : '') + '">' + status + '</span></div>' +
            '<div class="s">' + (t.attendee_name ? this.esc(t.attendee_name) : 'Fără nume pe bilet') + '</div>' +
            '<div class="s code">' + this.esc(t.code) + (t.ticket_series ? ' · Serie ' + this.esc(t.ticket_series) : '') + '</div>' +
            (t.seat ? '<span class="seat">' + this.esc(this.seatText(t.seat)) + '</span>' : '') +
            '<div><span class="pdf" role="button" tabindex="0" data-pdf="' + Number(t.id) + '">' + this.icon('file', 'width:14px;height:14px') + 'PDF</span></div>' +
            '</div></div>';
    },

    actions(gi, event) {
        const maps = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent([event.venue, event.city].filter(Boolean).join(' '));
        return '<div class="ab-actions">' +
            '<button type="button" class="ab-btn sm" data-act="calendar" data-g="' + gi + '">' + this.icon('cal') + 'Adaugă în calendar</button>' +
            (event.venue ? '<a class="ab-btn sm" href="' + maps + '" target="_blank" rel="noopener">' + this.icon('route') + 'Cum ajung</a>' : '') +
            '<button type="button" class="ab-btn sm" data-act="transfer" data-g="' + gi + '">' + this.icon('send') + 'Transferă</button>' +
            '<button type="button" class="ab-btn sm" data-act="print" data-g="' + gi + '">' + this.icon('print') + 'Printează</button>' +
            '</div>';
    },

    place(e) {
        return e.venue ? this.esc(e.venue) + (e.city ? ', ' + this.esc(e.city) : '') : '';
    },

    renderUpcoming() {
        const container = document.getElementById('tab-upcoming');
        const groups = this.group(this.tickets.upcoming);
        this.eventGroups = groups;

        if (!groups.length) {
            container.innerHTML = '<div class="ab-card ab-empty"><div class="ico">' + this.icon('ticket') + '</div><b>Nu ai bilete pentru evenimente viitoare</b>' +
                '<a class="ab-btn primary" href="/evenimente">Descoperă evenimente</a></div>';
            return;
        }

        const now = new Date();
        const first = groups[0];
        const ev = first.event;
        const start = this.startsAt(ev);
        const ms = start ? Math.max(0, start - now) : 0;
        const days = Math.floor(ms / 864e5);
        const hours = Math.floor(ms / 36e5) % 24;
        const time = this.formatTimeDisplay(ev);
        const q = this.ui.query.trim().toLowerCase();
        const rest = groups.map((g, gi) => ({ g, gi })).slice(1)
            .filter(({ g }) => !q || [g.event.name, g.event.venue, g.event.city].join(' ').toLowerCase().includes(q));

        let html = '<section class="ab-card ab-next" aria-labelledby="next-title">' + this.poster(ev) +
            '<div class="body">' +
            '<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">' +
            '<div style="min-width:0"><p class="ab-eyebrow">Următorul tău eveniment</p><h2 id="next-title">' + this.esc(ev.name || 'Eveniment') + '</h2></div>' +
            (start ? '<div class="ab-count num" aria-label="Începe în ' + days + ' zile și ' + hours + ' ore"><div><b>' + days + '</b><small>zile</small></div><div><b>' + hours + '</b><small>ore</small></div></div>' : '') +
            '</div>' +
            '<div class="ab-meta"><span>' + this.icon('cal') + this.esc(this.formatDateDisplay(ev)) + '</span>' +
            (time ? '<span>' + this.icon('clock') + this.esc(time) + '</span>' : '') +
            (ev.venue ? '<span>' + this.icon('pin') + this.place(ev) + '</span>' : '') + '</div>' +
            '<div class="ab-actions"><button type="button" class="ab-btn primary" data-entry="0:0">' + this.icon('qr') + 'Arată ' + (first.tickets.length > 1 ? 'biletele' : 'biletul') + ' la intrare</button></div>' +
            this.actions(0, ev) +
            '<div class="ab-stubs">' + first.tickets.map((t, ti) => this.stub(t, 0, ti)).join('') + '</div>' +
            '</div></section>';

        if (groups.length > 1) {
            html += '<div class="ab-toolbar"><div class="ab-title"><h2>Alte evenimente</h2></div>' +
                (groups.length > 3 ? '<label class="ab-search">' + this.icon('search') + '<input id="ab-ticket-search" type="search" placeholder="Caută eveniment sau oraș" value="' + this.esc(this.ui.query) + '" aria-label="Caută în bilete"></label>' : '') +
                '</div>';

            html += rest.length ? rest.map(({ g, gi }) => {
                const e = g.event;
                const open = !!this.ui.open[gi];
                const s = this.startsAt(e);
                const inDays = s ? Math.max(0, Math.ceil((s - now) / 864e5)) : null;
                const t = this.formatTimeDisplay(e);
                return '<section class="ab-card ab-ev"><div class="ab-ev-head">' + this.poster(e) +
                    '<div style="min-width:0"><div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px">' +
                    (inDays !== null ? '<span class="ab-chip ' + (inDays <= 7 ? 'ok' : 'warn') + ' dot num">' + (inDays === 0 ? 'azi' : 'peste ' + inDays + (inDays === 1 ? ' zi' : ' zile')) + '</span>' : '') +
                    '<span class="ab-chip">' + g.tickets.length + (g.tickets.length === 1 ? ' bilet' : ' bilete') + '</span></div>' +
                    '<h3>' + this.esc(e.name || 'Eveniment') + '</h3>' +
                    '<div class="ab-meta" style="margin-top:6px;font-size:13px"><span>' + this.icon('cal') + this.esc(this.formatDateDisplay(e)) + (t ? ', ' + this.esc(t) : '') + '</span>' +
                    (e.venue ? '<span>' + this.icon('pin') + this.place(e) + '</span>' : '') + '</div></div>' +
                    '<button type="button" class="ab-btn sm" data-toggle="' + gi + '" aria-expanded="' + open + '">' + (open ? 'Ascunde biletele' : 'Vezi biletele') + this.icon(open ? 'up' : 'down') + '</button>' +
                    '</div>' +
                    (open ? '<div class="ab-ev-body"><div class="ab-actions"><button type="button" class="ab-btn sm primary" data-entry="' + gi + ':0">' + this.icon('qr') + 'Arată la intrare</button></div>' +
                        this.actions(gi, e) + '<div class="ab-stubs">' + g.tickets.map((tk, ti) => this.stub(tk, gi, ti)).join('') + '</div></div>' : '') +
                    '</section>';
            }).join('') : '<div class="ab-card ab-empty"><div class="ico">' + this.icon('search') + '</div><b>Niciun eveniment pentru „' + this.esc(this.ui.query) + '”</b>' +
                '<button type="button" class="ab-btn sm" data-act="clear-search">Șterge căutarea</button></div>';
        }

        html += '<p class="ab-note">Biletele merg și fără internet: deschide-le o dată înainte de eveniment sau descarcă PDF-ul. La intrare, mărește luminozitatea ecranului.</p>';
        container.innerHTML = html;

        setTimeout(() => {
            container.querySelectorAll('[data-qr]').forEach((el) => this.generateQRCode(el.dataset.qr, el.id));
        }, 50);
    },

    renderPast() {
        const container = document.getElementById('tab-past');
        const groups = this.group(this.tickets.past);
        if (!groups.length) {
            container.innerHTML = '<div class="ab-card ab-empty"><b>Nu ai bilete pentru evenimente trecute</b></div>';
            return;
        }
        container.innerHTML = '<section class="ab-card">' + groups.map((g) => {
            const e = g.event;
            const went = g.tickets.some((t) => t.checked_in || t.status === 'used');
            return '<div class="ab-past">' + this.poster(e) +
                '<div style="min-width:0"><h3>' + this.esc(e.name || 'Eveniment') + '</h3>' +
                '<p style="color:#64748B;font-size:13px">' + this.esc(this.formatDateDisplay(e)) + (e.venue ? ' · ' + this.esc(e.venue) : '') + ' · ' + g.tickets.length + (g.tickets.length === 1 ? ' bilet' : ' bilete') + '</p>' +
                '<div style="margin-top:6px">' + (went ? '<span class="ab-chip ok">' + this.icon('check', 'width:14px;height:14px') + 'Ai participat</span>' : '<span class="ab-chip">Fără scanare la intrare</span>') + '</div></div>' +
                (went && e.id ? '<a class="ab-btn sm" href="/cont/scrie-recenzie?event=' + encodeURIComponent(e.id) + '">' + this.icon('star') + 'Lasă o recenzie</a>' : '<span></span>') +
                '</div>';
        }).join('') + '</section>';
    },

    showTab(tabName) {
        document.getElementById('tab-upcoming').hidden = tabName !== 'upcoming';
        document.getElementById('tab-past').hidden = tabName !== 'past';
        document.querySelectorAll('[data-tab]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === tabName)));
    },

    expandTickets(idx) {
        this.ui.open[idx] = true;
        this.renderUpcoming();
    },

    // Format seat info for display
    formatSeatInfo(seat) {
        if (!seat) return '';
        return [seat.section_name, seat.row_label ? 'R' + seat.row_label : '', seat.seat_number ? 'Loc ' + seat.seat_number : ''].filter(Boolean).join(' / ');
    },

    // Ecran de intrare: QR mare, pe rând pentru fiecare bilet al evenimentului
    showEntry(gi, ti) {
        const g = this.eventGroups?.[gi];
        if (!g) return;
        this.hideQRModal();
        this.ui.entry = { gi, i: ti };
        const el = document.createElement('div');
        el.className = 'ab-entry';
        el.id = 'ab-entry';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'Biletele la intrare');
        document.body.appendChild(el);
        document.body.style.overflow = 'hidden';
        this._entryKey = (e) => {
            if (e.key === 'Escape') this.hideQRModal();
            if (e.key === 'ArrowRight') this.moveEntry(1);
            if (e.key === 'ArrowLeft') this.moveEntry(-1);
        };
        document.addEventListener('keydown', this._entryKey);
        el.addEventListener('click', (e) => {
            if (e.target.closest('[data-close]')) this.hideQRModal();
            else if (e.target.closest('[data-next]')) this.moveEntry(1);
            else if (e.target.closest('[data-prev]')) this.moveEntry(-1);
        });
        this.drawEntry().then(() => el.querySelector('[data-close]')?.focus());
    },

    moveEntry(d) {
        const g = this.eventGroups?.[this.ui.entry?.gi];
        if (!g) return;
        this.ui.entry.i = (this.ui.entry.i + d + g.tickets.length) % g.tickets.length;
        this.drawEntry();
    },

    async drawEntry() {
        const el = document.getElementById('ab-entry');
        const g = this.eventGroups?.[this.ui.entry?.gi];
        if (!el || !g) return;
        const t = g.tickets[this.ui.entry.i];
        const n = g.tickets.length;
        el.innerHTML = '<button type="button" class="close" data-close aria-label="Închide">' + this.icon('x') + '</button>' +
            '<h3>' + this.esc(g.event.name || 'Eveniment') + '</h3>' +
            '<p class="s">' + this.esc(t.type || 'Bilet') + (t.attendee_name ? ' · ' + this.esc(t.attendee_name) : '') + '</p>' +
            '<div class="big" id="ab-entry-qr"></div>' +
            (t.seat ? '<span class="seat">' + this.esc(this.seatText(t.seat)) + '</span>' : '') +
            '<p class="s" style="font-family:ui-monospace,Menlo,Consolas,monospace">' + this.esc(t.code) + (t.ticket_series ? ' · Serie ' + this.esc(t.ticket_series) : '') + (n > 1 ? ' · ' + (this.ui.entry.i + 1) + ' din ' + n : '') + '</p>' +
            (n > 1 ? '<div class="nav"><button type="button" data-prev aria-label="Biletul anterior">' + this.icon('left') + '</button><button type="button" data-next aria-label="Biletul următor">' + this.icon('right') + '</button></div>' : '') +
            '<p class="tip">' + this.icon('sun', 'width:14px;height:14px;vertical-align:-2px') + ' Mărește luminozitatea ecranului pentru o scanare rapidă.</p>';
        const box = document.getElementById('ab-entry-qr');
        if (typeof QRCode !== 'undefined' && QRCode.toCanvas) {
            try {
                const canvas = document.createElement('canvas');
                await QRCode.toCanvas(canvas, t.code, { width: 300, margin: 1, color: { dark: '#181622', light: '#ffffff' } });
                box.appendChild(canvas);
                return;
            } catch (e) { /* imaginea de mai jos */ }
        }
        box.innerHTML = '<img src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' + encodeURIComponent(t.code) + '&color=181622&margin=0" alt="Cod QR ' + this.esc(t.code) + '">';
    },

    // Păstrat pentru apelurile vechi: deschide ecranul de intrare la biletul cerut
    showQRModal(code) {
        (this.eventGroups || []).some((g, gi) => g.tickets.some((t, ti) => {
            if (t.code === code) { this.showEntry(gi, ti); return true; }
            return false;
        }));
    },

    hideQRModal() {
        document.getElementById('ab-entry')?.remove();
        if (this._entryKey) document.removeEventListener('keydown', this._entryKey);
        this._entryKey = null;
        document.body.style.overflow = '';
    },

    bindUi() {
        const root = document.getElementById('tickets-root');
        if (!root || root._bound) return;
        root._bound = true;
        root.addEventListener('click', (e) => {
            const pdf = e.target.closest('[data-pdf]');
            if (pdf) { e.stopPropagation(); this.downloadTicketPDF(Number(pdf.dataset.pdf)); return; }
            const t = e.target.closest('[data-tab], [data-toggle], [data-entry], [data-act]');
            if (!t) return;
            if (t.dataset.tab) { this.showTab(t.dataset.tab); return; }
            if (t.dataset.toggle) { this.ui.open[t.dataset.toggle] = !this.ui.open[t.dataset.toggle]; this.renderUpcoming(); return; }
            if (t.dataset.entry) { const [gi, ti] = t.dataset.entry.split(':').map(Number); this.showEntry(gi, ti); return; }
            const gi = Number(t.dataset.g);
            if (t.dataset.act === 'calendar') this.showCalendarOptions(gi);
            else if (t.dataset.act === 'transfer') this.openTransferModal(gi);
            else if (t.dataset.act === 'print') this.printEventTickets(gi);
            else if (t.dataset.act === 'print-all') window.print();
            else if (t.dataset.act === 'clear-search') { this.ui.query = ''; this.renderUpcoming(); }
        });
        root.addEventListener('keydown', (e) => {
            if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-entry], [data-pdf]')) { e.preventDefault(); e.target.click(); }
        });
        root.addEventListener('input', (e) => {
            if (e.target.id !== 'ab-ticket-search') return;
            this.ui.query = e.target.value;
            const pos = e.target.selectionStart;
            this.renderUpcoming();
            const s = document.getElementById('ab-ticket-search');
            if (s) { s.focus(); s.setSelectionRange(pos, pos); }
        });
    },

    formatDate(dateStr) {
        if (!dateStr) return 'Dată necunoscută';
        const date = new Date(dateStr);
        if (isNaN(date.getTime())) return 'Dată necunoscută';
        const days = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];
        const months = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
        return `${days[date.getDay()]}, ${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
    },

    formatDateShort(dateStr) {
        if (!dateStr) return '—';
        const date = new Date(dateStr);
        if (isNaN(date.getTime())) return '—';
        const months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return `${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
    },

    // Show calendar options (Google Calendar or .ics download)
    showCalendarOptions(idx) {
        const group = this.eventGroups?.[idx];
        if (!group) return;

        const event = group.event;
        const tickets = group.tickets;

        // Create a simple dropdown menu
        const existingMenu = document.getElementById('calendar-dropdown');
        if (existingMenu) existingMenu.remove();

        const menu = document.createElement('div');
        menu.id = 'calendar-dropdown';
        menu.className = 'fixed inset-0 z-50 flex items-center justify-center bg-black/50';
        menu.onclick = (e) => { if (e.target === menu) menu.remove(); };

        menu.innerHTML = `
            <div class="bg-white rounded-2xl p-4 w-72 shadow-xl">
                <h3 class="text-lg font-bold text-secondary mb-4">Adaugă în calendar</h3>
                <div class="space-y-2">
                    <button onclick="UserTickets.addToGoogleCalendar(${idx}); document.getElementById('calendar-dropdown').remove();" class="w-full flex items-center gap-3 p-3 rounded-xl hover:bg-surface transition-colors">
                        <svg class="w-6 h-6" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                        <span class="font-medium text-secondary">Google Calendar</span>
                    </button>
                    <button onclick="UserTickets.addToCalendar(${idx}); document.getElementById('calendar-dropdown').remove();" class="w-full flex items-center gap-3 p-3 rounded-xl hover:bg-surface transition-colors">
                        <svg class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span class="font-medium text-secondary">Descarcă .ics</span>
                    </button>
                </div>
                <button onclick="document.getElementById('calendar-dropdown').remove();" class="mt-4 w-full py-2 text-sm text-muted hover:text-secondary transition-colors">Anulează</button>
            </div>
        `;

        document.body.appendChild(menu);
    },

    // Add to Google Calendar
    addToGoogleCalendar(idx) {
        const group = this.eventGroups?.[idx];
        if (!group) return;

        const event = group.event;
        const tickets = group.tickets;

        // Parse date
        let startDate;
        if (event.date) {
            startDate = new Date(event.date);
            if (event.time && !event.date.includes('T')) {
                const [hours, minutes] = event.time.split(':');
                startDate.setHours(parseInt(hours) || 19, parseInt(minutes) || 0);
            }
        } else {
            startDate = new Date();
        }

        // Calculate end time (use end_time if available, otherwise +3 hours)
        let endDate;
        if (event.end_time) {
            endDate = new Date(startDate);
            const [hours, minutes] = event.end_time.split(':');
            endDate.setHours(parseInt(hours), parseInt(minutes) || 0);
            // If end time is before start time, it's next day
            if (endDate < startDate) {
                endDate.setDate(endDate.getDate() + 1);
            }
        } else {
            endDate = new Date(startDate.getTime() + 3 * 60 * 60 * 1000);
        }

        // Format for Google Calendar
        const formatGoogleDate = (d) => {
            return d.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
        };

        const googleUrl = new URL('https://calendar.google.com/calendar/render');
        googleUrl.searchParams.set('action', 'TEMPLATE');
        googleUrl.searchParams.set('text', event.name || 'Eveniment');
        googleUrl.searchParams.set('dates', `${formatGoogleDate(startDate)}/${formatGoogleDate(endDate)}`);
        googleUrl.searchParams.set('details', `${tickets.length}x ${tickets[0]?.type || 'Bilet'}\n\nBilete achizitionate de pe AmBilet.ro`);
        googleUrl.searchParams.set('location', `${event.venue || ''}${event.city ? ', ' + event.city : ''}`);

        window.open(googleUrl.toString(), '_blank');

        if (typeof AmbiletNotifications !== 'undefined') {
            AmbiletNotifications.success('Se deschide Google Calendar...');
        }
    },

    addToCalendar(idx) {
        const group = this.eventGroups?.[idx];
        if (!group) return;

        const event = group.event;
        const tickets = group.tickets;
        const ticketCode = tickets[0]?.code || 'ticket';

        // Parse date - handle ISO format
        let startDate;
        if (event.date) {
            startDate = new Date(event.date);
            // If time is separate, add it
            if (event.time && !event.date.includes('T')) {
                const [hours, minutes] = event.time.split(':');
                startDate.setHours(parseInt(hours) || 19, parseInt(minutes) || 0);
            }
        } else {
            startDate = new Date();
        }

        // Calculate end time
        let endDate;
        if (event.end_time) {
            endDate = new Date(startDate);
            const [hours, minutes] = event.end_time.split(':');
            endDate.setHours(parseInt(hours), parseInt(minutes) || 0);
            if (endDate < startDate) {
                endDate.setDate(endDate.getDate() + 1);
            }
        } else {
            endDate = new Date(startDate.getTime() + 3 * 60 * 60 * 1000);
        }

        const formatICSDate = (d) => {
            return d.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
        };

        const icsContent = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AmBilet//Event Calendar//RO',
            'BEGIN:VEVENT',
            `DTSTART:${formatICSDate(startDate)}`,
            `DTEND:${formatICSDate(endDate)}`,
            `SUMMARY:${event.name || 'Eveniment'}`,
            `DESCRIPTION:${tickets.length}x ${tickets[0]?.type || 'Bilet'}`,
            `LOCATION:${event.venue || ''}${event.city ? ', ' + event.city : ''}`,
            'STATUS:CONFIRMED',
            `UID:${ticketCode}@ambilet.ro`,
            'END:VEVENT',
            'END:VCALENDAR'
        ].join('\r\n');

        const blob = new Blob([icsContent], { type: 'text/calendar;charset=utf-8' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `${(event.name || 'event').replace(/[^a-zA-Z0-9]/g, '_')}.ics`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        if (typeof AmbiletNotifications !== 'undefined') {
            AmbiletNotifications.success('Eveniment descărcat! Deschide fișierul .ics pentru a-l adăuga în calendar.');
        }
    },

    /**
     * Print tickets for a specific event group (1 ticket per A4 page)
     */
    async printEventTickets(idx) {
        const group = this.eventGroups?.[idx];
        if (!group) return;

        const event = group.event || {};
        const tickets = group.tickets || [];
        const timeDisplay = this.formatTimeDisplay(event);

        // Generate QR code data URLs for print
        const qrDataUrls = {};
        for (const t of tickets) {
            if (typeof QRCode !== 'undefined' && QRCode.toCanvas) {
                try {
                    const canvas = document.createElement('canvas');
                    await QRCode.toCanvas(canvas, t.code, {
                        width: 200,
                        margin: 1,
                        color: { dark: '#181622', light: '#ffffff' }
                    });
                    qrDataUrls[t.code] = canvas.toDataURL('image/png');
                    continue;
                } catch (e) {
                    // Fall through to API fallback
                }
            }
            qrDataUrls[t.code] = `https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=${encodeURIComponent(t.code)}&color=181622&margin=0`;
        }

        // Build print HTML - 1 ticket per A4 page
        const printHtml = `<!DOCTYPE html>
<html><head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bilete - ${event.name || 'Eveniment'}</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; color: #1a1a2e; }
    @page { size: A4; margin: 10mm; }
    .ticket-page { page-break-after: always; page-break-inside: avoid; min-height: 0; display: flex; flex-direction: column; justify-content: space-between; padding: 15px 0; }
    .ticket-page:last-child { page-break-after: avoid; }
    .ticket-header { text-align: center; border-bottom: 2px solid #e5e7eb; padding-bottom: 15px; }
    .event-name { font-size: 20px; font-weight: 700; margin-bottom: 6px; word-break: break-word; }
    .event-details { display: flex; justify-content: center; gap: 16px; flex-wrap: wrap; color: #4b5563; font-size: 13px; margin-top: 8px; }
    .event-details span { display: flex; align-items: center; gap: 4px; }
    .event-details .amb-icon { width: 14px; height: 14px; flex-shrink: 0; }
    .ticket-body { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; padding: 15px 0; }
    .qr-section { text-align: center; }
    .qr-section img { width: 180px; height: 180px; max-width: 50vw; }
    .ticket-code { font-family: monospace; font-size: 16px; font-weight: 700; margin-top: 6px; letter-spacing: 1px; }
    .ticket-info { text-align: center; }
    .ticket-type { font-size: 16px; font-weight: 600; color: #1a1a2e; }
    .ticket-seat { font-size: 13px; color: #4b5563; margin-top: 4px; }
    .ticket-attendee { font-size: 13px; color: #6b7280; margin-top: 4px; }
    .ticket-number { font-size: 11px; color: #9ca3af; }
    .ticket-footer { text-align: center; border-top: 1px solid #e5e7eb; padding-top: 12px; font-size: 10px; color: #9ca3af; }
    @media print {
        .ticket-page { height: auto; min-height: 0; overflow: hidden; break-inside: avoid; }
        .qr-section img { width: 160px; height: 160px; }
    }
</style>
</head><body>
${tickets.map((t, i) => {
    const seatInfo = t.seat ? [t.seat.section_name, t.seat.row_label ? 'Rând ' + t.seat.row_label : '', t.seat.seat_number ? 'Loc ' + t.seat.seat_number : ''].filter(Boolean).join(', ') : '';
    return `
    <div class="ticket-page">
        <div class="ticket-header">
            <div class="event-name">${event.name || 'Eveniment'}</div>
            <div class="event-details">
                <span>${ambIcon('calendar','w-3.5 h-3.5')} ${this.formatDateDisplay(event)}</span>
                ${timeDisplay ? `<span>${ambIcon('clock','w-3.5 h-3.5')} ${timeDisplay}</span>` : ''}
                ${event.venue ? `<span>${ambIcon('map-pin','w-3.5 h-3.5')} ${event.venue}${event.city ? ', ' + event.city : ''}</span>` : ''}
            </div>
        </div>
        <div class="ticket-body">
            <div class="ticket-number">Bilet ${i + 1} din ${tickets.length}</div>
            <div class="qr-section">
                <img src="${qrDataUrls[t.code] || ''}" alt="QR Code">
                <div class="ticket-code">${t.code}</div>
                ${t.ticket_series ? `<div style="font-family:monospace;font-size:12px;color:#6b7280;margin-top:2px;">Serie: ${t.ticket_series}</div>` : ''}
            </div>
            <div class="ticket-info">
                <div class="ticket-type">${t.type || 'Bilet Standard'}</div>
                ${seatInfo ? `<div class="ticket-seat">${seatInfo}</div>` : ''}
                ${t.attendee_name ? `<div class="ticket-attendee">${t.attendee_name}</div>` : ''}
            </div>
        </div>
        <div class="ticket-footer">
            Prezintă acest cod QR la intrare • ${event.venue ? event.venue : ''}${event.city ? ', ' + event.city : ''}
        </div>
    </div>`;
}).join('')}
</body></html>`;

        const printWindow = window.open('', '_blank');
        printWindow.document.write(printHtml);
        printWindow.document.close();
        printWindow.onload = function() {
            printWindow.print();
        };
    },

    downloadTicketPDF(ticketId) {
        if (!ticketId) return;
        // The account token proves the ticket is ours (the link opens in a new tab, no headers)
        const token = (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.getToken) ? AmbiletAuth.getToken() : '';
        const url = '/api/proxy.php?action=ticket.download-pdf&id=' + encodeURIComponent(ticketId)
            + (token ? '&token=' + encodeURIComponent(token) : '');
        const link = document.createElement('a');
        link.href = url;
        link.download = 'bilet-' + ticketId + '.pdf';
        link.target = '_blank';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    },

    // ===== Ticket Transfer =====
    _transferState: null,

    openTransferModal(eventIdx) {
        const grouped = this.eventGroups || this.groupedEvents || [];
        const grp = grouped[eventIdx];
        if (!grp) return;
        // Only transferable tickets: status=valid, not checked-in, event in
        // the future. Server re-validates all of these anyway, but filtering
        // here keeps the UI honest.
        const eligible = (grp.tickets || []).filter(t => (t.status || '').toLowerCase() === 'valid' && !t.checked_in);
        if (!eligible.length) {
            alert('Nu ai bilete eligibile pentru transfer la acest eveniment.');
            return;
        }
        this._transferState = { eventIdx, eligible };
        this._renderTransferModal(grp, eligible);
    },

    _renderTransferModal(grp, eligible) {
        const old = document.getElementById('transfer-modal-backdrop');
        if (old) old.remove();

        const escAttr = (s) => String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        const ticketRows = eligible.map((t, i) => {
            const seat = this.formatSeatInfo(t.seat);
            const label = [t.type, t.attendee_name, seat, t.code].filter(Boolean).join(' · ');
            return `
                <label class="flex items-center gap-3 p-3 border border-border rounded-xl cursor-pointer hover:bg-surface">
                    <input type="checkbox" class="transfer-ticket-check rounded border-border text-primary focus:ring-primary" value="${t.id}" checked>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-secondary truncate">${escAttr(label)}</p>
                    </div>
                </label>
            `;
        }).join('');

        const backdrop = document.createElement('div');
        backdrop.id = 'transfer-modal-backdrop';
        backdrop.className = 'fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70';
        backdrop.innerHTML = `
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-secondary">Transferă bilete</h3>
                    <button onclick="UserTickets.closeTransferModal()" class="text-muted hover:text-secondary">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <p class="text-sm text-muted mb-4">Eveniment: <strong class="text-secondary">${escAttr(grp.event && grp.event.name)}</strong></p>

                <div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900">
                    <p class="font-semibold mb-1 flex items-center gap-1.5">${ambIcon('triangle-alert','w-4 h-4 text-amber-600')} Important</p>
                    <p>Destinatarul trebuie să aibă deja un cont activ pe această platformă. Dacă nu are, primești un link de înregistrare pe care poți să-l transmiți pentru a-și crea contul.</p>
                </div>

                <div class="space-y-2 mb-4">
                    <label class="text-xs font-medium text-secondary">Selectează biletele de transferat</label>
                    <div class="space-y-2 max-h-60 overflow-y-auto" id="transfer-tickets-list">
                        ${ticketRows}
                    </div>
                </div>

                <div class="mb-4">
                    <label for="transfer-recipient-email" class="block text-xs font-medium text-secondary mb-1">Email destinatar</label>
                    <input id="transfer-recipient-email" type="email" required class="w-full px-3 py-2 border border-border rounded-xl text-sm focus:ring-2 focus:ring-primary/30 focus:border-primary outline-none" placeholder="email@exemplu.ro">
                </div>

                <div id="transfer-error" class="hidden mb-4"></div>

                <div class="flex items-center gap-3 pt-2 border-t border-border">
                    <button onclick="UserTickets.closeTransferModal()" class="flex-1 px-4 py-2.5 text-sm font-medium text-secondary bg-surface rounded-xl hover:bg-border transition-colors">Anulează</button>
                    <button id="transfer-submit-btn" onclick="UserTickets.submitTransfer()" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-primary rounded-xl hover:bg-primary/90 transition-colors">Transferă biletele</button>
                </div>
            </div>
        `;
        backdrop.onclick = () => this.closeTransferModal();
        document.body.appendChild(backdrop);
    },

    closeTransferModal() {
        const el = document.getElementById('transfer-modal-backdrop');
        if (el) el.remove();
        this._transferState = null;
    },

    async submitTransfer() {
        const state = this._transferState;
        if (!state) return;
        const checks = document.querySelectorAll('.transfer-ticket-check:checked');
        const ticketIds = Array.from(checks).map(c => parseInt(c.value, 10)).filter(n => n > 0);
        const recipientEmail = (document.getElementById('transfer-recipient-email').value || '').trim();
        const errorBox = document.getElementById('transfer-error');
        errorBox.classList.add('hidden');
        errorBox.innerHTML = '';

        if (ticketIds.length === 0) {
            errorBox.classList.remove('hidden');
            errorBox.innerHTML = '<p class="text-xs text-red-600 p-2 bg-red-50 rounded-lg">Selectează cel puțin un bilet.</p>';
            return;
        }
        if (!recipientEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(recipientEmail)) {
            errorBox.classList.remove('hidden');
            errorBox.innerHTML = '<p class="text-xs text-red-600 p-2 bg-red-50 rounded-lg">Introdu un email valid.</p>';
            return;
        }

        const btn = document.getElementById('transfer-submit-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="inline-flex items-center gap-2"><span class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span> Se transferă...</span>';

        try {
            const resp = await AmbiletAPI.post('/customer/transfers/direct', {
                ticket_ids: ticketIds,
                recipient_email: recipientEmail,
            });

            if (resp && resp.success) {
                this.closeTransferModal();
                if (typeof AmbiletNotifications !== 'undefined') {
                    AmbiletNotifications.success(resp.message || 'Bilete transferate.');
                } else {
                    alert(resp.message || 'Bilete transferate.');
                }
                await this.loadTickets();
                return;
            }

            // Error path — surface signup URL when recipient doesn't exist
            if (resp && resp.error === 'recipient_not_found') {
                const url = resp.signup_url || '';
                errorBox.classList.remove('hidden');
                errorBox.innerHTML = `
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl">
                        <p class="text-xs text-amber-900 font-semibold mb-2">Destinatarul nu are cont încă</p>
                        <p class="text-xs text-amber-800 mb-3">Trimite-i acest link de înregistrare. După ce își creează contul, revino aici și trimite biletele.</p>
                        <div class="flex items-center gap-2">
                            <input type="text" readonly value="${url}" class="flex-1 px-2 py-1.5 text-xs font-mono bg-white border border-amber-300 rounded-lg text-amber-900" onclick="this.select()">
                            <button type="button" onclick="navigator.clipboard.writeText('${url}'); this.textContent='Copiat ✓'; setTimeout(()=>this.textContent='Copiază',2000)" class="px-3 py-1.5 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg">Copiază</button>
                        </div>
                    </div>
                `;
            } else {
                errorBox.classList.remove('hidden');
                errorBox.innerHTML = `<p class="text-xs text-red-600 p-2 bg-red-50 rounded-lg">${(resp && resp.message) || 'Transferul a eșuat.'}</p>`;
            }
        } catch (e) {
            errorBox.classList.remove('hidden');
            errorBox.innerHTML = `<p class="text-xs text-red-600 p-2 bg-red-50 rounded-lg">Eroare de rețea. Încearcă din nou.</p>`;
        } finally {
            btn.disabled = false;
            btn.innerHTML = 'Transferă biletele';
        }
    },
};

// Close QR modal with Escape key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') UserTickets.hideQRModal();
});

document.addEventListener('DOMContentLoaded', () => UserTickets.init());
