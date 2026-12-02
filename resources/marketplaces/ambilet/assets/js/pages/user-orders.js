/** Pagina „Comenzile mele” din cont, în stilul paginii de bilete (clase ab-). */
const UserOrders = {
    orders: [],
    serverStats: null,
    ui: { filter: 'all', query: '', open: {} },

    // grupurile de stări din filtre; fiecare comandă intră într-unul
    GROUPS: {
        done: { label: 'Plătite', statuses: ['confirmed', 'completed', 'paid', 'partially_refunded'] },
        pending: { label: 'În așteptare', statuses: ['pending'] },
        refunded: { label: 'Rambursate', statuses: ['refunded'] },
        off: { label: 'Anulate sau expirate', statuses: ['cancelled', 'expired', 'failed'] }
    },
    STATUS: {
        confirmed: ['Confirmată', 'ok'], completed: ['Finalizată', 'ok'], paid: ['Plătită', 'ok'],
        partially_refunded: ['Rambursată parțial', 'warn'], pending: ['În așteptare', 'warn'],
        cancelled: ['Anulată', ''], expired: ['Expirată', ''], failed: ['Eșuată', 'red'], refunded: ['Rambursată', 'red']
    },

    async init() {
        if (!AmbiletAuth.isAuthenticated()) {
            window.location.href = '/autentificare?redirect=/cont/comenzi';
            return;
        }
        this.loadUserInfo();
        this.bind();
        await this.loadOrders();
    },

    loadUserInfo() {
        const user = AmbiletAuth.getUser();
        if (!user) return;
        const initials = user.name?.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() || 'U';
        const headerAvatar = document.getElementById('header-user-avatar');
        if (headerAvatar) headerAvatar.innerHTML = `<span class="text-sm font-bold text-white">${initials}</span>`;
        const headerPoints = document.getElementById('header-user-points');
        if (headerPoints) headerPoints.textContent = (user.points || 0).toLocaleString();
    },

    async loadOrders() {
        try {
            const response = await AmbiletAPI.customer.getOrders({ per_page: 50 });
            this.orders = (response.success && response.data) ? (response.data.orders || response.data || []) : [];
            if (response.stats) this.serverStats = response.stats;
        } catch (error) {
            console.error('Failed to load orders:', error);
            this.orders = [];
        }
        this.renderSummary();
        this.renderFilters();
        this.render();
    },

    bind() {
        const root = document.getElementById('orders-root');
        root.addEventListener('click', (e) => {
            const f = e.target.closest('[data-filter]');
            if (f) { this.ui.filter = f.dataset.filter; this.renderFilters(); this.render(); return; }
            const t = e.target.closest('[data-toggle]');
            if (t) { const id = t.dataset.toggle; this.ui.open[id] = !this.ui.open[id]; this.render(); return; }
            const r = e.target.closest('[data-refund]');
            if (r) { this.requestRefund(r.dataset.refund, r.dataset.reason || ''); return; }
            if (e.target.closest('[data-act="clear-search"]')) {
                this.ui.query = '';
                document.getElementById('orders-search').value = '';
                this.render();
            }
        });
        document.getElementById('orders-search').addEventListener('input', (e) => {
            this.ui.query = e.target.value.trim().toLowerCase();
            this.render();
        });
    },

    // ---------- date ----------
    money(n) {
        return (parseFloat(n) || 0).toLocaleString('ro-RO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' lei';
    },
    moneyShort(n) {
        return (parseFloat(n) || 0).toLocaleString('ro-RO', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' lei';
    },
    esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    icon(name) {
        const P = {
            cal: '<path d="M8 3v3M16 3v3M4 9h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/>',
            hash: '<path d="M5 9h14M5 15h14M10 3L8 21M16 3l-2 18"/>',
            pin: '<path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
            ticket: '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/>',
            down: '<path d="M6 9l6 6 6-6"/>',
            up: '<path d="M18 15l-6-6-6 6"/>',
            back: '<path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>',
            help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 015 .5c0 1.5-2.5 2-2.5 3.5M12 17h.01"/>',
            check: '<path d="M5 12l5 5L20 7"/>',
            search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
            bag: '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
            alert: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/>'
        };
        return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' + (P[name] || '') + '</svg>';
    },
    formatDateTime(dateStr) {
        const date = new Date(dateStr);
        if (isNaN(date)) return '';
        const months = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        return `${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}, ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    },
    monthKey(dateStr) {
        const d = new Date(dateStr);
        if (isNaN(d)) return '';
        const months = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
        return months[d.getMonth()] + ' ' + d.getFullYear();
    },
    groupOf(order) {
        for (const k in this.GROUPS) if (this.GROUPS[k].statuses.includes(order.status)) return k;
        return 'off';
    },
    title(order) {
        return order.event?.title || order.event_name || order.tickets?.[0]?.event?.title || 'Eveniment';
    },
    ref(order) {
        return order.reference || order.order_number || '#' + String(order.id).padStart(6, '0');
    },
    ticketCount(order) {
        const items = order.items || order.order_items || [];
        return order.tickets_count || items.reduce((sum, i) => sum + (i.quantity || 1), 0) || order.tickets?.length || 0;
    },
    /** Totalul plătit; order.total include deja taxa de rambursare. */
    paidTotal(order) {
        return parseFloat(order.total) || 0;
    },

    // ---------- antet și filtre ----------
    renderSummary() {
        let total, spent, saved;
        if (this.serverStats) {
            total = this.serverStats.total_orders || this.orders.length;
            spent = parseFloat(this.serverStats.total_spent || 0);
            saved = parseFloat(this.serverStats.total_saved || 0);
        } else {
            const paid = this.orders.filter(o => ['confirmed', 'paid', 'completed'].includes(o.status));
            total = this.orders.length;
            spent = paid.reduce((s, o) => s + (parseFloat(o.total) || 0), 0);
            saved = paid.reduce((s, o) => s + (parseFloat(o.savings) || 0), 0);
        }
        const parts = [total + (total === 1 ? ' comandă' : ' comenzi')];
        if (spent > 0) parts.push(this.moneyShort(spent) + ' plătiți');
        if (saved > 0) parts.push(this.moneyShort(saved) + ' economisiți');
        document.getElementById('orders-summary').textContent = total ? parts.join(' · ') : 'Încă nu ai comenzi.';
    },

    renderFilters() {
        const toolbar = document.getElementById('orders-toolbar');
        if (!this.orders.length) { toolbar.hidden = true; return; }
        toolbar.hidden = false;
        const counts = {};
        this.orders.forEach(o => { const g = this.groupOf(o); counts[g] = (counts[g] || 0) + 1; });
        const btn = (key, label, n) => '<button type="button" data-filter="' + key + '" aria-pressed="' + (this.ui.filter === key) + '">' + label + ' <span class="num" style="opacity:.6">' + n + '</span></button>';
        let html = btn('all', 'Toate', this.orders.length);
        for (const k in this.GROUPS) if (counts[k]) html += btn(k, this.GROUPS[k].label, counts[k]);
        document.getElementById('orders-filters').innerHTML = html;
        document.getElementById('orders-search-wrap').hidden = this.orders.length <= 5;
    },

    // ---------- lista ----------
    render() {
        const container = document.getElementById('orders-list');
        if (!this.orders.length) {
            container.innerHTML = '<div class="ab-card ab-empty"><div class="ico">' + this.icon('bag') + '</div>' +
                '<b>Nu ai comenzi încă</b><p style="color:#64748B">Când cumperi bilete, comenzile apar aici.</p>' +
                '<a href="/evenimente" class="ab-btn primary">Descoperă evenimente</a></div>';
            return;
        }

        let list = this.orders;
        if (this.ui.filter !== 'all') list = list.filter(o => this.groupOf(o) === this.ui.filter);
        if (this.ui.query) {
            const q = this.ui.query;
            list = list.filter(o => (this.title(o) + ' ' + this.ref(o) + ' ' + (o.event?.venue_city || o.event?.city || '')).toLowerCase().includes(q));
        }
        if (!list.length) {
            container.innerHTML = '<div class="ab-card ab-empty"><div class="ico">' + this.icon('search') + '</div><b>Nicio comandă aici</b>' +
                (this.ui.query ? '<button type="button" class="ab-btn sm" data-act="clear-search">Șterge căutarea</button>' : '') + '</div>';
            return;
        }

        // pe luni, cele mai noi întâi (ordinea din API)
        let html = '', month = null;
        list.forEach(o => {
            const m = this.monthKey(o.created_at);
            if (m !== month) { month = m; html += '<div class="ab-month" style="padding:8px 2px 0">' + this.esc(m) + '</div>'; }
            html += this.card(o);
        });
        container.innerHTML = html;
    },

    card(order) {
        const id = String(order.id);
        const open = !!this.ui.open[id];
        const [label, tone] = this.STATUS[order.status] || [order.status || 'Necunoscută', ''];
        const n = this.ticketCount(order);
        const items = order.items || order.order_items || [];
        const ticketName = items[0]?.name || order.tickets?.[0]?.ticketType?.name || '';
        const rawImage = order.event?.image || order.event?.featured_image || order.tickets?.[0]?.event?.image || '';
        const image = rawImage && typeof getStorageUrl === 'function' ? getStorageUrl(rawImage) : rawImage;
        const place = [order.event?.venue, order.event?.city].filter(Boolean).join(', ');
        const dim = ['refunded', 'cancelled', 'expired', 'failed'].includes(order.status);
        const poster = image
            ? '<div class="ab-poster"' + (dim ? ' style="filter:grayscale(.85)"' : '') + '><img src="' + this.esc(image) + '" alt="" loading="lazy" onerror="this.remove()"></div>'
            : '<div class="ab-poster"><span>' + this.esc(this.title(order)) + '</span></div>';

        return '<section class="ab-card ab-ev ab-order' + (dim ? ' is-dim' : '') + '"><div class="ab-ev-head">' + poster +
            '<div style="min-width:0"><div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px">' +
            '<span class="ab-chip ' + tone + ' dot">' + this.esc(label) + '</span>' +
            (n ? '<span class="ab-chip">' + n + (n === 1 ? ' bilet' : ' bilete') + (ticketName ? ' · ' + this.esc(ticketName) : '') + '</span>' : '') +
            (order.points_earned && order.status !== 'refunded' ? '<span class="ab-chip ok">+' + order.points_earned + ' puncte</span>' : '') +
            '</div><h3>' + this.esc(this.title(order)) + '</h3>' +
            '<div class="ab-meta" style="margin-top:6px;font-size:13px"><span>' + this.icon('hash') + '<span class="num">' + this.esc(this.ref(order)) + '</span></span>' +
            '<span>' + this.icon('cal') + this.esc(this.formatDateTime(order.created_at)) + '</span>' +
            (place ? '<span>' + this.icon('pin') + this.esc(place) + '</span>' : '') + '</div></div>' +
            '<div class="ab-order__side"><b class="num' + (order.status === 'refunded' ? ' is-struck' : '') + '">' + this.money(this.paidTotal(order)) + '</b>' +
            '<button type="button" class="ab-btn sm" data-toggle="' + this.esc(id) + '" aria-expanded="' + open + '">' + (open ? 'Ascunde' : 'Detalii') + this.icon(open ? 'up' : 'down') + '</button></div>' +
            '</div>' +
            (open ? '<div class="ab-ev-body">' + (order.status === 'refunded' ? this.refundBody(order) : this.body(order)) + '</div>' : '') +
            '</section>';
    },

    body(order) {
        const insurance = parseFloat(order.insurance_amount) || 0;
        const vat = (parseFloat(order.commission_vat) || 0) + (parseFloat(order.insurance_vat) || 0) + (parseFloat(order.cultural_card_vat) || 0);
        const items = order.items || [];
        const line = (k, v, cls) => '<div class="ab-kv"><span>' + k + '</span><b class="num' + (cls ? ' ' + cls : '') + '">' + v + '</b></div>';
        const isPaid = ['confirmed', 'paid', 'completed'].includes(order.status);

        let html = '';
        if (isPaid) {
            html += '<ol class="ab-steps" aria-label="Starea comenzii">' +
                ['Comanda plasată', 'Plata confirmată', 'Bilete emise'].map(s => '<li class="done">' + this.icon('check') + '<span>' + s + '</span></li>').join('') + '</ol>';
        }
        if (order.checked_in) {
            html += '<div class="ab-banner ok">' + this.icon('check') + 'Check-in efectuat</div>';
        }

        let lines = items.map(it => line(this.esc(it.quantity) + ' × ' + this.esc(it.name), this.money((it.quantity || 0) * (it.price || 0)))).join('');
        if (order.commission_amount > 0 && ['on_top', 'add_on_top', 'added_on_top'].includes(order.commission_mode)) {
            lines += line('Comision servicii' + (order.commission_rate ? ' (' + this.esc(order.commission_rate) + '%)' : ''), this.money(order.commission_amount));
        }
        if (insurance > 0) lines += line('Taxă rambursare Ambilet', this.money(insurance));
        if (order.discount) lines += line('Cod promoțional' + (order.promo_code ? ' (' + this.esc(order.promo_code) + ')' : ''), '−' + this.money(order.discount), 'is-ok');
        lines += '<div class="ab-kv total"><span>Total plătit</span><b class="num">' + this.money(this.paidTotal(order)) + '</b></div>';
        if (vat > 0) lines += '<div class="ab-kv small"><span>din care TVA (' + (parseFloat(order.vat_rate) || 0) + '%)</span><span class="num">' + this.money(vat) + '</span></div>';
        if (order.commission_amount > 0 && order.commission_mode === 'included') {
            lines += '<div class="ab-kv small"><span>din care comision inclus</span><span class="num">' + this.money(order.commission_amount) + '</span></div>';
        }

        const paidOk = order.payment_status === 'paid' || order.status === 'paid' || order.status === 'confirmed';
        const payStatus = paidOk ? 'Plătit' : (order.payment_status === 'pending' ? 'În așteptare' : (order.payment_status || order.status || '-'));
        let pay = line('Metoda', this.esc(order.payment_method || '-')) +
            line('Stare', this.esc(payStatus), paidOk ? 'is-ok' : 'is-warn');
        if (order.paid_at) pay += line('Data plății', this.esc(this.formatDateTime(order.paid_at)));

        html += '<div class="ab-order__cols"><div><div class="ab-eyebrow" style="margin-bottom:8px">Ce ai plătit</div>' + lines + '</div>' +
            '<div><div class="ab-eyebrow" style="margin-bottom:8px">Plata</div>' + pay + '</div></div>';

        html += '<div class="ab-actions">' +
            (order.status === 'confirmed' || order.status === 'paid' ? '<a href="/cont/bilete" class="ab-btn sm primary">' + this.icon('ticket') + 'Vezi biletele</a>' : '') +
            (order.can_request_refund ? '<button type="button" class="ab-btn sm" style="color:#B91C1C;border-color:#FECACA" data-refund="' + this.esc(order.id) + '" data-reason="' + this.esc(order.refund_reason || '') + '">' + this.icon('back') + 'Returnează comanda</button>' : '') +
            '<a href="/cont/ajutor" class="ab-btn sm ghost">' + this.icon('help') + 'Ajutor</a></div>';
        return html;
    },

    refundBody(order) {
        const line = (k, v, cls) => '<div class="ab-kv"><span>' + k + '</span><b class="num' + (cls ? ' ' + cls : '') + '">' + v + '</b></div>';
        return '<div class="ab-banner red">' + this.icon('alert') + '<div><b>' + this.esc(order.refund_reason || 'Comandă rambursată') + '</b>' +
            (order.refund_date ? '<span>Rambursarea a fost procesată pe ' + this.esc(order.refund_date) + '.</span>' : '') + '</div></div>' +
            '<div class="ab-order__cols"><div><div class="ab-eyebrow" style="margin-bottom:8px">Rambursare</div>' +
            line('Suma rambursată', this.esc(order.refunded_amount != null ? order.refunded_amount + ' lei' : '-'), 'is-ok') +
            (order.refund_date ? line('Data', this.esc(order.refund_date)) : '') +
            (order.points_earned ? line('Puncte returnate', '−' + this.esc(order.points_earned) + ' puncte') : '') +
            '</div></div>' +
            '<div class="ab-actions"><a href="/cont/ajutor" class="ab-btn sm ghost">' + this.icon('help') + 'Ajutor</a></div>';
    },

    logout() {
        AmbiletAuth.logout();
        window.location.href = '/login';
    },

    requestRefund(orderId, refundReason) {
        window.location.href = '/cont/cerere-rambursare?order=' + encodeURIComponent(orderId) + '&reason=' + encodeURIComponent(refundReason || '');
    }
};

document.addEventListener('DOMContentLoaded', () => UserOrders.init());
