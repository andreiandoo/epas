/**
 * Contul: „Profil” (/cont/profil), după macheta aprobată 02.12.2026.
 * Datele vin din /customer/profile-data (calculat pe biletele deținute), nivelul din puncte.
 * Graficul e SVG desenat aici; imaginea de partajat e desenată pe canvas.
 */
const UserProfile = {
    MONTHS: ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'],
    TONES: [['#C41E3A', '#8B1728'], ['#E67E22', '#A51C30'], ['#334155', '#1E293B'], ['#A51C30', '#4A0D17'], ['#E67E22', '#8B1728']],
    INSIGHT_ICONS: { month: 'calendar', city: 'map-pin', spend: 'wallet', events: 'ticket', cities: 'globe' },
    TYPE_ICONS: { Meloman: 'guitar', Sportiv: 'trophy', Cultural: 'drama', Festivalier: 'tent', 'Comedian Fan': 'laugh', Familist: 'baby', Curios: 'palette', 'Party Lover': 'party-popper', Explorator: 'sparkles' },
    TYPE_TEXT: {
        Meloman: 'Muzica e pasiunea ta: majoritatea evenimentelor tale sunt concerte.',
        Sportiv: 'Evenimentele sportive domină lista ta.',
        Cultural: 'Teatrul și evenimentele culturale sunt preferatele tale.',
        Festivalier: 'Festivalurile sunt locul tău preferat.',
        'Comedian Fan': 'Stand-up comedy-ul e genul tău.',
        Familist: 'Alegi mai ales evenimente pentru copii și familie.',
        Curios: 'Expozițiile, atelierele și conferințele te atrag cel mai mult.',
        'Party Lover': 'Petrecerile și cluburile sunt locul tău.',
        Explorator: 'Ești curios și încerci tot felul de evenimente.',
    },
    data: {},
    customer: {},
    level: { current: 1, name: 'Bronze' },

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
        return String(name || '').trim().split(/\s+/).map((w) => w[0] || '').slice(0, 2).join('').toUpperCase() || '--';
    },
    num(n) {
        return new Intl.NumberFormat('ro-RO', { maximumFractionDigits: 0 }).format(n || 0);
    },
    plural(n, one, many) {
        return n === 1 ? one : many;
    },
    $(id) {
        return document.getElementById(id);
    },

    async init() {
        if (typeof AmbiletAuth !== 'undefined' && !AmbiletAuth.isLoggedIn()) {
            window.location.href = '/autentificare?redirect=/cont/profil';
            return;
        }
        const [profileRes, dataRes, pointsRes, badgesRes] = await Promise.all([
            AmbiletAPI.customer.getProfile().catch(() => null),
            AmbiletAPI.customer.getProfileData().catch(() => null),
            AmbiletAPI.customer.getPoints().catch(() => null),
            AmbiletAPI.customer.getBadges().catch(() => null),
        ]);
        this.customer = profileRes?.data?.customer || profileRes?.data || {};
        this.data = dataRes?.data || {};
        const lv = pointsRes?.data?.level;
        if (lv && lv.current) this.level = { current: lv.current, name: lv.name || 'Bronze' };
        else if (this.data.level) this.level = this.data.level;

        // Badge-urile din endpointul dedicat (le și evaluează), altfel cele din profil
        const earned = badgesRes?.data?.earned || [];
        this.badges = earned.length ? earned : (this.data.badges || []);

        if (!dataRes) this.toast('Nu am putut încărca profilul. Reîncarcă pagina.');

        this.renderHeader();
        this.renderStats();
        this.renderTaste();
        this.renderChart();
        this.renderArtists();
        this.renderGenres();
        this.renderInsights();
        this.renderCities();
        this.renderBadges();
        this.renderStory();
        this.bindShare();
    },

    renderHeader() {
        const c = this.customer;
        const name = c.full_name || c.name || [c.first_name, c.last_name].filter(Boolean).join(' ') || 'Contul meu';
        this.$('user-name').textContent = name;
        const ava = this.$('user-initials');
        if (c.avatar) ava.innerHTML = `<img src="${this.esc(c.avatar)}" alt="">`;
        else ava.textContent = this.initials(name);
        if (c.created_at) {
            const d = new Date(c.created_at);
            if (!isNaN(d)) this.$('user-member-since').textContent = 'Membru din ' + d.toLocaleDateString('ro-RO', { month: 'long', year: 'numeric' });
        }
        this.$('user-level').textContent = this.level.current;
        this.$('user-level-chip').textContent = `Nivel ${this.level.current} · ${this.level.name}`;
        const type = this.data.customer_type;
        if (type) {
            const chip = this.$('user-type-chip');
            chip.textContent = type;
            chip.hidden = false;
        }
    },

    renderStats() {
        const s = this.data.stats || {};
        this.$('stat-events').textContent = this.num(s.total_events);
        this.$('stat-spent').textContent = this.num(s.total_spent);
        this.$('stat-cities').textContent = this.num(s.total_cities);
        this.$('stat-artists').textContent = this.num(s.total_artists);
        const n = s.total_events || 0;
        this.$('taste-hint').textContent = n ? `Bazat pe ${n} ${this.plural(n, 'eveniment', 'evenimente')}` : '';
    },

    renderTaste() {
        const type = this.data.customer_type;
        const taste = this.data.taste_profile || [];
        if (type && taste.length) {
            this.$('persona').hidden = false;
            this.$('persona-icon').innerHTML = this.icon(this.data.customer_type_icon || this.TYPE_ICONS[type] || 'sparkles');
            this.$('persona-title').textContent = type;
            this.$('persona-desc').textContent = this.data.persona_description || this.TYPE_TEXT[type] || '';
        }
        const box = this.$('taste-bars');
        if (!taste.length) {
            box.innerHTML = '<p class="ab-empty-line">Profilul se formează după primele evenimente la care mergi. <a href="/evenimente" style="color:#A51C30;font-weight:700">Caută un eveniment</a></p>';
            return;
        }
        box.innerHTML = taste.slice(0, 6).map((g) => this.bar(g.name, `${g.percentage}%`, g.percentage)).join('');
    },

    bar(label, value, pct) {
        const w = Math.max(0, Math.min(100, Number(pct) || 0));
        return `<div class="ab-bar"><div class="row"><b>${this.esc(label)}</b><span class="num">${this.esc(value)}</span></div>` +
            `<div class="meter" role="img" aria-label="${this.esc(label)}: ${this.esc(value)}"><i style="width:${w}%"></i></div></div>`;
    },

    renderChart() {
        const year = this.data.activity_year || new Date().getFullYear();
        this.$('act-year').textContent = year;
        const months = Array.from({ length: 12 }, (_, i) => Number((this.data.activity_data || [])[i]?.count) || 0);
        const max = Math.max(...months);
        const box = this.$('activity-chart');
        if (!max) {
            this.$('act-hint').textContent = '';
            box.innerHTML = `<p class="ab-empty-line">Niciun eveniment în ${year} deocamdată.</p>`;
            return;
        }
        const top = months.indexOf(max);
        const longMonth = new Date(year, top, 1).toLocaleDateString('ro-RO', { month: 'long' });
        this.$('act-hint').textContent = `Evenimente pe lună · ${longMonth}, luna cea mai activă`;
        const W = 560, H = 170, padL = 8, padB = 22, barW = 28, gap = (W - padL * 2 - barW * 12) / 11;
        const scaleY = (v) => (H - padB - 18) * v / max;
        const bars = months.map((v, i) => {
            const x = padL + i * (barW + gap), h = scaleY(v), y = H - padB - h;
            const fill = v === max ? '#A51C30' : v ? '#A51C30" fill-opacity=".4' : '#E2E8F0';
            return `<rect x="${x}" y="${v ? y : H - padB - 2}" width="${barW}" height="${v ? h : 2}" rx="6" fill="${fill}"/>` +
                (v ? `<text class="v" x="${x + barW / 2}" y="${y - 5}" text-anchor="middle">${v}</text>` : '') +
                `<text x="${x + barW / 2}" y="${H - 6}" text-anchor="middle">${this.MONTHS[i]}</text>`;
        }).join('');
        const total = months.reduce((a, b) => a + b, 0);
        box.innerHTML = `<svg class="ab-chart" viewBox="0 0 ${W} ${H}" role="img" aria-label="Evenimente pe lună în ${year}: ${total} în total, maximum ${max} în ${longMonth}">` +
            `<line x1="0" x2="${W}" y1="${H - padB}" y2="${H - padB}" stroke="#E2E8F0"/>${bars}</svg>`;
    },

    renderArtists() {
        const list = this.data.top_artists || [];
        const box = this.$('top-artists');
        if (!list.length) {
            box.innerHTML = '<p class="ab-empty-line" style="grid-column:1/-1">Artiștii apar aici după concertele la care mergi sau când îi adaugi la favorite.</p>';
            return;
        }
        box.innerHTML = list.map((a, i) => {
            const n = a.events_count || 0;
            const sub = n ? `${n} ${this.plural(n, 'concert', 'concerte')}` : (a.is_favorite ? 'Favorit' : '');
            const url = '/artist/' + encodeURIComponent(a.slug || a.id);
            return `<a href="${url}"><div class="ava" style="background:${this.tone(i)}">${a.image ? `<img src="${this.esc(a.image)}" alt="" loading="lazy">` : this.esc(this.initials(a.name))}</div>` +
                `<b>${this.esc(a.name)}</b><small class="num">${this.esc(sub)}</small></a>`;
        }).join('');
    },

    renderGenres() {
        const list = this.data.preferred_genres || [];
        const box = this.$('preferred-genres');
        box.innerHTML = list.length
            ? list.slice(0, 10).map((g) => `<span>${this.esc(g.name)}</span>`).join('')
            : '<p class="ab-empty-line">Nu avem încă destule date despre genurile tale.</p>';
    },

    renderInsights() {
        const list = (this.data.insights || []).filter((x) => x.label);
        const box = this.$('insights');
        if (!list.length) {
            box.innerHTML = '<p class="ab-empty-line">Revino după primul eveniment.</p>';
            return;
        }
        const byLabel = { 'Luna cea mai activă': 'month', 'Orașul preferat': 'city', 'Cheltuiala medie': 'spend', 'Total evenimente': 'events', 'Orașe vizitate': 'cities' };
        box.innerHTML = list.map((x) => {
            const key = x.key || byLabel[x.label];
            const ic = this.INSIGHT_ICONS[key] || x.icon || 'star';
            return `<div class="ab-ins"><div class="ic">${this.icon(ic)}</div><div><b>${this.esc(x.label)}</b><span class="num">${this.esc(x.value)}</span></div></div>`;
        }).join('');
    },

    renderCities() {
        const list = this.data.cities_visited || [];
        const box = this.$('cities');
        if (!list.length) {
            box.innerHTML = '<p class="ab-empty-line">Orașele apar aici după primul eveniment.</p>';
            return;
        }
        box.innerHTML = list.slice(0, 6).map((c) => this.bar(c.name, `${c.count} ${this.plural(c.count, 'eveniment', 'evenimente')}`, c.percentage)).join('');
    },

    renderBadges() {
        const list = (this.badges || []).slice(0, 4);
        const box = this.$('badges');
        if (!list.length) {
            box.innerHTML = '<p class="ab-empty-line">Nu ai badge-uri încă. <a href="/cont/puncte" style="color:#A51C30;font-weight:700">Vezi cum le obții</a></p>';
            return;
        }
        box.innerHTML = list.map((b, i) => {
            const icon = String(b.icon_url || b.icon || '');
            const isImg = /^(https?:)?\/\//.test(icon) || icon.startsWith('/');
            const d = b.earned_at ? new Date(b.earned_at) : null;
            const when = d && !isNaN(d) ? 'Obținut în ' + d.toLocaleDateString('ro-RO', { month: 'short', year: 'numeric' }) : (b.description || '');
            return `<div class="ab-badge"><div class="medal" style="background:${this.tone(i)}">${isImg ? `<img src="${this.esc(icon)}" alt="">` : this.icon('trophy')}</div>` +
                `<div style="min-width:0"><b>${this.esc(b.name || 'Badge')}</b><small>${this.esc(when)}</small></div></div>`;
        }).join('');
    },

    // ───────────────── „Anul tău pe AmBilet”
    story() {
        const y = this.data.year_summary || {};
        const year = y.year || new Date().getFullYear();
        const events = Number(y.events) || 0;
        const cities = Number(y.cities) || 0;
        return {
            year,
            events,
            sub: events ? `${this.plural(events, 'eveniment', 'evenimente')}${cities ? `, în ${cities} ${this.plural(cities, 'oraș', 'orașe')}` : ''}` : `Niciun eveniment în ${year} deocamdată`,
            artist: y.top_artist || '–',
            genre: y.top_genre || '–',
            month: y.top_month || '–',
            level: `${this.level.current} · ${this.level.name}`,
        };
    },

    renderStory() {
        const s = this.story();
        this.$('story-year').textContent = s.year;
        this.$('story-events').textContent = s.events;
        this.$('story-sub').textContent = s.sub;
        this.$('story-artist').textContent = s.artist;
        this.$('story-genre').textContent = s.genre;
        this.$('story-month').textContent = s.month;
        this.$('story-level').textContent = s.level;
        this.$('story').setAttribute('aria-label', `Anul tău pe AmBilet ${s.year}: ${s.events} ${s.sub}`);
        if (!s.events) {
            ['share-img', 'share-wa', 'share-fb', 'share-top'].forEach((id) => { this.$(id).disabled = true; });
            this.$('share-note').textContent = 'Poți partaja imaginea după primul eveniment din acest an.';
        }
    },

    shareText() {
        const s = this.story();
        const parts = [`Anul meu pe AmBilet: ${s.events} ${s.sub}.`];
        if (s.artist !== '–') parts.push(`Artistul anului: ${s.artist}.`);
        return parts.join(' ') + ' https://ambilet.ro';
    },

    async drawImage() {
        const s = this.story();
        const W = 1080, H = 1350;
        const cv = document.createElement('canvas');
        cv.width = W;
        cv.height = H;
        const x = cv.getContext('2d');
        const font = (w, px) => `${w} ${px}px "Plus Jakarta Sans", system-ui, sans-serif`;
        try { await document.fonts.load(font(800, 40)); await document.fonts.load(font(600, 40)); } catch (e) { /* fontul de rezervă */ }

        const g = x.createRadialGradient(W, 0, 0, W, 0, Math.hypot(W, H));
        g.addColorStop(0, '#C41E3A');
        g.addColorStop(0.42, '#A51C30');
        g.addColorStop(1, '#4A0D17');
        x.fillStyle = g;
        x.fillRect(0, 0, W, H);
        x.strokeStyle = 'rgba(255,255,255,.06)';
        x.lineWidth = 110;
        x.beginPath();
        x.arc(120, H - 40, 360, 0, Math.PI * 2);
        x.stroke();

        const P = 90;
        x.fillStyle = 'rgba(255,255,255,.8)';
        x.font = font(700, 34);
        x.fillText(`ANUL TĂU PE AMBILET · ${s.year}`, P, 160);
        x.fillStyle = '#fff';
        x.font = font(800, 260);
        x.fillText(String(s.events), P - 8, 450);
        x.font = font(600, 46);
        x.fillStyle = 'rgba(255,255,255,.9)';
        x.fillText(s.sub, P, 530);

        const cells = [['Artistul anului', s.artist], ['Genul tău', s.genre], ['Luna de foc', s.month], ['Nivel', s.level]];
        const cw = (W - P * 2 - 30) / 2, ch = 190;
        cells.forEach(([label, value], i) => {
            const cx = P + (i % 2) * (cw + 30), cy = 640 + Math.floor(i / 2) * (ch + 30);
            x.fillStyle = 'rgba(255,255,255,.1)';
            x.beginPath();
            if (x.roundRect) x.roundRect(cx, cy, cw, ch, 32); else x.rect(cx, cy, cw, ch);
            x.fill();
            x.fillStyle = 'rgba(255,255,255,.85)';
            x.font = font(600, 32);
            x.fillText(label, cx + 34, cy + 70);
            x.fillStyle = '#fff';
            x.font = font(800, 50);
            let v = String(value);
            while (x.measureText(v).width > cw - 68 && v.length > 1) v = v.slice(0, -2) + '…';
            x.fillText(v, cx + 34, cy + 140);
        });

        x.fillStyle = '#fff';
        x.font = font(800, 44);
        x.fillText('ambilet.ro', P, H - 90);
        return new Promise((resolve) => cv.toBlob(resolve, 'image/png'));
    },

    async saveImage() {
        const blob = await this.drawImage();
        if (!blob) return this.toast('Nu am putut crea imaginea.');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `anul-meu-pe-ambilet-${this.story().year}.png`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 4000);
        this.toast('Imaginea a fost salvată.');
    },

    async shareNative() {
        // Pe telefon: meniul de partajare al sistemului, cu imaginea atașată
        try {
            const blob = await this.drawImage();
            const file = blob ? new File([blob], 'anul-meu-pe-ambilet.png', { type: 'image/png' }) : null;
            if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
                await navigator.share({ files: [file], text: this.shareText() });
                return;
            }
        } catch (e) {
            if (e && e.name === 'AbortError') return;
        }
        const sec = this.$('share-section');
        sec.scrollIntoView({ block: 'center', behavior: 'smooth' });
        this.$('share-img').focus({ preventScroll: true });
    },

    bindShare() {
        this.$('share-top').addEventListener('click', () => this.shareNative());
        this.$('share-img').addEventListener('click', () => this.saveImage());
        this.$('share-wa').addEventListener('click', () => {
            window.open('https://wa.me/?text=' + encodeURIComponent(this.shareText()), '_blank', 'noopener');
        });
        this.$('share-fb').addEventListener('click', () => {
            window.open('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent('https://ambilet.ro'), '_blank', 'noopener,width=640,height=560');
        });
    },

    toast(msg) {
        const slot = this.$('ab-toast-slot');
        if (!slot) return;
        slot.innerHTML = `<div class="ab-toast" role="status">${this.esc(msg)}</div>`;
        clearTimeout(this._t);
        this._t = setTimeout(() => { slot.innerHTML = ''; }, 3500);
    },
};

document.addEventListener('DOMContentLoaded', () => UserProfile.init());
