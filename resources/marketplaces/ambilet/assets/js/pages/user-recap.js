/**
 * /cont/recap: clientul își vede recap-ul, alege modelul și îl distribuie.
 * Datele: GET /customer/recap. Linkul public: POST /customer/recap/share → /recap/{cod}.
 * Aceeași pagină, fără cont, pe /recapul-meu/{token} (linkul din email): window.RECAP_ME = { code, recap }.
 */
const UserRecap = {
    data: null,
    model: 'A',
    player: null,

    async init() {
        const me = window.RECAP_ME;
        if (me) {
            if (!me.recap || !me.recap.events) return;
            this.data = me.recap;
            this.bind();
            this.show('A');
            return;
        }
        if (!AmbiletAuth.isLoggedIn()) {
            window.location.href = '/autentificare?redirect=/cont/recap';
            return;
        }
        let res = null;
        try {
            res = await AmbiletAPI.get('/customer/recap');
        } catch (e) { /* mai jos */ }
        document.getElementById('recap-loading').hidden = true;
        const d = res && res.data;
        if (!d || d.empty || !d.events) {
            document.getElementById('recap-empty').hidden = false;
            return;
        }
        this.data = d;
        document.getElementById('recap-main').hidden = false;
        this.bind();
        this.show('A');
    },

    show(model) {
        this.model = model;
        document.querySelectorAll('[data-model]').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.model === model)));
        if (this.player) this.player.stop();
        this.player = AmbRecap.mount(document.getElementById('recap-screen'), model, this.data, { loop: true });
        this.player.play();
        this.music();
    },

    // piesa de fond a modelului, pentru tipul lui de spectator; pornește doar după ce omul apasă „Pornește sunetul”
    music() {
        const a = document.getElementById('recap-audio');
        const src = AmbRecap.track(this.data.persona_key, this.model);
        if (!a.src.endsWith(src)) a.src = src;
        a.currentTime = 0;
        if (this.sound) a.play().catch(() => {});
    },

    async shareUrl() {
        const body = {
            model: this.model,
            hide_name: document.getElementById('recap-hide-name').checked,
            hide_places: document.getElementById('recap-hide-places').checked,
        };
        const me = window.RECAP_ME;
        const res = me
            ? await fetch('/api/proxy.php?action=recap.private.share&c=' + encodeURIComponent(me.code), {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body),
            }).then((r) => r.json())
            : await AmbiletAPI.post('/customer/recap/share', body);
        const token = res && res.data && res.data.token;
        if (!token) throw new Error((res && res.message) || 'Nu am putut face linkul.');
        return window.location.origin + '/recap/' + token;
    },

    note(text) {
        document.getElementById('recap-share-note').textContent = text;
    },

    bind() {
        document.querySelectorAll('[data-model]').forEach((b) => b.addEventListener('click', () => this.show(b.dataset.model)));
        document.getElementById('recap-replay').addEventListener('click', () => this.show(this.model));
        document.getElementById('recap-sound').addEventListener('click', (ev) => {
            const a = document.getElementById('recap-audio');
            this.sound = !this.sound;
            ev.currentTarget.setAttribute('aria-pressed', String(this.sound));
            ev.currentTarget.textContent = this.sound ? 'Oprește sunetul' : 'Pornește sunetul';
            if (this.sound) a.play().catch(() => {}); else a.pause();
        });

        // Fereastra WhatsApp se deschide imediat (altfel browserul o blochează), apoi primește linkul
        document.getElementById('recap-wa').addEventListener('click', async () => {
            const win = window.open('', '_blank');
            try {
                const url = await this.shareUrl();
                const text = `Anul meu pe scenă, pe AmBilet: ${url}`;
                const wa = 'https://wa.me/?text=' + encodeURIComponent(text);
                if (win) win.location.href = wa; else window.location.href = wa;
            } catch (e) {
                if (win) win.close();
                this.note(e.message || 'Nu am putut face linkul. Încearcă din nou.');
            }
        });

        document.getElementById('recap-copy').addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            try {
                const url = await this.shareUrl();
                try { await navigator.clipboard.writeText(url); this.note('Linkul e copiat: ' + url); }
                catch (e) { this.note('Linkul tău: ' + url); }
                btn.textContent = 'Link copiat';
                setTimeout(() => { btn.textContent = 'Copiază linkul'; }, 2500);
            } catch (e) {
                this.note(e.message || 'Nu am putut face linkul. Încearcă din nou.');
            }
        });
    },
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => UserRecap.init());
else UserRecap.init();
