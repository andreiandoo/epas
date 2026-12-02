# Panoul marketplace în mișcare — plan de aplicare

Sursa regulilor: skill-ul `design-laws` (A = legi de design, B = reguli de animație).
Demo aprobat: https://claude.ai/artifact/3MPpxM7YkFtYohauaxkPyX (pagina Comenzi, înainte / după).

## Principii

- **Nimic funcțional nu se schimbă.** Doar aspect și mișcare. Aceleași butoane, aceleași acțiuni, aceleași câmpuri.
- **Un singur strat comun**, nu modificări pagină cu pagină: un fișier CSS propriu (`public/css/marketplace-motion.css`) plus un script mic, injectate printr-un render hook al panoului marketplace. Fără build Vite, fără atingerea `theme.css` / `epas-skin.css`.
- **Se poate opri oricând:** comutator per marketplace (Setări → Meniu panou / Personalizare) și variabilă `.env` `MARKETPLACE_MOTION=false` care scoate tot stratul. Pornit întâi doar pentru AmBilet și doar pentru contul tău, apoi pentru toată echipa.
- **Doar `transform` și `opacity`** în animații (fără layout, fără umbre animate pe liste), ca să nu sacadeze.
- **`prefers-reduced-motion` câștigă mereu:** totul devine instantaneu.
- **Excepții fixe** (stratul nu atinge nimic acolo): designerul de hărți de locuri, editorul de bilete, page builder / theme editor, consola de chat (polling + Reverb) — doar apăsarea pe butoane (B4) e permisă și acolo.

## Valorile comune (token-uri)

```
--ep-ease-out: cubic-bezier(.16,1,.3,1)     intrări (B1)
--ep-ease-in-out: cubic-bezier(.65,0,.35,1) mutări (B9)
--ep-press: 150ms                            apăsare (B4)
--ep-menu: 200ms / --ep-menu-exit: 160ms     meniuri, ieșire −20% (B2, B15)
--ep-modal: 240ms / --ep-modal-exit: 190ms
--ep-stagger: 30ms, detalii +50ms            (B3, B6)
```

## Etapa 1 — stratul CSS (fără JavaScript)

Ce se aplică automat pe tot panoul, pe clasele Filament:

| Element | Clasa Filament | Regula |
|---|---|---|
| Butoane, butoane-iconiță, linkuri-buton | `.fi-btn`, `.fi-icon-btn`, `.fi-link` | B4: `:active` scale .97 în 150ms; hover discret doar pe dispozitive cu mouse |
| Tab-uri (pagini + tabel) | `.fi-tabs-item` | B4 la apăsare; culoarea activă trece cu 150ms |
| Meniuri, dropdown-uri (Filtre, Coloane, ⋯, select-uri) | `.fi-dropdown-panel` (+ `.fi-opacity-0` din `x-transition`) | B10: pornește de la .95 + opacity 0; B2: 200ms ease-out; B12/B15: iese în 160ms; B11: `transform-origin` după latura de unde se deschide (citit din poziționarea floating-ui) |
| Ferestre (modale, slide-over) | `.fi-modal-window` + `.fi-transition-enter/leave*` | de la .96, 240ms ease-out; ieșire 190ms ease-in; fundalul doar opacity |
| Notificări | `.fi-no-notification` | intră din dreapta 260ms ease-out, iese 200ms; bulina iconiței ajunge cu 120ms după (B6) |
| Rânduri de tabel | `.fi-ta-row` | B3: rândurile noi (schimbare tab / filtru / pagină) intră cu 30ms între ele, max 10; pastilele de stare +50ms (B6). Rândurile păstrate de Livewire la actualizare **nu** se re-animă (morph-ul le păstrează) |
| Comutatoare | `.fi-toggle` | B9: bulina alunecă ease-in-out 240ms (nu linear) |
| Secțiuni pliabile | `.fi-section` (collapsible) | conținutul se desfășoară ease-in-out, iconița se rotește |
| Pastilele noastre din redesign | `.ep-pill`, `.ep-rec-pill` | fără schimbări de culoare bruște (150ms) |

Livrare: un commit, testat pe live doar la contul tău, apoi pornit pentru toți.

## Etapa 2 — completări mici în JavaScript (același fișier, ~150 de linii)

