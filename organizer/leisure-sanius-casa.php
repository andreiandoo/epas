<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Casierie Sanius';
$bodyClass = 'min-h-screen flex bg-slate-100';
$currentPage = 'leisure_sanius_casa';
$cssBundle = 'organizer';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/organizer-sidebar.php';
?>
<div class="flex flex-col flex-1 min-h-screen lg:ml-0">
    <?php require_once dirname(__DIR__) . '/includes/organizer-topbar.php'; ?>
    <main class="flex-1 p-3 sm:p-4 lg:p-6">
        <div class="w-full mx-auto space-y-4" style="max-width:1240px;">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="flex items-center gap-2 text-2xl font-bold text-secondary">
                    <?= amb_icon('banknote', 'w-7 h-7') ?> Casierie Sanius
                    <span id="sc-mode" class="text-[11px] font-bold uppercase px-2 py-1 rounded bg-slate-200 text-slate-700">—</span>
                </h1>
                <a href="/organizator/leisure-sanius" class="text-sm underline text-muted">Setări circuit</a>
            </div>

            <div id="sc-test-banner" class="hidden p-3 text-sm font-semibold border rounded-xl bg-amber-50 border-amber-300 text-amber-900">
                MOD TEST: plata e simulată. Nu se creează comandă și nu se tipărește bon. Nu valida tichete în Mohos pe baza acestui ecran.
            </div>

            <!-- Scanarea: mereu activa, sus -->
            <form id="sc-form" class="sticky z-20 p-3 bg-white border shadow-sm top-2 rounded-2xl border-border" autocomplete="off">
                <div class="flex items-center gap-3">
                    <span class="hidden sm:flex items-center justify-center w-12 h-12 rounded-xl bg-primary/10 text-primary"><?= amb_icon('scan-line', 'w-6 h-6') ?></span>
                    <input id="sc-q" type="text" autofocus class="flex-1 min-w-0 px-4 py-3 text-xl font-bold border-2 rounded-xl border-border focus:border-primary focus:outline-none" placeholder="Scanează tichetul de parcare (sau bilet, sanie, nr. auto)">
                    <button class="px-5 py-3 font-bold text-white rounded-xl bg-primary hover:bg-primary-dark"><?= amb_icon('search', 'w-6 h-6') ?></button>
                </div>
                <div id="sc-error" class="hidden p-3 mt-3 text-base font-semibold border rounded-xl bg-rose-50 border-rose-200 text-rose-900"></div>
            </form>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2" id="sc-result">
                    <div class="p-10 text-center bg-white border rounded-2xl border-border">
                        <span class="inline-flex items-center justify-center w-16 h-16 mb-3 rounded-full bg-primary/10 text-primary"><?= amb_icon('scan-line', 'w-8 h-8') ?></span>
                        <p class="text-xl font-bold text-secondary">Scanează tichetul de parcare al clientului</p>
                        <p class="mt-1 text-muted">Apare imediat ce are de plată: sănii, tractări, avarii și parcare.</p>
                    </div>
                </div>

                <aside class="space-y-4">
                    <div class="p-4 bg-white border rounded-2xl border-border">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold tracking-wider uppercase text-muted">Încasările tale azi</p>
                            <span id="sc-day-count" class="text-xs font-bold text-muted"></span>
                        </div>
                        <p id="sc-day-total" class="mt-1 text-3xl font-extrabold tabular-nums text-secondary">0,00 lei</p>
                        <p id="sc-day-split" class="text-sm text-muted"></p>
                        <div id="sc-day-list" class="mt-3 space-y-1.5"></div>
                    </div>
                    <div class="p-4 text-sm bg-white border rounded-2xl border-border text-muted">
                        <p class="mb-2 text-xs font-bold tracking-wider uppercase">Taste rapide</p>
                        <p class="flex justify-between"><span>Încasează cash</span><kbd class="px-2 font-bold border rounded bg-surface border-border text-secondary">F8</kbd></p>
                        <p class="flex justify-between mt-1"><span>Încasează card</span><kbd class="px-2 font-bold border rounded bg-surface border-border text-secondary">F9</kbd></p>
                        <p class="flex justify-between mt-1"><span>Client nou (golește ecranul)</span><kbd class="px-2 font-bold border rounded bg-surface border-border text-secondary">Esc</kbd></p>
                        <p class="mt-2">Câmpul de scanare rămâne activ: poți scana oricând, fără clic.</p>
                    </div>
                </aside>
            </div>
        </div>
    </main>
