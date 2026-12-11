/**
 * Merch oficial Artee pentru un eveniment.
 * Afișează modelele (tricouri/hanorace cu versuri) primite de la core
 * (/marketplace-events/{slug}/merch). Doar afișare: fanul alege modelul și
 * mărimea și plătește pe Artee. Dacă evenimentul n-are merch, blocul rămâne ascuns.
 * Stilurile sunt proprii (nu depind de build-ul Tailwind).
 */
const ArteeMerch = {
    _styled: false,

    async mount(containerId, eventIdentifier, context = 'event') {
        const box = document.getElementById(containerId);
        if (!box || !eventIdentifier || typeof AmbiletAPI === 'undefined') return;

        let data;
        try {
            const res = await AmbiletAPI.get(`/marketplace-events/${encodeURIComponent(String(eventIdentifier).toLowerCase())}/merch`);
            data = res?.data;
        } catch (e) {
            return; // merch-ul e opțional: nicio eroare vizibilă
        }
        if (!data || !data.enabled || !Array.isArray(data.products) || !data.products.length) return;

        this._css(data.fonts_css);
        box.innerHTML = this._html(data, context);
        box.style.display = '';
    },

    _withUtm(url, context) {
        if (!url) return '#';
        try {
            const u = new URL(url);
            u.searchParams.set('utm_source', 'ambilet');
            u.searchParams.set('utm_medium', context);
            u.searchParams.set('utm_campaign', 'merch');
            return u.toString();
        } catch (e) {
            return '#';
        }
    },

    _esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    _safeSvg(svg) {
        // SVG-ul vine de la Artee; refuzăm orice ar putea rula cod
        if (typeof svg !== 'string' || !svg.startsWith('<svg') || /<script|\son[a-z]+\s*=|javascript:|<foreignObject/i.test(svg)) return '';
        return svg;
    },

    _date(iso) {
        if (!iso) return '';
        try {
            return new Date(iso).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long' });
        } catch (e) {
            return '';
        }
    },

    _html(d, context) {
        const artist = d.artist ? this._esc(d.artist) : '';
        const pickup = d.presale_open && d.pickup_enabled;
        const lead = pickup
            ? `Comandă acum și îl ridici la concert, fără livrare. Comenzile pentru ridicare se închid pe ${this._esc(this._date(d.presale_closes_at))}.`
            : 'Tricouri și hanorace cu versuri, livrate acasă.';
        const from = d.price_from ? ` · de la ${Number(d.price_from).toLocaleString('ro-RO')} lei` : '';
        const cards = d.products.slice(0, 4).map(p => `
            <a class="am-card" href="${this._esc(this._withUtm(p.url, context))}" target="_blank" rel="noopener">
                <span class="am-img">${this._safeSvg(p.mockup_svg)}</span>
                <span class="am-text">„${this._esc(String(p.text).replace(/\s*\/\s*/g, ' '))}”</span>
                ${p.song ? `<span class="am-song">${this._esc(p.song)}</span>` : ''}
            </a>`).join('');

        return `
            <div class="am-wrap">
                <div class="am-head">
                    <div>
                        <p class="am-eyebrow">Merch oficial${artist ? ' ' + artist : ''}</p>
                        <h2 class="am-title">${context === 'thankyou' ? 'Ia-ți și tricoul pentru concert' : 'Poartă versul tău preferat la concert'}</h2>
                        <p class="am-lead">${lead}</p>
                    </div>
                </div>
                <div class="am-grid">${cards}</div>
                <div class="am-foot">
                    <a class="am-btn" href="${this._esc(this._withUtm(d.shop_url, context))}" target="_blank" rel="noopener">Alege modelul și mărimea${from}</a>
                    <span class="am-note">Vândut de Artee. O parte din preț merge la artist.</span>
                </div>
            </div>`;
    },

    _css(fontsCss) {
        if (this._styled) return;
        this._styled = true;
        if (fontsCss && /^https:\/\/fonts\.googleapis\.com\//.test(fontsCss)) {
            const l = document.createElement('link');
            l.rel = 'stylesheet';
            l.href = fontsCss;
            document.head.appendChild(l);
        }
        const s = document.createElement('style');
        s.textContent = `
            .am-wrap{background:#fff;border:1px solid #f1f1f1;border-radius:16px;box-shadow:0 1px 2px rgba(0,0,0,.04);padding:22px}
            .am-eyebrow{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#A51C30;font-weight:700;margin:0 0 6px}
            .am-title{font-size:20px;font-weight:800;color:#1E293B;margin:0 0 6px;line-height:1.2}
            .am-lead{font-size:14px;color:#64748B;margin:0}
            .am-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin:18px 0}
            .am-card{display:flex;flex-direction:column;gap:6px;text-decoration:none;color:#1E293B;border-radius:14px;padding:8px;transition:transform .25s cubic-bezier(.22,1,.36,1),background .2s}
            .am-card:hover{transform:translateY(-3px);background:#f8fafc}
            .am-img{display:block;background:#ECEAE4;border-radius:12px;padding:8px}
            .am-img svg{display:block;width:100%;height:auto}
            .am-text{font-size:13px;font-weight:600;line-height:1.35}
            .am-song{font-size:12px;color:#94A3B8}
            .am-foot{display:flex;flex-wrap:wrap;align-items:center;gap:12px}
            .am-btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 20px;border-radius:12px;background:linear-gradient(135deg,#A51C30 0%,#8B1728 100%);color:#fff;font-weight:700;font-size:14px;text-decoration:none;transition:transform .2s}
            .am-btn:hover{transform:translateY(-1px)}
            .am-note{font-size:12px;color:#94A3B8}
            @media (max-width:640px){.am-wrap{border-radius:0;border-left:0;border-right:0;padding:18px 16px}.am-grid{grid-template-columns:repeat(2,1fr)}}
        `;
        document.head.appendChild(s);
    },
};

window.ArteeMerch = ArteeMerch;