1. **Indicator care alunecă la tab-uri (B9, B17):** un singur element absolut sub tab-ul activ, mutat la schimbare; se recalculează după fiecare actualizare Livewire. Pe tab-urile din toolbar-ul tabelelor și pe cele din formulare.
2. **Copiere cu bifă (B18):** coloanele `copyable` și butoanele noastre „Copiază” — iconița trece în bifă cu blur, revine după 1,4 s (în loc doar de tooltip-ul „Copiat”).
3. **„Salvează” → „Salvat” (B16, B8):** butonul plutitor de salvare (sticky actions) și butoanele de salvare din antet: după răspunsul de succes, eticheta se schimbă fără cadru gol + un singur puls. Se bazează pe evenimentul de notificare de succes, nu pe click, ca să nu spună „Salvat” când validarea a eșuat.
4. **Căutări recente (A12):** în bara de căutare de sus, ultimele 5 căutări ale operatorului, ținute doar în browserul lui (localStorage).

## Etapa 3 — consecvență pe pagini (A3, A11, A8)

Trecere pagină cu pagină prin antetul și acțiunile fiecărei pagini (lista din `MARKETPLACE_REDESIGN_TRACKER.md`), fără să scot nimic:
- **A3:** un singur buton plin pe ecran (acțiunea principală); restul `gray` / outline.
- **A11:** acțiunile de același rang în același stil (ex. în fișa comenzii: Retrimite, Factură, Notă, Rambursare).
- **A8:** formularele lungi rămase (ferestre de acțiune cu multe câmpuri) arată întâi esențialul, restul sub „Mai multe opțiuni” (secțiune pliată).
- **A20:** momentele de succes importante (rambursare făcută, decont plătit, factură emisă) primesc o notificare clară cu suma și destinatarul, nu doar „Salvat”.

Livrare: pe loturi de pagini, ca la redesign; problemele găsite se notează în tracker.

## Etapa 4 — verificare

- Pe live, pe ambele teme, la o lățime de desktop și una de telefon: meniuri, ferestre, notificări, tabele cu polling (Ops board, dashboard), formulare mari (eveniment, setări).
- `prefers-reduced-motion` activ în sistem → nimic nu se mișcă.
- Pagini excluse (hărți, editor bilete, consola de chat) → neatinse.
- Performanță: lista de comenzi / bilete cu 50 de rânduri nu sacadează la schimbarea tab-ului.

## Ordinea și ce îți cer

1. Etapa 1 → deploy → te uiți tu o zi (doar contul tău) → pornim pentru toți.
2. Etapa 2 → deploy → verificare.
3. Etapa 3 pe loturi.

Decizii deja luate: direcția din artefact; fără bounce; durate ca mai sus.
De confirmat la Etapa 3: dacă un buton plin se poate „retrograda” la gri pe pagini unde azi sunt două (ex. Export + Creează).

## Implementare (etapele 1 + 2, 2026-12-02)

- Fișiere: `public/css/marketplace-motion.css`, `public/js/marketplace-motion.js`, `resources/views/filament/components/marketplace-motion.blade.php` (injectat în `panels::head.end` din `MarketplacePanelProvider`), `app/Support/Marketplace/MarketplaceMotion.php`.
- Pornire: Setări → Meniu panou → „Animații în panou”: Oprite (implicit) / Pilot (administratorii aleși) / Pornite pentru toți. Salvat în `settings.panel_motion` al marketplace-ului.
- Oprire globală: `MARKETPLACE_MOTION=false` în `.env` + `php artisan config:cache`.
- Pagini doar cu apăsarea pe butoane (`html.ep-motion-lite`): `/designer`, `ticket-customizer`, `page-builder`, `theme-editor`, `chat-console`.
- Butonul plutitor „Salvat!” (sticky-actions): cu stratul pornit apare doar dacă răspunsul nu are erori de validare; fără strat rămâne ca înainte (și în /admin, /tenant).
- Căutări recente: `localStorage` cheia `ep-recent-search:marketplace:<id>`, se salvează la Enter sau la click pe un rezultat.

## Etapa 3 (2026-12-02) — doar A8 și A20; butoanele (A3, A11) amânate

- Artefact aprobat: https://claude.ai/artifact/KZnD5tmzVtgFd5KCyrfAnP
- A20: `app/Support/Marketplace/MoneyNotice.php` (rambursare, cerere aprobată, decont plătit, factură pe firmă emisă, factură organizator achitată), 8 s, link spre document. Folosit în ViewOrder, RefundRequestResource + ViewRefundRequest, OrganizerBalance, PayoutResource, PendingPaymentResource, EditOrganizerInvoice.
- A8: „Crează decont manual” (ListPayouts): rezumat bilete + cont bancar sus; „Decont parțial sau la o dată” și „Mai multe opțiuni” pliate. Filament deschide singur secțiunea pliată la eroare de validare.