</div>

<!-- Poza avariei -->
<div id="sc-photo-modal" class="fixed inset-0 z-50 items-center justify-center hidden p-4 bg-black/70">
    <div class="relative w-full max-w-3xl p-3 bg-white rounded-2xl">
        <button id="sc-photo-close" type="button" class="absolute px-3 py-1 text-sm font-bold bg-white border rounded-lg top-3 right-3 border-border">Închide</button>
        <img id="sc-photo-img" alt="Poza avariei" class="w-full rounded-xl">
    </div>
</div>

<?php
$scriptsExtra = <<<'JS'
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const money = (n) => (Number(n) || 0).toFixed(2).replace('.', ',') + ' lei';
    const hhmm = (d) => d ? new Date(d).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit' }) : '—';
    const dur = (m) => { m = Math.max(0, Math.floor(Number(m) || 0)); return m >= 60 ? `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')} min` : `${m} min`; };
    const since = (iso) => iso ? Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000)) : 0;
    const DAMAGE = { small: 'mică', medium: 'medie', large: 'mare' };
    const CHARGE_LABELS = { rent: 'Chirie sanie', cycle_weekday: 'Cicluri sanie peste cele plătite (L–V)', cycle_weekend: 'Cicluri sanie peste cele plătite (weekend)', tow: 'Tractare', damage_small: 'Avarie mică', damage_medium: 'Avarie medie', damage_large: 'Avarie mare', lost: 'Sanie pierdută', parking_car: 'Parcare auto (interval)', parking_bus: 'Parcare autobuz (interval)' };

    let eventId = null;
    let pendingQuery = null; // scanat inainte sa se incarce pagina
    let mode = 'off';
    let lastQuery = '';
    let vehicleType = 'car';
    let current = null;
    let busy = false;
    let canMarkLost = false; // doar managerul / contul principal (acelasi drept ca pe server)

    const base = () => `/organizer/events/${eventId}/leisure/sanius`;
    function showError(msg) { const el = $('sc-error'); el.textContent = msg; el.classList.remove('hidden'); clearTimeout(showError.t); showError.t = setTimeout(() => el.classList.add('hidden'), 9000); }
    function refocus() { setTimeout(() => { if (!document.activeElement || !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) || document.activeElement.id === 'sc-q') $('sc-q').focus(); }, 50); }

    // ---------------- incasarile de azi (pe acest calculator) ----------------
    const dayKey = () => `sanius_casa_${eventId}_${new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Bucharest' })}`;
    function dayLoad() { try { return JSON.parse(localStorage.getItem(dayKey()) || '[]'); } catch (e) { return []; } }
    function dayAdd(entry) { const list = dayLoad().filter(x => x.tab !== entry.tab); list.unshift(entry); localStorage.setItem(dayKey(), JSON.stringify(list.slice(0, 200))); renderDay(); }
    function renderDay() {
        const list = dayLoad();
        const sum = (m) => list.filter(x => !m || x.method === m).reduce((a, x) => a + (Number(x.total) || 0), 0);
        $('sc-day-total').textContent = money(sum());
        $('sc-day-count').textContent = list.length ? `${list.length} ${list.length === 1 ? 'client' : 'clienți'}` : '';
        $('sc-day-split').textContent = list.length ? `cash ${money(sum('cash'))}, card ${money(sum('card'))}${list.some(x => x.test) ? ' (test, simulat)' : ''}` : 'Nicio încasare încă.';
        $('sc-day-list').innerHTML = list.slice(0, 8).map(x => `
            <button type="button" data-again="${esc(x.code)}" class="flex items-center justify-between w-full px-3 py-2 text-left rounded-lg hover:bg-surface">
                <span><span class="font-bold text-secondary">Tichet ${esc(x.n)}</span> <span class="text-xs text-muted">${hhmm(x.at)}, ${esc(x.method)}</span></span>
                <span class="font-bold tabular-nums text-secondary">${money(x.total)}</span>
            </button>`).join('');
        document.querySelectorAll('#sc-day-list [data-again]').forEach(b => b.addEventListener('click', () => lookup(b.dataset.again)));
    }

    async function init() {
        const res = await AmbiletAPI.getAllOrganizerEvents();
        const leisure = (res.data || []).filter(e => (e.display_template || 'standard') === 'leisure_venue');
        const wanted = parseInt(new URLSearchParams(location.search).get('event') || '0', 10);
        const ev = leisure.find(e => e.id === wanted) || leisure[0];
        if (!ev) throw new Error('Nu există un eveniment de tip Locație de agrement.');
        eventId = ev.id;
        const me = await AmbiletAPI.get(base() + '/me');
        mode = me.data?.mode || 'off';
        canMarkLost = ['owner', 'manager'].includes(me.data?.web_role);
        const badge = $('sc-mode');
        badge.textContent = { off: 'Oprit', test: 'Test', live: 'Activ' }[mode];
        badge.className = 'text-[11px] font-bold uppercase px-2 py-1 rounded ' + ({ off: 'bg-slate-200 text-slate-700', test: 'bg-amber-100 text-amber-800', live: 'bg-emerald-100 text-emerald-800' }[mode]);
        $('sc-test-banner').classList.toggle('hidden', mode !== 'test');
        renderDay();
        if (mode === 'off') {
            $('sc-result').innerHTML = '<div class="p-6 text-center bg-white border rounded-2xl border-border text-muted">Circuitul Sanius este oprit.</div>';
            $('sc-q').disabled = true;
            return;
        }
        if (pendingQuery) { const q = pendingQuery; pendingQuery = null; lookup(q); }
    }

    async function lookup(q) {
        if (!q || busy) return;
        if (!eventId) {
            // Casieria inca se incarca: tinem scanarea si o cautam imediat dupa.
            pendingQuery = q;
            $('sc-q').value = '';
            $('sc-result').innerHTML = '<div class="p-6 text-center bg-white border rounded-2xl border-border text-muted">Se pregătește casieria, caut imediat tichetul…</div>';
            return;
        }
        busy = true;
        lastQuery = q;
        $('sc-error').classList.add('hidden');
        try {
            const res = await AmbiletAPI.get(base() + '/tabs/lookup', { q, vehicle_type: vehicleType });
            current = res.data || {};
            if (current.found && current.parking && current.parking.vehicle_type) vehicleType = current.parking.vehicle_type;
            render();
        } catch (e) {
            showError(e?.message || 'Eroare la căutare');
        } finally {
            busy = false;
            $('sc-q').value = '';
            refocus();
        }
    }

    function clearScreen() {
        current = null;
        lastQuery = '';
        vehicleType = 'car';
        $('sc-result').innerHTML = `<div class="p-10 text-center bg-white border rounded-2xl border-border">
            <p class="text-xl font-bold text-secondary">Scanează tichetul de parcare al clientului</p>
            <p class="mt-1 text-muted">Apare imediat ce are de plată: sănii, tractări, avarii și parcare.</p></div>`;
        refocus();
    }

    function rentalLine(r, settled) {
        const a = r.amounts || r.estimate || {};
        const bits = [];
        if (a.cycles_used !== undefined) bits.push(`${dur(a.minutes)}, ${a.cycles_used} ${a.cycles_used === 1 ? 'ciclu' : 'cicluri'} × ${money(a.cycle_unit)}${a.day_type === 'weekend' ? ' (weekend)' : ''}`);
        if (a.tows_count !== undefined) bits.push(`${a.tows_count} tractări${a.tows_paid ? `, ${a.tows_paid} plătite × ${money(a.tow_unit)}` : ', incluse'}`);
        if (a.damage) bits.push(`avarie ${DAMAGE[a.damage_level] || ''} ${money(a.damage)}`);
        if (a.lost) bits.push(`sanie pierdută ${money(a.lost)}`);
        return `<div class="flex items-start justify-between gap-3 py-3 border-t border-border first:border-t-0">
            <div class="min-w-0">
                <p class="font-bold text-secondary">${esc(r.sled)} <span class="text-sm font-semibold text-muted">${hhmm(r.started_at)} – ${r.status === 'lost' ? 'pierdută' : hhmm(r.returned_at)}</span></p>
                <p class="text-sm text-muted">${bits.join(', ')}</p>
                ${r.has_photo ? `<button type="button" data-photo="${r.id}" class="mt-1 text-sm font-semibold underline text-primary">${ambIcon('camera', 'w-4 h-4')} Vezi poza avariei</button>` : ''}
            </div>
            <p class="text-lg font-bold tabular-nums text-secondary" title="Valoarea întreagă, înainte de ce s-a plătit la intrare">${money(a.total)}</p>
        </div>`;
    }

    function render() {
        const d = current || {};
        if (!d.found) {
            $('sc-result').innerHTML = d.parking_ticket
                ? `<div class="p-8 text-center border-2 rounded-2xl border-emerald-400 bg-emerald-50">
                        <span class="inline-flex text-emerald-700">${ambIcon('circle-check', 'w-12 h-12')}</span>
                        <p class="mt-2 text-3xl font-extrabold text-emerald-800">Nimic de plată la Sanius</p>
                        <p class="mt-2 text-lg text-emerald-900">Tichetul nu are sănii închiriate. Continuă în Mohos ca de obicei.</p></div>`
                : `<div class="p-8 text-center bg-white border rounded-2xl border-border"><p class="text-lg text-muted">${esc(d.message || 'Nu am găsit niciun cont Sanius.')}</p></div>`;
            return;
        }

        const tab = d.tab || {};
        const settled = tab.status === 'settled';
        const pk = d.parking || {};
        const all = d.rentals || [];
        const out = all.filter(r => r.status === 'active');
        const waiting = all.filter(r => r.status === 'pending_sync');
        const done = all.filter(r => r.status === 'closed' || r.status === 'lost');
        const pre = d.prepaid || {};
        const con = d.contract || {};
        const blockers = (d.blockers || []).filter(b => !settled || !/achitat/i.test(b));
        const zero = !((d.charge && d.charge.lines) || []).length;

        // 1. Ce blocheaza plata, sus, cu rosu
        const outHtml = (!settled && out.length) ? `
            <div class="p-5 border-2 rounded-2xl border-rose-400 bg-rose-50">
                <p class="flex items-center gap-2 text-xl font-extrabold text-rose-800">${ambIcon('triangle-alert', 'w-6 h-6')} ${out.length === 1 ? 'O sanie nu a fost returnată' : `${out.length} sănii nu au fost returnate`}</p>
                <p class="mt-1 text-rose-900">Clientul o duce întâi la ghișeul Sanius. NU valida tichetul în Mohos.</p>
                <div class="mt-3 space-y-2">${out.map(r => `
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 bg-white border rounded-xl border-rose-200">
                        <span class="text-lg font-bold text-secondary">${esc(r.sled)}</span>
                        <span class="text-rose-800">afară de <strong data-since="${esc(r.started_at)}">${dur(since(r.started_at))}</strong>, plecată la ${hhmm(r.started_at)}</span>
                        ${canMarkLost ? `<button type="button" data-lost="${r.id}" data-sled="${esc(r.sled)}" class="px-3 py-2 text-sm font-bold bg-white border rounded-lg border-rose-300 text-rose-700 hover:bg-rose-100">${ambIcon('circle-x', 'w-4 h-4')} Sanie pierdută</button>` : ''}
                    </div>`).join('')}</div>
            </div>` : '';
        const waitHtml = (!settled && waiting.length) ? `
            <div class="p-4 border-2 rounded-2xl border-amber-300 bg-amber-50">
                <p class="text-lg font-extrabold text-amber-900">${ambIcon('hourglass', 'w-5 h-5')} ${waiting.map(r => esc(r.sled)).join(', ')}: ${waiting.length === 1 ? 'returnată, așteaptă' : 'returnate, așteaptă'} sincronizarea șoferului</p>
                <p class="text-amber-900">Suma apare după ce mașina de tractare urcă unde are semnal.</p>
                <button type="button" id="sc-reload" class="mt-2 px-3 py-2 text-sm font-semibold bg-white border rounded-lg border-amber-300">${ambIcon('refresh-cw', 'w-4 h-4')} Verifică din nou</button>
            </div>` : '';
        const otherBlockers = (!settled && !out.length && !waiting.length && blockers.length) ? `
            <div class="p-4 border-2 rounded-2xl border-rose-400 bg-rose-50">
                <p class="text-lg font-extrabold text-rose-800">${ambIcon('triangle-alert', 'w-5 h-5')} Nu se poate încasa încă</p>
                <ul class="mt-1 list-disc list-inside text-rose-900">${blockers.map(b => `<li>${esc(b)}</li>`).join('')}</ul>
                <button type="button" id="sc-reload" class="mt-2 px-3 py-2 text-sm font-semibold bg-white border rounded-lg border-rose-300">${ambIcon('refresh-cw', 'w-4 h-4')} Verifică din nou</button>
            </div>` : '';

        // 2. Totalul, mare
        const canPay = !settled && !blockers.length;
        let actions = '';
        if (settled) {
            const pm = tab.payment_method === 'cash' ? 'cash' : (tab.payment_method === 'card' ? 'card' : '');
            actions = `<div class="p-5 text-center border-2 rounded-2xl border-emerald-400 bg-emerald-50">
                <p class="text-2xl font-extrabold text-emerald-800">${ambIcon('circle-check', 'w-7 h-7')} Achitat la ${hhmm(tab.settled_at)}${tab.settled_simulated ? ' (test, simulat)' : ''}</p>
                ${tab.order_number ? `<p class="mt-1 font-semibold text-emerald-900">Comanda ${esc(tab.order_number)}${pm ? ', ' + pm : ''}</p>` : ''}
                <p class="mt-1 text-emerald-900">${tab.settled_simulated ? 'Test: nu valida în Mohos.' : 'Poți valida tichetul de parcare în Mohos.'}</p>
                <div class="flex flex-wrap justify-center gap-2 mt-3">
                    ${tab.settled_simulated ? '' : `<button type="button" id="sc-print" class="px-4 py-2 font-semibold bg-white border rounded-lg border-emerald-300">${ambIcon('printer', 'w-4 h-4')} Tipărește chitanța</button>`}
                    <button type="button" id="sc-next" class="px-4 py-2 font-bold text-white rounded-lg bg-emerald-600 hover:bg-emerald-700">Client nou <kbd class="ml-1 text-xs opacity-80">Esc</kbd></button>
                </div></div>`;
        } else if (canPay && zero) {
            actions = `<button type="button" data-pay="cash" class="w-full px-4 py-5 text-xl font-extrabold text-white rounded-2xl bg-emerald-600 hover:bg-emerald-700">${ambIcon('circle-check', 'w-6 h-6')} Nimic de plată: închide contul <kbd class="ml-2 text-sm opacity-80">F8</kbd></button>`;
        } else if (canPay) {
            actions = `<div class="grid grid-cols-2 gap-3">
                <button type="button" data-pay="cash" class="px-4 py-5 text-2xl font-extrabold text-white rounded-2xl bg-emerald-600 hover:bg-emerald-700">${ambIcon('banknote', 'w-7 h-7')} Cash <kbd class="ml-1 text-sm opacity-80">F8</kbd></button>
                <button type="button" data-pay="card" class="px-4 py-5 text-2xl font-extrabold text-white rounded-2xl bg-secondary hover:opacity-90">${ambIcon('credit-card', 'w-7 h-7')} Card <kbd class="ml-1 text-sm opacity-80">F9</kbd></button>
            </div>`;
        }

        const vehicleBtns = ['car', 'bus'].map(v => `<button type="button" data-vehicle="${v}" ${settled ? 'disabled' : ''} class="px-3 py-1.5 text-sm font-bold rounded-md ${vehicleType === v ? 'bg-white shadow text-secondary' : 'text-muted'}">${v === 'car' ? ambIcon('car', 'w-4 h-4') + ' Auto' : ambIcon('bus', 'w-4 h-4') + ' Autobuz'}</button>`).join('');
        const tickets = (d.tickets || []).map(t => `<span class="inline-block px-2 py-0.5 mr-1 mb-1 text-xs rounded bg-surface border border-border">${esc(t.type || 'Bilet')}: ${esc(t.code)}</span>`).join('');

        $('sc-result').innerHTML = `
        ${outHtml}${waitHtml}${otherBlockers}
        <div class="overflow-hidden bg-white border shadow-sm rounded-2xl border-border">
            <div class="flex flex-wrap items-end justify-between gap-4 p-5 ${settled ? 'bg-emerald-50' : 'bg-surface'}">
                <div>
                    <p class="text-xs font-bold tracking-wider uppercase text-muted">Tichet parcare</p>
                    <p class="text-3xl font-extrabold tabular-nums text-secondary">${esc(tab.parking_number || '—')}</p>
                    <p class="text-sm text-muted">${[tab.vehicle_plate, con.signer_name ? 'contract: ' + con.signer_name : (con.required && !con.signed ? 'fără contract semnat' : null)].filter(Boolean).map(esc).join(', ') || esc(tab.parking_code)}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs font-bold tracking-wider uppercase text-muted">${settled ? 'Încasat' : 'Total de plată'}</p>
                    <p class="text-6xl font-extrabold leading-none tabular-nums ${settled ? 'text-emerald-700' : 'text-primary'}">${money(d.total)}</p>
                </div>
            </div>

            <div class="p-5 space-y-4">
                ${actions}

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="p-4 border rounded-xl border-border">
                        <div class="flex items-center justify-between"><p class="font-bold text-secondary">Sănii</p><p class="text-xl font-extrabold tabular-nums">${money(d.rentals_total)}</p></div>
                        <p class="text-sm text-muted">${done.length} ${done.length === 1 ? 'returnată' : 'returnate'}${pre.sled_cycles > 0 ? `, ${pre.sled_cycles} cicluri plătite la intrare se scad` : ''}</p>
                    </div>
                    <div class="p-4 border rounded-xl border-border">
                        <div class="flex items-center justify-between"><p class="font-bold text-secondary">Parcare</p><p class="text-xl font-extrabold tabular-nums">${money(pk.amount)}</p></div>
                        <p class="text-sm text-muted">intrat la ${hhmm(pk.entry_at)}, ${dur(pk.minutes)}, ${pk.has_access_ticket ? 'cu bilet de acces' : 'fără bilet de acces'}</p>
                        <div class="inline-flex p-1 mt-2 rounded-lg bg-slate-100">${vehicleBtns}</div>
                    </div>
                </div>

                ${done.length ? `<div class="px-4 border rounded-xl border-border">${done.map(r => rentalLine(r, settled)).join('')}</div>` : ''}

                ${pre.sled_cycles > 0 ? `<p class="px-1 text-sm text-muted">${ambIcon('circle-check', 'w-4 h-4')} Plătit la intrare: <strong>${pre.sled_cycles} sanie-cicluri</strong> (${money(pre.amount)}), folosite ${pre.used_by_returned || 0}${pre.left > 0 ? `, ${pre.left} nefolosite (nu se returnează)` : ''}.</p>` : ''}

                ${chargeHtml(d.charge)}

                <div class="text-sm text-muted">${tickets || 'Niciun bilet de acces legat.'}</div>

                ${settled ? '' : `
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <form id="sc-link-form" class="flex gap-2"><input id="sc-link" type="text" placeholder="Leagă un bilet de acces" class="flex-1 px-3 py-2 text-sm border rounded-lg border-border"><button class="px-3 py-2 text-sm font-semibold border rounded-lg border-border hover:bg-slate-50">${ambIcon('link', 'w-4 h-4')}</button></form>
                    <form id="sc-plate-form" class="flex gap-2"><input id="sc-plate" type="text" value="${esc(tab.vehicle_plate || '')}" placeholder="Nr. înmatriculare (opțional)" class="flex-1 px-3 py-2 text-sm uppercase border rounded-lg border-border"><button class="px-3 py-2 text-sm font-semibold border rounded-lg border-border hover:bg-slate-50">${ambIcon('check', 'w-4 h-4')}</button></form>
                </div>`}
            </div>
        </div>`;

        document.querySelectorAll('#sc-result [data-vehicle]').forEach(b => b.addEventListener('click', () => { vehicleType = b.dataset.vehicle; lookup(lastQuery); }));
        document.querySelectorAll('#sc-result [data-pay]').forEach(b => b.addEventListener('click', () => settle(b.dataset.pay)));
        document.querySelectorAll('#sc-result [data-photo]').forEach(b => b.addEventListener('click', () => showPhoto(b.dataset.photo)));
        document.querySelectorAll('#sc-result [data-lost]').forEach(b => b.addEventListener('click', () => markLost(b.dataset.lost, b.dataset.sled)));
        const reload = $('sc-reload'); if (reload) reload.addEventListener('click', () => lookup(lastQuery));
        const printBtn = $('sc-print'); if (printBtn) printBtn.addEventListener('click', () => printReceipt(d));
        const next = $('sc-next'); if (next) next.addEventListener('click', clearScreen);
        const lf = $('sc-link-form'); if (lf) lf.addEventListener('submit', (e) => { e.preventDefault(); linkTicket(); });
        const pf = $('sc-plate-form'); if (pf) pf.addEventListener('submit', (e) => { e.preventDefault(); savePlate(); });
    }

    // Ce se incaseaza efectiv (aceleasi linii ca in comanda POS), cu comisionul daca e peste pret.
    function chargeHtml(c) {
        if (!c || !(c.lines || []).length) return '';
        const rows = c.lines.map(l => `<div class="flex justify-between"><span>${esc(CHARGE_LABELS[l.key] || l.key)} × ${l.qty}</span><span class="tabular-nums">${money(l.line_total)}</span></div>`).join('');
        const extra = (Number(c.commission) > 0 ? `<div class="flex justify-between text-muted"><span>Comision</span><span class="tabular-nums">${money(c.commission)}</span></div>` : '')
            + (Number(c.commission_vat) > 0 ? `<div class="flex justify-between text-muted"><span>TVA comision</span><span class="tabular-nums">${money(c.commission_vat)}</span></div>` : '');
        return `<details class="p-4 text-sm border rounded-xl border-border bg-surface">
            <summary class="font-bold cursor-pointer text-secondary">Liniile de pe bon</summary>
            <div class="mt-2 space-y-1">${rows}${extra}
            <div class="flex justify-between pt-1 mt-1 font-bold border-t border-border"><span>Total</span><span class="tabular-nums">${money(c.total)}</span></div></div></details>`;
    }

    function printReceipt(d) {
        const tab = d.tab || {};
        const c = d.charge || {};
        const w = window.open('', '_blank', 'width=420,height=640');
        if (!w) { showError('Browserul a blocat fereastra de tipărire.'); return; }
        const rows = (c.lines || []).map(l => `<tr><td>${esc(CHARGE_LABELS[l.key] || l.key)} × ${l.qty}</td><td style="text-align:right">${money(l.line_total)}</td></tr>`).join('');
        const extra = (Number(c.commission) > 0 ? `<tr><td>Comision</td><td style="text-align:right">${money(c.commission)}</td></tr>` : '')
            + (Number(c.commission_vat) > 0 ? `<tr><td>TVA comision</td><td style="text-align:right">${money(c.commission_vat)}</td></tr>` : '');
        w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Chitanță Sanius</title>
            <style>body{font-family:'Plus Jakarta Sans',Arial,sans-serif;width:72mm;margin:0 auto;padding:4mm;font-size:11pt}
            h1{font-size:13pt;text-align:center;margin:0 0 2mm}p{margin:1mm 0;text-align:center}table{width:100%;border-collapse:collapse;margin-top:3mm}
            td{padding:1mm 0;vertical-align:top}.t td{border-top:1px dashed #000;font-weight:800;padding-top:2mm}.s{font-size:9pt}</style></head><body>
            <h1>Sanius, Lacul Sf. Ana</h1>
            <p class="s">Comanda ${esc(tab.order_number || '')}, ${new Date(tab.settled_at || Date.now()).toLocaleString('ro-RO')}</p>
            <p class="s">Tichet parcare nr. ${esc(tab.parking_number || '')}${tab.vehicle_plate ? ', ' + esc(tab.vehicle_plate) : ''}</p>
            <table>${rows}${extra}<tr class="t"><td>TOTAL</td><td style="text-align:right">${money(d.total)}</td></tr></table>
            <p class="s" style="margin-top:3mm">Plătit ${esc(tab.payment_method || '')}. Document nefiscal.</p>
            <script>window.onload=function(){window.print();setTimeout(function(){window.close()},500)}<\/script></body></html>`);
        w.document.close();
    }

    async function settle(method) {
        const d = current || {};
        if (!d.tab || busy) return;
        if (d.tab.status === 'settled' || (d.blockers || []).length) return;
        const zero = !((d.charge && d.charge.lines) || []).length;
        if (zero) method = 'cash';
        if (!confirm(zero ? 'Contul nu are nimic de plată. Îl închizi?' : `Încasezi ${money(d.total)} ${method}?`)) { refocus(); return; }
        busy = true;
        try {
            const res = await AmbiletAPI.post(base() + `/tabs/${d.tab.id}/settle`, { vehicle_type: vehicleType, payment_method: method, expected_total: d.total });
            current = Object.assign({ found: true }, res.data || {});
            const t = current.tab || {};
            dayAdd({ tab: t.id, n: t.parking_number, code: t.parking_code, total: current.total, method, at: new Date().toISOString(), test: !!t.settled_simulated });
            busy = false;
            render();
            if (t && !t.settled_simulated && !zero) printReceipt(current);
        } catch (e) {
            busy = false;
            showError(e?.message || 'Încasarea a eșuat');
            lookup(lastQuery);
        }
        refocus();
    }

    // Clientul nu mai aduce sania: se taxeaza ca pierduta (plus timpul folosit), apoi contul se poate inchide.
    async function markLost(rentalId, sledName) {
        if (busy) return;
        if (!confirm(`${sledName || 'Sania'} nu mai e returnată? Se adaugă taxa de sanie pierdută din lista de prețuri, plus timpul folosit. Operația nu se poate anula din casierie.`)) return;
        busy = true;
        try {
            await AmbiletAPI.post(base() + `/rentals/${rentalId}/lost`, {});
            busy = false;
            await lookup(lastQuery);
        } catch (e) {
            busy = false;
            showError(e?.message || 'Sania nu a putut fi trecută ca pierdută');
        }
        refocus();
    }

    async function linkTicket() {
        const code = $('sc-link').value.trim();
        if (!code || !current?.tab) return;
        try {
            const res = await AmbiletAPI.post(base() + `/tabs/${current.tab.id}/link`, { ticket_code: code, point: 'cashier' });
            if ((res.data?.link?.elsewhere || []).length) showError(res.message);
            lookup(lastQuery);
        } catch (e) { showError(e?.message || 'Biletul nu a putut fi legat'); }
    }

    async function savePlate() {
        if (!current?.tab) return;
        try {
            await AmbiletAPI.post(base() + `/tabs/${current.tab.id}/vehicle`, { plate: $('sc-plate').value.trim() });
            lookup(lastQuery);
        } catch (e) { showError(e?.message || 'Numărul nu a putut fi salvat'); }
    }

    async function showPhoto(rentalId) {
        try {
            const url = AmbiletAPI.getApiUrl() + `?action=organizer.event.leisure.sanius&event=${eventId}&sp=${encodeURIComponent('rentals/' + rentalId + '/photo')}`;
            const token = typeof AmbiletAuth !== 'undefined' ? AmbiletAuth.getToken() : null;
            const r = await fetch(url, { headers: token ? { Authorization: 'Bearer ' + token } : {} });
            if (!r.ok) throw new Error('Poza nu a putut fi încărcată.');
            const blob = await r.blob();
            $('sc-photo-img').src = URL.createObjectURL(blob);
            $('sc-photo-modal').classList.remove('hidden');
            $('sc-photo-modal').classList.add('flex');
        } catch (e) { showError(e.message); }
    }

    function closePhoto() { $('sc-photo-modal').classList.add('hidden'); $('sc-photo-modal').classList.remove('flex'); refocus(); }

    window.addEventListener('load', async () => {
        if (typeof AmbiletAuth !== 'undefined') AmbiletAuth.requireOrganizerAuth();
        let retries = 0;
        while (typeof AmbiletAPI === 'undefined' && retries < 20) { await new Promise(r => setTimeout(r, 100)); retries++; }
        try { await init(); } catch (e) { showError(e?.message || 'Nu am putut încărca circuitul.'); return; }
        $('sc-form').addEventListener('submit', (e) => { e.preventDefault(); lookup($('sc-q').value.trim()); });
        $('sc-photo-close').addEventListener('click', closePhoto);

        // Taste rapide; scanerul de coduri scrie mereu in campul de sus.
        document.addEventListener('keydown', (e) => {
            if (e.key === 'F8') { e.preventDefault(); settle('cash'); return; }
            if (e.key === 'F9') { e.preventDefault(); settle('card'); return; }
            if (e.key === 'Escape') {
                if (!$('sc-photo-modal').classList.contains('hidden')) { closePhoto(); return; }
                clearScreen(); return;
            }
            const a = document.activeElement;
            const typing = a && ['INPUT', 'TEXTAREA', 'SELECT'].includes(a.tagName);
            if (!typing && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) $('sc-q').focus();
        });
        document.addEventListener('click', (e) => {
            if (!e.target.closest('input, textarea, select, button, a, summary')) refocus();
        });
        // Timpii „afara de” raman la zi.
        setInterval(() => {
            document.querySelectorAll('[data-since]').forEach(el => { el.textContent = dur(since(el.dataset.since)); });
        }, 30000);
        refocus();
    });
})();
</script>
JS;
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
