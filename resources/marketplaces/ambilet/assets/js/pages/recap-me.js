/**
 * /recapul-meu/{token}: povestea pornește la prima atingere (așa pornește și sunetul),
 * la final apar modelele, ce văd prietenii și distribuirea.
 */
(function () {
    const ME = window.RECAP_ME;
    if (!ME || !ME.recap) return;

    const $ = (id) => document.getElementById(id);
    const body = document.body;
    const screen = $('rx-screen');
    const panel = $('rx-panel');
    const audio = new Audio();
    audio.loop = true;
    audio.preload = 'auto';

    let player = null;
    let model = 'A';
    let muted = false;
    let thumbsReady = false;
    let fade = 0;
    const links = {};

    function music() {
        const src = AmbRecap.track(ME.recap.persona_key, model);
        if (!audio.src.endsWith(src)) audio.src = src;
        clearInterval(fade);
        audio.volume = 1;
        audio.currentTime = 0;
        if (!muted) audio.play().catch(() => {});
    }

    function soften() {
        clearInterval(fade);
        fade = setInterval(() => {
            audio.volume = Math.max(0.35, audio.volume - 0.05);
            if (audio.volume <= 0.35) clearInterval(fade);
        }, 80);
    }

    function setModel(m) {
        model = m;
        body.dataset.model = m;
        document.querySelectorAll('.rx-m').forEach((el) => {
            const on = el.dataset.model === m;
            el.setAttribute('aria-checked', String(on));
            el.tabIndex = on ? 0 : -1;
        });
    }

    function play(m) {
        setModel(m);
        body.classList.remove('is-end');
        panel.setAttribute('aria-hidden', 'true');
        if (player) player.stop();
        player = AmbRecap.mount(screen, m, ME.recap, { loop: false });
        player.onEnd = end;
        player.play();
        music();
        screen.focus({ preventScroll: true });
    }

    function end() {
        if (player) player.stop();
        body.classList.add('is-end');
        panel.setAttribute('aria-hidden', 'false');
        soften();
        thumbs();
    }

    // previzualizări mici: primul ecran al fiecărui model, cu animația lui de intrare
    function thumbs() {
        if (thumbsReady) return;
        thumbsReady = true;
        document.querySelectorAll('[data-thumb]').forEach((el) => {
            const t = AmbRecap.mount(el, el.dataset.thumb, ME.recap, { loop: false });
            t.stop();
        });
    }

    async function shareUrl() {
        const opts = {
            model,
            hide_name: !$('rx-show-name').checked,
            hide_places: !$('rx-show-places').checked,
        };
        const key = JSON.stringify(opts);
        if (links[key]) return links[key];
        const res = await fetch('/api/proxy.php?action=recap.private.share&c=' + encodeURIComponent(ME.code), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: key,
        }).then((r) => r.json());
        const token = res && res.data && res.data.token;
        if (!token) throw new Error((res && res.message) || 'Nu am putut face linkul.');
        links[key] = window.location.origin + '/recap/' + token;
        return links[key];
    }

    function note(t) { $('rx-note').textContent = t; }
    const shareText = (url) => `Anul meu pe scenă, pe AmBilet: ${url}`;

    // ---- pornire
    $('rx-start').addEventListener('click', () => {
        body.classList.add('is-play');
        play('A');
    });

    // ---- bara de sus
    $('rx-sound').addEventListener('click', (ev) => {
        muted = !muted;
        ev.currentTarget.setAttribute('aria-pressed', String(!muted));
        if (muted) audio.pause(); else audio.play().catch(() => {});
    });
    $('rx-skip').addEventListener('click', end);

    // ---- modele
    document.querySelectorAll('.rx-m').forEach((el) => {
        el.addEventListener('click', () => play(el.dataset.model));
        el.addEventListener('keydown', (e) => {
            const all = [...document.querySelectorAll('.rx-m')];
            const i = all.indexOf(el);
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { e.preventDefault(); all[(i + 1) % all.length].focus(); }
            if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { e.preventDefault(); all[(i + all.length - 1) % all.length].focus(); }
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); play(el.dataset.model); }
        });
    });
    $('rx-again').addEventListener('click', () => play(model));

    // povestea se avansează și din tastatură
    document.addEventListener('keydown', (e) => {
        if (!body.classList.contains('is-play') || body.classList.contains('is-end')) return;
        if (e.key === 'ArrowRight' || e.key === ' ') { e.preventDefault(); screen.click(); }
        if (e.key === 'Escape') end();
    });

    // ---- distribuire
    $('rx-wa').addEventListener('click', async () => {
        const win = window.open('', '_blank'); // deschisă imediat, altfel browserul o blochează
        try {
            const wa = 'https://wa.me/?text=' + encodeURIComponent(shareText(await shareUrl()));
            if (win) win.location.href = wa; else window.location.href = wa;
        } catch (e) {
            if (win) win.close();
            note(e.message || 'Nu am putut face linkul. Încearcă din nou.');
        }
    });

    if (navigator.share) {
        $('rx-native').hidden = false;
        $('rx-native').addEventListener('click', async () => {
            try {
                const url = await shareUrl();
                await navigator.share({ title: 'Anul meu pe scenă', text: 'Anul meu pe scenă, pe AmBilet', url });
            } catch (e) {
                if (e && e.name !== 'AbortError') note(e.message || 'Nu am putut distribui. Încearcă din nou.');
            }
        });
    }

    $('rx-copy').addEventListener('click', async (ev) => {
        const label = ev.currentTarget.querySelector('span');
        try {
            const url = await shareUrl();
            try { await navigator.clipboard.writeText(url); note('Linkul e copiat: ' + url); }
            catch (e) { note('Linkul tău: ' + url); }
            label.textContent = 'Copiat';
            setTimeout(() => { label.textContent = 'Copiază linkul'; }, 2500);
        } catch (e) {
            note(e.message || 'Nu am putut face linkul. Încearcă din nou.');
        }
    });

    // ---- dezabonare (doar la apăsare, nu la deschiderea linkului)
    const unsub = $('rx-unsub-btn');
    if (unsub) {
        unsub.addEventListener('click', () => {
            unsub.disabled = true;
            fetch('/api/proxy.php?action=recap.private.unsubscribe&c=' + encodeURIComponent(ME.code), {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: '{}',
            })
                .then((r) => r.json())
                .then((res) => {
                    if (!res || !res.success) throw new Error();
                    $('rx-unsub').innerHTML = '<b>Gata, nu-ți mai trimitem emailuri de felul acesta.</b><p>Recap-ul rămâne al tău, aici, cât vrei.</p>';
                })
                .catch(() => { unsub.disabled = false; unsub.textContent = 'Nu a mers, încearcă din nou'; });
        });
    }
})();
