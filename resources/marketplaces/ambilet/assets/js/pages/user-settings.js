/**
 * Contul: „Setări” (/cont/setari), după macheta aprobată 02.12.2026.
 * Aceleași apeluri ca vechea pagină (profil, avatar, parolă, facturare, notificări,
 * profil public, ștergere) plus 2FA, sesiuni active și exportul datelor.
 */
const SettingsPage = {
    customer: null,
    prefs: {},
    twofa: null,
    exportTimer: null,

    icon(name) {
        return typeof ambIcon === 'function' ? ambIcon(name, 'i') : '';
    },

    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    async init() {
        if (!AmbiletAuth.isAuthenticated()) {
            window.location.href = '/autentificare?redirect=/cont/setari';
            return;
        }
        this.bindStatic();
        this.bindSectionNav();
        await this.loadProfile();
        this.loadTwoFactor();
        this.loadSessions();
        this.loadExport();
        this.loadDeleteLock();
    },

    // ───────────────────────── profil
    async loadProfile() {
        try {
            const response = await AmbiletAPI.customer.getProfile();
            if (response.success && response.data?.customer) {
                this.customer = response.data.customer;
                this.populateForm();
            }
        } catch (error) {
            console.error('Failed to load profile:', error);
            AmbiletNotifications.error('Eroare la încărcarea profilului');
        }
    },

    populateForm() {
        const c = this.customer;
        if (!c) return;
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };

        set('first_name', c.first_name);
        set('last_name', c.last_name);
        set('email', c.email);
        set('phone', c.phone);
        set('birth_date', c.birth_date);
        set('gender', c.gender);
        set('state', c.state);
        set('city', c.city);
        set('language', c.locale || 'ro');

        this.updateAvatarPreview();

        const billing = c.settings?.billing_address || {};
        set('billing_address', billing.address || c.address);
        set('billing_city', billing.city || c.city);
        set('billing_state', billing.state || c.state);
        set('billing_postal_code', billing.postal_code || c.postal_code);
        set('billing_country', billing.country || 'RO');

        const prefs = c.settings?.notification_preferences || {};
        this.prefs = {
            reminders: prefs.reminders ?? true,
            newsletter: prefs.newsletter ?? c.accepts_marketing ?? true,
            favorites: prefs.favorites ?? true,
            history: prefs.history ?? true,
            marketing: prefs.marketing ?? false,
        };
        document.querySelectorAll('[data-pref]').forEach((btn) => {
            btn.setAttribute('aria-checked', String(!!this.prefs[btn.dataset.pref]));
        });
        const pub = document.querySelector('[data-public]');
        if (pub) pub.setAttribute('aria-checked', String(!!(c.settings?.profile_public)));
    },

    updateAvatarPreview() {
        const c = this.customer;
        const preview = document.getElementById('avatarPreview');
        if (!preview) return;
        if (c?.avatar) {
            preview.innerHTML = `<img src="${this.esc(c.avatar)}" alt="">`;
        } else {
            const fi = (c?.first_name || '?')[0].toUpperCase();
            const li = (c?.last_name || '')[0]?.toUpperCase() || '';
            preview.innerHTML = `<span id="avatarInitials">${this.esc(fi + li)}</span>`;
        }
    },

    async uploadAvatar(file) {
        const status = document.getElementById('avatarStatus');
        const defaultText = 'Trage o poză aici sau alege una. JPG, PNG sau WebP, max. 2 MB.';
        if (!/^image\/(jpeg|jpg|png|webp)$/.test(file.type)) {
            status.textContent = 'Fișierul trebuie să fie JPG, PNG sau WebP.';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            status.textContent = 'Imaginea trebuie să fie mai mică de 2 MB.';
            return;
        }
        status.textContent = 'Se încarcă…';
        try {
            const response = await AmbiletAPI.customer.uploadAvatar(file);
            if (response.success || response.data?.avatar_url) {
                if (response.data?.customer) this.customer = response.data.customer;
                this.updateAvatarPreview();
                status.textContent = 'Fotografia a fost actualizată.';
                setTimeout(() => { status.textContent = defaultText; }, 3000);
            }
        } catch (error) {
            console.error('Avatar upload error:', error);
            status.textContent = error.message || 'Eroare la încărcare. Încearcă din nou.';
        }
    },

    async saveProfile() {
        const btn = document.getElementById('saveProfileBtn');
        const formData = {
            first_name: document.getElementById('first_name').value,
            last_name: document.getElementById('last_name').value,
            phone: document.getElementById('phone').value || null,
            birth_date: document.getElementById('birth_date').value || null,
            gender: document.getElementById('gender').value || null,
            state: document.getElementById('state').value || null,
            city: document.getElementById('city').value || null,
        };
        this.busy(btn, 'Se salvează…');
        try {
            const response = await AmbiletAPI.customer.updateProfile(formData);
            if (response.success) {
                this.flash('profileSaved');
                if (response.data?.customer) {
                    this.customer = response.data.customer;
                    const user = AmbiletAuth.getUser();
                    if (user) {
                        user.name = `${formData.first_name} ${formData.last_name}`;
                        localStorage.setItem('ambilet_user', JSON.stringify(user));
                    }
                    this.updateAvatarPreview();
                }
            } else {
                AmbiletNotifications.error(response.message || 'Eroare la salvare');
            }
        } catch (error) {
            console.error('Save profile error:', error);
            const first = error.errors ? Object.values(error.errors)[0] : null;
            AmbiletNotifications.error(first ? (Array.isArray(first) ? first[0] : first) : (error.message || 'Eroare la salvare'));
        } finally {
            this.idle(btn);
        }
    },

    // ───────────────────────── parolă
    updatePasswordStrength(v) {
        const len = v.length >= 8;
        const mix = /[a-z]/i.test(v) && /\d/.test(v);
        const score = !v ? 0 : Math.max(1, Math.min(4, (len ? 1 : 0) + (mix ? 1 : 0) + (v.length >= 12 ? 1 : 0) + (/[^A-Za-z0-9]/.test(v) ? 1 : 0)));
        document.getElementById('passwordStrength').className = 'ab-strength' + (score ? ' s' + score : '');
        document.querySelector('[data-rule="len"]').classList.toggle('on', len);
        document.querySelector('[data-rule="mix"]').classList.toggle('on', mix);
    },

    checkConfirm(force) {
        const np = document.getElementById('new_password').value;
        const cp = document.getElementById('confirm_password').value;
        const bad = (force || cp) && cp !== np;
        document.getElementById('confirmField').classList.toggle('is-bad', !!bad);
        document.getElementById('confirmError').hidden = !bad;
        return !bad;
    },

    async changePassword() {
        const cur = document.getElementById('current_password');
        const np = document.getElementById('new_password');
        const cp = document.getElementById('confirm_password');
        if (!cur.value) { cur.focus(); AmbiletNotifications.error('Introdu parola curentă'); return; }
        if (np.value.length < 8) { np.focus(); AmbiletNotifications.error('Parola nouă trebuie să aibă minim 8 caractere'); return; }
        if (!this.checkConfirm(true)) { cp.focus(); return; }

        const btn = document.getElementById('changePasswordBtn');
        this.busy(btn, 'Se schimbă…');
        try {
            const response = await AmbiletAPI.customer.changePassword(cur.value, np.value, cp.value);
            if (response.success) {
                this.flash('passwordSaved');
                if (response.data && response.data.notice) {
                    const linked = response.data.linked_accounts;
                    if (linked && linked.different && linked.different.length) {
                        AmbiletNotifications.warning(response.data.notice, 10000);
                    } else {
                        AmbiletNotifications.info(response.data.notice, 6000);
                    }
                }
                document.getElementById('passwordForm').reset();
                this.updatePasswordStrength('');
            } else {
                AmbiletNotifications.error(response.message || 'Eroare la schimbarea parolei');
            }
        } catch (error) {
            console.error('Change password error:', error);
            AmbiletNotifications.error(error.message || 'Eroare la schimbarea parolei');
        } finally {
            this.idle(btn);
        }
    },

    // ───────────────────────── facturare
    async saveBillingAddress() {
        const btn = document.getElementById('saveBillingBtn');
        this.busy(btn, 'Se salvează…');
        try {
            const response = await AmbiletAPI.put('/customer/settings', {
                billing_address: {
                    address: document.getElementById('billing_address').value,
                    city: document.getElementById('billing_city').value,
                    state: document.getElementById('billing_state').value,
                    postal_code: document.getElementById('billing_postal_code').value,
                    country: document.getElementById('billing_country').value,
                },
            });
            if (response.success) this.flash('billingSaved');
            else AmbiletNotifications.error(response.message || 'Eroare la salvare');
        } catch (error) {
            console.error('Save billing address error:', error);
            AmbiletNotifications.error(error.message || 'Eroare la salvare');
        } finally {
            this.idle(btn);
        }
    },

    // ───────────────────────── comutatoare (se salvează pe loc)
    async togglePref(btn) {
        const key = btn.dataset.pref;
        const next = !this.prefs[key];
        this.prefs[key] = next;
        btn.setAttribute('aria-checked', String(next));
        const st = document.querySelector(`[data-st="${key}"]`);
        this.status(st, 'busy');
        try {
            const response = await AmbiletAPI.put('/customer/settings', {
                accepts_marketing: !!this.prefs.newsletter,
                notification_preferences: { ...this.prefs },
            });
            if (!response.success) throw new Error(response.message || 'Eroare la salvare');
            this.status(st, 'ok');
        } catch (error) {
            console.error('Save notification settings error:', error);
            this.prefs[key] = !next;
            btn.setAttribute('aria-checked', String(!next));
            this.status(st, 'err');
        }
    },

    async togglePublic(btn) {
        const next = btn.getAttribute('aria-checked') !== 'true';
        btn.setAttribute('aria-checked', String(next));
        const st = document.querySelector('[data-st="public"]');
        this.status(st, 'busy');
        try {
            const response = await AmbiletAPI.put('/customer/settings', { profile_public: next });
            if (!response.success) throw new Error(response.message || 'Eroare la salvare');
            this.status(st, 'ok');
        } catch (error) {
            console.error('Save privacy settings error:', error);
            btn.setAttribute('aria-checked', String(!next));
            this.status(st, 'err');
        }
    },

    async saveLanguage(select) {
        const help = document.getElementById('languageHelp');
        const previous = this.customer?.locale || 'ro';
        const text = 'Biletele și emailurile comenzilor noi vin în limba aleasă, unde evenimentul are traducere.';
        help.textContent = 'Se salvează…';
        try {
            const response = await AmbiletAPI.customer.updateProfile({ locale: select.value });
            if (!response.success) throw new Error(response.message || 'Eroare la salvare');
            if (response.data?.customer) this.customer = response.data.customer;
            else if (this.customer) this.customer.locale = select.value;
            help.innerHTML = `<span style="color:#047857;font-weight:700">Salvat.</span>&nbsp;${text}`;
            setTimeout(() => { help.textContent = text; }, 3000);
        } catch (error) {
            console.error('Save language error:', error);
            select.value = previous;
            help.textContent = text;
            AmbiletNotifications.error('Nu am putut salva limba. Încearcă din nou.');
        }
    },

    status(el, kind) {
        if (!el) return;
        clearTimeout(el._t);
        el.classList.remove('is-busy', 'is-err');
        if (kind === 'busy') { el.textContent = 'Se salvează…'; el.classList.add('is-busy'); }
        if (kind === 'ok') { el.textContent = 'Salvat'; el._t = setTimeout(() => { el.textContent = ''; }, 2500); }
        if (kind === 'err') { el.textContent = 'Nesalvat'; el.classList.add('is-err'); AmbiletNotifications.error('Nu am putut salva. Încearcă din nou.'); }
    },

    // ───────────────────────── autentificare în doi pași
    async loadTwoFactor() {
        try {
            const res = await AmbiletAPI.get('/customer/2fa/status');
            this.twofa = res.data || {};
        } catch (e) {
            this.twofa = null;
        }
        this.renderTwoFactor();
    },

    renderTwoFactor(view) {
        const chip = document.getElementById('twofaChip');
        const body = document.getElementById('twofaBody');
        if (!this.twofa) {
            chip.className = 'ab-chip';
            chip.textContent = 'Indisponibil';
            body.innerHTML = '<p>Nu am putut verifica starea. Reîncarcă pagina.</p>';
            return;
        }
        const active = !!this.twofa.two_factor_active;
        chip.className = active ? 'ab-chip ok dot' : 'ab-chip';
        chip.textContent = active ? 'Activă' : 'Inactivă';

        if (view === 'password-off' || view === 'password-codes') {
            body.innerHTML = `<form class="ab-fgrid" id="twofaPwForm" novalidate>
                <div class="ab-f full"><label for="twofa_password">Confirmă cu parola contului</label>
                    <div class="ab-pw"><input type="password" id="twofa_password" autocomplete="current-password"><button type="button" data-eye="twofa_password" aria-label="Arată parola">${this.icon('eye')}</button></div></div>
                <div class="ab-actions ab-f full"><button type="button" class="ab-btn sm" data-twofa="cancel">Renunț</button><button type="submit" class="ab-btn sm primary">${view === 'password-off' ? 'Dezactivează' : 'Generează coduri noi'}</button></div>
            </form>`;
            const f = document.getElementById('twofaPwForm');
            f.querySelector('input').focus();
            f.onsubmit = (e) => { e.preventDefault(); view === 'password-off' ? this.disableTwoFactor() : this.regenerateCodes(); };
            return;
        }

        if (active) {
            const left = this.twofa.recovery_codes_remaining;
            body.innerHTML = `<p>La autentificare îți cerem și codul din aplicație. Păstrează codurile de recuperare într-un loc sigur${typeof left === 'number' ? ` (îți mai rămân ${left})` : ''}.</p>
                <div class="ab-actions" style="margin-top:12px"><button type="button" class="ab-btn sm" data-twofa="codes">Coduri de recuperare noi</button><button type="button" class="ab-btn sm ghost" data-twofa="off">Dezactivează</button></div>`;
        } else {
            body.innerHTML = `<p>Pe lângă parolă, îți cerem un cod de 6 cifre din Google Authenticator, Microsoft Authenticator sau o aplicație similară.</p>
                <div class="ab-actions" style="margin-top:12px"><button type="button" class="ab-btn sm primary" data-twofa="on">Activează</button></div>`;
        }
    },

    async startTwoFactor(btn) {
        this.busy(btn, 'Se pregătește…');
        try {
            const res = await AmbiletAPI.post('/customer/2fa/initiate', {});
            const d = res.data || {};
            this.pendingCodes = d.recovery_codes || [];
            const body = document.getElementById('twofaBody');
            body.innerHTML = `<div class="ab-2fa-setup">
                <div class="ab-2fa-qr" id="twofaQr" aria-label="Cod QR pentru aplicația de autentificare"></div>
                <div style="display:flex;flex-direction:column;gap:10px;min-width:0">
                    <p><b style="color:#1E293B">1.</b> Scanează codul QR cu aplicația de autentificare.</p>
                    <p>Nu poți scana? Introdu manual cheia:</p>
                    <div class="ab-secret" id="twofaSecret">${this.esc(d.secret || '')}</div>
                    <p><b style="color:#1E293B">2.</b> Scrie codul de 6 cifre afișat de aplicație.</p>
                    <form id="twofaConfirmForm" class="ab-actions" novalidate>
                        <div class="ab-f" style="flex:1 1 160px"><label for="twofa_code" class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Codul din aplicație</label><input id="twofa_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456"></div>
                        <button type="submit" class="ab-btn primary">Confirmă</button>
                        <button type="button" class="ab-btn" data-twofa="cancel">Renunț</button>
                    </form>
                    <span class="ab-f"><span class="err" id="twofaErr" hidden></span></span>
                </div>
            </div>`;
            const qrBox = document.getElementById('twofaQr');
            if (typeof window.qrcode === 'function' && d.qr_url) {
                const qr = window.qrcode(0, 'M');
                qr.addData(d.qr_url);
                qr.make();
                qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
            } else {
                qrBox.innerHTML = '<p style="font-size:12px;text-align:center">Folosește cheia de alături.</p>';
            }
            const input = document.getElementById('twofa_code');
            input.addEventListener('input', () => { input.value = input.value.replace(/\D/g, '').slice(0, 6); });
            input.focus();
            document.getElementById('twofaConfirmForm').onsubmit = (e) => { e.preventDefault(); this.confirmTwoFactor(e.submitter || e.target.querySelector('[type=submit]')); };
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Nu am putut porni configurarea. Încearcă din nou.');
            this.idle(btn);
        }
    },

    async confirmTwoFactor(btn) {
        const input = document.getElementById('twofa_code');
        const err = document.getElementById('twofaErr');
        if (input.value.length !== 6) {
            err.textContent = 'Codul are 6 cifre.';
            err.hidden = false;
            input.focus();
            return;
        }
        this.busy(btn, 'Se verifică…');
        try {
            await AmbiletAPI.post('/customer/2fa/confirm', { code: input.value });
            this.twofa = { ...(this.twofa || {}), two_factor_active: true, recovery_codes_remaining: this.pendingCodes.length };
            this.showCodes(this.pendingCodes, 'Autentificarea în doi pași este activă.');
        } catch (error) {
            err.textContent = error.message || 'Codul nu este valid. Verifică ora telefonului și încearcă din nou.';
            err.hidden = false;
            input.value = '';
            input.focus();
            this.idle(btn);
        }
    },

    showCodes(codes, title) {
        const chip = document.getElementById('twofaChip');
        chip.className = 'ab-chip ok dot';
        chip.textContent = 'Activă';
        document.getElementById('twofaBody').innerHTML = `<p><b style="color:#047857">${this.esc(title)}</b> Salvează codurile de recuperare: fiecare te lasă să intri o singură dată dacă nu ai telefonul la tine. Nu le mai arătăm.</p>
            <div class="ab-codes" style="margin-top:10px">${codes.map((c) => `<span>${this.esc(c)}</span>`).join('')}</div>
            <div class="ab-actions" style="margin-top:12px"><button type="button" class="ab-btn sm" data-twofa="copy">${this.icon('copy')}Copiază codurile</button><button type="button" class="ab-btn sm primary" data-twofa="done">Le-am salvat</button></div>`;
        this.shownCodes = codes;
    },

    async disableTwoFactor() {
        const pw = document.getElementById('twofa_password');
        if (!pw.value) { pw.focus(); return; }
        try {
            await AmbiletAPI.post('/customer/2fa/disable', { password: pw.value });
            this.twofa = { ...(this.twofa || {}), two_factor_active: false };
            this.renderTwoFactor();
            AmbiletNotifications.success('Autentificarea în doi pași a fost dezactivată.');
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Parola nu este corectă.');
            pw.focus();
        }
    },

    async regenerateCodes() {
        const pw = document.getElementById('twofa_password');
        if (!pw.value) { pw.focus(); return; }
        try {
            const res = await AmbiletAPI.post('/customer/2fa/recovery-codes/regenerate', { password: pw.value });
            const codes = res.data?.recovery_codes || [];
            this.twofa.recovery_codes_remaining = codes.length;
            this.showCodes(codes, 'Coduri noi generate, cele vechi nu mai merg.');
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Parola nu este corectă.');
            pw.focus();
        }
    },

    async onTwoFactorAction(btn) {
        const a = btn.dataset.twofa;
        if (a === 'on') return this.startTwoFactor(btn);
        if (a === 'off') return this.renderTwoFactor('password-off');
        if (a === 'codes') return this.renderTwoFactor('password-codes');
        if (a === 'cancel' || a === 'done') { this.shownCodes = null; return this.loadTwoFactor(); }
        if (a === 'copy') {
            const text = (this.shownCodes || []).join('\n');
            try {
                await navigator.clipboard.writeText(text);
                AmbiletNotifications.success('Codurile au fost copiate.');
            } catch (e) {
                AmbiletNotifications.info('Selectează codurile și copiază-le manual.');
            }
        }
    },

    // ───────────────────────── sesiuni active
    async loadSessions() {
        const list = document.getElementById('sessionsList');
        try {
            const res = await AmbiletAPI.get('/customer/sessions');
            this.renderSessions(res.data?.sessions || []);
        } catch (e) {
            list.innerHTML = '<p>Nu am putut încărca sesiunile. Reîncarcă pagina.</p>';
        }
    },

    renderSessions(sessions) {
        const list = document.getElementById('sessionsList');
        const others = sessions.filter((s) => !s.is_current);
        document.getElementById('logoutOthersBtn').hidden = others.length === 0;
        if (!sessions.length) {
            list.innerHTML = '<p>Nicio sesiune activă.</p>';
            return;
        }
        list.innerHTML = sessions.map((s) => {
            const mobile = /android|ios|iphone|ipad/i.test(`${s.os || ''} ${s.device || ''}`);
            const name = this.sessionName(s);
            const when = s.is_current ? 'activ acum' : (s.last_used_at ? 'ultima dată ' + this.ago(s.last_used_at) : 'conectat ' + this.ago(s.created_at));
            const ip = s.ip ? ` · IP ${s.ip}` : '';
            return `<div class="ab-sess">
                <div class="ic">${this.icon(mobile ? 'smartphone' : 'monitor')}</div>
                <div style="min-width:0"><b>${this.esc(name)}</b><small>${this.esc(when + ip)}</small></div>
                ${s.is_current ? '<span class="ab-chip ok">Acest dispozitiv</span>' : `<button type="button" class="ab-btn sm" data-session="${Number(s.id)}">Deconectează</button>`}
            </div>`;
        }).join('');
        this.sessions = sessions;
    },

    // Token names are technical ("web|Chrome|Windows|ip", "admin-impersonation"); show them in words.
    sessionName(s) {
        if (s.platform === 'web') {
            const browser = s.browser && s.browser !== 'Browser' ? s.browser : 'Browser necunoscut';
            const os = s.os && s.os !== 'Device' ? s.os : 'dispozitiv necunoscut';
            return `${browser} · ${os}`;
        }
        const raw = String(s.device || '');
        if (raw.startsWith('admin-impersonation')) return 'Echipa AmBilet (asistență)';
        return 'Aplicație sau sesiune mai veche';
    },

    async revokeSession(btn) {
        const id = Number(btn.dataset.session);
        this.busy(btn, 'Se deconectează…');
        try {
            await AmbiletAPI.delete('/customer/sessions/' + id);
            this.renderSessions((this.sessions || []).filter((s) => s.id !== id));
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Nu am putut închide sesiunea.');
            this.idle(btn);
        }
    },

    async revokeOthers(btn) {
        this.busy(btn, 'Se deconectează…');
        try {
            await AmbiletAPI.delete('/customer/sessions/all');
            this.renderSessions((this.sessions || []).filter((s) => s.is_current));
            AmbiletNotifications.success('Celelalte dispozitive au fost deconectate.');
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Nu am putut închide sesiunile.');
        } finally {
            this.idle(btn);
        }
    },

    ago(iso) {
        if (!iso) return '';
        const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
        if (s < 3600) return 'acum ' + Math.max(1, Math.round(s / 60)) + ' min';
        if (s < 86400) return 'acum ' + Math.round(s / 3600) + ' h';
        const d = Math.round(s / 86400);
        if (d < 30) return d === 1 ? 'ieri' : `acum ${d} zile`;
        return new Date(iso).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short', year: 'numeric' });
    },

    // ───────────────────────── export date
    async loadExport() {
        try {
            const res = await AmbiletAPI.get('/customer/gdpr/export/status');
            this.renderExport(res.data?.latest || null);
        } catch (e) {
            this.renderExport(null);
        }
    },

    renderExport(req) {
        const box = document.getElementById('exportBody');
        clearTimeout(this.exportTimer);
        if (!req || req.status === 'failed' || (req.status === 'completed' && (!req.download_url || (req.expires_at && new Date(req.expires_at) < new Date())))) {
            box.innerHTML = (req && req.status === 'failed' ? '<span class="ab-chip red">Ultima cerere a eșuat</span>' : '') +
                '<button type="button" class="ab-btn sm" id="exportBtn">Cere arhiva</button>';
            return;
        }
        if (req.status === 'pending' || req.status === 'processing') {
            box.innerHTML = '<span class="ab-chip warn dot">Se pregătește arhiva…</span>';
            this.exportTimer = setTimeout(() => this.loadExport(), 10000);
            return;
        }
        const token = String(req.download_url).split('/').pop();
        const until = req.expires_at ? new Date(req.expires_at).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long' }) : '';
        box.innerHTML = `<a class="ab-btn sm primary" href="/api/proxy.php?action=customer.gdpr.download&token=${encodeURIComponent(token)}">${this.icon('download')}Descarcă arhiva</a>` +
            (until ? `<span style="color:#64748B;font-size:13px">Linkul merge până pe ${this.esc(until)}.</span>` : '');
    },

    async requestExport(btn) {
        this.busy(btn, 'Se trimite…');
        try {
            const res = await AmbiletAPI.post('/customer/gdpr/export', {});
            this.renderExport(res.data?.request || { status: 'pending' });
        } catch (error) {
            AmbiletNotifications.error(error.message || 'Nu am putut trimite cererea. Încearcă din nou mai târziu.');
            this.idle(btn);
        }
    },

    // ───────────────────────── ștergere cont
    async loadDeleteLock() {
        const text = document.getElementById('deleteLockText');
        const lock = document.getElementById('deleteLock');
        try {
            const res = await AmbiletAPI.customer.getAllTickets('upcoming');
            const tickets = (res.data?.tickets || []).filter((t) => t.event && t.event.is_upcoming !== false);
            if (!tickets.length) {
                lock.hidden = true;
                return;
            }
            const events = new Map();
            tickets.forEach((t) => { const k = t.event.id ?? t.event.name; events.set(k, t.event); });
            const last = [...events.values()].map((e) => e.end_date || e.date).filter(Boolean).sort().pop();
            const lastTxt = last ? new Date(String(last).slice(0, 10) + 'T12:00').toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
            const nT = tickets.length, nE = events.size;
            text.textContent = `Ai ${nT} ${nT === 1 ? 'bilet' : 'bilete'} la ${nE} ${nE === 1 ? 'eveniment viitor' : 'evenimente viitoare'}` +
                (lastTxt ? `, ultimul pe ${lastTxt}. Poți șterge contul după această dată.` : '. Poți șterge contul după ce au loc.');
        } catch (e) {
            // rămâne textul general
        }
    },

    openDelete() {
        this.lastFocus = document.activeElement;
        document.getElementById('deleteModal').hidden = false;
        document.getElementById('delete_password').focus();
    },

    closeDelete() {
        document.getElementById('deleteModal').hidden = true;
        document.getElementById('deleteAccountForm').reset();
        if (this.lastFocus) this.lastFocus.focus();
    },

    async deleteAccount() {
        const password = document.getElementById('delete_password').value;
        const reason = document.getElementById('delete_reason').value;
        if (!password) {
            document.getElementById('delete_password').focus();
            AmbiletNotifications.error('Introdu parola pentru confirmare');
            return;
        }
        const btn = document.getElementById('confirmDeleteBtn');
        this.busy(btn, 'Se șterge…');
        try {
            const response = await AmbiletAPI.customer.deleteAccount(password, reason);
            if (response.success) {
                AmbiletNotifications.success('Contul a fost șters');
                AmbiletAuth.logout();
                setTimeout(() => { window.location.href = '/'; }, 1500);
            } else {
                AmbiletNotifications.error(response.message || 'Eroare la ștergerea contului');
            }
        } catch (error) {
            console.error('Delete account error:', error);
            const msg = /upcoming events/i.test(error.message || '')
                ? 'Ai bilete pentru evenimente viitoare. Poți șterge contul după ce au loc.'
                : (/invalid password/i.test(error.message || '') ? 'Parola nu este corectă.' : (error.message || 'Eroare la ștergerea contului'));
            AmbiletNotifications.error(msg);
        } finally {
            this.idle(btn);
        }
    },

    // ───────────────────────── utilitare
    busy(btn, label) {
        if (!btn) return;
        btn._label = btn.innerHTML;
        btn.setAttribute('aria-busy', 'true');
        btn.textContent = label;
    },

    idle(btn) {
        if (!btn) return;
        btn.removeAttribute('aria-busy');
        if (btn._label) btn.innerHTML = btn._label;
    },

    flash(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.hidden = false;
        clearTimeout(el._t);
        el._t = setTimeout(() => { el.hidden = true; }, 3500);
    },

    toggleEye(btn) {
        const input = document.getElementById(btn.dataset.eye);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = this.icon(show ? 'eye-off' : 'eye');
        btn.setAttribute('aria-label', show ? 'Ascunde parola' : 'Arată parola');
    },

    bindStatic() {
        document.getElementById('profileForm').addEventListener('submit', (e) => { e.preventDefault(); this.saveProfile(); });
        document.getElementById('passwordForm').addEventListener('submit', (e) => { e.preventDefault(); this.changePassword(); });
        document.getElementById('billingAddressForm').addEventListener('submit', (e) => { e.preventDefault(); this.saveBillingAddress(); });
        document.getElementById('deleteAccountForm').addEventListener('submit', (e) => { e.preventDefault(); this.deleteAccount(); });
        document.getElementById('new_password').addEventListener('input', (e) => { this.updatePasswordStrength(e.target.value); if (document.getElementById('confirmField').classList.contains('is-bad')) this.checkConfirm(); });
        document.getElementById('confirm_password').addEventListener('blur', () => this.checkConfirm());
        document.getElementById('confirm_password').addEventListener('input', () => { if (document.getElementById('confirmField').classList.contains('is-bad')) this.checkConfirm(); });

        const avatarInput = document.getElementById('avatarInput');
        avatarInput.addEventListener('change', (e) => { const f = e.target.files[0]; if (f) this.uploadAvatar(f); avatarInput.value = ''; });
        const drop = document.getElementById('avatarDrop');
        ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
        ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, (e) => {
            e.preventDefault();
            drop.classList.remove('is-over');
            if (t === 'drop' && e.dataTransfer?.files?.[0]) this.uploadAvatar(e.dataTransfer.files[0]);
        }));

        document.getElementById('language').addEventListener('change', (e) => this.saveLanguage(e.target));
        document.getElementById('deleteAccountBtn').addEventListener('click', () => this.openDelete());
        document.getElementById('deleteModal').addEventListener('click', (e) => {
            if (e.target.id === 'deleteModal' || e.target.closest('[data-close-delete]')) this.closeDelete();
        });
        document.addEventListener('keydown', (e) => {
            const modal = document.getElementById('deleteModal');
            if (modal.hidden) return;
            if (e.key === 'Escape') this.closeDelete();
            if (e.key === 'Tab') {
                const els = [...modal.querySelectorAll('input, select, button')];
                const first = els[0], last = els[els.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        });

        document.addEventListener('click', (e) => {
            const t = e.target.closest('button, a');
            if (!t) return;
            if (t.dataset.eye) { this.toggleEye(t); return; }
            if (t.dataset.pref) { this.togglePref(t); return; }
            if (t.hasAttribute('data-public')) { this.togglePublic(t); return; }
            if (t.dataset.twofa) { this.onTwoFactorAction(t); return; }
            if (t.dataset.session) { this.revokeSession(t); return; }
            if (t.id === 'logoutOthersBtn') { this.revokeOthers(t); return; }
            if (t.id === 'exportBtn') { this.requestExport(t); }
        });
    },

    bindSectionNav() {
        const links = [...document.querySelectorAll('[data-sec]')];
        const mark = (key) => links.forEach((a) => a.setAttribute('aria-current', String(a.dataset.sec === key)));
        links.forEach((a) => a.addEventListener('click', (e) => {
            const target = document.getElementById(a.dataset.sec);
            if (!target) return;
            e.preventDefault();
            mark(a.dataset.sec);
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            target.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
            history.replaceState(null, '', '#' + a.dataset.sec);
        }));
        if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => {
                entries.forEach((en) => { if (en.isIntersecting) mark(en.target.id); });
            }, { rootMargin: '-25% 0px -65% 0px' });
            links.forEach((a) => { const s = document.getElementById(a.dataset.sec); if (s) io.observe(s); });
        }
        const hash = location.hash.slice(1);
        if (hash && document.getElementById(hash)) {
            setTimeout(() => document.getElementById(hash).scrollIntoView({ block: 'start' }), 50);
            mark(hash);
        }
    },
};

document.addEventListener('DOMContentLoaded', () => SettingsPage.init());
