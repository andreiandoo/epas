<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Locație de agrement';
$bodyClass = 'min-h-screen flex bg-slate-100';
$currentPage = 'leisure';
$cssBundle = 'organizer';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/organizer-sidebar.php';
?>

<!-- Main Content -->
<div class="flex flex-col flex-1 min-w-0 min-h-screen lg:ml-0">
    <?php require_once dirname(__DIR__) . '/includes/organizer-topbar.php'; ?>

    <main class="flex-1 p-4 lg:p-8">
        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-secondary lg:text-3xl">Locație de agrement</h1>
                <p class="mt-1 text-sm text-muted">
                    Configurare bilete, capacități zilnice, rapoarte fiscale și conținut pagină publică.
                </p>
            </div>
            <!-- Tab switcher -->
            <div class="inline-flex flex-wrap rounded-xl bg-white border border-border p-1 gap-1">
                <button type="button" id="tab-btn-overview" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors bg-primary text-white">Sumar & raport</button>
                <button type="button" id="tab-btn-products" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors text-muted hover:bg-slate-50 inline-flex items-center gap-x-2"><?= amb_icon('ticket', 'w-4 h-4') ?> Produse</button>
                <button type="button" id="tab-btn-gates" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors text-muted hover:bg-slate-50 inline-flex items-center gap-x-2"><?= amb_icon('door-open', 'w-4 h-4') ?> Porți acces</button>
                <a href="/organizator/echipa" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors text-muted hover:bg-slate-50 inline-flex items-center gap-x-2"><?= amb_icon('users', 'w-4 h-4') ?> Angajați →</a>
                <button type="button" id="tab-btn-issuers" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors text-muted hover:bg-slate-50 inline-flex items-center gap-x-2"><?= amb_icon('building-2', 'w-4 h-4') ?> Societăți</button>
                <button type="button" id="tab-btn-content" class="px-3 py-2 text-sm font-medium rounded-lg transition-colors text-muted hover:bg-slate-50 inline-flex items-center gap-x-2"><?= amb_icon('settings', 'w-4 h-4') ?> Setări</button>
            </div>
        </div>

        <!-- State: no leisure events -->
        <div id="leisure-empty" class="hidden p-8 text-center bg-white border rounded-2xl border-border">
            <div class="inline-flex items-center justify-center w-16 h-16 mb-4 bg-slate-100 rounded-full">
                <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M3 12l2-2m0 0l7-7 7 7M5 10v10m14-10v10M9 21h6m-6 0a2 2 0 01-2-2v-4a2 2 0 012-2h6a2 2 0 012 2v4a2 2 0 01-2 2"/>
                </svg>
            </div>
            <h2 class="mb-2 text-lg font-semibold text-secondary">Niciun eveniment de tip „Locație de agrement"</h2>
            <p class="max-w-md mx-auto text-sm text-muted">
                Pentru a vedea date aici, creează un eveniment cu „Tip pagină" = „Locație de agrement".
                Fiecare tip de bilet poate fi atribuit societății principale sau secundare.
            </p>
        </div>

        <!-- Event picker (when more than one leisure event) -->
        <div id="leisure-event-picker" class="hidden mb-6">
            <label class="block mb-2 text-sm font-medium text-secondary">Eveniment</label>
            <select id="leisure-event-select" class="w-full max-w-md px-4 py-2 bg-white border rounded-lg border-border focus:outline-none focus:ring-2 focus:ring-primary">
            </select>
        </div>

        <!-- Loading -->
        <div id="leisure-loading" class="p-8 text-center">
            <div class="inline-block w-6 h-6 border-2 rounded-full border-primary border-t-transparent animate-spin"></div>
            <p class="mt-2 text-sm text-muted">Se încarcă...</p>
        </div>

        <!-- Tab: Porți acces -->
        <div id="tab-gates" class="hidden">
            <div class="bg-white border rounded-2xl border-border p-5">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-secondary flex items-center gap-x-2"><?= amb_icon('door-open', 'w-5 h-5') ?> Porți de acces</h2>
                        <p class="text-xs text-muted">Configurează porțile fizice și asociază-le membrilor echipei pentru scanare.</p>
                    </div>
                    <button type="button" id="gates-add-btn" class="px-4 py-2 bg-primary text-white font-semibold rounded-lg hover:bg-primary-dark">+ Adaugă poartă</button>
                </div>
                <div id="gates-loading" class="p-8 text-center"><div class="inline-block w-6 h-6 border-2 rounded-full border-primary border-t-transparent animate-spin"></div></div>
                <div id="gates-empty" class="hidden p-6 text-center text-muted bg-slate-50 rounded-xl">Niciun acces fizic configurat. Apasă „Adaugă poartă" pentru a începe.</div>
                <div id="gates-list" class="hidden space-y-2"></div>
            </div>
        </div>

        <!-- Modal poartă -->
        <div id="gate-modal" class="hidden fixed inset-0 bg-black/50 z-50 items-start justify-center p-6 md:p-10 overflow-y-auto">
            <div class="bg-white rounded-2xl border border-border max-w-md w-full my-6 p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 id="gate-modal-title" class="font-bold text-secondary text-lg">Poartă</h3>
                    <button type="button" id="gate-modal-close" class="text-muted hover:text-secondary text-2xl leading-none">×</button>
                </div>
                <div class="space-y-3">
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Nume poartă *</span>
                        <input id="gate-f-name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: Poarta A, Intrare principală">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Cod scurt</span>
                        <input id="gate-f-code" type="text" maxlength="16" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="A, B, ENTRY-1">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Descriere</span>
                        <textarea id="gate-f-description" rows="2" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="Detalii (opțional)"></textarea>
                    </label>
                </div>
                <div class="mt-5 flex justify-between">
                    <button id="gate-f-delete" type="button" class="hidden px-3 py-2 text-sm text-rose-600 hover:bg-rose-50 rounded-lg inline-flex items-center gap-x-2"><?= amb_icon('trash-2', 'w-4 h-4') ?> Șterge</button>
                    <div class="ml-auto flex gap-2">
                        <button id="gate-f-cancel" type="button" class="px-3 py-2 text-sm border border-border rounded-lg hover:bg-slate-50">Renunță</button>
                        <button id="gate-f-save" type="button" class="px-4 py-2 text-sm bg-primary text-white font-semibold rounded-lg hover:bg-primary-dark">Salvează</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Produse (initial hidden) -->
        <div id="tab-products" class="hidden space-y-6">
            <div class="p-5 bg-white border rounded-2xl border-border flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-primary/10 text-primary rounded-xl flex items-center justify-center"><?= amb_icon('ticket', 'w-5 h-5') ?></div>
                    <div>
                        <h2 class="text-lg font-bold text-secondary">Bilete și servicii</h2>
                        <p class="text-xs text-muted">Adaugă, editează sau dezactivează produsele oferite la locație.</p>
                    </div>
                </div>
                <button type="button" id="pr-add-btn" class="px-4 py-2 bg-primary text-white font-semibold rounded-lg hover:bg-primary-dark">+ Adaugă produs</button>
            </div>

            <div id="pr-loading" class="p-8 text-center"><div class="inline-block w-6 h-6 border-2 rounded-full border-primary border-t-transparent animate-spin"></div></div>

            <!-- C2: Categorii afișare bilete (grupare custom pe pagina publica) -->
            <details class="bg-white border border-border rounded-2xl">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="flex items-center gap-2">
                        <?= amb_icon('folders', 'w-4 h-4') ?> Categorii afișare bilete
                        <span title="Grupează vizual tipurile de bilete pe pagina publică (ex: „Bilete individuale", „Bilete de familie", „Bilete de grup"). Ordinea categoriilor o stabilești prin drag&drop. La fiecare produs alegi categoria din modalul de editare." class="cursor-help text-primary text-base"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        <span id="cat-count" class="text-xs text-muted font-normal"></span>
                    </span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <p class="text-xs text-muted flex items-start gap-x-2"><?= amb_icon('lightbulb', 'w-3.5 h-3.5 text-amber-500 mt-px') ?> Categoriile permit gruparea biletelor pe pagina publică (ex: „Bilete individuale", „Pachete familie"). Trage rândurile pentru a re-ordona. Produsele neasignate vor apărea în secțiunea „Alte produse".</p>
                    <div id="cat-list" class="space-y-2"></div>
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="cat-add-btn" class="px-3 py-1.5 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă categorie</button>
                        <button type="button" id="cat-save-btn" class="px-4 py-1.5 text-sm font-semibold bg-primary text-white rounded-lg hover:bg-primary-dark disabled:opacity-50">Salvează categoriile</button>
                    </div>
                    <p id="cat-msg" class="text-xs hidden"></p>
                </div>
            </details>

            <div id="pr-empty" class="hidden p-8 text-center bg-white border rounded-2xl border-border text-muted">Niciun produs încă. Apasă „Adaugă produs" ca să creezi primul bilet.</div>
            <div id="pr-list" class="hidden space-y-3"></div>
        </div>

        <!-- Modal produs -->
        <div id="pr-modal" class="hidden fixed inset-0 bg-black/50 z-50 items-start justify-center p-6 md:p-10 overflow-y-auto">
            <div class="bg-white rounded-2xl border border-border max-w-4xl w-full my-6 p-6 max-h-[calc(100vh-3rem)] overflow-y-auto">
                <div class="flex items-center justify-between mb-4">
                    <h3 id="pr-modal-title" class="font-bold text-secondary text-xl">Produs</h3>
                    <button type="button" id="pr-modal-close" class="text-muted hover:text-secondary text-2xl leading-none">×</button>
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <label class="block md:col-span-2">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Nume *</span>
                            <span title="Numele afișat clienților pe pagina publică ambilet.ro și pe biletul PDF. Ex: „Bilet adult", „Parcare auto", „Ghidaj"." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: Bilet adult, Parcare auto, Ghidaj…">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Categorie serviciu *</span>
                            <span title="Determină grupul în care apare produsul + ce reguli aplică:&#10;• Acces = bilet de intrare în locație&#10;• Parcare = loc parcare auto&#10;• Închiriere = bărci, kayak, sănii — cu inventar fizic limitat&#10;• Activitate = ghidaj, ture cu operator — slots pe oră&#10;• Extra = servicii adiționale (apă, hartă)&#10;• Pachet = combinație de produse cu preț redus" class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <select id="pr-f-category" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg">
                            <option value="access">🎟️ Acces (bilet intrare)</option>
                            <option value="parking">🚗 Parcare</option>
                            <option value="rental">🛶 Închiriere echipament</option>
                            <option value="activity">🎯 Activitate cu operator</option>
                            <option value="extra">➕ Extra</option>
                            <option value="package">🎁 Pachet (combinație de produse)</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Societate emitentă</span>
                            <span title="Care din cele 2 societăți fiscale ale tale emite biletul + factura pentru acest produs. Important pentru raportare contabilă separată." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <select id="pr-f-issuer" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg">
                            <option value="primary">Principală</option>
                            <option value="secondary">Secundară</option>
                            <option value="mix" data-only-package="1">🎁 Mix (ambele societăți — doar pachete)</option>
                        </select>
                        <p id="pr-f-issuer-mix-hint" class="hidden mt-1 text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1">
                            Mix: alocă manual în „Conține (componente pachet)" cât din prețul pachetului merge la fiecare componentă. Suma alocărilor = prețul pachetului.
                        </p>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Categorie afișare</span>
                            <span title="Grupul în care apare produsul pe pagina publică. Setezi categoriile disponibile în secțiunea „🗂️ Categorii afișare bilete" de mai sus.&#10;Lasă „Alte produse" dacă nu vrei să-l grupezi." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <select id="pr-f-group" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg">
                            <option value="">— Alte produse —</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Preț online (RON) *</span>
                            <span title="Prețul afișat și plătit pe pagina publică ambilet.ro (vânzare online). Include sau exclude comisionul în funcție de modul setat pe contul tău." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-price" type="number" min="0" step="0.01" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="0.00">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Preț POS (la fața locului)</span>
                            <span title="Prețul folosit la vânzarea on-site prin /organizator/leisure-pos (casierie fizică). De obicei mai mare decât prețul online (fără reducere booking).&#10;Lasă gol = se folosește prețul online.&#10;Setarea acestui preț activează produsul în panoul POS." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-pos-price" type="number" min="0" step="0.01" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="lasă gol = preț online">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Stoc total (opțional)</span>
                            <span title="Stocul TOTAL disponibil pentru tot sezonul / toată durata evenimentului.&#10;Lasă gol = stoc nelimitat (folosit pentru bilete acces care nu au cap)." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-capacity" type="number" min="0" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="lăsa gol = nelimitat">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Capacitate zilnică (opțional)</span>
                            <span title="Stoc disponibil PE ZI calendaristică. Util când vrei să limitezi câți clienți poți primi într-o zi (ex: 500 bilete/zi).&#10;Lasă gol pentru fără limită zilnică." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-dailycap" type="number" min="0" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: 500">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Cantitate minimă coș</span>
                            <span title="Câte bucăți minim trebuie să adauge clientul în coș pentru acest produs.&#10;Implicit: 1.&#10;Util pentru bilete de grup (ex: 10 persoane minimum)." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-min-qty" type="number" min="1" step="1" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="1">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Pas incrementare (+/-)</span>
                            <span title="Cu cât crește sau scade cantitatea la apăsarea butoanelor + / -.&#10;Implicit: 1.&#10;Folosit pentru bilete grup (de ex pas 5 = adaugi câte 5 deodată)." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-step-qty" type="number" min="1" step="1" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="1">
                    </label>
                    <label class="block md:col-span-2 p-3 border border-amber-300 bg-amber-50 rounded-lg">
                        <div class="flex items-center gap-2">
                            <input id="pr-f-is-group" type="checkbox" class="w-4 h-4 accent-amber-600">
                            <span class="text-xs font-semibold text-amber-900 uppercase tracking-wider inline-flex items-center gap-x-2"><?= amb_icon('ticket', 'w-3.5 h-3.5') ?> Bilet de grup</span>
                            <span title="Marchează acest produs ca bilet de grup.&#10;Pentru biletele de grup, prețul afișat pe pagina publică devine „de la {cantitate_minima × pret}"." class="cursor-help text-amber-700"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </div>
                        <div id="pr-f-group-extra" class="hidden mt-3 space-y-2 pl-6">
                            <label class="flex items-center gap-2">
                                <input id="pr-f-group-includes-guide" type="checkbox" class="w-4 h-4 accent-amber-600">
                                <span class="text-xs text-amber-900">Emite +1 bilet GRATUIT pentru ghid când se cumpără cantitatea minimă</span>
                            </label>
                            <label class="block">
                                <span class="text-[11px] font-semibold text-amber-800 uppercase">Nume bilet ghid bonus</span>
                                <input id="pr-f-group-guide-label" type="text" class="mt-1 w-full px-3 py-1.5 text-xs border border-amber-300 rounded bg-white" placeholder="ex: Ghid grup">
                            </label>
                        </div>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Durată serviciu (min)</span>
                            <span title="Cât durează serviciul, în minute. Folosit pentru închirieri (calupuri de timp) sau activități (slots pe oră).&#10;Ex: barcă 30 min = 30, ghidaj 2h = 120." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-duration" type="number" min="0" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: 60">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Iconiță (emoji)</span>
                            <span title="Emoji afișat în badge-ul rotund din stânga numelui pe pagina publică. Ex: 🎟️ pentru bilet, 🚗 pentru parcare, 🛶 pentru barcă." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-icon" type="text" maxlength="6" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="🎟️">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Etichetă unitate</span>
                            <span title="Mic, gri, afișat sub preț. Spune clientului ce unitate de măsură reprezintă prețul.&#10;Ex: „/ bilet", „/ mașină / 3h", „/ persoană / zi"." class="cursor-help text-primary"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-unit" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="bilet, persoană, oră, zi…">
                    </label>
                    <div class="block md:col-span-2">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <span>Imagine card (opțional)</span>
                            <span title="Imagine afișată în cardul de serviciu pe pagina publică ambilet.ro. Recomandat: 800×600px sau 4:3. Maxim 10MB.&#10;Pentru servicii ne-acces (parcare, închiriere, activitate) — apare ca preview deasupra prețului.&#10;Pentru bilete acces — opțional, înlocuiește iconița emoji." class="cursor-help text-primary text-base"><?= amb_icon('info', 'w-3.5 h-3.5') ?></span>
                        </span>
                        <input id="pr-f-image" type="hidden">
                        <!-- Drag & drop zone pentru imagine card produs -->
                        <div id="pr-f-image-zone" class="mt-1 relative border-2 border-dashed border-border rounded-lg p-4 text-center cursor-pointer hover:border-primary hover:bg-primary/5 transition-colors">
                            <input id="pr-f-image-file" type="file" accept="image/jpeg,image/png,image/webp" class="absolute inset-0 opacity-0 cursor-pointer">
                            <div id="pr-f-image-empty" class="space-y-1.5">
                                <p class="text-sm text-secondary"><span class="font-medium text-primary">Click</span> sau drag&drop o imagine</p>
                                <p class="text-[10px] text-muted">JPG, PNG sau WebP · max 10MB · recomandat 800×600px</p>
                            </div>
                            <div id="pr-f-image-preview" class="hidden">
                                <img id="pr-f-image-thumb" src="" alt="" class="mx-auto h-32 w-auto rounded">
                                <button type="button" id="pr-f-image-remove" class="mt-2 text-[11px] text-rose-600 hover:text-rose-800 font-medium inline-flex items-center gap-x-2"><?= amb_icon('trash-2', 'w-3 h-3') ?> Șterge imagine</button>
                            </div>
                            <div id="pr-f-image-uploading" class="hidden text-xs text-primary flex items-center justify-center gap-x-2"><?= amb_icon('hourglass', 'w-3.5 h-3.5') ?> Se încarcă...</div>
                        </div>
                    </div>
                    <label class="block md:col-span-2">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Descriere scurtă</span>
                        <textarea id="pr-f-description" rows="2" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="Descriere..."></textarea>
                    </label>
                    <label class="block md:col-span-2">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Include (un element per linie)</span>
                        <textarea id="pr-f-includes" rows="3" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="Acces toată ziua&#10;Hartă tipărită&#10;Apă gratuită"></textarea>
                    </label>
                    <label class="block md:col-span-2">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Termeni utilizare</span>
                        <textarea id="pr-f-terms" rows="2" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="Condiții, restricții..."></textarea>
                    </label>

                    <!-- 🌐 Traduceri opt-in (HU + EN) — stocate in meta.translations -->
                    <div class="md:col-span-2 border border-amber-200 bg-amber-50 rounded-lg p-3">
                        <button type="button" id="pr-f-tr-toggle" class="w-full flex items-center justify-between text-sm font-semibold text-amber-900 hover:text-amber-700">
                            <span class="flex items-center gap-2"><?= amb_icon('globe', 'w-4 h-4') ?> Traduceri (HU + EN) — opțional</span>
                            <svg id="pr-f-tr-chevron" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <p class="text-[11px] text-amber-800 mt-1">Completează doar limbile dorite. Câmpurile goale rămân în limba română (textele de mai sus).</p>
                        <div id="pr-f-tr-fields" class="hidden mt-3 space-y-3">
                            <!-- Tabs limbi -->
                            <div class="flex gap-1 border-b border-amber-300">
                                <button type="button" data-tr-lang="hu" class="pr-f-tr-tab px-3 py-1.5 text-xs font-semibold border-b-2 border-amber-600 text-amber-900 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-4 h-3 rounded-sm') ?> Maghiară</button>
                                <button type="button" data-tr-lang="en" class="pr-f-tr-tab px-3 py-1.5 text-xs font-semibold border-b-2 border-transparent text-amber-700 hover:text-amber-900 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-4 h-3 rounded-sm') ?> Engleză</button>
                            </div>

                            <!-- HU tab -->
                            <div data-tr-pane="hu" class="space-y-2">
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Nume (HU)</label>
                                    <input type="text" data-tr-field="name" data-tr-locale="hu" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="lasă gol = folosește numele RO">
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Descriere scurtă (HU)</label>
                                    <textarea data-tr-field="description" data-tr-locale="hu" rows="2" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="lasă gol = folosește descrierea RO"></textarea>
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Unitate preț (HU)</label>
                                    <input type="text" data-tr-field="unit_label" data-tr-locale="hu" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="ex: / autó / 3 óra">
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Include — un element per linie (HU)</label>
                                    <textarea data-tr-field="includes" data-tr-locale="hu" rows="3" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="Bejárás egész nap&#10;Nyomtatott térkép"></textarea>
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Termeni utilizare (HU)</label>
                                    <textarea data-tr-field="usage_terms" data-tr-locale="hu" rows="2" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="lasă gol = folosește termenii RO"></textarea>
                                </div>
                            </div>

                            <!-- EN tab -->
                            <div data-tr-pane="en" class="space-y-2 hidden">
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Nume (EN)</label>
                                    <input type="text" data-tr-field="name" data-tr-locale="en" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="empty = use RO name">
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Descriere scurtă (EN)</label>
                                    <textarea data-tr-field="description" data-tr-locale="en" rows="2" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="empty = use RO description"></textarea>
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Unitate preț (EN)</label>
                                    <input type="text" data-tr-field="unit_label" data-tr-locale="en" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="e.g. / car / 3h">
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Includes — one per line (EN)</label>
                                    <textarea data-tr-field="includes" data-tr-locale="en" rows="3" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="Whole-day access&#10;Printed map"></textarea>
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase text-amber-800">Usage terms (EN)</label>
                                    <textarea data-tr-field="usage_terms" data-tr-locale="en" rows="2" class="pr-f-tr-input w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="empty = use RO terms"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Variante (durată / preț) — pentru rental + activity -->
                    <div id="pr-f-variants-wrap" class="md:col-span-2 hidden">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs font-semibold text-muted uppercase tracking-wider">Variante (durată / preț)</p>
                            <button type="button" id="pr-f-variant-add" class="px-2.5 py-1 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded">+ Adaugă variantă</button>
                        </div>
                        <p class="text-[11px] text-muted mb-2">Aceeași entitate fizică (ex: 10 bărci), prețuri diferite pe durată. Stocul rămâne partajat — fiecare rezervare consumă 1 unitate indiferent de varianta aleasă.</p>
                        <div id="pr-f-variants-list" class="space-y-2"></div>
                    </div>
                    <!-- Add-ons opționale (pentru access, rental, activity) -->
                    <div id="pr-f-addons-wrap" class="md:col-span-2 hidden">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs font-semibold text-muted uppercase tracking-wider">Add-ons opționale</p>
                            <button type="button" id="pr-f-addon-add" class="px-2.5 py-1 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded">+ Adaugă add-on</button>
                        </div>
                        <p class="text-[11px] text-muted mb-2">Servicii opționale legate de acest produs (ex: tractare extra la sanii). „Incluse" = câte sunt gratuite per bilet cumpărat (calculate real). „Max plătite" = câte adăugiri se pot face peste cele incluse.</p>
                        <div id="pr-f-addons-list" class="space-y-2"></div>
                    </div>
                    <!-- F3: Slot-uri pe oră (Vaporașe etc.) -->
                    <div id="pr-f-slots-wrap" class="md:col-span-2 hidden">
                        <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg">
                            <label class="flex items-center gap-2 text-sm font-semibold mb-3">
                                <input type="checkbox" id="pr-f-slots-enabled" class="w-4 h-4 accent-primary">
                                <span class="inline-flex items-center gap-x-2"><?= amb_icon('clock', 'w-4 h-4') ?> Activează booking pe slot-uri (curse repetitive)</span>
                            </label>
                            <div id="pr-f-slots-fields" class="hidden grid-cols-2 md:grid-cols-4 gap-2">
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Prima cursă</span>
                                    <input id="pr-f-slot-first" type="text" placeholder="09:00" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                </label>
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Ultima cursă</span>
                                    <input id="pr-f-slot-last" type="text" placeholder="18:00" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                </label>
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Interval (min)</span>
                                    <input id="pr-f-slot-interval" type="number" min="5" placeholder="30" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                </label>
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Durată cursă (min)</span>
                                    <input id="pr-f-slot-duration" type="number" min="5" placeholder="30" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                </label>
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Capacitate / cursă</span>
                                    <input id="pr-f-slot-capacity" type="number" min="1" placeholder="14" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                </label>
                                <label class="block md:col-span-3">
                                    <span class="text-[10px] uppercase text-muted">Vânzare</span>
                                    <select id="pr-f-slot-pricing" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                        <option value="per_person">Per persoană</option>
                                        <option value="per_slot">Per cursă (cumpără toată cursa)</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- F5: Inventar fizic (Bărci etc.) -->
                    <div id="pr-f-physical-wrap" class="md:col-span-2 hidden">
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg">
                            <label class="flex items-center gap-2 text-sm font-semibold mb-3">
                                <input type="checkbox" id="pr-f-physical-enabled" class="w-4 h-4 accent-primary">
                                <span class="inline-flex items-center gap-x-2"><?= amb_icon('lock', 'w-4 h-4') ?> Inventar fizic cu lock pe interval</span>
                            </label>
                            <div id="pr-f-physical-fields" class="hidden">
                                <label class="block">
                                    <span class="text-[10px] uppercase text-muted">Număr unități fizice</span>
                                    <input id="pr-f-physical-count" type="number" min="1" placeholder="10" class="mt-1 w-full px-2 py-1.5 text-sm border border-border rounded bg-white">
                                    <span class="text-[10px] text-muted">ex: 10 bărci — o unitate nu poate fi în 2 intervale care se suprapun</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- Componente pachet (pentru service_category=package) -->
                    <div id="pr-f-package-wrap" class="md:col-span-2 hidden">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs font-semibold text-muted uppercase tracking-wider">Conține (componente pachet)</p>
                            <button type="button" id="pr-f-package-add" class="px-2.5 py-1 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded">+ Adaugă component</button>
                        </div>
                        <p class="text-[11px] text-muted mb-2">Pachetul emite automat aceste bilete la cumpărare. Prețul pachetului (mai sus) este fix și manual — sistemul afișează automat economiile față de suma componentelor.</p>
                        <div id="pr-f-package-list" class="space-y-2"></div>
                        <div id="pr-f-package-savings" class="mt-2 text-xs text-emerald-700 font-semibold hidden"></div>
                    </div>
                    <div class="md:col-span-2 grid grid-cols-2 md:grid-cols-4 gap-3">
                        <label class="flex items-center gap-2 text-sm">
                            <input id="pr-f-active" type="checkbox" class="w-4 h-4 accent-primary">
                            <span>Activ</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input id="pr-f-parking" type="checkbox" class="w-4 h-4 accent-primary">
                            <span>E parcare</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input id="pr-f-vehicle" type="checkbox" class="w-4 h-4 accent-primary">
                            <span>Cere date vehicul</span>
                        </label>
                        <label id="pr-f-child-wrap" class="flex items-center gap-2 text-sm hidden">
                            <input id="pr-f-child" type="checkbox" class="w-4 h-4 accent-primary">
                            <span class="inline-flex items-center gap-x-2"><?= amb_icon('baby', 'w-4 h-4') ?> Bilet copil (gratuit)</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm" title="Cand e bifat, produsul apare DOAR in POS si este ascuns de pe pagina publica.">
                            <input id="pr-f-pos-only" type="checkbox" class="w-4 h-4 accent-primary">
                            <span class="inline-flex items-center gap-x-2"><?= amb_icon('store', 'w-4 h-4') ?> Doar pentru vânzare POS (ascuns online)</span>
                        </label>
                    </div>
                    <!-- F6: Asociere acces (vizibil doar pentru rental/activity) -->
                    <label id="pr-f-access-req-wrap" class="block md:col-span-2 hidden">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Necesită bilet acces</span>
                        <select id="pr-f-access-req" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg">
                            <option value="none">Nu necesită</option>
                            <option value="any">Da — orice bilet acces (adult/copil)</option>
                            <option value="adult_only">Da — DOAR bilet acces ADULT</option>
                        </select>
                        <span class="text-[10px] text-muted">Vaporașe = "orice" (1:1 cu pasagerul). Bărci = "adult only" (1 adult per barcă închiriată).</span>
                    </label>
                    <!-- F10: Blocare intervale orare (informativ) -->
                    <div id="pr-f-blocks-wrap" class="md:col-span-2 hidden">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs font-semibold text-muted uppercase tracking-wider flex items-center gap-x-2"><?= amb_icon('ban', 'w-3.5 h-3.5') ?> Blocare intervale orare (informativ)</p>
                            <button type="button" id="pr-f-block-add" class="px-2.5 py-1 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded">+ Adaugă</button>
                        </div>
                        <p class="text-[11px] text-muted mb-2">Afișează banner-uri pe pagina publică + POS pentru date/ore specifice când produsul are grup organizat. NU blochează vânzarea automată.</p>
                        <div id="pr-f-blocks-list" class="space-y-2"></div>
                    </div>
                </div>
                <div class="mt-6 flex justify-between gap-2">
                    <button id="pr-f-delete" type="button" class="hidden px-3 py-2 text-sm text-rose-600 hover:bg-rose-50 rounded-lg inline-flex items-center gap-x-2"><?= amb_icon('trash-2', 'w-4 h-4') ?> Șterge</button>
                    <div class="ml-auto flex gap-2">
                        <button id="pr-f-cancel" type="button" class="px-3 py-2 text-sm border border-border rounded-lg hover:bg-slate-50">Renunță</button>
                        <button id="pr-f-save" type="button" class="px-5 py-2 text-sm bg-primary text-white font-semibold rounded-lg hover:bg-primary-dark">Salvează</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Angajați (initial hidden) -->
        <!-- Tab Angajati mutat in /organizator/echipa (team.php). -->

        <!-- Tab: Societăți emitente (initial hidden) -->
        <div id="tab-issuers" class="hidden space-y-6">
            <div class="p-5 bg-white border rounded-2xl border-border">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-primary/10 text-primary rounded-xl flex items-center justify-center"><?= amb_icon('building-2', 'w-5 h-5') ?></div>
                    <div>
                        <h2 class="text-lg font-bold text-secondary">Societăți emitente</h2>
                        <p class="text-xs text-muted">Editezi datele fiscale ale celor 2 societăți care pot emite facturi/bonuri pentru acest organizator. Setezi seria, numărul de pornire și flag-ul TVA pentru fiecare în parte.</p>
                    </div>
                </div>
            </div>

            <div id="iss-loading" class="p-8 text-center"><div class="inline-block w-6 h-6 border-2 rounded-full border-primary border-t-transparent animate-spin"></div></div>

            <!-- Societatea principala -->
            <div id="iss-primary-card" class="hidden bg-white border rounded-2xl border-border p-5 space-y-4">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider bg-primary text-white px-2 py-1 rounded">SC1</span>
                        <h3 class="text-base font-bold text-secondary">Societatea principală</h3>
                    </div>
                    <button type="button" data-iss-save="primary" class="px-4 py-2 bg-primary text-white text-sm font-semibold rounded-lg hover:bg-primary-dark disabled:opacity-50">Salvează</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3" data-iss-form="primary">
                    <label class="block md:col-span-2"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Denumire societate *</span><input data-f="name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: ASOCIATIA TUSNAD..."></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">CUI / CIF *</span><input data-f="tax_id" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="RO12345678"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Nr. Reg. Comerțului</span><input data-f="registration" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="J19/123/2020"></label>
                    <label class="block md:col-span-2"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Adresă</span><input data-f="address" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="Str. Centrală nr. 1"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Localitate</span><input data-f="city" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Județ</span><input data-f="county" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Cod poștal</span><input data-f="zip" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Cont bancar</p>
                    </div>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Banca</span><input data-f="bank_name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">IBAN</span><input data-f="iban" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono uppercase" placeholder="RO__________"></label>

                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Numerotare facturi</p>
                    </div>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Serie factură</span><input data-f="invoice_series" type="text" maxlength="16" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg uppercase font-mono" placeholder="ex: P1-2026"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Următorul nr. factură <span class="text-primary font-bold" data-info="next-hint"></span></span><input data-f="next_invoice_number" type="number" min="1" max="9999999" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono"><span class="text-[11px] text-muted mt-1 block">Următoarea factură va începe de la acest număr. Implicit: <span data-info="next-default" class="font-mono">1</span></span></label>

                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Regim TVA</p>
                    </div>
                    <label class="flex items-center gap-2 mt-1 select-none cursor-pointer md:col-span-2">
                        <input data-f="vat_payer" type="checkbox" class="w-4 h-4">
                        <span class="text-sm">Societatea este plătitoare de TVA</span>
                    </label>
                    <label class="block" data-show-if="vat_payer"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Cotă TVA (%)</span><input data-f="vat_rate" type="number" step="0.01" min="0" max="100" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono" placeholder="19"></label>
                </div>
                <p data-iss-status="primary" class="hidden text-xs text-emerald-700"></p>
            </div>

            <!-- Societatea secundara -->
            <div id="iss-secondary-card" class="hidden bg-white border rounded-2xl border-border p-5 space-y-4">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider bg-accent text-white px-2 py-1 rounded">SC2</span>
                        <h3 class="text-base font-bold text-secondary">Societatea secundară</h3>
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-2 text-sm select-none cursor-pointer">
                            <input id="iss-sec-enabled" type="checkbox" class="w-4 h-4">
                            <span>Activează a doua societate</span>
                        </label>
                        <button type="button" data-iss-save="secondary" class="px-4 py-2 bg-primary text-white text-sm font-semibold rounded-lg hover:bg-primary-dark disabled:opacity-50">Salvează</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3" data-iss-form="secondary">
                    <label class="block md:col-span-2"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Denumire societate</span><input data-f="name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="ex: ICEPOS GIN SRL"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">CUI / CIF</span><input data-f="tax_id" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="RO12345678"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Nr. Reg. Comerțului</span><input data-f="registration" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg" placeholder="J19/123/2020"></label>
                    <label class="block md:col-span-2"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Adresă</span><input data-f="address" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Localitate</span><input data-f="city" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Județ</span><input data-f="county" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Cod poștal</span><input data-f="zip" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Cont bancar</p>
                    </div>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Banca</span><input data-f="bank_name" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">IBAN</span><input data-f="iban" type="text" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono uppercase" placeholder="RO__________"></label>

                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Numerotare facturi</p>
                    </div>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Serie factură</span><input data-f="invoice_series" type="text" maxlength="16" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg uppercase font-mono" placeholder="ex: P2-2026"></label>
                    <label class="block"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Următorul nr. factură <span class="text-primary font-bold" data-info="next-hint"></span></span><input data-f="next_invoice_number" type="number" min="1" max="9999999" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono"><span class="text-[11px] text-muted mt-1 block">Implicit: <span data-info="next-default" class="font-mono">1</span></span></label>

                    <div class="md:col-span-2 mt-2 pt-3 border-t border-border">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted mb-2">Regim TVA</p>
                    </div>
                    <label class="flex items-center gap-2 mt-1 select-none cursor-pointer md:col-span-2">
                        <input data-f="vat_payer" type="checkbox" class="w-4 h-4">
                        <span class="text-sm">Societatea este plătitoare de TVA</span>
                    </label>
                    <label class="block" data-show-if="vat_payer"><span class="text-xs font-semibold text-muted uppercase tracking-wider">Cotă TVA (%)</span><input data-f="vat_rate" type="number" step="0.01" min="0" max="100" class="mt-1 w-full px-3 py-2 text-sm border border-border rounded-lg font-mono" placeholder="19"></label>
                </div>
                <p data-iss-status="secondary" class="hidden text-xs text-emerald-700"></p>
            </div>
        </div>

        <!-- Tab: Conținut pagină (initial hidden) -->
        <div id="tab-content" class="hidden space-y-6">
            <div class="p-5 bg-white border rounded-2xl border-border">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-9 h-9 bg-primary/10 text-primary rounded-xl flex items-center justify-center">
                        <?= amb_icon('pencil', 'w-5 h-5') ?>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-secondary">Editor conținut pagină publică</h2>
                        <p class="text-xs text-muted">Modificările apar imediat pe pagina publică după salvare.</p>
                    </div>
                </div>
            </div>

            <!-- HERO & IDENTITATE -->
            <details class="bg-white border rounded-2xl border-border" open>
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('palette', 'w-4 h-4') ?> Hero & Identitate</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-4 border-t border-border">
                    <div class="grid md:grid-cols-2 gap-4">
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Titlu principal</span>
                            <input type="text" data-vc="title_primary" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: Lacul Sfânta Ana">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Subtitlu italic</span>
                            <input type="text" data-vc="title_secondary" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: & Tinovul Mohoș">
                        </label>
                    </div>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Kicker (text mic deasupra titlului)</span>
                        <input type="text" data-vc="hero_kicker" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: Rezervație naturală protejată">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Badge-uri hero (separat prin virgulă)</span>
                        <input type="text" data-vc-list="hero_badges" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="🌿 Sit Natura 2000, 🏔️ Altitudine 950m, Jud. Harghita">
                        <span class="text-xs text-muted mt-1 block">Folosește emoji + text. Separă cu virgulă.</span>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Subtitlu hero (paragraf sub titlu)</span>
                        <textarea data-vc="hero_subtitle" rows="3" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="Singurul lac vulcanic din Europa Central-Estică..."></textarea>
                        <span class="text-[11px] text-muted block mt-1">Textul de sub titlu în hero. Dacă e gol → folosește short_description din event.</span>
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Titlu secțiune "Despre"</span>
                        <input type="text" data-vc="about_title" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: Două cratere, o poveste">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Titlu secțiune "Floră & faună"</span>
                        <input type="text" data-vc="flora_title" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: Floră & faună (lăsat gol = default)">
                    </label>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Etichetă locație (afișată în Quick Stats Bar)</span>
                        <input type="text" data-vc="location_label" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="ex: Lăzărești (suprascrie orașul venue-ului)">
                        <span class="text-[11px] text-muted block mt-1">Lasă gol pentru a folosi orașul venue-ului (din admin). Folosește acest câmp dacă vrei să afișezi numele satului/localității reale (ex: Lăzărești în loc de Bixad).</span>
                    </label>

                    <!-- 🌐 Traduceri Hero (HU + EN) — opt-in -->
                    <details class="border border-amber-200 bg-amber-50 rounded-lg p-3">
                        <summary class="text-sm font-semibold text-amber-900 cursor-pointer"><span class="inline-flex items-center gap-x-2 align-middle"><?= amb_icon('globe', 'w-4 h-4') ?> Traduceri Hero (HU + EN) — opțional</span></summary>
                        <p class="text-[11px] text-amber-800 mt-1 mb-3">Câmpurile goale rămân în limba română (textul de mai sus).</p>
                        <div class="grid md:grid-cols-2 gap-3">
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Titlu principal (HU)</span>
                                <input type="text" data-vc-nested="translations.title_primary.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Primary title (EN)</span>
                                <input type="text" data-vc-nested="translations.title_primary.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Subtitlu italic (HU)</span>
                                <input type="text" data-vc-nested="translations.title_secondary.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Italic subtitle (EN)</span>
                                <input type="text" data-vc-nested="translations.title_secondary.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Kicker (HU)</span>
                                <input type="text" data-vc-nested="translations.hero_kicker.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Kicker (EN)</span>
                                <input type="text" data-vc-nested="translations.hero_kicker.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Badge-uri hero (HU, separate prin virgulă)</span>
                                <input type="text" data-vc-list-nested="translations.hero_badges.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="🌿 Natura 2000 hely, 🏔️ 950m magasság">
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Hero badges (EN, comma-separated)</span>
                                <input type="text" data-vc-list-nested="translations.hero_badges.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="🌿 Natura 2000 site, 🏔️ 950m altitude">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Etichetă locație (HU)</span>
                                <input type="text" data-vc-nested="translations.location_label.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="ex: Lázárfalva">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Location label (EN)</span>
                                <input type="text" data-vc-nested="translations.location_label.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="ex: Lăzărești">
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Subtitlu hero (HU)</span>
                                <textarea data-vc-nested="translations.hero_subtitle.hu" rows="2" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white"></textarea>
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Hero subtitle (EN)</span>
                                <textarea data-vc-nested="translations.hero_subtitle.en" rows="2" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white"></textarea>
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Titlu "Despre" (HU)</span>
                                <input type="text" data-vc-nested="translations.about_title.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> "About" title (EN)</span>
                                <input type="text" data-vc-nested="translations.about_title.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Titlu "Floră & faună" (HU)</span>
                                <input type="text" data-vc-nested="translations.flora_title.hu" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="Növény- és állatvilág">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> "Flora & Fauna" title (EN)</span>
                                <input type="text" data-vc-nested="translations.flora_title.en" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white" placeholder="Flora & Fauna">
                            </label>
                        </div>
                    </details>
                </div>
            </details>

            <!-- CONTACT & LINK-URI -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('phone', 'w-4 h-4') ?> Contact & Link-uri</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-4 border-t border-border">
                    <div class="grid md:grid-cols-2 gap-4">
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Telefon contact (cu prefix)</span>
                            <input type="text" data-vc="contact_phone" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="+40 752 171 050">
                            <span class="text-xs text-muted mt-1 block">Folosit pentru buton WhatsApp și bara info.</span>
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Email contact</span>
                            <input type="email" data-vc="contact_email" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="contact@example.ro">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Website oficial</span>
                            <input type="url" data-vc="website_url" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="https://example.ro">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">URL Google Maps</span>
                            <input type="url" data-vc="directions_url" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="https://maps.app.goo.gl/...">
                        </label>
                    </div>
                </div>
            </details>

            <!-- SAFETY WARNING -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('triangle-alert', 'w-4 h-4 text-amber-600') ?> Atenționare siguranță (afișată sub trasee)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-4 border-t border-border">
                    <div class="grid md:grid-cols-4 gap-4">
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Emoji</span>
                            <input type="text" data-vc-nested="safety_warning.icon" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="🐻" maxlength="6">
                        </label>
                        <label class="block md:col-span-3">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Titlu</span>
                            <input type="text" data-vc-nested="safety_warning.title" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="Zonă cu urși">
                        </label>
                    </div>
                    <label class="block">
                        <span class="text-xs font-semibold text-muted uppercase tracking-wider">Mesaj</span>
                        <textarea data-vc-nested="safety_warning.body" rows="3" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="Detalii recomandare..."></textarea>
                    </label>

                    <!-- 🌐 Traduceri safety_warning -->
                    <details class="border border-amber-200 bg-amber-50 rounded-lg p-3">
                        <summary class="text-sm font-semibold text-amber-900 cursor-pointer"><span class="inline-flex items-center gap-x-2 align-middle"><?= amb_icon('globe', 'w-4 h-4') ?> Traduceri (HU + EN) — opțional</span></summary>
                        <div class="grid md:grid-cols-2 gap-3 mt-3">
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Titlu (HU)</span>
                                <input type="text" data-vc-nested="safety_warning.translations.hu.title" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Title (EN)</span>
                                <input type="text" data-vc-nested="safety_warning.translations.en.title" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white">
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-hu', 'w-3.5 h-2.5 rounded-sm') ?> Mesaj (HU)</span>
                                <textarea data-vc-nested="safety_warning.translations.hu.body" rows="3" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white"></textarea>
                            </label>
                            <label class="block md:col-span-2">
                                <span class="text-[10px] uppercase text-amber-800 inline-flex items-center gap-x-2"><?= amb_icon('flag-gb', 'w-3.5 h-2.5 rounded-sm') ?> Body (EN)</span>
                                <textarea data-vc-nested="safety_warning.translations.en.body" rows="3" class="vc-input mt-1 w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white"></textarea>
                            </label>
                        </div>
                    </details>
                </div>
            </details>

            <!-- FAQ -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('circle-help', 'w-4 h-4') ?> Întrebări frecvente (FAQ)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="faq-list" class="space-y-3"></div>
                    <button type="button" id="faq-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg transition-colors">+ Adaugă întrebare</button>
                </div>
            </details>

            <!-- STATS HIGHLIGHTS -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('chart-column', 'w-4 h-4') ?> Statistici mari (numere)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="stats-list" class="space-y-3"></div>
                    <button type="button" id="stats-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg transition-colors">+ Adaugă statistică</button>
                </div>
            </details>

            <!-- ATRACȚII -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('trees', 'w-4 h-4') ?> Atracții (carduri principale)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="attractions-list" class="space-y-3"></div>
                    <button type="button" id="attractions-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă atracție</button>
                </div>
            </details>

            <!-- TRASEE -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('footprints', 'w-4 h-4') ?> Trasee turistice</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="trails-list" class="space-y-3"></div>
                    <button type="button" id="trails-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă traseu</button>
                </div>
            </details>

            <!-- GALERIE -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('camera', 'w-4 h-4') ?> Galerie foto</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="gallery-list" class="space-y-2"></div>
                    <button type="button" id="gallery-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă imagine</button>
                </div>
            </details>

            <!-- VIDEO -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('video', 'w-4 h-4') ?> Video (YouTube / Vimeo)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="videos-list" class="space-y-2"></div>
                    <button type="button" id="videos-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă video</button>
                </div>
            </details>

            <!-- HARTĂ - centru + POIs -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('map-pin', 'w-4 h-4') ?> Hartă (centru + puncte de interes)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-4 border-t border-border">
                    <div class="grid md:grid-cols-3 gap-4">
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Latitudine centru</span>
                            <input type="text" data-vc-nested="map_config.center_lat" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="46.135">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Longitudine centru</span>
                            <input type="text" data-vc-nested="map_config.center_lng" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="25.778">
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-muted uppercase tracking-wider">Zoom (1-18)</span>
                            <input type="number" min="1" max="18" data-vc-nested="map_config.zoom" class="vc-input mt-1 w-full px-3 py-2 border border-border rounded-lg" placeholder="13">
                        </label>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted uppercase tracking-wider mb-2">Puncte de interes pe hartă</p>
                        <div id="pois-list" class="space-y-2"></div>
                        <button type="button" id="pois-add" class="mt-2 px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă POI</button>
                    </div>
                </div>
            </details>

            <!-- HOTELURI -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('hotel', 'w-4 h-4') ?> Hoteluri / cazări apropiate</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="hotels-list" class="space-y-3"></div>
                    <button type="button" id="hotels-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă cazare</button>
                </div>
            </details>

            <!-- FLORA -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('leaf', 'w-4 h-4') ?> Floră & faună</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="flora-list" class="space-y-2"></div>
                    <button type="button" id="flora-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă specie</button>
                </div>
            </details>

            <!-- PROGRAM / SEZOANE -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('calendar', 'w-4 h-4') ?> Program / sezoane operaționale</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="seasons-list" class="space-y-3"></div>
                    <button type="button" id="seasons-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă sezon</button>
                </div>
            </details>

            <!-- GETTING THERE -->
            <details class="bg-white border rounded-2xl border-border">
                <summary class="px-5 py-4 cursor-pointer font-semibold text-secondary flex items-center justify-between hover:bg-slate-50 rounded-2xl">
                    <span class="inline-flex items-center gap-x-2"><?= amb_icon('car', 'w-4 h-4') ?> Cum ajungi (instrucțiuni)</span>
                    <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 pt-2 space-y-3 border-t border-border">
                    <div id="getting-list" class="space-y-3"></div>
                    <button type="button" id="getting-add" class="px-4 py-2 text-sm font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg">+ Adaugă instrucțiune</button>
                </div>
            </details>

            <!-- INFO: pagina publică -->
            <div class="p-4 bg-blue-50 border border-blue-200 rounded-2xl text-xs text-blue-900 flex items-start gap-x-2">
                <?= amb_icon('lightbulb', 'w-3.5 h-3.5 text-amber-500 mt-px') ?><span>Salvează apoi vezi modificările pe <a id="admin-edit-link" href="#" target="_blank" class="font-bold underline">pagina publică</a> (deschide cu <code class="bg-blue-100 px-1 rounded">?preview=1</code> pentru a vedea draft).</span>
            </div>

            <!-- Save bar -->
            <div class="sticky bottom-4 z-30">
                <div class="bg-primary text-white rounded-2xl px-5 py-4 shadow-2xl flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span id="vc-save-status" class="text-sm font-medium">Modificările sunt salvate manual.</span>
                    </div>
                    <button type="button" id="vc-save-btn" class="px-5 py-2 bg-white text-primary font-bold rounded-lg hover:bg-primary-dark hover:text-white transition-colors disabled:opacity-50 inline-flex items-center gap-x-2">
                        <?= amb_icon('save', 'w-4 h-4') ?> Salvează
                    </button>
                </div>
            </div>
        </div>

        <!-- Tab: Sumar & raport (existing) -->
        <div id="leisure-content" class="hidden space-y-6">
            <!-- Issuer overview -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div id="issuer-primary" class="p-5 bg-white border rounded-2xl border-border">
                    <div class="flex items-center gap-2 mb-3">
                        <span class="px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase rounded text-primary bg-primary/10">
                            Societate principală
                        </span>
                    </div>
                    <p class="text-lg font-semibold text-secondary" data-issuer="primary.name">—</p>
                    <p class="text-sm text-muted" data-issuer="primary.tax_id"></p>
                    <p class="mt-1 text-xs text-muted" data-issuer="primary.address"></p>
                </div>
                <div id="issuer-secondary" class="hidden p-5 bg-white border rounded-2xl border-border">
                    <div class="flex items-center gap-2 mb-3">
                        <span class="px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase rounded text-accent bg-accent/10">
                            Societate secundară
                        </span>
                    </div>
                    <p class="text-lg font-semibold text-secondary" data-issuer="secondary.name">—</p>
                    <p class="text-sm text-muted" data-issuer="secondary.tax_id"></p>
                    <p class="mt-1 text-xs text-muted" data-issuer="secondary.address"></p>
                </div>
            </div>

            <!-- Ticket types config -->
            <div class="bg-white border rounded-2xl border-border">
                <div class="flex items-center justify-between px-5 py-4 border-b border-border">
                    <h2 class="font-semibold text-secondary">Tipuri de bilete și emitent</h2>
                    <a id="leisure-edit-event-link" href="#" target="_blank"
                       class="text-xs font-medium text-primary hover:underline">
                        Editează în panou Tixello →
                    </a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-xs uppercase bg-slate-50 text-muted">
                            <tr>
                                <th class="px-5 py-3 text-left">Bilet</th>
                                <th class="px-5 py-3 text-left">Categorie</th>
                                <th class="px-5 py-3 text-left">Capacitate / zi</th>
                                <th class="px-5 py-3 text-left">Emitent factură</th>
                            </tr>
                        </thead>
                        <tbody id="ticket-types-rows" class="divide-y divide-border">
                            <tr><td class="px-5 py-4 text-center text-muted" colspan="4">Nu există tipuri de bilete.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reports per issuer -->
            <div class="bg-white border rounded-2xl border-border">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-border">
                    <h2 class="font-semibold text-secondary">Vânzări pe societate emitentă</h2>
                    <div class="flex items-center gap-2">
                        <input id="leisure-from" type="date" class="px-3 py-1.5 text-sm bg-white border rounded-lg border-border">
                        <span class="text-xs text-muted">→</span>
                        <input id="leisure-to" type="date" class="px-3 py-1.5 text-sm bg-white border rounded-lg border-border">
                        <button id="leisure-refresh-report"
                                class="px-3 py-1.5 text-sm font-medium text-white bg-primary rounded-lg hover:bg-primary-dark">
                            Reîncarcă
                        </button>
                    </div>
                </div>
                <div id="leisure-report-rows" class="divide-y divide-border">
                    <div class="p-5 text-center text-sm text-muted">Selectează o perioadă și apasă „Reîncarcă".</div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    let leisureEvents = [];
    let currentEventId = null;
    // Tab-ul activ si starea incarcarii evenimentului: un clic pe un tab inainte
    // ca evenimentul sa fie gata e reluat automat cand se termina incarcarea.
    let activeLeisureTab = 'overview';
    let eventsLoaded = false;
    let eventReady = false;

    async function loadEvents() {
        try {
            const res = await AmbiletAPI.getAllOrganizerEvents();
            const all = res.data || [];
            leisureEvents = all.filter((e) => (e.display_template || 'standard') === 'leisure_venue');
            eventsLoaded = true;

            if (leisureEvents.length === 0) {
                $('leisure-loading').classList.add('hidden');
                $('leisure-empty').classList.remove('hidden');
                return;
            }

            const select = $('leisure-event-select');
            select.innerHTML = leisureEvents.map((e) => {
                const title = e.name || (e.title && (e.title.ro || e.title.en || Object.values(e.title)[0])) || `Event #${e.id}`;
                return `<option value="${e.id}">${escapeHtml(title)} (#${e.id})</option>`;
            }).join('');

            if (leisureEvents.length > 1) {
                $('leisure-event-picker').classList.remove('hidden');
            }

            select.addEventListener('change', () => loadEventDetails(parseInt(select.value, 10)));
            await loadEventDetails(leisureEvents[0].id);
        } catch (err) {
            console.error('loadEvents error', err);
            $('leisure-loading').textContent = 'Eroare la încărcarea evenimentelor.';
            $('leisure-loading').classList.remove('hidden');
        }
    }

    async function loadEventDetails(eventId) {
        currentEventId = eventId;
        eventReady = false;
        $('leisure-loading').classList.toggle('hidden', activeLeisureTab !== 'overview');
        $('leisure-content').classList.add('hidden');

        try {
            const config = await AmbiletAPI.get(`/organizer/events/${eventId}/leisure/config`);
            renderConfig(config.data || {});

            const tixelloAdminUrl = (window.TIXELLO_ADMIN_URL || 'https://core.tixello.com');
            $('leisure-edit-event-link').href = `${tixelloAdminUrl}/marketplace/events/${eventId}/edit?tab=bilete`;

            const today = new Date();
            const past = new Date(today);
            past.setDate(today.getDate() - 30);
            $('leisure-from').value = past.toISOString().slice(0, 10);
            $('leisure-to').value = today.toISOString().slice(0, 10);

            await loadReport();
        } catch (err) {
            console.error('loadEventDetails error', err);
            $('leisure-loading').textContent = 'Eroare la încărcarea detaliilor evenimentului.';
            $('leisure-loading').classList.remove('hidden');
            return;
        }

        eventReady = true;
        if (activeLeisureTab === 'overview') {
            $('leisure-loading').classList.add('hidden');
            $('leisure-content').classList.remove('hidden');
        } else if (typeof window.__leisureActivateTab === 'function') {
            // Tab-ul a fost deschis cat se incarca evenimentul: il incarcam acum.
            window.__leisureActivateTab(activeLeisureTab);
        }
    }

    function renderConfig(data) {
        const issuers = data.issuers || {};
        ['primary', 'secondary'].forEach((key) => {
            const block = $('issuer-' + key);
            const issuer = issuers[key];
            if (!issuer || !issuer.name) {
                if (key === 'secondary') block.classList.add('hidden');
                return;
            }
            if (key === 'secondary') block.classList.remove('hidden');
            block.querySelectorAll('[data-issuer]').forEach((el) => {
                const path = el.getAttribute('data-issuer').split('.');
                if (path[0] !== key) return;
                const value = issuer[path[1]];
                el.textContent = value || '';
            });
        });

        const types = data.ticket_types || [];
        const rows = $('ticket-types-rows');
        if (types.length === 0) {
            rows.innerHTML = '<tr><td class="px-5 py-4 text-center text-muted" colspan="4">Nu există tipuri de bilete.</td></tr>';
            return;
        }

        const categoryLabel = {
            access: 'Acces', parking: 'Parcare', rental: 'Închiriere',
            activity: 'Activitate', extra: 'Alt produs',
        };

        rows.innerHTML = types.map((tt) => {
            const cat = tt.service_category || 'access';
            const company = tt.issuing_company || 'primary';
            const issuerData = issuers[company] || issuers.primary || {};
            const issuerName = issuerData.name || (company === 'secondary' ? 'Societate secundară' : 'Societate principală');
            const companyBadge = company === 'secondary'
                ? '<span class="px-2 py-0.5 text-[10px] font-bold rounded bg-accent/10 text-accent">SECUNDARĂ</span>'
                : '<span class="px-2 py-0.5 text-[10px] font-bold rounded bg-primary/10 text-primary">PRINCIPALĂ</span>';
            const cap = tt.daily_capacity ? tt.daily_capacity + ' bilete/zi' : '<span class="text-muted">—</span>';
            return `
                <tr>
                    <td class="px-5 py-3 font-medium text-secondary">${escapeHtml(tt.name)}</td>
                    <td class="px-5 py-3 text-muted">${escapeHtml(categoryLabel[cat] || cat)}</td>
                    <td class="px-5 py-3 text-muted">${cap}</td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-2">
                            ${companyBadge}
                            <span class="text-sm text-secondary">${escapeHtml(issuerName)}</span>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    }

    async function loadReport() {
        if (!currentEventId) return;
        const from = $('leisure-from').value;
        const to = $('leisure-to').value;
        const params = new URLSearchParams({ from, to }).toString();

        const container = $('leisure-report-rows');
        container.innerHTML = '<div class="p-5 text-center text-sm text-muted">Se încarcă raportul...</div>';

        try {
            const res = await AmbiletAPI.get(`/organizer/events/${currentEventId}/leisure/reports/by-issuer?${params}`);
            const rows = (res.data && res.data.rows) || [];
            const currency = (res.data && res.data.currency) || 'RON';

            if (rows.length === 0) {
                container.innerHTML = '<div class="p-5 text-center text-sm text-muted">Nicio vânzare în perioada selectată.</div>';
                return;
            }

            const categoryLabel = {
                access: 'Acces', parking: 'Parcare', rental: 'Închiriere',
                activity: 'Activitate', extra: 'Alt produs',
            };

            container.innerHTML = rows.map((row) => {
                const company = row.company || 'primary';
                const issuer = row.issuer || {};
                const issuerName = issuer.name || (company === 'secondary' ? 'Societate secundară' : 'Societate principală');
                const badge = company === 'secondary'
                    ? '<span class="px-2 py-0.5 text-[10px] font-bold rounded bg-accent/10 text-accent">SECUNDARĂ</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-bold rounded bg-primary/10 text-primary">PRINCIPALĂ</span>';
                const cif = issuer.tax_id ? ` (CIF ${escapeHtml(issuer.tax_id)})` : '';

                let categoriesHtml = '';
                if (row.by_category && Object.keys(row.by_category).length > 0) {
                    const items = Object.entries(row.by_category).map(([cat, info]) => {
                        return `<div class="flex justify-between text-xs">
                            <span class="text-muted">${escapeHtml(categoryLabel[cat] || cat)}</span>
                            <span class="font-medium text-secondary">${info.count} • ${parseFloat(info.subtotal).toFixed(2)} ${currency}</span>
                        </div>`;
                    }).join('');
                    categoriesHtml = `<div class="mt-3 pt-3 border-t border-border space-y-1">${items}</div>`;
                }

                return `
                    <div class="p-5">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                ${badge}
                                <span class="font-semibold text-secondary">${escapeHtml(issuerName)}${cif}</span>
                            </div>
                            <div class="text-right">
                                <p class="text-xl font-bold text-secondary">${parseFloat(row.subtotal).toFixed(2)} ${currency}</p>
                                <p class="text-xs text-muted">${row.tickets_count} bilete • ${row.orders_count} comenzi</p>
                            </div>
                        </div>
                        ${categoriesHtml}
                    </div>`;
            }).join('');
        } catch (err) {
            console.error('loadReport error', err);
            container.innerHTML = '<div class="p-5 text-center text-sm text-error">Eroare la încărcarea raportului.</div>';
        }
    }

    function setupTabs() {
        const tabsMap = [
            { btn: $('tab-btn-overview'), panel: $('leisure-content'), key: 'overview' },
            { btn: $('tab-btn-products'), panel: $('tab-products'), key: 'products' },
            { btn: $('tab-btn-gates'), panel: $('tab-gates'), key: 'gates' },
            { btn: $('tab-btn-issuers'), panel: $('tab-issuers'), key: 'issuers' },
            { btn: $('tab-btn-content'), panel: $('tab-content'), key: 'content' },
        ];
        const empty = $('leisure-empty');
        const overview = $('leisure-content');

        function activate(which) {
            activeLeisureTab = which;
            tabsMap.forEach(t => {
                if (!t.btn) return;
                const sel = t.key === which;
                t.btn.classList.toggle('bg-primary', sel);
                t.btn.classList.toggle('text-white', sel);
                t.btn.classList.toggle('text-muted', !sel);
                t.btn.classList.toggle('hover:bg-slate-50', !sel);
                if (t.panel) t.panel.classList.toggle('hidden', !sel);
            });
            empty.classList.add('hidden');
            if (which !== 'overview') $('leisure-loading').classList.add('hidden');
            if (which === 'overview') {
                if (eventsLoaded && leisureEvents.length === 0) { empty.classList.remove('hidden'); overview.classList.add('hidden'); }
                else if (!eventReady) { overview.classList.add('hidden'); $('leisure-loading').classList.remove('hidden'); }
            } else if (!eventReady) {
                // Evenimentul inca se incarca: tab-ul se incarca automat la final.
                return;
            } else if (which === 'products') {
                loadProducts();
            } else if (which === 'gates') {
                loadGates();
            } else if (which === 'issuers') {
                loadIssuers();
            } else if (which === 'content') {
                hydrateContentForm();
            }
        }
        window.__leisureActivateTab = activate;
        tabsMap.forEach(t => t.btn && t.btn.addEventListener('click', () => activate(t.key)));
    }


    let issuersLoaded = false;
    async function loadIssuers() {
        if (!currentEventId) return;
        $('iss-loading').classList.remove('hidden');
        $('iss-primary-card').classList.add('hidden');
        $('iss-secondary-card').classList.add('hidden');
        try {
            const res = await AmbiletAPI.get(`/organizer/events/${currentEventId}/leisure/issuers`);
            const data = res?.data || res;
            fillIssuerForm('primary', data.primary || {});
            fillIssuerForm('secondary', data.secondary || {});
            $('iss-sec-enabled').checked = !!data.has_secondary_issuer;
            applySecondaryEnabledState();
            $('iss-primary-card').classList.remove('hidden');
            $('iss-secondary-card').classList.remove('hidden');
            issuersLoaded = true;
        } catch (e) {
            console.error('[issuers] load', e);
            alert('Eroare la încărcarea societăților: ' + (e?.message || e));
        } finally {
            $('iss-loading').classList.add('hidden');
        }
    }

    function fillIssuerForm(company, data) {
        const form = document.querySelector(`[data-iss-form="${company}"]`);
        if (!form) return;
        form.querySelectorAll('[data-f]').forEach(input => {
            const field = input.getAttribute('data-f');
            const val = data[field];
            if (input.type === 'checkbox') {
                input.checked = !!val;
            } else if (field === 'next_invoice_number') {
                input.value = '';
                input.placeholder = (data.next_invoice_number || 1).toString();
            } else {
                input.value = (val ?? '').toString();
            }
        });
        const hint = form.querySelector('[data-info="next-default"]');
        if (hint) hint.textContent = (data.next_invoice_number || 1).toString();
        const nextHint = form.querySelector('[data-info="next-hint"]');
        if (nextHint) {
            const lastN = parseInt(data.last_invoice_number || 0, 10);
            nextHint.textContent = lastN > 0 ? `(ultima emisă: #${lastN})` : '';
        }
        applyVatRateVisibility(company);
        const vatChk = form.querySelector('[data-f="vat_payer"]');
        if (vatChk && !vatChk._issuerBound) {
            vatChk.addEventListener('change', () => applyVatRateVisibility(company));
            vatChk._issuerBound = true;
        }
    }

    function applyVatRateVisibility(company) {
        const form = document.querySelector(`[data-iss-form="${company}"]`);
        if (!form) return;
        const vatChk = form.querySelector('[data-f="vat_payer"]');
        const rateWrap = form.querySelector('[data-show-if="vat_payer"]');
        if (!rateWrap) return;
        rateWrap.style.display = vatChk?.checked ? '' : 'none';
    }

    function applySecondaryEnabledState() {
        const enabled = $('iss-sec-enabled').checked;
        const form = document.querySelector('[data-iss-form="secondary"]');
        if (!form) return;
        form.querySelectorAll('input').forEach(i => {
            i.disabled = !enabled;
            i.classList.toggle('opacity-50', !enabled);
        });
    }

    function collectIssuerForm(company) {
        const form = document.querySelector(`[data-iss-form="${company}"]`);
        if (!form) return {};
        const out = {};
        form.querySelectorAll('[data-f]').forEach(input => {
            const field = input.getAttribute('data-f');
            if (input.type === 'checkbox') {
                out[field] = !!input.checked;
            } else if (field === 'next_invoice_number') {
                const v = (input.value || '').trim();
                if (v !== '') out[field] = parseInt(v, 10);
            } else if (field === 'vat_rate') {
                const v = (input.value || '').trim();
                out[field] = v === '' ? null : parseFloat(v);
            } else {
                const v = (input.value || '').trim();
                out[field] = v === '' ? null : v;
            }
        });
        return out;
    }

    async function saveIssuer(company) {
        if (!currentEventId || !eventReady) return;
        const fields = collectIssuerForm(company);
        if (company === 'secondary') {
            fields.has_secondary_issuer = !!$('iss-sec-enabled').checked;
        }
        const btn = document.querySelector(`[data-iss-save="${company}"]`);
        const status = document.querySelector(`[data-iss-status="${company}"]`);
        if (btn) { btn.disabled = true; btn.textContent = 'Se salvează...'; }
        try {
            await AmbiletAPI.put(`/organizer/events/${currentEventId}/leisure/issuers`, {
                company,
                fields,
            });
            if (status) {
                status.textContent = '✓ Salvat ' + new Date().toLocaleTimeString('ro-RO');
                status.classList.remove('hidden');
                setTimeout(() => status.classList.add('hidden'), 4000);
            }
            await loadIssuers();
        } catch (e) {
            console.error('[issuers] save', e);
            alert('Eroare la salvare: ' + (e?.message || e));
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Salvează'; }
        }
    }

    function setupIssuerHandlers() {
        document.querySelectorAll('[data-iss-save]').forEach(b => {
            b.addEventListener('click', () => saveIssuer(b.getAttribute('data-iss-save')));
        });
        const sec = $('iss-sec-enabled');
        if (sec) sec.addEventListener('change', applySecondaryEnabledState);
    }


    let gatesCache = [];
    let editingGate = null;
    let venueIdForGates = null;

    async function loadGates() {
        $('gates-loading').classList.remove('hidden');
        $('gates-list').classList.add('hidden');
        $('gates-empty').classList.add('hidden');
        const ev = leisureEvents.find(e => e.id === currentEventId);
        venueIdForGates = ev?.venue_id || null;
        if (!venueIdForGates) {
            $('gates-loading').classList.add('hidden');
            $('gates-empty').textContent = 'Evenimentul nu are o locație fizică (venue) configurată. Setează o locație în „Detalii eveniment" mai întâi.';
            $('gates-empty').classList.remove('hidden');
            return;
        }
        try {
            const res = await AmbiletAPI.get(`/organizer/venues/${venueIdForGates}/gates`);
            gatesCache = res.data?.gates || res.data || [];
            renderGates();
        } catch (e) {
            console.error('[gates] load', e);
            $('gates-empty').textContent = 'Eroare la încărcare: ' + (e?.message || '');
            $('gates-empty').classList.remove('hidden');
        } finally {
            $('gates-loading').classList.add('hidden');
        }
    }

    function renderGates() {
        if (!gatesCache.length) {
            $('gates-empty').classList.remove('hidden');
            $('gates-list').classList.add('hidden');
            return;
        }
        $('gates-list').classList.remove('hidden');
        $('gates-empty').classList.add('hidden');
        $('gates-list').innerHTML = gatesCache.map(g => `
            <div class="p-3 bg-slate-50 rounded-lg flex items-center gap-3">
                <div class="w-10 h-10 bg-primary/10 text-primary rounded-lg flex items-center justify-center font-bold">${g.code ? escapeHtml(g.code) : ambIcon('door-open', 'w-5 h-5')}</div>
                <div class="flex-1 min-w-0">
                    <div class="font-semibold text-secondary">${escapeHtml(g.name || '—')}</div>
                    ${g.description ? `<div class="text-xs text-muted truncate">${escapeHtml(g.description)}</div>` : ''}
                </div>
                <button data-edit-gate="${g.id}" class="px-3 py-1.5 text-xs font-medium border border-border bg-white rounded-lg hover:bg-slate-50">Editează</button>
            </div>
        `).join('');
        $('gates-list').querySelectorAll('button[data-edit-gate]').forEach(btn => {
            btn.addEventListener('click', () => openGateModal(parseInt(btn.dataset.editGate, 10)));
        });
    }

    function openGateModal(id) {
        editingGate = id ? gatesCache.find(g => g.id === id) : null;
        $('gate-modal-title').textContent = editingGate ? 'Editează poartă' : 'Adaugă poartă';
        $('gate-f-name').value = editingGate?.name || '';
        $('gate-f-code').value = editingGate?.code || '';
        $('gate-f-description').value = editingGate?.description || '';
        $('gate-f-delete').classList.toggle('hidden', !editingGate);
        $('gate-modal').classList.remove('hidden');
        $('gate-modal').classList.add('flex');
    }
    function closeGateModal() {
        $('gate-modal').classList.add('hidden');
        $('gate-modal').classList.remove('flex');
        editingGate = null;
    }

    async function saveGate() {
        const body = {
            name: $('gate-f-name').value.trim(),
            code: $('gate-f-code').value.trim() || null,
            description: $('gate-f-description').value.trim() || null,
        };
        if (!body.name) { alert('Numele porții e obligatoriu.'); return; }
        if (!venueIdForGates) { alert('Lipsește venue.'); return; }
        try {
            if (editingGate) {
                await AmbiletAPI.put(`/organizer/venues/${venueIdForGates}/gates/${editingGate.id}`, body);
            } else {
                await AmbiletAPI.post(`/organizer/venues/${venueIdForGates}/gates`, body);
            }
            closeGateModal();
            loadGates();
        } catch (e) {
            alert('Eroare salvare: ' + (e?.message || ''));
        }
    }

    async function deleteGate() {
        if (!editingGate) return;
        if (!confirm('Sigur ștergi această poartă?')) return;
        try {
            await AmbiletAPI.delete(`/organizer/venues/${venueIdForGates}/gates/${editingGate.id}`);
            closeGateModal();
            loadGates();
        } catch (e) {
            alert('Eroare ștergere: ' + (e?.message || ''));
        }
    }

    function setupGatesHandlers() {
        $('gates-add-btn')?.addEventListener('click', () => openGateModal(null));
        $('gate-modal-close')?.addEventListener('click', closeGateModal);
        $('gate-f-cancel')?.addEventListener('click', closeGateModal);
        $('gate-f-save')?.addEventListener('click', saveGate);
        $('gate-f-delete')?.addEventListener('click', deleteGate);
        $('gate-modal')?.addEventListener('click', (e) => { if (e.target === $('gate-modal')) closeGateModal(); });
    }

    let productsCache = [];
    let editingProductId = null;
    const togglePending = new Set();

    const CAT_LABEL = { access: ambIcon('ticket', 'w-3 h-3') + ' Acces', parking: ambIcon('car', 'w-3 h-3') + ' Parcare', rental: ambIcon('sailboat', 'w-3 h-3') + ' Închiriere', activity: ambIcon('target', 'w-3 h-3') + ' Activitate', extra: ambIcon('plus', 'w-3 h-3') + ' Extra', package: ambIcon('gift', 'w-3 h-3') + ' Pachet' };
    const CAT_COLOR = { access: 'blue', parking: 'violet', rental: 'amber', activity: 'emerald', extra: 'slate', package: 'rose' };

    let categoriesCache = [];

    async function loadProducts() {
        if (!currentEventId) return;
        $('pr-loading').classList.remove('hidden');
        $('pr-list').classList.add('hidden');
        $('pr-empty').classList.add('hidden');
        try {
            const [resProducts, resConfig] = await Promise.all([
                AmbiletAPI.get(`/organizer/events/${currentEventId}/leisure/products`),
                AmbiletAPI.get(`/organizer/events/${currentEventId}/leisure/config`),
            ]);
            productsCache = resProducts.data?.products || [];
            categoriesCache = (resConfig.data?.ticket_categories || []).map(c => ({
                id: String(c.id || ''),
                name: c.name || '',
                sort_order: parseInt(c.sort_order ?? 0, 10),
                image: c.image || null,
                image_url: c.image_url || null,
            })).filter(c => {
                const n = typeof c.name === 'string' ? c.name : (c.name?.ro || c.name?.en || '');
                return c.id && n;
            });
            renderCategoryList();
            renderProducts();
        } catch (e) {
            console.error('[leisure-products] load failed', e);
            $('pr-empty').textContent = 'Eroare: ' + (e?.message || '');
            $('pr-empty').classList.remove('hidden');
        } finally {
            $('pr-loading').classList.add('hidden');
        }
    }

    function renderCategoryList() {
        const list = $('cat-list');
        if (!list) return;
        $('cat-count').textContent = categoriesCache.length ? `(${categoriesCache.length})` : '';
        if (!categoriesCache.length) {
            list.innerHTML = '<p class="text-xs text-muted italic py-2">Nicio categorie definită. Adaugă una pentru a grupa biletele pe pagina publică.</p>';
            return;
        }
        const nameRo = (c) => typeof c.name === 'string' ? c.name : (c.name?.ro || '');
        const nameHu = (c) => typeof c.name === 'object' ? (c.name?.hu || '') : (c.translations?.hu || '');
        const nameEn = (c) => typeof c.name === 'object' ? (c.name?.en || '') : (c.translations?.en || '');

        list.innerHTML = categoriesCache.map((c, i) => {
            const imgUrl = c.image_url || (c.image ? c.image : '');
            const hasImg = !!imgUrl;
            return `
            <div class="cat-row p-2 bg-slate-50 rounded-lg" data-cat-idx="${i}">
                <div class="flex items-center gap-2" draggable="true" data-cat-drag>
                    <span class="text-muted text-lg select-none cursor-move" title="Trage pentru a reordona">⋮⋮</span>
                    <!-- Imagine reprezentativa per categorie (afisata pe pagina publica la pasul de alegere categorie) -->
                    <label class="relative w-14 h-14 flex-shrink-0 border-2 border-dashed border-border rounded-lg flex items-center justify-center cursor-pointer hover:border-primary hover:bg-primary/5 transition-colors overflow-hidden" title="${hasImg ? 'Schimbă imaginea' : 'Adaugă imagine reprezentativă (recomandat 400×400px)'}" data-cat-img-zone>
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="absolute inset-0 opacity-0 cursor-pointer" data-cat-img-file>
                        ${hasImg
                            ? `<img src="${escapeHtml(imgUrl)}" class="w-full h-full object-cover" data-cat-img-thumb>`
                            : `<span class="text-xl text-muted" data-cat-img-placeholder>${ambIcon('image', 'w-5 h-5')}</span>`}
                        <span class="hidden absolute inset-0 bg-black/50 text-white text-[10px] flex items-center justify-center" data-cat-img-loading>...</span>
                    </label>
                    <input type="text" data-cat-name data-tr-locale="ro" class="flex-1 px-2 py-1 text-sm border border-border rounded bg-white" placeholder="🇷🇴 ex: Bilete individuale" value="${escapeHtml(nameRo(c))}">
                    <code class="text-[10px] text-muted bg-white border border-border rounded px-1.5 py-1" title="ID intern, folosit la asocierea biletelor. Nu se schimbă după creare.">${escapeHtml(c.id)}</code>
                    <button type="button" data-cat-rm class="text-rose-600 hover:bg-rose-100 px-2 py-1 rounded text-sm" title="Șterge categoria (biletele rămân ne-asignate)">${ambIcon('trash-2', 'w-4 h-4')}</button>
                </div>
                <details class="mt-1.5">
                    <summary class="text-[10px] text-amber-900 cursor-pointer hover:underline pl-7"><span class="inline-flex items-center gap-x-2 align-middle">${ambIcon('globe', 'w-3 h-3')} Traduceri HU + EN (opțional)</span></summary>
                    <div class="grid grid-cols-2 gap-2 mt-1.5 pl-7">
                        <input type="text" data-cat-name data-tr-locale="hu" class="px-2 py-1 text-xs border border-amber-300 rounded bg-white" placeholder="🇭🇺 nume HU" value="${escapeHtml(nameHu(c))}">
                        <input type="text" data-cat-name data-tr-locale="en" class="px-2 py-1 text-xs border border-amber-300 rounded bg-white" placeholder="🇬🇧 EN name" value="${escapeHtml(nameEn(c))}">
                    </div>
                </details>
            </div>
            `;
        }).join('');

        list.querySelectorAll('[data-cat-img-file]').forEach((input) => {
            input.addEventListener('change', async (e) => {
                const file = e.target.files?.[0];
                if (!file) return;
                const row = input.closest('.cat-row');
                const i = parseInt(row.dataset.catIdx, 10);
                if (isNaN(i)) return;
                const loading = row.querySelector('[data-cat-img-loading]');
                if (loading) loading.classList.remove('hidden');
                try {
                    const fd = new FormData();
                    fd.append('image', file);
                    fd.append('type', 'categories');
                    const res = await AmbiletAPI.upload(`/organizer/events/${currentEventId}/leisure/upload-image`, fd);
                    if (res?.success && res.data) {
                        categoriesCache[i].image = res.data.path || null;
                        categoriesCache[i].image_url = res.data.url || null;
                        renderCategoryList();
                    } else {
                        alert('Eroare upload imagine categorie: ' + (res?.message || 'necunoscut'));
                    }
                } catch (err) {
                    console.error('[cat-img-upload]', err);
                    alert('Eroare upload imagine categorie: ' + (err?.message || 'necunoscut'));
                } finally {
                    if (loading) loading.classList.add('hidden');
                }
            });
        });

        list.querySelectorAll('[data-cat-name]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const row = inp.closest('.cat-row');
                const i = parseInt(row.dataset.catIdx, 10);
                const loc = inp.dataset.trLocale;
                const roVal = row.querySelector('[data-cat-name][data-tr-locale="ro"]')?.value || '';
                const huVal = row.querySelector('[data-cat-name][data-tr-locale="hu"]')?.value || '';
                const enVal = row.querySelector('[data-cat-name][data-tr-locale="en"]')?.value || '';
                if (huVal.trim() || enVal.trim()) {
                    categoriesCache[i].name = { ro: roVal, hu: huVal, en: enVal };
                } else {
                    categoriesCache[i].name = roVal;
                }
            });
        });
        list.querySelectorAll('[data-cat-rm]').forEach((btn, i) => {
            btn.addEventListener('click', () => {
                if (!confirm('Ștergi categoria? Biletele asociate vor apărea ne-grupate.')) return;
                categoriesCache.splice(i, 1);
                renderCategoryList();
            });
        });

        let dragIdx = null;
        list.querySelectorAll('[data-cat-drag]').forEach((handle) => {
            handle.addEventListener('dragstart', () => {
                const row = handle.closest('.cat-row');
                dragIdx = parseInt(row.dataset.catIdx, 10);
                row.classList.add('opacity-50');
            });
            handle.addEventListener('dragend', () => {
                const row = handle.closest('.cat-row');
                row.classList.remove('opacity-50');
            });
        });
        list.querySelectorAll('.cat-row').forEach((row) => {
            row.addEventListener('dragover', (e) => { e.preventDefault(); row.classList.add('ring-2','ring-primary'); });
            row.addEventListener('dragleave', () => row.classList.remove('ring-2','ring-primary'));
            row.addEventListener('drop', (e) => {
                e.preventDefault();
                row.classList.remove('ring-2','ring-primary');
                const dropIdx = parseInt(row.dataset.catIdx, 10);
                if (dragIdx === null || dropIdx === dragIdx) return;
                const moved = categoriesCache.splice(dragIdx, 1)[0];
                categoriesCache.splice(dropIdx, 0, moved);
                renderCategoryList();
            });
        });
    }

    function renderCategoryOptions() {
        const sel = $('pr-f-group');
        if (!sel) return;
        const current = sel.value;
        const labelOf = (c) => typeof c.name === 'string' ? c.name : (c.name?.ro || c.name?.en || c.id);
        sel.innerHTML = '<option value="">— Alte produse —</option>' +
            categoriesCache.map(c => `<option value="${escapeHtml(c.id)}">${escapeHtml(labelOf(c))}</option>`).join('');
        sel.value = current;
    }

    function generateCategoryId(name) {
        const slug = (name || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
        const base = slug || 'cat';
        let id = base, n = 2;
        while (categoriesCache.some(c => c.id === id)) {
            id = base + '-' + n; n++;
        }
        return id;
    }

    async function saveCategoriesList() {
        if (!currentEventId) return;
        const cleaned = categoriesCache
            .map((c, i) => {
                let cleanName = c.name;
                if (typeof cleanName === 'object' && cleanName) {
                    const tr = {};
                    for (const loc of ['ro','hu','en']) {
                        const v = (cleanName[loc] || '').trim();
                        if (v) tr[loc] = v;
                    }
                    cleanName = Object.keys(tr).length ? tr : '';
                    if (cleanName && Object.keys(tr).length === 1 && tr.ro) cleanName = tr.ro;
                } else if (typeof cleanName === 'string') {
                    cleanName = cleanName.trim();
                }
                return {
                    id: c.id,
                    name: cleanName,
                    sort_order: (i + 1) * 10,
                    image: c.image || null,
                };
            })
            .filter(c => {
                const n = typeof c.name === 'string' ? c.name : (c.name?.ro || c.name?.en || c.name?.hu || '');
                return c.id && n;
            });
        const btn = $('cat-save-btn');
        const msg = $('cat-msg');
        if (btn) { btn.disabled = true; btn.textContent = 'Se salvează…'; }
        if (msg) msg.classList.add('hidden');
        try {
            await AmbiletAPI.put(`/organizer/events/${currentEventId}/leisure/venue-config`, {
                venue_config: { ticket_categories: cleaned },
            });
            categoriesCache = cleaned;
            renderCategoryList();
            renderProducts();
            if (msg) { msg.textContent = '✓ Categoriile au fost salvate.'; msg.className = 'text-xs text-emerald-700'; msg.classList.remove('hidden'); }
        } catch (e) {
            console.error('[cat-save]', e);
            if (msg) { msg.textContent = 'Eroare la salvare: ' + (e?.message || 'necunoscut'); msg.className = 'text-xs text-rose-600'; msg.classList.remove('hidden'); }
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Salvează categoriile'; }
        }
    }

    function renderProductCardHtml(p) {
        const cat = p.service_category || 'access';
        const color = CAT_COLOR[cat] || 'slate';
        const icon = (p.meta?.icon) || '';
        const inactive = !p.is_active;
        return `<div class="pr-row bg-white border rounded-2xl border-border ${inactive ? 'opacity-60' : ''}" draggable="true" data-product-id="${p.id}">
            <div class="px-5 py-4 flex items-center gap-4">
                <span class="text-muted text-lg select-none cursor-move" title="Trage pentru a reordona">⋮⋮</span>
                <div class="text-2xl">${icon || ambIcon('ticket', 'w-6 h-6 text-primary')}</div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-secondary truncate">${escapeHtml(p.name)}</span>
                        <span class="inline-flex items-center gap-x-2 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-${color}-100 text-${color}-800">${CAT_LABEL[cat] || cat}</span>
                        <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">${p.issuing_company === 'secondary' ? 'SC2' : 'SC1'}</span>
                        ${inactive ? '<span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700">INACTIV</span>' : ''}
                        ${p.sanius_role ? '<span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-sky-100 text-sky-800" title="Produs folosit de circuitul Sanius. E inactiv intenționat; dacă îl activezi apare pe pagina publică.">Sanius</span>' : ''}
                    </div>
                    ${p.description ? `<div class="text-xs text-muted mt-0.5 truncate">${escapeHtml(p.description)}</div>` : ''}
                    <div class="flex items-center gap-x-2 text-xs text-muted mt-1">
                        ${p.daily_capacity ? `${ambIcon('calendar', 'w-3.5 h-3.5')} ${p.daily_capacity}/zi · ` : ''}${p.capacity ? `Stoc total: ${p.capacity}` : 'Stoc nelimitat'}
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-xl font-bold text-${color}-700">${Number(p.price).toFixed(2)}</div>
                    <div class="text-[10px] text-muted">${p.currency || 'RON'} / ${(p.meta?.unit_label) || 'buc'}</div>
                </div>
                <button type="button" role="switch" aria-checked="${inactive ? 'false' : 'true'}" data-toggle-id="${p.id}" ${togglePending.has(p.id) ? 'disabled' : ''}
                        title="${inactive ? 'Inactiv: apasă pentru a activa' : 'Activ: apasă pentru a dezactiva'}"
                        aria-label="${inactive ? 'Activează' : 'Dezactivează'} ${escapeHtml(p.name)}"
                        class="ml-2 relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-200 disabled:opacity-50 disabled:cursor-wait ${inactive ? 'bg-slate-300' : 'bg-primary'}">
                    <span class="inline-block h-5 w-5 rounded-full bg-white shadow transition-transform duration-200 ${inactive ? 'translate-x-0.5' : 'translate-x-[22px]'}"></span>
                </button>
                <button type="button" data-duplicate-id="${p.id}" title="Duplică produsul (copia pornește inactivă)" class="px-3 py-1.5 text-xs font-medium border border-border rounded-lg hover:bg-slate-50 inline-flex items-center gap-x-2 disabled:opacity-50 disabled:cursor-wait">${ambIcon('copy', 'w-3.5 h-3.5')} Duplică</button>
                <button data-edit-id="${p.id}" class="px-3 py-1.5 text-xs font-medium border border-border rounded-lg hover:bg-slate-50">Editează</button>
            </div>
        </div>`;
    }

    function renderProducts() {
        if (!productsCache.length) {
            $('pr-empty').classList.remove('hidden');
            $('pr-list').classList.add('hidden');
            return;
        }
        $('pr-empty').classList.add('hidden');
        $('pr-list').classList.remove('hidden');

        const groupsByCategoryId = {};
        const ungrouped = [];
        for (const p of productsCache) {
            const gid = p.ticket_group;
            const exists = gid && categoriesCache.some(c => c.id === gid);
            if (exists) {
                (groupsByCategoryId[gid] ||= []).push(p);
            } else {
                ungrouped.push(p);
            }
        }

        const labelOf = (c) => typeof c.name === 'string' ? c.name : (c.name?.ro || c.name?.en || c.id);
        const sections = [];
        for (const cat of categoriesCache) {
            const items = groupsByCategoryId[cat.id] || [];
            if (!items.length) continue;
            sections.push({ id: cat.id, name: labelOf(cat), items });
        }
        if (ungrouped.length) {
            sections.push({ id: '__none__', name: 'Alte produse', items: ungrouped });
        }

        $('pr-list').innerHTML = sections.map(sec => `
            <div class="space-y-2" data-cat-section="${escapeHtml(sec.id)}">
                <div class="flex items-center gap-2 mt-3 mb-1">
                    <span class="text-xs uppercase tracking-wider text-muted font-bold">${escapeHtml(sec.name)}</span>
                    <span class="text-[10px] text-muted">(${sec.items.length})</span>
                </div>
                ${sec.items.map(renderProductCardHtml).join('')}
            </div>
        `).join('');

        $('pr-list').querySelectorAll('button[data-edit-id]').forEach(btn => {
            btn.addEventListener('click', () => openProductModal(parseInt(btn.dataset.editId, 10)));
        });
        $('pr-list').querySelectorAll('button[data-toggle-id]').forEach(btn => {
            btn.addEventListener('click', () => toggleProductActive(parseInt(btn.dataset.toggleId, 10)));
        });
        $('pr-list').querySelectorAll('button[data-duplicate-id]').forEach(btn => {
            btn.addEventListener('click', () => duplicateProduct(parseInt(btn.dataset.duplicateId, 10), btn));
        });
        bindProductDragAndDrop();
    }

    // Activare / dezactivare rapida din lista. Schimba doar statusul produsului.
    async function toggleProductActive(id) {
        const p = productsCache.find(x => x.id === id);
        if (!p || togglePending.has(id)) return;
        const next = !p.is_active;
        if (next && p.sanius_role && !confirm(`„${p.name}" e folosit de circuitul Sanius și e inactiv intenționat. Dacă îl activezi, apare pe pagina publică. Continui?`)) return;
        togglePending.add(id);
        p.is_active = next;
        renderProducts();
        try {
            await AmbiletAPI.post(`/organizer/events/${currentEventId}/leisure/products/${id}/status`, { is_active: next });
        } catch (e) {
            p.is_active = !next;
            alert('Nu am putut schimba starea produsului: ' + (e?.message || 'eroare necunoscută'));
        } finally {
            togglePending.delete(id);
            renderProducts();
        }
    }

    // Duplicare: copia pastreaza toate setarile, porneste inactiva si apare sub original.
    async function duplicateProduct(id, btn) {
        const p = productsCache.find(x => x.id === id);
        if (!p || btn.disabled) return;
        let msg = `Duplici „${p.name}"?\n\nCopia păstrează toate setările și pornește inactivă. Nu intră automat în pachete, coduri promo sau circuitul Sanius.`;
        if (p.physical_inventory?.enabled || p.slots_config?.enabled) {
            msg += '\n\nAtenție: produsul are inventar fizic sau sloturi. Copia primește propriul stoc, separat de original. Pentru același obiect la alt preț, folosește o variantă în produsul existent.';
        }
        if (!confirm(msg)) return;
        btn.disabled = true;
        try {
            const res = await AmbiletAPI.post(`/organizer/events/${currentEventId}/leisure/products/${id}/duplicate`, {});
            const newId = res?.data?.product?.id;
            await loadProducts();
            if (newId && productsCache.some(x => x.id === newId)) openProductModal(newId);
        } catch (e) {
            btn.disabled = false;
            alert('Nu am putut duplica produsul: ' + (e?.message || 'eroare necunoscută'));
        }
    }

    function bindProductDragAndDrop() {
        let dragEl = null;
        $('pr-list').querySelectorAll('.pr-row').forEach(row => {
            row.addEventListener('dragstart', () => {
                dragEl = row;
                row.classList.add('opacity-50');
            });
            row.addEventListener('dragend', () => {
                row.classList.remove('opacity-50');
                dragEl = null;
            });
            row.addEventListener('dragover', (e) => { e.preventDefault(); });
            row.addEventListener('drop', async (e) => {
                e.preventDefault();
                if (!dragEl || dragEl === row) return;
                const dragSection = dragEl.closest('[data-cat-section]');
                const dropSection = row.closest('[data-cat-section]');
                if (dragSection !== dropSection) return;
                const rect = row.getBoundingClientRect();
                const before = (e.clientY - rect.top) < (rect.height / 2);
                row.parentNode.insertBefore(dragEl, before ? row : row.nextSibling);
                const allIds = Array.from($('pr-list').querySelectorAll('.pr-row')).map(r => parseInt(r.dataset.productId, 10));
                try {
                    await AmbiletAPI.post(`/organizer/events/${currentEventId}/leisure/products/reorder`, { ids: allIds });
                    const idOrder = new Map(allIds.map((id, i) => [id, i]));
                    productsCache.sort((a, b) => (idOrder.get(a.id) ?? 999) - (idOrder.get(b.id) ?? 999));
                } catch (err) {
                    console.error('[products-reorder]', err);
                    alert('Eroare la salvare ordine: ' + (err?.message || 'necunoscut'));
                    renderProducts();
                }
            });
        });
    }

    function openProductModal(id) {
        editingProductId = id;
        const p = id ? productsCache.find(x => x.id === id) : null;
        $('pr-modal-title').textContent = p ? 'Editează produs' : 'Adaugă produs';
        $('pr-f-name').value = p?.name || '';
        $('pr-f-category').value = p?.service_category || 'access';
        $('pr-f-issuer').value = p?.issuing_company || 'primary';
        renderCategoryOptions();
        $('pr-f-group').value = p?.ticket_group || '';
        $('pr-f-price').value = p ? Number(p.price).toFixed(2) : '';
        $('pr-f-capacity').value = p?.capacity || '';
        $('pr-f-dailycap').value = p?.daily_capacity || '';
        $('pr-f-duration').value = p?.service_duration_minutes || '';
        $('pr-f-icon').value = p?.meta?.icon || '';
        $('pr-f-unit').value = p?.meta?.unit_label || '';
        const imgUrl = p?.meta?.image || p?.meta?.image_url || '';
        $('pr-f-image').value = imgUrl;
        renderProductImagePreview(imgUrl);
        $('pr-f-description').value = p?.description || '';
        $('pr-f-includes').value = Array.isArray(p?.meta?.includes) ? p.meta.includes.join('\n') : (p?.meta?.includes || '');
        $('pr-f-terms').value = p?.usage_terms || '';
        $('pr-f-active').checked = p ? !!p.is_active : true;
        $('pr-f-parking').checked = p ? !!p.is_parking : false;
        $('pr-f-vehicle').checked = p ? !!p.requires_vehicle_info : false;
        $('pr-f-min-qty').value = (p?.min_per_order ?? '');
        $('pr-f-step-qty').value = (p?.meta?.step_qty ?? '');
        $('pr-f-is-group').checked = !!(p?.meta?.is_group_ticket);
        $('pr-f-group-includes-guide').checked = !!(p?.meta?.group_includes_guide);
        $('pr-f-group-guide-label').value = (p?.meta?.group_guide_label || '');
        $('pr-f-group-extra').classList.toggle('hidden', !$('pr-f-is-group').checked);
        $('pr-f-access-req').value = p?.access_requirement || 'none';
        $('pr-f-child').checked = p ? !!p.is_child_ticket : false;
        $('pr-f-pos-price').value = (p?.pos_price !== undefined && p?.pos_price !== null) ? p.pos_price : '';
        $('pr-f-pos-only').checked = p ? !!(p.pos_only ?? p?.meta?.pos_only) : false;
        populateTranslationFields(p?.meta?.translations || {});
        renderBlockRows(Array.isArray(p?.blocked_time_ranges) ? p.blocked_time_ranges : (Array.isArray(p?.meta?.blocked_time_ranges) ? p.meta.blocked_time_ranges : []));
        $('pr-f-delete').classList.toggle('hidden', !p);

        const variants = Array.isArray(p?.variants) ? p.variants : (Array.isArray(p?.meta?.variants) ? p.meta.variants : []);
        renderVariantRows(variants);
        const packageOutputs = Array.isArray(p?.package_outputs) ? p.package_outputs : (Array.isArray(p?.meta?.package_outputs) ? p.meta.package_outputs : []);
        renderPackageRows(packageOutputs);
        const addons = Array.isArray(p?.addons) ? p.addons : (Array.isArray(p?.meta?.addons) ? p.meta.addons : []);
        renderAddonRows(addons);

        const slotsCfg = (p?.slots_config && typeof p.slots_config === 'object') ? p.slots_config : (p?.meta?.slots_config || null);
        const slotsEnabled = !!(slotsCfg && slotsCfg.enabled);
        $('pr-f-slots-enabled').checked = slotsEnabled;
        $('pr-f-slots-fields').classList.toggle('hidden', !slotsEnabled);
        $('pr-f-slots-fields').classList.toggle('grid', slotsEnabled);
        $('pr-f-slot-first').value = slotsCfg?.first_slot || '';
        $('pr-f-slot-last').value = slotsCfg?.last_slot || '';
        $('pr-f-slot-interval').value = slotsCfg?.interval_minutes || '';
        $('pr-f-slot-duration').value = slotsCfg?.duration_minutes || '';
        $('pr-f-slot-capacity').value = slotsCfg?.capacity_per_slot || '';
        $('pr-f-slot-pricing').value = slotsCfg?.unit_pricing || 'per_person';

        const physCfg = (p?.physical_inventory && typeof p.physical_inventory === 'object') ? p.physical_inventory : (p?.meta?.physical_inventory || null);
        const physEnabled = !!(physCfg && physCfg.enabled);
        $('pr-f-physical-enabled').checked = physEnabled;
        $('pr-f-physical-fields').classList.toggle('hidden', !physEnabled);
        $('pr-f-physical-count').value = physCfg?.count || '';

        updateVariantsVisibility();

        $('pr-modal').classList.remove('hidden');
        $('pr-modal').classList.add('flex');
    }

    function updateVariantsVisibility() {
        const cat = $('pr-f-category').value;
        const show = (cat === 'rental' || cat === 'activity');
        $('pr-f-variants-wrap').classList.toggle('hidden', !show);
        $('pr-f-package-wrap').classList.toggle('hidden', cat !== 'package');
        $('pr-f-addons-wrap').classList.toggle('hidden', !(cat === 'access' || cat === 'rental' || cat === 'activity'));
        $('pr-f-slots-wrap').classList.toggle('hidden', !show);
        $('pr-f-physical-wrap').classList.toggle('hidden', !show);
        $('pr-f-access-req-wrap').classList.toggle('hidden', !show);
        $('pr-f-blocks-wrap').classList.toggle('hidden', !show);
        $('pr-f-child-wrap').classList.toggle('hidden', cat !== 'access');
        const isPkg = (cat === 'package');
        const pkgHiddenFields = ['pr-f-parking', 'pr-f-vehicle'];
        pkgHiddenFields.forEach(id => {
            const el = $(id);
            if (el && el.closest('label')) el.closest('label').classList.toggle('hidden', isPkg);
        });
        const mixOpt = document.querySelector('#pr-f-issuer option[value="mix"]');
        if (mixOpt) {
            mixOpt.hidden = !isPkg;
            mixOpt.disabled = !isPkg;
        }
        if (!isPkg && $('pr-f-issuer').value === 'mix') {
            $('pr-f-issuer').value = 'primary';
        }
        if (isPkg) updatePackageSavings();
    }

    function makeBlockRow(b) {
        b = b || {};
        const row = document.createElement('div');
        row.className = 'p-2 bg-slate-50 rounded-lg';
        row.innerHTML = `
            <div class="grid grid-cols-12 gap-2 items-center">
                <input type="date" data-bl="date" value="${escapeHtml(b.date || '')}" required class="col-span-3 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="time" data-bl="start_time" value="${escapeHtml(b.start_time || '')}" required class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="time" data-bl="end_time" value="${escapeHtml(b.end_time || '')}" required class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="text" data-bl="reason" placeholder="Motiv (ex: Grup privat)" maxlength="200" value="${escapeHtml(b.reason || '')}" class="col-span-4 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <button type="button" data-bl-rm class="col-span-1 text-xs text-rose-600 hover:bg-rose-100 rounded px-1.5 py-1">${ambIcon('trash-2', 'w-3.5 h-3.5')}</button>
            </div>
        `;
        row.querySelector('[data-bl-rm]').addEventListener('click', () => row.remove());
        return row;
    }
    function renderBlockRows(ranges) {
        const list = $('pr-f-blocks-list');
        list.innerHTML = '';
        (ranges || []).forEach(b => list.appendChild(makeBlockRow(b)));
    }

    function populateTranslationFields(translations) {
        translations = (translations && typeof translations === 'object') ? translations : {};
        ['hu', 'en'].forEach(loc => {
            document.querySelectorAll(`.pr-f-tr-input[data-tr-locale="${loc}"]`).forEach(inp => {
                const field = inp.dataset.trField;
                let value = (translations[field] && translations[field][loc] !== undefined) ? translations[field][loc] : '';
                if (field === 'includes' && Array.isArray(value)) value = value.join('\n');
                inp.value = value || '';
            });
        });
        $('pr-f-tr-fields').classList.add('hidden');
        const chev = $('pr-f-tr-chevron');
        if (chev) chev.classList.remove('rotate-180');
    }

    function collectTranslationFields() {
        const out = {};
        const fields = ['name', 'description', 'unit_label', 'includes', 'usage_terms'];
        fields.forEach(field => {
            ['hu', 'en'].forEach(loc => {
                const inp = document.querySelector(`.pr-f-tr-input[data-tr-field="${field}"][data-tr-locale="${loc}"]`);
                if (!inp) return;
                const raw = (inp.value || '').trim();
                if (!raw) return;
                if (!out[field]) out[field] = {};
                if (field === 'includes') {
                    out[field][loc] = raw.split('\n').map(s => s.trim()).filter(s => s);
                } else {
                    out[field][loc] = raw;
                }
            });
        });
        return Object.keys(out).length > 0 ? out : null;
    }
    function collectBlockedRanges() {
        const out = [];
        $('pr-f-blocks-list').querySelectorAll(':scope > div').forEach(row => {
            const item = {};
            row.querySelectorAll('[data-bl]').forEach(el => {
                const k = el.dataset.bl;
                let v = el.value;
                if (typeof v === 'string') v = v.trim();
                if (v !== '' && v !== null && v !== undefined) item[k] = v;
            });
            if (!item.date || !item.start_time || !item.end_time) return;
            out.push(item);
        });
        return out;
    }

    function makeAddonRow(a) {
        a = a || {};
        const row = document.createElement('div');
        row.className = 'p-2 bg-slate-50 rounded-lg';
        row.innerHTML = `
            <div class="grid grid-cols-12 gap-2 items-center">
                <input type="text" data-ao="id" placeholder="slug (tractare)" maxlength="32" value="${escapeHtml(a.id || '')}" class="col-span-3 px-2 py-1.5 text-xs border border-border rounded bg-white">
                <input type="text" data-ao="label" placeholder="Etichetă (Tractare extra)" required value="${escapeHtml(a.label || '')}" class="col-span-3 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-ao="price" placeholder="RON/buc" min="0" step="0.01" required value="${a.price ?? ''}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-ao="included_qty" placeholder="Gratuite/bilet" min="0" value="${a.included_qty ?? 0}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white" title="Câte sunt gratuite per bilet cumpărat">
                <input type="number" data-ao="max_per_unit" placeholder="Max plătite/bilet" min="0" value="${a.max_per_unit ?? 5}" class="col-span-1 px-2 py-1.5 text-sm border border-border rounded bg-white" title="Câte se pot adăuga plătit pe lângă cele incluse">
                <button type="button" data-ao-rm class="col-span-1 text-xs text-rose-600 hover:bg-rose-100 rounded px-1.5 py-1">${ambIcon('trash-2', 'w-3.5 h-3.5')}</button>
            </div>
        `;
        row.querySelector('[data-ao-rm]').addEventListener('click', () => row.remove());
        return row;
    }

    function renderAddonRows(addons) {
        const list = $('pr-f-addons-list');
        list.innerHTML = '';
        (addons || []).forEach(a => list.appendChild(makeAddonRow(a)));
    }

    function collectAddons() {
        const out = [];
        $('pr-f-addons-list').querySelectorAll(':scope > div').forEach(row => {
            const item = {};
            row.querySelectorAll('[data-ao]').forEach(el => {
                const k = el.dataset.ao;
                let v = el.value;
                if (typeof v === 'string') v = v.trim();
                if (v !== '' && v !== null && v !== undefined) item[k] = v;
            });
            if (!item.label) return;
            if (!item.id) item.id = item.label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 32) || ('a' + Date.now());
            if (item.price) item.price = parseFloat(item.price);
            item.included_qty = parseInt(item.included_qty || 0, 10);
            item.max_per_unit = parseInt(item.max_per_unit || 5, 10);
            out.push(item);
        });
        return out;
    }

    function makePackageRow(o) {
        o = o || {};
        const row = document.createElement('div');
        row.className = 'p-2 bg-slate-50 rounded-lg';
        const opts = productsCache
            .filter(p => p.service_category !== 'package' && p.id !== editingProductId)
            .map(p => `<option value="${p.id}" ${o.ticket_type_id == p.id ? 'selected' : ''}>${escapeHtml(p.name)}${p.service_category ? ' (' + p.service_category + ')' : ''}</option>`)
            .join('');
        row.innerHTML = `
            <div class="grid grid-cols-12 gap-2 items-center">
                <select data-pkg="ticket_type_id" class="col-span-5 px-2 py-1.5 text-sm border border-border rounded bg-white">
                    <option value="">— Selectează component —</option>
                    ${opts}
                </select>
                <input type="text" data-pkg="variant_id" placeholder="Variantă" maxlength="32" value="${escapeHtml(o.variant_id || '')}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-pkg="qty" placeholder="Cant." min="1" value="${o.qty ?? 1}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-pkg="price" placeholder="Aloc. (RON)" min="0" step="0.01" value="${o.price != null ? o.price : ''}" title="Cât din prețul pachetului se alocă acestei componente. Suma tuturor = prețul pachetului." class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <button type="button" data-pkg-rm class="col-span-1 text-xs text-rose-600 hover:bg-rose-100 rounded px-1.5 py-1">${ambIcon('trash-2', 'w-3.5 h-3.5')}</button>
            </div>
            <div class="mt-1 flex items-center justify-between text-[10px] text-muted px-1">
                <span data-pkg-issuer-badge>&nbsp;</span>
                <button type="button" data-pkg-autofill class="text-primary hover:underline" title="Alocă suma proporțional cu prețurile componentelor">Auto-alocare</button>
            </div>
        `;
        row.querySelector('[data-pkg-rm]').addEventListener('click', () => { row.remove(); updatePackageSavings(); });
        row.querySelectorAll('[data-pkg]').forEach(el => el.addEventListener('input', updatePackageSavings));
        row.querySelectorAll('[data-pkg]').forEach(el => el.addEventListener('change', updatePackageSavings));
        return row;
    }

    function renderPackageRows(outputs) {
        const list = $('pr-f-package-list');
        list.innerHTML = '';
        (outputs || []).forEach(o => list.appendChild(makePackageRow(o)));
        updatePackageSavings();
    }

    function collectPackageOutputs() {
        const out = [];
        $('pr-f-package-list').querySelectorAll(':scope > div').forEach(row => {
            const item = {};
            row.querySelectorAll('[data-pkg]').forEach(el => {
                const k = el.dataset.pkg;
                let v = el.value;
                if (typeof v === 'string') v = v.trim();
                if (v !== '' && v !== null && v !== undefined) item[k] = v;
            });
            if (!item.ticket_type_id) return;
            item.ticket_type_id = parseInt(item.ticket_type_id, 10);
            item.qty = Math.max(1, parseInt(item.qty || 1, 10));
            if (!item.variant_id) delete item.variant_id;
            if (item.price !== undefined && item.price !== '') {
                const px = parseFloat(item.price);
                if (!Number.isNaN(px) && px >= 0) item.price = Math.round(px * 100) / 100;
                else delete item.price;
            } else {
                delete item.price;
            }
            out.push(item);
        });
        return out;
    }

    function updatePackageSavings() {
        const outputs = collectPackageOutputs();
        const price = parseFloat($('pr-f-price').value) || 0;
        const issuer = $('pr-f-issuer').value;
        let sum = 0;
        let allocSum = 0;
        let allocCount = 0;

        $('pr-f-package-list').querySelectorAll(':scope > div').forEach((row, idx) => {
            const sel = row.querySelector('[data-pkg="ticket_type_id"]');
            const badge = row.querySelector('[data-pkg-issuer-badge]');
            if (!sel || !badge) return;
            const compId = parseInt(sel.value, 10) || 0;
            const comp = productsCache.find(p => p.id === compId);
            if (comp) {
                const comp_issuer = comp.issuing_company || 'primary';
                const lbl = comp_issuer === 'secondary' ? 'SC2' : (comp_issuer === 'mix' ? 'MIX' : 'SC1');
                const cls = comp_issuer === 'secondary' ? 'text-accent' : (comp_issuer === 'mix' ? 'text-amber-700' : 'text-primary');
                badge.innerHTML = `<span class="font-semibold ${cls}">${lbl}</span> · preț unitar: ${(parseFloat(comp.price || 0)).toFixed(2)} RON`;
            } else {
                badge.innerHTML = '';
            }
        });

        outputs.forEach(o => {
            const comp = productsCache.find(p => p.id === o.ticket_type_id);
            if (!comp) return;
            let unit = parseFloat(comp.price || 0);
            if (o.variant_id && Array.isArray(comp.variants)) {
                const v = comp.variants.find(x => x.id === o.variant_id);
                if (v) unit = parseFloat(v.price);
            }
            sum += unit * o.qty;
            if (typeof o.price === 'number' && o.price >= 0) { allocSum += o.price; allocCount++; }
        });
        const savings = sum - price;
        const wrap = $('pr-f-package-savings');
        if (!wrap) return;

        let html = '';
        if (sum > 0 && price > 0) {
            const pct = sum > 0 ? Math.round((savings / sum) * 100) : 0;
            html = `Suma componentelor: <strong>${sum.toFixed(2)} RON</strong> · ` +
                (savings > 0
                    ? `Economisești <strong class="text-emerald-700">${savings.toFixed(2)} RON</strong> (${pct}%)`
                    : (savings < 0
                        ? `<span class="text-amber-700">Prețul pachetului e mai mare decât suma componentelor (+${Math.abs(savings).toFixed(2)} RON)</span>`
                        : `Preț egal cu suma componentelor`));
        }

        if (allocCount > 0 || issuer === 'mix') {
            const delta = Math.round((allocSum - price) * 100) / 100;
            const ok = Math.abs(delta) < 0.01 && allocCount === outputs.length;
            const badge = ok
                ? `<span class="text-emerald-700 font-semibold">✓ Alocare corectă</span>`
                : (Math.abs(delta) < 0.01
                    ? `<span class="text-amber-700 inline-flex items-center gap-x-2">${ambIcon('triangle-alert', 'w-3.5 h-3.5')} ${outputs.length - allocCount} componente fără alocare</span>`
                    : (delta > 0
                        ? `<span class="text-rose-700 font-semibold inline-flex items-center gap-x-2">${ambIcon('triangle-alert', 'w-3.5 h-3.5')} Alocat +${delta.toFixed(2)} RON peste prețul pachetului</span>`
                        : `<span class="text-rose-700 font-semibold inline-flex items-center gap-x-2">${ambIcon('triangle-alert', 'w-3.5 h-3.5')} Mai trebuie alocați ${Math.abs(delta).toFixed(2)} RON</span>`));
            html += (html ? '<br>' : '') + `Alocare pachet: <strong>${allocSum.toFixed(2)}</strong> / ${price.toFixed(2)} RON · ${badge}`;
        }

        if (html) { wrap.classList.remove('hidden'); wrap.innerHTML = html; }
        else { wrap.classList.add('hidden'); }

        const hint = $('pr-f-issuer-mix-hint');
        if (hint) hint.classList.toggle('hidden', issuer !== 'mix');
    }

    function autoAllocatePackagePrices() {
        const price = parseFloat($('pr-f-price').value) || 0;
        if (price <= 0) { alert('Setează întâi prețul pachetului.'); return; }
        const rows = Array.from($('pr-f-package-list').querySelectorAll(':scope > div'));
        const refs = rows.map(row => {
            const compId = parseInt(row.querySelector('[data-pkg="ticket_type_id"]').value, 10) || 0;
            const qty = Math.max(1, parseInt(row.querySelector('[data-pkg="qty"]').value || 1, 10));
            const variantId = row.querySelector('[data-pkg="variant_id"]').value?.trim() || '';
            const comp = productsCache.find(p => p.id === compId);
            let unit = comp ? parseFloat(comp.price || 0) : 0;
            if (comp && variantId && Array.isArray(comp.variants)) {
                const v = comp.variants.find(x => x.id === variantId);
                if (v) unit = parseFloat(v.price);
            }
            return { row, ref: unit * qty };
        });
        const totalRef = refs.reduce((a, b) => a + b.ref, 0);
        if (totalRef <= 0) { alert('Componentele nu au preț de referință.'); return; }
        let allocated = 0;
        refs.forEach((r, idx) => {
            let val;
            if (idx === refs.length - 1) val = Math.round((price - allocated) * 100) / 100;
            else { val = Math.round((price * r.ref / totalRef) * 100) / 100; allocated += val; }
            const inp = r.row.querySelector('[data-pkg="price"]');
            if (inp) inp.value = val.toFixed(2);
        });
        updatePackageSavings();
    }

    function makeVariantRow(v) {
        v = v || {};
        const row = document.createElement('div');
        row.className = 'p-2 bg-slate-50 rounded-lg';
        row.innerHTML = `
            <div class="grid grid-cols-12 gap-2 items-center">
                <input type="text" data-vr="id" placeholder="slug (30m)" maxlength="32" value="${escapeHtml(v.id || '')}" class="col-span-3 px-2 py-1.5 text-xs border border-border rounded bg-white">
                <input type="text" data-vr="label" placeholder="Etichetă (30 minute)" required value="${escapeHtml(v.label || '')}" class="col-span-4 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-vr="duration_minutes" placeholder="min" min="0" value="${v.duration_minutes ?? ''}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <input type="number" data-vr="price" placeholder="RON" min="0" step="0.01" required value="${v.price ?? ''}" class="col-span-2 px-2 py-1.5 text-sm border border-border rounded bg-white">
                <button type="button" data-vr-rm class="col-span-1 text-xs text-rose-600 hover:bg-rose-100 rounded px-1.5 py-1">${ambIcon('trash-2', 'w-3.5 h-3.5')}</button>
            </div>
        `;
        row.querySelector('[data-vr-rm]').addEventListener('click', () => row.remove());
        return row;
    }

    function renderVariantRows(variants) {
        const list = $('pr-f-variants-list');
        list.innerHTML = '';
        (variants || []).forEach(v => list.appendChild(makeVariantRow(v)));
    }

    function collectVariants() {
        const out = [];
        $('pr-f-variants-list').querySelectorAll(':scope > div').forEach(row => {
            const item = {};
            row.querySelectorAll('[data-vr]').forEach(el => {
                const k = el.dataset.vr;
                let v = el.value;
                if (typeof v === 'string') v = v.trim();
                if (v !== '' && v !== null && v !== undefined) item[k] = v;
            });
            if (!item.label) return;
            if (!item.id) item.id = item.label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 32) || ('v' + Date.now());
            if (item.price) item.price = parseFloat(item.price);
            if (item.duration_minutes) item.duration_minutes = parseInt(item.duration_minutes, 10);
            out.push(item);
        });
        return out;
    }
    function closeProductModal() {
        $('pr-modal').classList.add('hidden');
        $('pr-modal').classList.remove('flex');
        editingProductId = null;
    }

    function renderProductImagePreview(url) {
        const empty = $('pr-f-image-empty');
        const preview = $('pr-f-image-preview');
        const upl = $('pr-f-image-uploading');
        const thumb = $('pr-f-image-thumb');
        if (upl) upl.classList.add('hidden');
        if (url) {
            if (thumb) thumb.src = url;
            if (empty) empty.classList.add('hidden');
            if (preview) preview.classList.remove('hidden');
        } else {
            if (thumb) thumb.src = '';
            if (empty) empty.classList.remove('hidden');
            if (preview) preview.classList.add('hidden');
        }
    }

    async function handleImageFile(file) {
        if (!file || !currentEventId) return;
        if (file.size > 10 * 1024 * 1024) {
            alert('Imagine prea mare (max 10MB).');
            return;
        }
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
            alert('Format invalid. Acceptate: JPG, PNG, WebP.');
            return;
        }
        const empty = $('pr-f-image-empty');
        const upl = $('pr-f-image-uploading');
        if (empty) empty.classList.add('hidden');
        if (upl) upl.classList.remove('hidden');
        try {
            const fd = new FormData();
            fd.append('image', file);
            const res = await AmbiletAPI.upload(`/organizer/events/${currentEventId}/leisure/upload-image`, fd);
            const url = res?.data?.url || res?.url || '';
            if (!url) throw new Error('Upload reușit dar fără URL');
            $('pr-f-image').value = url;
            renderProductImagePreview(url);
        } catch (e) {
            console.error('[leisure-upload]', e);
            alert('Eroare la upload: ' + (e?.message || 'necunoscut'));
            renderProductImagePreview($('pr-f-image').value || '');
        }
    }

    async function saveProduct() {
        const includesText = $('pr-f-includes').value.trim();
        const includes = includesText ? includesText.split('\n').map(s => s.trim()).filter(Boolean) : [];
        const cat = $('pr-f-category').value;
        const variants = (cat === 'rental' || cat === 'activity') ? collectVariants() : [];
        const packageOutputs = (cat === 'package') ? collectPackageOutputs() : [];
        const addons = (cat === 'access' || cat === 'rental' || cat === 'activity') ? collectAddons() : [];
        const body = {
            name: $('pr-f-name').value.trim(),
            service_category: cat,
            issuing_company: $('pr-f-issuer').value,
            ticket_group: $('pr-f-group').value || null,
            price: parseFloat($('pr-f-price').value) || 0,
            capacity: $('pr-f-capacity').value ? parseInt($('pr-f-capacity').value, 10) : null,
            daily_capacity: $('pr-f-dailycap').value ? parseInt($('pr-f-dailycap').value, 10) : null,
            service_duration_minutes: $('pr-f-duration').value ? parseInt($('pr-f-duration').value, 10) : null,
            description: $('pr-f-description').value.trim() || null,
            usage_terms: $('pr-f-terms').value.trim() || null,
            is_active: $('pr-f-active').checked,
            is_parking: $('pr-f-parking').checked,
            requires_vehicle_info: $('pr-f-vehicle').checked,
            requires_access_ticket: ($('pr-f-access-req').value || 'none') !== 'none',
            min_per_order: $('pr-f-min-qty').value !== '' ? Math.max(1, parseInt($('pr-f-min-qty').value, 10)) : null,
            meta: {
                icon: $('pr-f-icon').value.trim() || null,
                unit_label: $('pr-f-unit').value.trim() || null,
                image: $('pr-f-image').value.trim() || null,
                pos_price: $('pr-f-pos-price').value !== '' ? parseFloat($('pr-f-pos-price').value) : null,
                pos_only: $('pr-f-pos-only').checked,
                is_child_ticket: $('pr-f-child').checked,
                access_requirement: $('pr-f-access-req').value || 'none',
                step_qty: $('pr-f-step-qty').value !== '' ? Math.max(1, parseInt($('pr-f-step-qty').value, 10)) : null,
                is_group_ticket: $('pr-f-is-group').checked,
                group_includes_guide: $('pr-f-is-group').checked && $('pr-f-group-includes-guide').checked,
                group_guide_label: ($('pr-f-is-group').checked && $('pr-f-group-includes-guide').checked)
                    ? ($('pr-f-group-guide-label').value.trim() || 'Ghid grup')
                    : null,
                blocked_time_ranges: collectBlockedRanges(),
                includes,
                variants,
                addons,
                package_outputs: packageOutputs,
                slots_config: $('pr-f-slots-enabled').checked ? {
                    enabled: true,
                    first_slot: $('pr-f-slot-first').value.trim() || '09:00',
                    last_slot: $('pr-f-slot-last').value.trim() || '18:00',
                    interval_minutes: parseInt($('pr-f-slot-interval').value || 30, 10),
                    duration_minutes: parseInt($('pr-f-slot-duration').value || 30, 10),
                    capacity_per_slot: parseInt($('pr-f-slot-capacity').value || 1, 10),
                    unit_pricing: $('pr-f-slot-pricing').value || 'per_person',
                } : null,
                physical_inventory: $('pr-f-physical-enabled').checked ? {
                    enabled: true,
                    count: parseInt($('pr-f-physical-count').value || 1, 10),
                } : null,
                translations: collectTranslationFields(),
            },
        };
        if (!body.name) { alert('Numele produsului e obligatoriu.'); return; }
        try {
            if (editingProductId) {
                await AmbiletAPI.put(`/organizer/events/${currentEventId}/leisure/products/${editingProductId}`, body);
            } else {
                await AmbiletAPI.post(`/organizer/events/${currentEventId}/leisure/products`, body);
            }
            closeProductModal();
            loadProducts();
        } catch (e) {
            alert('Eroare salvare: ' + (e?.message || ''));
        }
    }

    async function deleteProduct() {
        if (!editingProductId) return;
        if (!confirm('Sigur ștergi acest produs? (Dacă există bilete vândute deja, doar dezactivează-l.)')) return;
        try {
            await AmbiletAPI.delete(`/organizer/events/${currentEventId}/leisure/products/${editingProductId}`);
            closeProductModal();
            loadProducts();
        } catch (e) {
            alert('Eroare ștergere: ' + (e?.message || ''));
        }
    }

    function setupProductsHandlers() {
        const addBtn = $('pr-add-btn'); if (addBtn) addBtn.addEventListener('click', () => openProductModal(null));
        const catAdd = $('cat-add-btn'); if (catAdd) catAdd.addEventListener('click', () => {
            const name = prompt('Nume categorie nouă (ex: Bilete individuale):', '');
            if (!name || !name.trim()) return;
            categoriesCache.push({ id: generateCategoryId(name.trim()), name: name.trim(), sort_order: (categoriesCache.length + 1) * 10 });
            renderCategoryList();
        });
        const catSave = $('cat-save-btn'); if (catSave) catSave.addEventListener('click', saveCategoriesList);
        const closeBtn = $('pr-modal-close'); if (closeBtn) closeBtn.addEventListener('click', closeProductModal);
        const cancelBtn = $('pr-f-cancel'); if (cancelBtn) cancelBtn.addEventListener('click', closeProductModal);

        const imgZone = $('pr-f-image-zone');
        const imgFileInput = $('pr-f-image-file');
        const imgRemoveBtn = $('pr-f-image-remove');
        if (imgFileInput) imgFileInput.addEventListener('change', (e) => handleImageFile(e.target.files?.[0]));
        if (imgZone) {
            imgZone.addEventListener('dragover', (e) => { e.preventDefault(); imgZone.classList.add('bg-primary/10', 'border-primary'); });
            imgZone.addEventListener('dragleave', () => { imgZone.classList.remove('bg-primary/10', 'border-primary'); });
            imgZone.addEventListener('drop', (e) => {
                e.preventDefault();
                imgZone.classList.remove('bg-primary/10', 'border-primary');
                const f = e.dataTransfer?.files?.[0];
                if (f) handleImageFile(f);
            });
        }
        if (imgRemoveBtn) imgRemoveBtn.addEventListener('click', () => {
            $('pr-f-image').value = '';
            renderProductImagePreview('');
        });
        const saveBtn = $('pr-f-save'); if (saveBtn) saveBtn.addEventListener('click', saveProduct);
        const delBtn = $('pr-f-delete'); if (delBtn) delBtn.addEventListener('click', deleteProduct);
        const grpToggle = $('pr-f-is-group');
        if (grpToggle) grpToggle.addEventListener('change', () => {
            $('pr-f-group-extra').classList.toggle('hidden', !grpToggle.checked);
        });
        const varAdd = $('pr-f-variant-add'); if (varAdd) varAdd.addEventListener('click', () => $('pr-f-variants-list').appendChild(makeVariantRow({})));
        const catSel = $('pr-f-category'); if (catSel) catSel.addEventListener('change', updateVariantsVisibility);
        const pkgAdd = $('pr-f-package-add'); if (pkgAdd) pkgAdd.addEventListener('click', () => { $('pr-f-package-list').appendChild(makePackageRow({})); updatePackageSavings(); });
        const priceInp = $('pr-f-price'); if (priceInp) priceInp.addEventListener('input', updatePackageSavings);
        const issuerSel = $('pr-f-issuer'); if (issuerSel) issuerSel.addEventListener('change', updatePackageSavings);
        const pkgList = $('pr-f-package-list');
        if (pkgList) pkgList.addEventListener('click', (e) => {
            if (e.target && e.target.matches('[data-pkg-autofill]')) autoAllocatePackagePrices();
        });
        const aoAdd = $('pr-f-addon-add'); if (aoAdd) aoAdd.addEventListener('click', () => $('pr-f-addons-list').appendChild(makeAddonRow({})));
        const blAdd = $('pr-f-block-add'); if (blAdd) blAdd.addEventListener('click', () => $('pr-f-blocks-list').appendChild(makeBlockRow({})));
        const slotsToggle = $('pr-f-slots-enabled'); if (slotsToggle) slotsToggle.addEventListener('change', e => {
            $('pr-f-slots-fields').classList.toggle('hidden', !e.target.checked);
            $('pr-f-slots-fields').classList.toggle('grid', e.target.checked);
        });
        const physToggle = $('pr-f-physical-enabled'); if (physToggle) physToggle.addEventListener('change', e => $('pr-f-physical-fields').classList.toggle('hidden', !e.target.checked));
    }

    let currentVenueConfig = {};

    function hydrateContentForm() {
        const ev = leisureEvents.find(e => e.id === currentEventId);
        if (!ev) return;
        currentVenueConfig = ev.venue_config || {};

        const adminLink = $('admin-edit-link');
        if (adminLink && ev.slug) adminLink.href = `/bilete/${ev.slug}-${ev.id}?preview=1`;

        document.querySelectorAll('[data-vc]').forEach((input) => {
            const key = input.dataset.vc;
            input.value = currentVenueConfig[key] || '';
        });

        document.querySelectorAll('[data-vc-list]').forEach((input) => {
            const key = input.dataset.vcList;
            const arr = Array.isArray(currentVenueConfig[key]) ? currentVenueConfig[key] : [];
            input.value = arr.join(', ');
        });

        document.querySelectorAll('[data-vc-nested]').forEach((input) => {
            const path = input.dataset.vcNested.split('.');
            let val = currentVenueConfig;
            for (const p of path) val = (val && val[p]) ? val[p] : '';
            input.value = typeof val === 'string' ? val : '';
        });

        document.querySelectorAll('[data-vc-list-nested]').forEach((input) => {
            const path = input.dataset.vcListNested.split('.');
            let val = currentVenueConfig;
            for (const p of path) val = (val && val[p] !== undefined) ? val[p] : null;
            input.value = Array.isArray(val) ? val.join(', ') : '';
        });

        const toArr = (v) => Array.isArray(v) ? v : (v && typeof v === 'object' ? Object.values(v) : []);

        const faqList = $('faq-list');
        if (faqList) {
            faqList.innerHTML = '';
            const faqs = toArr(currentVenueConfig.faqs);
            faqs.forEach((f, i) => faqList.appendChild(makeFaqRow(f.q || '', f.a || '', i, f.translations || {})));
            if (faqs.length === 0) faqList.appendChild(makeFaqRow('', '', 0));
        }

        const statsList = $('stats-list');
        if (statsList) {
            statsList.innerHTML = '';
            const stats = toArr(currentVenueConfig.stats_highlights);
            stats.forEach((s, i) => statsList.appendChild(makeStatRow(s.value || '', s.label || '', i, s.translations || {})));
            if (stats.length === 0) statsList.appendChild(makeStatRow('', '', 0));
        }

        hydrateRepeater('attractions-list', currentVenueConfig.attractions, makeAttractionRow);
        hydrateRepeater('trails-list', currentVenueConfig.trails, makeTrailRow);
        hydrateRepeater('gallery-list', currentVenueConfig.gallery, makeGalleryRow);
        hydrateRepeater('videos-list', currentVenueConfig.videos, makeVideoRow);
        hydrateRepeater('pois-list', (currentVenueConfig.map_config && currentVenueConfig.map_config.pois) || currentVenueConfig.map_pois, makePoiRow);
        hydrateRepeater('hotels-list', currentVenueConfig.nearby_hotels, makeHotelRow);
        hydrateRepeater('flora-list', currentVenueConfig.flora || currentVenueConfig.flora_species, makeFloraRow);
        hydrateRepeater('seasons-list', currentVenueConfig.seasons, makeSeasonRow);
        hydrateRepeater('getting-list', currentVenueConfig.getting_there, makeGettingRow);
    }

    function hydrateRepeater(listId, data, factory) {
        const list = $(listId);
        if (!list) return;
        list.innerHTML = '';
        let items = [];
        if (Array.isArray(data)) {
            items = data;
        } else if (data && typeof data === 'object') {
            items = Object.values(data);
        }
        items.forEach((item) => list.appendChild(factory(item || {})));
    }

    function makeFaqRow(q, a, idx, translations) {
        const wrap = document.createElement('div');
        wrap.className = 'p-3 bg-slate-50 rounded-lg space-y-2';
        const trData = { translations: translations || {} };
        wrap.innerHTML = `
            <div class="flex items-start gap-2">
                <input type="text" class="faq-q flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Întrebare" value="${escapeHtml(q)}">
                <button type="button" class="faq-remove p-2 text-error hover:bg-red-100 rounded-lg">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22"/></svg>
                </button>
            </div>
            <textarea class="faq-a w-full px-3 py-2 border border-border rounded-lg bg-white text-sm" rows="2" placeholder="Răspuns (poate conține HTML simplu)">${escapeHtml(a)}</textarea>
            ${makeTranslationFields(trData, [
                {key: 'q', label: 'Întrebare'},
                {key: 'a', label: 'Răspuns', type: 'textarea'},
            ])}
        `;
        wrap.querySelector('.faq-remove').addEventListener('click', () => wrap.remove());
        return wrap;
    }

    function makeStatRow(value, label, idx, translations) {
        const wrap = document.createElement('div');
        wrap.className = 'p-2 bg-slate-50 rounded-lg';
        const trData = { translations: translations || {} };
        wrap.innerHTML = `
            <div class="flex items-start gap-2">
                <input type="text" class="stat-value flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Valoare (ex: 30k, 950m)" value="${escapeHtml(value)}">
                <input type="text" class="stat-label flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Etichetă (ex: Ani de la formare)" value="${escapeHtml(label)}">
                <button type="button" class="stat-remove p-2 text-error hover:bg-red-100 rounded-lg">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22"/></svg>
                </button>
            </div>
            ${makeTranslationFields(trData, [{key: 'label', label: 'Etichetă'}])}
        `;
        wrap.querySelector('.stat-remove').addEventListener('click', () => wrap.remove());
        return wrap;
    }

    function repWrap(html, onRemove) {
        const wrap = document.createElement('div');
        wrap.className = 'p-3 bg-slate-50 rounded-lg';
        wrap.innerHTML = html;
        const rm = wrap.querySelector('[data-rm]');
        if (rm) rm.addEventListener('click', () => { if (onRemove) onRemove(wrap); wrap.remove(); });
        return wrap;
    }
    function repAttr(name, value) { return `data-rep="${name}" value="${escapeHtml(value ?? '')}"`; }

    function getNested(obj, pathStr) {
        if (!obj) return '';
        const parts = pathStr.split('.');
        let cur = obj;
        for (const p of parts) {
            if (cur && typeof cur === 'object' && p in cur) cur = cur[p];
            else return '';
        }
        return (cur === null || cur === undefined) ? '' : cur;
    }

    function makeTranslationFields(d, fields) {
        const inputs = ['hu', 'en'].map(loc => {
            const flag = loc === 'hu' ? ambIcon('flag-hu', 'w-3.5 h-2.5 rounded-sm') + ' HU' : ambIcon('flag-gb', 'w-3.5 h-2.5 rounded-sm') + ' EN';
            const items = fields.map(f => {
                const value = escapeHtml(getNested(d, `translations.${loc}.${f.key}`) || '');
                const inputClass = 'w-full px-2 py-1.5 text-sm border border-amber-300 rounded bg-white mt-1';
                if (f.type === 'textarea') {
                    return `<div><label class="flex items-center gap-x-2 text-[10px] uppercase text-amber-800">${flag} · ${f.label}</label>
                        <textarea data-rep="translations.${loc}.${f.key}" rows="2" class="${inputClass}" placeholder="lasă gol = RO">${value}</textarea></div>`;
                }
                return `<div><label class="flex items-center gap-x-2 text-[10px] uppercase text-amber-800">${flag} · ${f.label}</label>
                    <input type="text" data-rep="translations.${loc}.${f.key}" value="${value}" class="${inputClass}" placeholder="lasă gol = RO"></div>`;
            }).join('');
            return items;
        }).join('');
        return `
            <details class="mt-2 border border-amber-200 bg-amber-50 rounded p-2">
                <summary class="text-xs font-semibold text-amber-900 cursor-pointer"><span class="inline-flex items-center gap-x-2 align-middle">${ambIcon('globe', 'w-3.5 h-3.5')} Traduceri (HU + EN) — opțional</span></summary>
                <div class="mt-2 space-y-2">${inputs}</div>
            </details>
        `;
    }

    function makeAttractionRow(d) {
        const attractionName = d.name || d.title || '';
        return repWrap(`
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-start">
                <input type="text" data-rep="icon" maxlength="6" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="🏞️" value="${escapeHtml(d.icon || '')}">
                <input type="text" data-rep="name" class="md:col-span-5 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Titlu atracție" value="${escapeHtml(attractionName)}">
                <input type="url" data-rep="image" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="URL imagine (opțional)" value="${escapeHtml(d.image || '')}">
                <textarea data-rep="description" rows="2" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Descriere scurtă">${escapeHtml(d.description || '')}</textarea>
            </div>
            ${makeTranslationFields(d, [
                {key: 'name', label: 'Titlu'},
                {key: 'description', label: 'Descriere', type: 'textarea'},
            ])}
            <div class="text-right mt-2"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge</button></div>
        `);
    }

    function makeTrailRow(d) {
        return repWrap(`
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-start">
                <input type="text" data-rep="name" class="md:col-span-3 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Nume traseu" value="${escapeHtml(d.name || '')}">
                <select data-rep="difficulty" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white">
                    <option value="easy" ${d.difficulty==='easy'?'selected':''}>Ușor</option>
                    <option value="medium" ${d.difficulty==='medium'?'selected':''}>Mediu</option>
                    <option value="hard" ${d.difficulty==='hard'?'selected':''}>Dificil</option>
                </select>
                <input type="number" step="0.1" data-rep="distance_km" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="km" value="${d.distance_km ?? ''}">
                <input type="number" data-rep="duration_min" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="min" value="${d.duration_min ?? ''}">
                <input type="number" data-rep="elevation_m" class="md:col-span-2 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Diferență nivel (m)" value="${d.elevation_m ?? ''}">
                <input type="text" data-rep="start_point" class="md:col-span-4 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Punct de plecare" value="${escapeHtml(d.start_point || '')}">
                <textarea data-rep="description" rows="2" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Descriere">${escapeHtml(d.description || '')}</textarea>
            </div>
            ${makeTranslationFields(d, [
                {key: 'name', label: 'Nume'},
                {key: 'description', label: 'Descriere', type: 'textarea'},
            ])}
            <div class="text-right mt-2"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge</button></div>
        `);
    }

    function makeGalleryRow(d) {
        return repWrap(`
            <div class="flex items-center gap-2">
                <input type="url" data-rep="url" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="URL imagine" value="${escapeHtml(d.url || d)}">
                <input type="text" data-rep="caption" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Caption (opțional)" value="${escapeHtml(d.caption || '')}">
                <button type="button" data-rm class="text-rose-600 hover:bg-rose-100 px-2 py-1 rounded">${ambIcon('trash-2', 'w-4 h-4')}</button>
            </div>
        `);
    }

    function makeVideoRow(d) {
        return repWrap(`
            <div class="flex items-center gap-2">
                <input type="url" data-rep="url" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="URL YouTube / Vimeo" value="${escapeHtml(d.url || d)}">
                <input type="text" data-rep="title" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Titlu (opțional)" value="${escapeHtml(d.title || '')}">
                <button type="button" data-rm class="text-rose-600 hover:bg-rose-100 px-2 py-1 rounded">${ambIcon('trash-2', 'w-4 h-4')}</button>
            </div>
        `);
    }

    function makePoiRow(d) {
        return repWrap(`
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-start">
                <input type="text" data-rep="lat" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Lat" value="${escapeHtml(d.lat ?? '')}">
                <input type="text" data-rep="lng" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Lng" value="${escapeHtml(d.lng ?? '')}">
                <input type="text" data-rep="icon" maxlength="6" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="📍" value="${escapeHtml(d.icon || '')}">
                <input type="text" data-rep="title" class="md:col-span-3 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Titlu POI" value="${escapeHtml(d.title || '')}">
                <input type="text" data-rep="description" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Descriere scurtă" value="${escapeHtml(d.description || '')}">
            </div>
            <div class="text-right mt-2"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge</button></div>
        `);
    }

    function makeHotelRow(d) {
        return repWrap(`
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-start">
                <input type="text" data-rep="name" class="md:col-span-3 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Nume cazare" value="${escapeHtml(d.name || '')}">
                <input type="number" step="0.1" data-rep="distance_km" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Dist km" value="${d.distance_km ?? ''}">
                <input type="text" data-rep="stars" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Stele (ex: 4)" value="${escapeHtml(d.stars ?? '')}">
                <input type="url" data-rep="url" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Link" value="${escapeHtml(d.url || '')}">
                <input type="url" data-rep="image" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="URL imagine (opțional)" value="${escapeHtml(d.image || '')}">
            </div>
            <div class="text-right mt-2"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge</button></div>
        `);
    }

    function makeFloraRow(d) {
        const hasImage = d.image_url || d.image;
        const imageUrl = d.image_url || (d.image ? (d.image.startsWith('http') ? d.image : d.image) : '');
        return repWrap(`
            <div class="flex items-start gap-2">
                <!-- Icon fallback (folosit doar cand nu ai imagine) -->
                <input type="text" data-rep="icon" maxlength="6" title="Emoji fallback (folosit doar cand nu ai imagine)" class="w-14 px-2 py-2 border border-border rounded-lg bg-white text-center" placeholder="🌳" value="${escapeHtml(d.icon || '')}">
                <!-- Imagine (prioritate peste emoji) -->
                <div class="flex flex-col gap-1">
                    <input type="hidden" data-rep="image" value="${escapeHtml(d.image || '')}">
                    <input type="hidden" data-rep="image_url" value="${escapeHtml(d.image_url || '')}">
                    <div data-flora-img-wrap class="relative w-14 h-14 rounded-lg border-2 border-dashed ${hasImage ? 'border-primary' : 'border-border'} bg-slate-50 flex items-center justify-center overflow-hidden cursor-pointer hover:border-primary" title="Adaugă imagine">
                        <input type="file" data-flora-img-file accept="image/jpeg,image/png,image/webp" class="absolute inset-0 opacity-0 cursor-pointer z-10">
                        <div data-flora-img-empty class="text-[10px] text-muted ${hasImage ? 'hidden' : ''} flex items-center gap-x-2">${ambIcon('camera', 'w-3 h-3')} img</div>
                        <img data-flora-img-thumb src="${escapeHtml(imageUrl)}" class="${hasImage ? '' : 'hidden'} absolute inset-0 w-full h-full object-cover">
                        <div data-flora-img-loading class="hidden absolute inset-0 bg-white/70 flex items-center justify-center text-[10px] text-primary">${ambIcon('hourglass', 'w-4 h-4')}</div>
                    </div>
                    ${hasImage ? '<button type="button" data-flora-img-remove class="inline-flex items-center gap-x-2 text-[10px] text-rose-600 hover:text-rose-800">' + ambIcon('trash-2', 'w-3 h-3') + ' img</button>' : ''}
                </div>
                <input type="text" data-rep="name" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Nume specie" value="${escapeHtml(d.name || '')}">
                <input type="text" data-rep="description" class="flex-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Detalii (opțional)" value="${escapeHtml(d.description || '')}">
                <button type="button" data-rm class="text-rose-600 hover:bg-rose-100 px-2 py-1 rounded">${ambIcon('trash-2', 'w-4 h-4')}</button>
            </div>
            ${makeTranslationFields(d, [
                {key: 'name', label: 'Nume'},
                {key: 'description', label: 'Detalii', type: 'textarea'},
            ])}
        `);
    }

    function makeSeasonRow(d) {
        const wrap = document.createElement('div');
        wrap.className = 'p-3 bg-slate-50 rounded-lg space-y-3';
        const DAYS = [
            { key: 'mon', label: 'Luni' },
            { key: 'tue', label: 'Marți' },
            { key: 'wed', label: 'Miercuri' },
            { key: 'thu', label: 'Joi' },
            { key: 'fri', label: 'Vineri' },
            { key: 'sat', label: 'Sâmbătă' },
            { key: 'sun', label: 'Duminică' },
        ];
        const scheduleByDay = {};
        (Array.isArray(d.schedule_list) ? d.schedule_list : []).forEach(s => {
            if (s && s.day) scheduleByDay[s.day] = s;
        });
        const scheduleRows = DAYS.map(D => {
            const s = scheduleByDay[D.key] || {};
            return `<div class="grid grid-cols-12 gap-2 items-center">
                <div class="col-span-3 text-sm font-medium text-secondary">${D.label}</div>
                <div class="col-span-4">
                    <input type="time" data-day-key="${D.key}" data-day-field="open" class="w-full px-2 py-1.5 text-sm border border-border rounded bg-white" placeholder="Deschidere" value="${escapeHtml(s.open || '')}">
                </div>
                <div class="col-span-1 text-center text-muted text-xs">–</div>
                <div class="col-span-4">
                    <input type="time" data-day-key="${D.key}" data-day-field="close" class="w-full px-2 py-1.5 text-sm border border-border rounded bg-white" placeholder="Închidere" value="${escapeHtml(s.close || '')}">
                </div>
            </div>`;
        }).join('');
        wrap.innerHTML = `
            <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                <label class="block md:col-span-2">
                    <span class="text-xs font-semibold text-muted uppercase tracking-wider">Nume sezon</span>
                    <input type="text" data-rep="name" class="mt-1 w-full px-3 py-2 border border-border rounded-lg bg-white" placeholder="ex: Sezon vară" value="${escapeHtml(d.name || '')}">
                </label>
                <label class="block">
                    <span class="text-xs font-semibold text-muted uppercase tracking-wider">Start (LL-ZZ)</span>
                    <input type="text" data-rep="start" class="mt-1 w-full px-3 py-2 border border-border rounded-lg bg-white" placeholder="04-01" value="${escapeHtml(d.start || '')}">
                </label>
                <label class="block">
                    <span class="text-xs font-semibold text-muted uppercase tracking-wider">Sfârșit (LL-ZZ)</span>
                    <input type="text" data-rep="end" class="mt-1 w-full px-3 py-2 border border-border rounded-lg bg-white" placeholder="10-31" value="${escapeHtml(d.end || '')}">
                </label>
                <label class="block md:col-span-4">
                    <span class="text-xs font-semibold text-muted uppercase tracking-wider">Ultima intrare</span>
                    <input type="text" data-rep="last_entry" class="mt-1 w-full px-3 py-2 border border-border rounded-lg bg-white" placeholder="18:30 — vânzarea online se blochează după" value="${escapeHtml(d.last_entry || '')}">
                </label>
            </div>
            <div class="pt-2 border-t border-border">
                <p class="text-xs font-semibold text-muted uppercase tracking-wider mb-2">Program pe zile</p>
                <div class="space-y-2 season-days">${scheduleRows}</div>
            </div>
            ${makeTranslationFields(d, [
                {key: 'name', label: 'Nume sezon'},
            ])}
            <div class="text-right"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge sezon</button></div>
        `;
        const rm = wrap.querySelector('[data-rm]');
        if (rm) rm.addEventListener('click', () => wrap.remove());
        return wrap;
    }

    function makeGettingRow(d) {
        return repWrap(`
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-start">
                <input type="text" data-rep="icon" maxlength="6" class="md:col-span-1 px-3 py-2 border border-border rounded-lg bg-white" placeholder="🚗" value="${escapeHtml(d.icon || '')}">
                <input type="text" data-rep="title" class="md:col-span-2 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Cu mașina" value="${escapeHtml(d.title || '')}">
                <input type="text" data-rep="from" class="md:col-span-3 px-3 py-2 border border-border rounded-lg bg-white" placeholder="De la / direcție" value="${escapeHtml(d.from || '')}">
                <textarea data-rep="description" rows="2" class="md:col-span-6 px-3 py-2 border border-border rounded-lg bg-white" placeholder="Detalii rută">${escapeHtml(d.description || '')}</textarea>
            </div>
            ${makeTranslationFields(d, [
                {key: 'title', label: 'Titlu'},
                {key: 'description', label: 'Descriere', type: 'textarea'},
            ])}
            <div class="text-right mt-2"><button type="button" data-rm class="text-xs text-rose-600 hover:bg-rose-100 px-2 py-1 rounded inline-flex items-center gap-x-2">${ambIcon('trash-2', 'w-3.5 h-3.5')} Șterge</button></div>
        `);
    }

    function collectSeasons() {
        const out = [];
        const list = $('seasons-list');
        if (!list) return out;
        list.querySelectorAll(':scope > div').forEach((row) => {
            const item = {};
            row.querySelectorAll('[data-rep]').forEach((el) => {
                const key = el.dataset.rep;
                let val = el.value;
                if (typeof val === 'string') val = val.trim();
                if (val === '' || val === null || val === undefined) return;
                if (key.indexOf('.') !== -1) {
                    setNested(item, key, val);
                } else {
                    item[key] = val;
                }
            });
            const dayInputs = row.querySelectorAll('[data-day-key]');
            const byDay = {};
            dayInputs.forEach((el) => {
                const day = el.dataset.dayKey;
                const field = el.dataset.dayField;
                if (!byDay[day]) byDay[day] = { day };
                if (el.value) byDay[day][field] = el.value;
            });
            const scheduleList = Object.values(byDay).filter(s => s.open || s.close);
            if (scheduleList.length > 0) item.schedule_list = scheduleList;
            if (Object.keys(item).length > 0) out.push(item);
        });
        return out;
    }

    function collectRepeater(listId) {
        const out = [];
        const list = $(listId);
        if (!list) return out;
        list.querySelectorAll(':scope > div').forEach((row) => {
            const item = {};
            row.querySelectorAll('[data-rep]').forEach((el) => {
                const key = el.dataset.rep;
                let val = el.value;
                if (typeof val === 'string') val = val.trim();
                if (val === '' || val === null || val === undefined) return;
                if (key.indexOf('.') !== -1) {
                    setNested(item, key, val);
                } else {
                    item[key] = val;
                }
            });
            if (Object.keys(item).length > 0) out.push(item);
        });
        return out;
    }

    function setNested(obj, pathStr, value) {
        const path = pathStr.split('.');
        let cur = obj;
        for (let i = 0; i < path.length - 1; i++) {
            if (!cur[path[i]] || typeof cur[path[i]] !== 'object') cur[path[i]] = {};
            cur = cur[path[i]];
        }
        cur[path[path.length - 1]] = value;
    }

    async function saveContent() {
        // Formularul se completeaza abia dupa ce evenimentul e incarcat; inainte
        // de asta o salvare ar suprascrie continutul paginii cu campuri goale.
        if (!currentEventId || !eventReady) return;
        const btn = $('vc-save-btn');
        const status = $('vc-save-status');
        btn.disabled = true;
        status.textContent = 'Se salvează...';

        const payload = {};

        document.querySelectorAll('[data-vc]').forEach((input) => {
            payload[input.dataset.vc] = input.value.trim();
        });

        document.querySelectorAll('[data-vc-list]').forEach((input) => {
            const arr = input.value.split(',').map(s => s.trim()).filter(Boolean);
            payload[input.dataset.vcList] = arr;
        });

        document.querySelectorAll('[data-vc-nested]').forEach((input) => {
            setNested(payload, input.dataset.vcNested, input.value.trim());
        });

        document.querySelectorAll('[data-vc-list-nested]').forEach((input) => {
            const arr = input.value.split(',').map(s => s.trim()).filter(Boolean);
            setNested(payload, input.dataset.vcListNested, arr);
        });

        const faqs = [];
        document.querySelectorAll('#faq-list > div').forEach((row) => {
            const q = row.querySelector('.faq-q')?.value.trim() || '';
            const a = row.querySelector('.faq-a')?.value.trim() || '';
            const item = { q, a };
            row.querySelectorAll('[data-rep]').forEach((el) => {
                const key = el.dataset.rep;
                let val = el.value;
                if (typeof val === 'string') val = val.trim();
                if (val === '' || val === null || val === undefined) return;
                if (key.indexOf('.') !== -1) setNested(item, key, val);
            });
            if (q || a) faqs.push(item);
        });
        payload.faqs = faqs;

        const stats = [];
        document.querySelectorAll('#stats-list > div').forEach((row) => {
            const value = row.querySelector('.stat-value')?.value.trim() || '';
            const label = row.querySelector('.stat-label')?.value.trim() || '';
            const item = { value, label };
            row.querySelectorAll('[data-rep]').forEach((el) => {
                const key = el.dataset.rep;
                let val = el.value;
                if (typeof val === 'string') val = val.trim();
                if (val === '' || val === null || val === undefined) return;
                if (key.indexOf('.') !== -1) setNested(item, key, val);
            });
            if (value || label) stats.push(item);
        });
        payload.stats_highlights = stats;

        payload.attractions = collectRepeater('attractions-list');
        payload.trails = collectRepeater('trails-list');
        payload.gallery = collectRepeater('gallery-list');
        payload.videos = collectRepeater('videos-list');
        if (!payload.map_config) payload.map_config = {};
        payload.map_config.pois = collectRepeater('pois-list');
        payload.nearby_hotels = collectRepeater('hotels-list');
        payload.flora = collectRepeater('flora-list');
        payload.getting_there = collectRepeater('getting-list');
        payload.seasons = collectSeasons();

        (payload.trails || []).forEach(t => {
            if (t.distance_km) t.distance_km = parseFloat(t.distance_km);
            if (t.duration_min) t.duration_min = parseInt(t.duration_min, 10);
            if (t.elevation_m) t.elevation_m = parseInt(t.elevation_m, 10);
        });
        (payload.nearby_hotels || []).forEach(h => {
            if (h.distance_km) h.distance_km = parseFloat(h.distance_km);
            if (h.stars) h.stars = parseInt(h.stars, 10);
        });
        (payload.map_config?.pois || []).forEach(p => {
            if (p.lat) p.lat = parseFloat(p.lat);
            if (p.lng) p.lng = parseFloat(p.lng);
        });

        try {
            const res = await AmbiletAPI.put(`/organizer/events/${currentEventId}/leisure/venue-config`, { venue_config: payload });
            if (res.success) {
                status.textContent = '✓ Salvat. Recarcă pagina publică (?preview=1) pentru a vedea modificările.';
                status.classList.remove('text-red-200');
                currentVenueConfig = res.data?.venue_config || currentVenueConfig;
                const ev = leisureEvents.find(e => e.id === currentEventId);
                if (ev) ev.venue_config = currentVenueConfig;
                setTimeout(() => { status.textContent = 'Modificările sunt salvate manual.'; }, 4000);
            } else {
                status.textContent = '✗ Eroare: ' + (res.message || 'unknown');
                status.classList.add('text-red-200');
            }
        } catch (err) {
            console.error(err);
            status.textContent = '✗ Eroare conexiune';
            status.classList.add('text-red-200');
        }

        btn.disabled = false;
    }

    document.addEventListener('DOMContentLoaded', () => {
        $('leisure-refresh-report').addEventListener('click', () => loadReport());
        $('faq-add')?.addEventListener('click', () => {
            const list = $('faq-list');
            if (list) list.appendChild(makeFaqRow('', '', list.children.length));
        });
        $('stats-add')?.addEventListener('click', () => {
            const list = $('stats-list');
            if (list) list.appendChild(makeStatRow('', '', list.children.length));
        });
        $('vc-save-btn')?.addEventListener('click', () => saveContent());

        const repeaters = [
            ['attractions-add', 'attractions-list', makeAttractionRow],
            ['trails-add', 'trails-list', makeTrailRow],
            ['gallery-add', 'gallery-list', makeGalleryRow],
            ['videos-add', 'videos-list', makeVideoRow],
            ['pois-add', 'pois-list', makePoiRow],
            ['hotels-add', 'hotels-list', makeHotelRow],
            ['flora-add', 'flora-list', makeFloraRow],
            ['seasons-add', 'seasons-list', makeSeasonRow],
            ['getting-add', 'getting-list', makeGettingRow],
        ];
        repeaters.forEach(([btnId, listId, factory]) => {
            $(btnId)?.addEventListener('click', () => {
                const list = $(listId);
                if (list) list.appendChild(factory({}));
            });
        });

        const floraList = $('flora-list');
        if (floraList) {
            floraList.addEventListener('change', async (e) => {
                if (!e.target.matches('[data-flora-img-file]')) return;
                const file = e.target.files?.[0];
                if (!file) return;
                const row = e.target.closest('div.flex.items-start');
                if (!row) return;
                const wrap = row.querySelector('[data-flora-img-wrap]');
                const empty = row.querySelector('[data-flora-img-empty]');
                const thumb = row.querySelector('[data-flora-img-thumb]');
                const loading = row.querySelector('[data-flora-img-loading]');
                const imgHidden = row.querySelector('[data-rep="image"]');
                const imgUrlHidden = row.querySelector('[data-rep="image_url"]');
                if (loading) loading.classList.remove('hidden');
                try {
                    const fd = new FormData();
                    fd.append('image', file);
                    fd.append('type', 'flora');
                    const res = await AmbiletAPI.upload(`/organizer/events/${currentEventId}/leisure/upload-image`, fd);
                    if (res?.success && res.data) {
                        if (imgHidden) imgHidden.value = res.data.path || '';
                        if (imgUrlHidden) imgUrlHidden.value = res.data.url || '';
                        if (thumb) { thumb.src = res.data.url || ''; thumb.classList.remove('hidden'); }
                        if (empty) empty.classList.add('hidden');
                        if (wrap) { wrap.classList.remove('border-border'); wrap.classList.add('border-primary'); }
                        if (!row.querySelector('[data-flora-img-remove]')) {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.dataset.floraImgRemove = '1';
                            btn.className = 'inline-flex items-center gap-x-2 text-[10px] text-rose-600 hover:text-rose-800';
                            btn.innerHTML = ambIcon('trash-2', 'w-3 h-3') + ' img';
                            row.querySelector('.flex.flex-col').appendChild(btn);
                        }
                    } else {
                        alert('Eroare upload imagine floră: ' + (res?.message || 'necunoscut'));
                    }
                } catch (err) {
                    console.error('[flora-img-upload]', err);
                    alert('Eroare upload imagine floră: ' + (err?.message || 'necunoscut'));
                } finally {
                    if (loading) loading.classList.add('hidden');
                    e.target.value = '';
                }
            });
            floraList.addEventListener('click', (e) => {
                if (!e.target.matches('[data-flora-img-remove]')) return;
                const row = e.target.closest('div.flex.items-start');
                if (!row) return;
                const wrap = row.querySelector('[data-flora-img-wrap]');
                const empty = row.querySelector('[data-flora-img-empty]');
                const thumb = row.querySelector('[data-flora-img-thumb]');
                const imgHidden = row.querySelector('[data-rep="image"]');
                const imgUrlHidden = row.querySelector('[data-rep="image_url"]');
                if (imgHidden) imgHidden.value = '';
                if (imgUrlHidden) imgUrlHidden.value = '';
                if (thumb) { thumb.src = ''; thumb.classList.add('hidden'); }
                if (empty) empty.classList.remove('hidden');
                if (wrap) { wrap.classList.remove('border-primary'); wrap.classList.add('border-border'); }
                e.target.remove();
            });
        }

        setupTabs();
        setupProductsHandlers();
        setupGatesHandlers();
        setupIssuerHandlers();

        const trToggle = $('pr-f-tr-toggle');
        if (trToggle) {
            trToggle.addEventListener('click', () => {
                const fields = $('pr-f-tr-fields');
                const chev = $('pr-f-tr-chevron');
                fields.classList.toggle('hidden');
                if (chev) chev.classList.toggle('rotate-180');
            });
        }
        document.querySelectorAll('.pr-f-tr-tab').forEach(btn => {
            btn.addEventListener('click', () => {
                const lang = btn.dataset.trLang;
                document.querySelectorAll('.pr-f-tr-tab').forEach(b => {
                    const sel = b.dataset.trLang === lang;
                    b.classList.toggle('border-amber-600', sel);
                    b.classList.toggle('text-amber-900', sel);
                    b.classList.toggle('border-transparent', !sel);
                    b.classList.toggle('text-amber-700', !sel);
                });
                document.querySelectorAll('[data-tr-pane]').forEach(p => {
                    p.classList.toggle('hidden', p.dataset.trPane !== lang);
                });
            });
        });
    });

    window.addEventListener('load', async () => {
        let retries = 0;
        while (typeof AmbiletAPI === 'undefined' && retries < 10) {
            await new Promise((r) => setTimeout(r, 100));
            retries++;
        }
        if (typeof AmbiletAPI === 'undefined') {
            $('leisure-loading').textContent = 'API indisponibil.';
            return;
        }
        await loadEvents();
    });
})();
</script>

<?php
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
