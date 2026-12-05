# Redesign panou marketplace — tracker

Baza: `https://core.tixello.com/marketplace` (în tabel apare doar calea de după ea).
Reper de stil: pagina de decont `/payouts/{id}`. Designurile aprobate sunt în artefactul de redesign.

**Unde suntem:** A, B și C făcute (B și C de verificat pe live după deploy-ul din 2026-11-30); rămase deliberat: analytics eveniment, consola de chat, importul de evenimente, restul setărilor.

Legendă stare: ✅ gata · 🟡 parțial (vezi nota) · ⬜ de făcut · ⏸ lăsat deoparte
Nivel: **A** rapid (rețetă existentă) · **B** mediu (artefact scurt sau după model) · **C** greu (artefact întâi) · **D** nu atingem

## Reguli (din paginile făcute)

- Păstrăm TOATE câmpurile, acțiunile, filtrele, tab-urile. Doar UI/UX, fără logică.
- Listă: trait `HasListChrome` — tab-uri pastilă cu numere, „De completat” grupat, „Rezultate: N |” înaintea filtrelor active, Filtre/Coloane cu etichetă, paginare restilizată. La coloane noi implicite: bump cheia de sesiune.
- Celule: nume + rând secundar, pastile de stare cu „|”, dată cu ziua cu majuscule, acțiuni de pas următor ca iconițe cu tooltip, restul în ⋯.
- Pagină editare/vizualizare: trait `HasRecordChrome` (titlu + pastile + rând meta, breadcrumb „Listă / nume”); NU împreună cu `TranslatesPageLabels` (ambele au getTitle). Fără trait: titlu text simplu în `getTitle`, HTML în `getHeading` (titlu + pastile), `getSubheading` = un rând de meta, acțiuni principale vizibile + „Mai multe”.
- Atenție la CSS globale: `epas-skin.css` (td display:block), `theme.css` (antet pe coloană cu !important), scriptul din MarketplacePanelProvider (`TABS_INSIDE_TABLE`, `BUTTON_INSIDE_TABLE`).
- Traduceri en/hu pentru textele noi. Lint + `view:cache` înainte de commit. Verificare pe live față de artefact după deploy.

## Gata

| Pagină | URL | Stare | Note |
|---|---|---|---|
| Dashboard | `/dashboard` | ✅ | ceas + dată mutate în bara de sus |
| Ops board | `/ops-board` | ✅ | |
| Evenimente — listă | `/events` | ✅ | Ciorne, tics.ro |
| Eveniment — editare | `/events/{id}/edit` | ✅ | antet + pastile + alerte |
| Locații — listă | `/venues` | ✅ | |
| Locație — editare | `/venues/{id}/edit` | ✅ | |
| Artiști — listă | `/artists` | ✅ | editarea artistului rămâne la B |
| Hărți locuri — listă | `/seating-layouts` | 🟡 | editarea la D (designer) |
| Hărți eveniment — listă + editare | `/event-seating-layouts` | ✅ | eveniment afișat |
| Organizatori — listă | `/organizers` | ✅ | vizualizare/editare la B |
| Deconturi — listă + pagina decontului | `/payouts`, `/payouts/{id}` | ✅ | pagina reper |
| Comenzi servicii — listă | `/service-orders` | ✅ | vizualizare la B |
| Facturi organizatori — listă | `/organizer-invoices` | 🟡 | editare la B |
| Clienți — listă | `/marketplace-customers` | ✅ | vizualizare/editare la B |
| Comenzi — listă + vizualizare | `/orders`, `/orders/{id}` | ✅ | `/orders/{id}/edit` neatins |
| Bilete — listă + vizualizare | `/tickets`, `/tickets/{id}` | ✅ | |
| Cereri rambursare — listă | `/refund-requests` | 🟡 | vizualizare la B |
| Asigurări comenzi — listă | `/orders-insurance` | ✅ | |
| Solduri | `/balances` | 🟡 | scos doar instrumentarul vechi |

## B — medii (cele mai folosite, de început cu ele)

| Pagină | URL | Stare | Note |
|---|---|---|---|
| Organizator — vizualizare | `/organizers/{id}` | ✅ (de verificat pe live) | artefact scurt |
| Organizator — editare | `/organizers/{id}/edit` | ✅ (de verificat pe live) | |
| Sold organizator | `/organizers/{id}/balance` | ✅ (de verificat pe live) | poate C |
| Client — vizualizare | `/marketplace-customers/{id}` | ✅ (de verificat pe live) | artefact scurt |
| Client — editare | `/marketplace-customers/{id}/edit` | ✅ (de verificat pe live) | |
| Cerere rambursare — vizualizare | `/refund-requests/{id}` | ✅ (de verificat pe live) | ca rambursarea din comandă |
| Comandă servicii — vizualizare | `/service-orders/{id}` | ✅ (de verificat pe live) | |
| Factură organizator — editare | `/organizer-invoices/{id}/edit` | ✅ (de verificat pe live) | |
| Tichete suport — listă | `/support-tickets` | ✅ (de verificat pe live) | |
| Tichet suport — vizualizare | `/support-tickets/{id}` | ✅ (de verificat pe live) | fir mesaje |
| Documente organizatori — listă | `/organizer-documents` | ✅ (de verificat pe live) | |
| Document organizator — vizualizare | `/organizer-documents/{id}` | ✅ (de verificat pe live) | |
| Plăți în așteptare — listă | `/pending-payments` | ✅ (de verificat pe live) | doar aspect, nu mutăm nimic |
| Plată în așteptare — vizualizare | `/pending-payments/{id}` | ✅ (de verificat pe live) | |
| Artist — editare | `/artists/{id}/edit` | ✅ (de verificat pe live) | |
| Conturi artiști — listă + vizualizare | `/artist-accounts`, `/artist-accounts/{id}` | ✅ (de verificat pe live) | |
| Comandă — editare | `/orders/{id}/edit` | ✅ (de verificat pe live) | |
| Coduri cupon | `/coupon-codes-list`, `/coupon-codes-list/{id}`, `/coupon-codes-list/bulk` | ✅ (de verificat pe live) | |
| Campanii cupoane | `/coupon-codes` | ✅ (de verificat pe live) | |
| Coduri promo organizatori | `/organizer-promo-codes`, `/organizer-promo-codes/{id}` | ✅ (de verificat pe live) | |
| Task-uri | `/marketplace-todos`, `/marketplace-todos/{id}` | ✅ (de verificat pe live) | |
| Leads organizatori | `/organizer-leads`, `/organizer-leads/{id}` | ✅ (de verificat pe live) | ascuns la AmBilet |
| Newsletter | `/newsletters`, `/newsletters/{id}/edit` | ✅ lista, verificată pe live; editarea ✅ (de verificat pe live) | destinatari în 3 casete, antet cu indicatori |
| Liste contacte | `/contact-lists`, `/contact-lists/{id}/edit`, `/contact-lists/{id}/subscribers` | ✅ lista + editare, verificate pe live | abonați: ✅ (de verificat pe live) |
| Jurnal email, un email | `/email-logs/{id}` | ✅ verificat pe live | refacut ca antet + traseu + continut |
| Carduri cadou | `/gift-cards`, `/gift-cards/{id}` | ✅ (de verificat pe live) | |
| Comenzi card cultural | `/orders-cultural-card` | ✅ (de verificat pe live) | ca asigurările (A) |
| Rezervări de grup | `/group-bookings`, `/group-bookings/{id}`, `/group-booking` | ✅ (de verificat pe live) | |
| Seif | `/seif`, `/seif/{id}` | ✅ (de verificat pe live) | |
| Media library | `/media-libraries`, `/media-libraries/{id}` | ✅ (de verificat pe live) | |
| Tururi | `/tours`, `/tours/{id}/edit` | ✅ (de verificat pe live) | |
| Atracții | `/attractions`, `/attractions/{id}/edit` | ✅ (de verificat pe live) | |
| Șabloane fiscale | `/tax-templates`, `/tax-templates/{id}/edit` | ✅ (de verificat pe live) | |

## C — grele (artefact întâi, una câte una)

| Pagină | URL | Stare | Note |
|---|---|---|---|
| Încasări | `/incomes` | ✅ (de verificat pe live) | prioritar |
| Raport vânzări | `/sales-report` | ✅ (de verificat pe live) | prioritar |
| Defalcare vânzări | `/sales-breakdown` | ✅ (de verificat pe live) | |
| Analiză vânzări | `/sales-analysis` | ✅ (de verificat pe live) | |
| Defalcare facturare Tixello | `/billing-breakdown` | ✅ (de verificat pe live) | |
| Rapoarte organizatori | `/organizer-reports` | ✅ (de verificat pe live) | |
| Rapoarte fiscale | `/tax-reports` | ✅ (de verificat pe live) | |
| Rapoarte registru fiscal | `/tax-registry-reports` | ✅ (de verificat pe live) | |
| Raport TVA eveniment | `/event-tax-report/{event}` | ✅ (de verificat pe live) | |
| Statistici all-time | `/all-time-stats` | ✅ (de verificat pe live) | |
| Analytics | `/analytics-dashboard` | ✅ (de verificat pe live) | |
| Analytics eveniment organizator | `/organizer-event-analytics` | ⏸ | view-ul `organizer-event-analytics` lipsește din repo (probabil 500) |
| Eveniment — statistici / analytics | `/events/{id}/statistics`, `/events/{id}/analytics` | 🟡 | statistici ✅; analytics (1900 linii Alpine/Leaflet/Apex) neatins |
| Eveniment — capacități zilnice | `/events/{id}/daily-capacities` | ✅ (de verificat pe live) | |
| Eveniment — istoric / bilete externe / import | `/events/{id}/activity-log`, `/events/{id}/external-tickets`, `/events/import` | 🟡 | istoric + bilete externe ✅; importul folosește view comun cu Admin/Tenant, neatins |
| Invitații | `/invitations` | ✅ (de verificat pe live) | |
| Raport abuz invitații | `/invitation-abuse-report` | ✅ (de verificat pe live) | |
| Campanii SMS | `/sms-campaigns` | ✅ (de verificat pe live) | |
| Notificări SMS / WhatsApp | `/sms-notifications`, `/whatsapp-notifications` | ✅ (de verificat pe live) | |
| Notificări | `/notifications` | ✅ (de verificat pe live) | |
| Consolă chat / statistici chat | `/chat-console`, `/chat-stats` | 🟡 | statistici ✅; consola neatinsă (polling/Reverb) |
| Setări | `/settings` | 🟡 | doar „Client general” pliat; restul (2045 linii) neatins |
| Configurare plăți | `/payment-config` | ✅ (de verificat pe live) | |
| Configurare contabilitate | `/accounting-config` | ✅ (de verificat pe live) | |
| Setări email | `/email-settings` | ✅ (de verificat pe live) | |
| Tracking | `/tracking-settings` | ✅ (de verificat pe live) | |
| Asigurare bilete | `/ticket-insurance` | ✅ (de verificat pe live) | |
| Microservicii + setări | `/microservices`, `/microservices/{slug}/settings` | ✅ (de verificat pe live) | |
| Profil | `/profile` | ✅ (de verificat pe live) | |
| Utilizare locații | `/venue-usage` | ⏸ | cod mort: canAccess() false, view inexistent |
| Artiști / locații partenere | `/partner-artists`, `/partner-venues` | ✅ (de verificat pe live) | |
| Resetare parole în masă | `/bulk-password-reset` | ✅ (de verificat pe live) | |
| Log activitate / Documentație / Manual | `/activity-log`, `/documentation`, `/manual` | ✅ (de verificat pe live) | |

## A — rapide (listă + editare simplă, pe grupuri)

| Grup | Pagini (listă · editare `/{id}/edit`) | Stare |
|---|---|---|
| Taxonomii | `/event-categories` · `/marketplace-venue-categories` · `/ticket-types` · `/interests` · `/attraction-types` · `/traveler-types` | ✅ (de verificat pe live) |
| Geo | `/cities` · `/counties` · `/regions` · `/city-intents` | ✅ (de verificat pe live) |
| Conținut | `/hero-banners` · `/blog-articles` · `/blog-categories` · `/kb-articles` · `/kb-categories` · `/pages` · `/system-updates` | ✅ (de verificat pe live) |
| Comunicare | `/email-templates` · `/email-logs` (+ `/{id}`) · `/contact-tags` · `/unsubscribes` | ✅ (de verificat pe live) |
| Setări | `/users` · `/marketplace-admins` · `/support-departments` · `/support-problem-types` · `/vanity-urls` · `/tax-registry` · `/domains` | ✅ (de verificat pe live) |
| Echipă organizator | `/marketplace-organizer-team-members/{id}/edit` | ✅ (de verificat pe live) |
| Chat | `/chat-canned-responses` · `/chat-blocklists` · `/chat-holidays` · `/chat-operator-schedules` | ✅ (de verificat pe live) |
| Gamification | `/gamification-badges` · `/gamification-rewards` · `/gamification-redemptions` · `/gamification-customer-badges` · `/gamification-customer-levels` · `/gamification-experience` · `/gamification-xp-actions` · `/gamification-settings` · `/customer-points` | ✅ (de verificat pe live) |
| Instrumente | `/gift-card-designs` · `/media-partners` · `/service-pricing` · `/ticket-templates` · `/partner-ads` · `/partner-articles` | ✅ (de verificat pe live) |
| Afiliați | `/affiliates` · `/affiliate-conversions` · `/affiliate-withdrawals` · `/affiliate-settings` | ✅ (de verificat pe live) |
| Bara de sus | ceas + dată (marketplace) | ✅ |

## D — nu atingem (doar dacă se cere)

| Pagină | URL | Motiv |
|---|---|---|
| Designer / preview hartă | `/seating-layouts/{id}/designer`, `/preview`, `/edit` | unealta e interfața |
| Page builder / Theme editor | `/page-builder`, `/theme-editor` | editoare |
| Ticket customizer | `/ticket-customizer` | editor |
| CRM | `/crm` | |
| Tenanți | `/tenants` | doar superadmin; login-as neatins |
| Activități (bilete.online) | `/activities`, `/activity-locations`, `/activity-bookings` | alt design |
| Shop | `/shop-*` (8 resurse) | doar dacă AmBilet îl folosește |

## Jurnal

| Data | Ce | Commit |
|---|---|---|
| 2026-11-28 | Bara de sus: dată + oră în fusul contului | 7e5e9ee3c |
| 2026-11-28 | Tracker creat | 6a3b1bdb4 |
| 2026-11-28 | Grup A: listele + editările (taxonomii, geo, conținut, comunicare, chat, gamification, afiliați), trait HasRecordChrome | a3f02c757 |
| 2026-11-28 | Designuri B în artefact (versiunea 21) | — |
| 2026-11-28 | Reparat afiliați (view lipsă, acțiuni în masă) | 8f92620cf |
| 2026-11-28 | Grup B implementat: organizator, client, comandă servicii, tichete suport, artist, conturi artiști | 17062bd71 |
| 2026-11-28 | Verificare pe live A + B; reparații XP și client | c92d6bba2, 73860fcc6 |
| 2026-11-28 | Reparații tura B + decizii (contract, parolă, artiști) | 88ba38044, 1b1d1a6df, d208f0503 |
| 2026-11-28 | Grup A complet: setări, echipă organizator, instrumente | vezi git log |

## Probleme găsite pe drum

Regula: după fiecare tură de pagini notez aici problemele găsite; le reparăm după ce se termină UI/UX (sau când se cere explicit). Bifat = reparat.

- [x] `/affiliates/{id}`: pagina cerea view-ul `filament.marketplace.pages.view-affiliate`, care nu exista, iar URL-ul de tracking folosea `domains()` (inexistent pe marketplace). Reparat: view marketplace + domeniul marketplace-ului.
- [x] `AffiliateResource` și `AffiliateConversionResource`: `toolbarActions()` apelat de două ori. Reparat: un singur apel, „Aprobă selectate” revine la afiliați.

### Tura B (2026-11-28)

**Organizator**
- [x] Pagina de vizualizare nu încarcă pixelii / Facebook CAPI / audiențele (doar editarea le umple), deci apar goale la vizualizare.
- [x] Tab-ul Mesaje marchează toate mesajele ca citite la fiecare încărcare a paginii, chiar dacă tab-ul nu e deschis.
- [x] Descărcarea contractului folosește cel mai nou după `id`, „Vezi contract” cel mai nou după `issued_at` — pot fi documente diferite.
- [x] Starea contractului: pastila folosește `contract_signed_at`, eticheta de la descărcare `document_data['signed']` — pot să nu coincidă.
- [x] Cifrele financiare și numărul de evenimente: cache-ul se golește la orice schimbare de eveniment, comandă (și fără organizator) sau tip de bilet; 5 minute rămân ca plasă (a78907fb5).
- [x] Rolurile leisure din echipă au emoji în etichete.
- [x] Link-ul către membrii echipei e scris de mână (`/marketplace/marketplace-organizer-team-members/{id}/edit`).

**Client**
- [x] La creare, „Parolă nouă” se vede dar e ignorată (nu se salvează).
- [x] Preferințele de notificare: editarea arată implicit „pornit”, profilul arată „Nu” pentru același client fără setări.
- [x] Profilul client: datele se calculează o dată la deschidere și stau pe server sub cheia paginii; nu mai circulă în starea Livewire (9c4b38291).
- [x] Comenzile din profil deschid editarea comenzii, nu pagina nouă de vizualizare.
- [x] Suspendă / Reactivează fără jurnal de activitate.
- [x] Fișiere moarte: vechiul `view-marketplace-customer.blade.php`, `...-content.blade.php`, `partials/*`; importuri nefolosite în resursă.

**Comandă servicii**
- [x] Etichetele de stare / plată / tip din model sunt scrise direct, netraduse; secțiunile vechi din formular sunt acum cod mort.
- [x] Textul acțiunii „Re-rulează activarea” încă trimite la „tabelul Status pixel-uri de mai jos” și „activate()”.
- [x] Etichetele plasamentelor („Prima pagina - Hero” etc.) fără diacritice și netraduse.
- [~] Badge-ul din meniu numără toate comenzile (decis: rămâne așa).

**Tichete suport**
- [x] Lista încarcă deschizătorul tichetului separat pentru fiecare rând (N+1).
- [x] `isClosed()` include „rezolvat”: după rezolvare dispar Răspunde/Rezolvat și apar împreună Închide + Redeschide.
- [x] Etichetele acțiunilor Asignează / Prioritate, notificările din răspuns și etichetele din meta (URL pagină, Seria decont…) nu sunt traduse.
- [x] Societatea deschizătorului duce la editarea organizatorului, în rest se folosește vizualizarea.
- [~] Tab-urile „Active” și „Așteaptă staff” se suprapun (decis: rămân așa) (open + in_progress în ambele).

**Artist / conturi artiști**
- [x] Butonul „Evenimente” de pe locație filtrează după `venue_id`, dar lista de evenimente nu are acel filtru (deschide lista nefiltrată). Lista de evenimente nu are nici filtru pe artist.
- [x] Un artist din afara țărilor configurate se poate deschide prin URL, dar nu apare în listă.
- [x] Conturi artiști: texte netraduse (modalul de aprobare, notificări, „Schimbă profil” / „Asociază profil”); culori scrise direct în formular, slabe în light/dark.
- [x] Butonul Aprobă apare și la conturi cu email neconfirmat, deși aprobarea va eșua.
- [x] Valoarea 0 la statistici sociale apare ca „-”.

**CSS global**
- [~] `theme.css` (marketplace) are o regulă globală care anulează spațierea din repeater-ele din tab-uri — lăsată: cere build Vite și poate afecta tipurile de bilet. Selectorii morți `.dark .fi-tabs-tab` din `epas-skin.css` scoși.

### Găsite la verificarea pe live (2026-11-28)
- [x] `/gamification-xp-actions` dădea 500 (numele tradus pus direct ca rând secundar) — reparat c92d6bba2.
- [x] Client editare: „1 comenzi” și suma cu punct — reparat 73860fcc6.
- [x] `/affiliate-settings` dă 500 (exista dinainte): setările se caută / creează după `tenant_id` cu id-ul marketplace-ului.
- [x] `/customer-points/{id}` dă 500 (exista dinainte): pagina cere un widget de tranzacții care nu există; detaliile citesc `customer.*` în loc de clientul marketplace.
- [x] Organizator, cifra „active”: numără evenimentele publicate și neanulate, inclusiv cele trecute (ex. 37 active din 40, 6 viitoare).

### Găsite la reparații (2026-11-28)
- [x] Client editare: schimbarea parolei nu se aplică (câmpul nu ajunge în datele salvate, exista dinainte) — deci nici emailul către client, nici sincronizarea cu contul de organizator / locație.
- [x] Organizatori cu contract semnat doar prin `contract_signed_at` sau încărcat manual (fără document generat) apar acum „nesemnat”; de verificat câți sunt pe prod. `hasSignedContract()` din model (folosit la publicare / deconturi) a rămas pe `contract_signed_at`.
- [x] Lista organizatorilor: pastila de contract era deja pe pagină; interogarea pe rând venea din vizibilitatea „Retrimite reminder de semnare”, acum citită tot pe pagină (a78907fb5).
- [x] Artist aprobat cu email neconfirmat nu se poate loga până nu confirmă (sau „Confirmă email manual”).
- [x] API-ul organizatorului are propria copie a etichetelor de plasamente (fără diacritice).
- Decizii 2026-11-28: parola schimbată de admin se aplică fără email către client; aprobarea contului de artist confirmă și emailul; lista de artiști arată toți partenerii (țările configurate limitează doar alegerea artiștilor noi).
- Verificat pe prod 2026-11-28: 0 organizatori cu dată de semnare dar document nesemnat, 1 cu document semnat fără dată, 0 cu dată fără document. `hasSignedContract()` (publicare / deconturi / API) citește acum tot documentul, cu data ca rezervă când nu există document.

### Tura A (finalizare: setări, echipă, instrumente) — 2026-11-28
- [x] Link-urile către liste filtrate foloseau `tableFilters[...]` (Filament 3); Filament 4 citește `filters[...]` — „Evenimente” pe locație/artist, activitățile și vanity URLs din organizator, „Vezi toate” din dashboard nu filtrau. Reparat 2c3af6d71.
- [x] `Pages/Domains.php` e cod mort: `canAccess()` false, view-ul nu există.
- [x] Texte netraduse / în engleză: UserResource (User Details, Position/Title, Last Name, ajutor parolă), MarketplaceAdminResource (ajutor parolă, filtrul de status în engleză, notificările de status, Last Login), TaxRegistry (opțiunile de depunere, Name/County/City, „Email”), VanityUrl (tipurile Artist/Event/Venue), Support* (etichete KeyValue, „Tehnic”, „toți”), echipa organizatorului („— niciodată”, „Metadata”), ServiceType (audiență, rezumatul prețurilor), MarketplacePartner (mesaje test / cheie), PartnerAd (stări, filtre, notificări, validări), TicketTemplate („[Duplicat] ”).
- [x] Tipuri de probleme suport: coloanele câmpuri obligatorii / cine poate deschide afișează chei brute (`invoice_series`, `organizer`).
- [x] VanityUrl: eticheta țintei face o interogare pe rând (N+1); căutarea din formular folosește `ilike` (doar Postgres).
- [x] Echipa organizatorului: rolurile leisure cu emoji în formular; link-urile „înapoi” scrise de mână.
- [x] ServiceType: `getEloquentQuery()` face `getOrCreate` + interogare microserviciu la fiecare apel (titlul și tab-urile îl apelează de mai multe ori); culoarea `purple` nu e standard Filament.
- [x] TicketTemplate: link-ul spre editorul vizual e scris de mână; `size_display` fără protecție când `template_data` e gol.
- [x] TaxRegistry: importul presupune un singur fișier; canalul de log `marketplace` poate lipsi.
- [x] `/users` (Team Members) era blocată pentru utilizatorii marketplace (UserPolicy) — resursa ștearsă din panoul marketplace, căutarea globală trimite la `/marketplace-admins`; `/domains` ștearsă (da40bdc22).
- [x] PartnerAdResource `formatSummary` / `sizeHint` / `periodLabel` traduse; prețuri servicii cu diacritice. Căutarea din linkurile scurte rămâne doar Postgres (prod e Postgres).

### Verificare completă pe live (2026-11-28, după deploy)
- 149 de pagini (liste, editări, vizualizări cu înregistrări reale) + toate tab-urile prin `?tab=`: fără erori, fără „Array” / chei de traducere scăpate.
- [x] `/organizer-invoices`: toate tab-urile în afară de „Toate” dădeau 500 — closure-urile `modifyQueryUsing` aveau parametrul `$q`; Filament injectează după nume (`$query`). Reparat; același tipar reparat preventiv în filtrele din leads și facturi.
- [x] Tab-urile „Active” / „Inactive” apăreau „Activ” / „Inactiv” (cheia englezească din ro.json e la singular) — chei noi `Active (listă)` / `Inactive (listă)` pe 19 liste.
- Regulă nouă: în closure-urile Filament, parametrii se numesc exact `$query`, `$data`, `$record`, `$state` (injectare după nume).
- Regulă: în panoul marketplace tab-urile își traduc singure eticheta (AppServiceProvider, `Tab::configureUsing(...)->translateLabel()`), deci `Tab::make(Cheie)` fără `__()` când traducerea în ro e ea însăși o cheie (ex. „Active”).

### Comunicare, runda 2 (2026-11-28): de decis după UI
- [x] Lista de newslettere: rata de deschidere / click se calculează din toate accesările, nu din destinatari unici (de aici 100%); pagina de editare folosește unicii.
- [x] Liste de contacte: formularul nu are condițiile „organizator”, „artist”, „contact locație”, „gen cumpărat”, pe care modelul le știe și unele liste le folosesc; editarea acestor liste poate să nu se poată salva (din cod, de verificat).
- [x] Liste de contacte: coloana „Abonați” numără toți membrii (și dezabonații), pagina listei numără doar activii; sincronizarea adaugă, nu scoate.
- [x] Liste de contacte: texte în engleză în formular (titlul condiției, previzualizarea, explicația de sincronizare).
- [x] „Duplică” din lista de newslettere copia coloanele calculate (comision) și nu reseta comenzile / venitul.
- [x] Sincronizarea de noapte și actualizarea unui client readăugau membrii dezabonați / scoși manual (reparat; buton „Reabonează” pe pagina de abonați).
- [x] Comanda de servicii și contul organizatorului numărau toate accesările; acum destinatari unici (varianta A, aprobată 2026-11-28).
- [x] Un click după dezabonare ștergea marcajul (10 cazuri pe prod); click-ul nu mai suprascrie, filtrele se uită la data dezabonării.
- [x] Date pe prod (2026-11-28): 4912 abonări readăugate ale dezabonaților din link marcate iar „unsubscribed” (updated_at = 2026-11-28 23:59:59, pentru anulare); „Dezabonați activ” neatinsă. Numerele din liste verificate.
- [x] Căutarea de clienți din „Adaugă abonat” / „Adaugă clienți în listă” nu mai ține cont de majuscule.

### Căutare fără diacritice (2026-11-28)
- [x] Panoul de administrare: tabele, liste derulante cu căutare pe server, bara de sus, căutările scrise manual (`app/Database/PostgresGrammar.php`, oprire din `DB_SEARCH_UNACCENT=false`).
- [x] API: căutarea de pe site-urile publice, conturile de organizator, aplicații (fd2f7c0ce). Emailurile, codurile și id-urile nu mai trec prin unaccent (f9f790a78, căutarea în bilete era 30–45 s).
- [x] Liste derulante cu opțiuni fixe: filtrarea din browser ignoră diacriticele (`select-diacritics.blade.php`, df980fb69), în toate panourile.
- Regulă: un `LIKE` simplu rămâne exact (coduri, prefixe); pentru căutare de text se folosește `ilike`.

### Tura B, partea 2 (2026-11-30): găsite, nereparate
- Plăți în așteptare: `computeBalance` pe fiecare rând (N+1); sortarea „Sold de plată” e după `amount`, nu după sold.
- Documente organizatori: generarea PDF duplicată în listă și vizualizare; regenerarea presupune eveniment; previzualizarea `html_content` în iframe fără sandbox; „Detalii decont” încă cu stiluri inline și emoji.
- Carduri cadou: numele cumpărătorului / destinatarului intră în HTML-ul vizualizării fără escape (XSS); `status_label` și ocaziile netraduse; tab-urile se uită la `status`, nu la `expires_at`.
- Rezervări de grup: sume cu „€” scris direct (cardurile cadou în RON).
- Coduri cupon: `ListCouponCodes::mount` scrie în baza de date la fiecare deschidere (expiră / epuizează / copiază codurile organizatorilor); coloana Eveniment face 2 interogări pe rând.
- Task-uri: `STATUS_LABELS` în română fără `__()`.
- Tururi: `event_count` pe rând (N+1). Atracții: căutarea doar pe `name->>ro`.
- Media library: notificări și coloane hardcodate în română; „Copiază URL” pune URL-ul nescăpat într-un șir JS.
- Sold organizator: texte fără `__()`; banca / IBAN din coloanele vechi ale organizatorului, avansul citește conturile bancare noi.
- Rambursare: „Admin Notes” era editabil fără buton de salvare (acum doar afișat).

### Grupa C (2026-11-30): găsite, nereparate
- `/organizer-event-analytics`: clasa cere view-ul `filament.marketplace.pages.organizer-event-analytics`, care nu există (probabil 500).
- `/activity-log` filtrează `log_name = tenant`, deci acțiunile din marketplace nu apar.
- Chart.js încărcat de pe CDN fără versiune (`/incomes`, `/sales-analysis`, `/analytics-dashboard`); pe analytics se calculează date nefolosite (interogări în plus).
- Monede scrise direct: „₽” la capacitățile zilnice, „RON” la statisticile evenimentului, „€” la rezervările de grup.
- Texte fără `__()`: defalcări, stările SMS / chat, notificările din resetarea parolelor și artiștii parteneri, hint-urile din Tracking, titlul „Tax Report: …”, textele din `TaxReportService`.
- Formularul de campanie SMS a fost scris doar pentru tema închisă (corectat parțial din CSS).
- `PartnerArtists`: `$marketplace->id` fără `?->` la atașare. `BulkPasswordReset`: polling-ul ignoră campaniile guest / wp_user; notificarea spune „clienți” pentru orice tip.
- `TaxReports`: filtrele Status și Perioadă se suprapun.

### Reparate 2026-11-30 (după verificarea pe live)
- Verificare live: ~130 de pagini (liste, tab-uri, înregistrări reale, editări) — fără erori de server; editarea unui turneu durează ~17–22 s (din formular, exista dinainte).
- [x] N+1: plăți în așteptare (sold agregat pe pagină), tururi (`withCount`), coduri cupon (evenimente pe pagină), organizatori (pastila de contract).
- [x] Coduri cupon: curățenia de la deschiderea listei rulează cel mult o dată la 2 minute per marketplace.
- [x] Carduri cadou: tab-urile Active / Expirate țin cont de `expires_at`; cod / PIN / stare cu escape (numele erau deja text, nu era XSS); texte și date traduse.
- [x] Tab-uri „Active” / „Inactive” noi trecute pe cheile `(listă)` (coduri cupon, șabloane fiscale, task-uri, carduri cadou).
- [x] `/organizer-event-analytics` (view mutat în ianuarie la `/events/{id}/analytics`) trimite la lista de evenimente.
- [x] Jurnal activitate: include și jurnalul `marketplace` (stări clienți, transferuri) al marketplace-ului.
- [x] Documente: fără emoji, previzualizarea în iframe izolat (`sandbox`), regenerarea verifică marketplace-ul.
- [x] Media library: „Copiază URL” cu URL escapat; texte traduse.
- [x] Chart.js fixat pe 4.4.6 (dashboard, încasări, analiză vânzări, statistici eveniment); analytics nu mai calculează date neafișate.
- [x] Atracții: căutarea în toate limbile numelui.
- [x] Monede: capacități zilnice, statistici eveniment, rezervări de grup.
- [x] Traduceri: defalcări, SMS / chat, resetare parole (+ polling pentru toate segmentele, eticheta corectă a segmentului), artiști parteneri (+ fără marketplace nu mai crapă), Tracking, raport TVA, stările task-urilor, sold organizator, plăți, rapoarte configurabile.
- [x] Sold organizator: banca / IBAN din aceeași sursă ca avansul (conturile bancare, apoi coloanele vechi).
- [x] Breadcrumb cu majusculă pe paginile cu antet nou.
- [~] Rapoarte fiscale: filtrele Status și Perioadă se suprapun la viitoare / trecute — lăsat (nu strică nimic, scoaterea ar elimina opțiuni).
- [x] Sold organizator în moneda marketplace-ului (defalcarea vânzărilor o folosea deja); iconițe în loc de emoji în Media library; formularul de campanie SMS cu text lizibil pe tema deschisă (6c1013143).
- [x] Editarea turneului: defalcarea vânzărilor se calcula de 2 ori pe eveniment la fiecare cerere — acum o dată, rezumatul ținut 2 minute. Defalcarea facturării Tixello ținută 3 min (luna curentă) / 30 min (lunile închise), panoul deschis rămâne live (40ec697a7).

### Pagini rămase (2026-11-30)
- Designuri în artefact (versiunea 25, pagina „Pagini rămase”): Setări (meniu lateral pe 5 grupe), Consolă chat (coadă / conversație / context), Import evenimente (pași + carduri; view comun cu Admin/Tenant → copie pentru marketplace), Analytics eveniment (antet unit, indicatori, perechi de carduri). În așteptarea aprobării.
- Implementate 2026-11-30 (de verificat pe live): Setări b53242188 (tab-uri verticale pe 5 grupe, 824 linii de conținut identice; API-urile server-side rămân în cardul Tracking, unde sunt definite), Import 4705dc4b3 (doar marketplace; comutatorul eveniment existent rămas comutator), Analytics 5b23b1099 (doar clase CSS + acțiuni grupate), Consolă chat 821a17ac7 (listele în coloană fixă, listTab nou; togglePanel păstrat în clasă).

### Ambilet /cont: Setări, Panou, Favorite, Profil (2026-12-03)
Paginile contului de client AmBilet, refăcute după macheta aprobată pe 02.12 (263873011, 001328612, fd4387b94, 50fd7a0f3, a5d575bbd). Probleme găsite pe drum:
- [x] Profil gol pentru toți clienții: calculul căuta `marketplace_event_id`, comenzile AmBilet au `event_id`. Rescris pe biletele deținute (50fd7a0f3).
- [x] Profil: „Evenimente” număra doar evenimentele cu categorie; „Artiști văzuți” punea la socoteală favoritele; cheltuiala includea comenzi rambursate; bulina de nivel afișa punctele (50fd7a0f3).
- [x] Profil: evenimentele de copii ieșeau „Explorator”; tip nou Familist (+ Curios, Party Lover); obiceiurile doar de la 3 evenimente (a5d575bbd).
- [x] Favorite: inima de pe pagina de eveniment nu adăuga la favorite pentru clienții logați (salva doar interesul pe sesiune) (fd4387b94).
- [x] Favorite: lista arăta doar primele 12 (fd4387b94).
- [x] QR-urile cerute de la api.qrserver.com (bilete, abonamente, personal, EPK etc.), desenate acum în browser (d3310b4c7).
- [x] Setări: exportul GDPR mereu 429 (throttle fără prefix împărțea contorul grupului); la fel pe alte 8 rute (21c04094e, a51d53109).
- [x] Setări: selectorul de limbă nu salva nimic (21c04094e).
- [x] api.js: adăugarea la favorite (POST /customer/watchlist) ajungea la listare, iar actualizarea (PUT) ajungea la ștergere; verificarea chema `/customer/watchlist/check?event_id=`, ruta e `/check/{event}`. „Anulează” din Favorite folosește acum adăugarea reală, nu toggle-interest (care umfla contorul de interes).
- [x] Setări pe telefon: comutatoarele aveau 28px înălțime; zona de atingere mărită la 44px, aspectul neschimbat.
- [x] Verificat pe telefon (375px, iframe pe live): Panou, Favorite, Setări, Profil fără depășiri pe orizontală (meniul din Setări se derulează intenționat).
- [~] Favoritele puse înainte de fd4387b94 nu se pot recupera: erau doar interes pe sesiune, fără legătură cu clientul.
- [~] Facebook nu primește imaginea „Anul tău pe AmBilet”, doar linkul (limita Facebook); pe telefon „Partajează” trimite imaginea prin meniul sistemului.
- [x] Repornirea PHP-FPM trecută ca pas obligatoriu în secvența de deploy pe core (deploy manual, din SSH).
- [x] Favorite: eticheta „în 0.4065617534027778 zile” (Carbon 3 întoarce zecimale la diffInDays); acum zile calendaristice, și în „Evenimente următoare” din Panou. „de la” mutat înaintea prețului (de39fe780).
- [x] Meniul clientului refăcut după machetă; pe tabletă (769–1023px) meniul nu avea niciun acces, butonul „Meniul meu” apărea doar sub 769px (de39fe780).
- [x] Contorul de interes: scoaterea din /cont/favorite și „Anulează” nu îl mișcau (doar inima de pe eveniment); acum adăugarea îl crește și scoaterea îl scade. Evenimentul 5363 readus cu tinker.

### Reparate 2026-12-03 + verificarea paginilor rămase
- [x] Documente organizatori: generarea și regenerarea pe același serviciu (`TaxDocumentRenderer`). Regenerarea păstra doar primul eveniment, sărea pagina 2, folosea alt șablon, ștergea `event_ids` din document. La deconturi caută un șablon de tip `decont` care nu există → butonul trimite acum la decont (ccd18ebb1).
- [x] „Detalii decont” pe clasele temei (lizibil pe tema închisă), texte traduse; se afișa doar la tipul `decont`, nu și la `decont_ontop` / `decont_inclus` (ccd18ebb1).
- [x] Plăți în așteptare: sortarea „Sold de plată” era deja pe sold (bifat).
- Verificat pe live 2026-12-03: Setări (16 tab-uri, toate cu conținut), Consolă chat (3 coloane), Import (pașii 1–4), Analytics eveniment (5363) — fără erori.

### Găsite la verificare (2026-12-03), nereparate
- [x] Setări: titlul paginii și al tab-ului rămânea „Settings” (netradus).
- [x] Analytics eveniment (exista dinainte): texte în engleză („+16 today”, „unique”, „Visits -> Purchases”, „On Sale”, „Days Until Event”, comutatorul Revenue / Tickets / Visits, „sales”, „tickets”, „capacity”), mii cu virgulă („1,089”), emoji la sursele de trafic.
- [x] Analytics: suma pe surse de trafic (7,7K + 515 + 215 RON) depășește venitul total (7,1K RON) — atribuirea pe surse numără altfel decât totalul.
- [x] Analytics: prognoza arată „următoarele 7 zile” și pentru un eveniment care are loc azi, cu încasări 0 RON dar +26 / +60 bilete.
- Reparat Analytics: fiecare comandă numărată o dată pe surse (evenimentul purchase se înregistra de mai multe ori), la sursa primei achiziții; încasările din prognoză erau adunate ca text (0 RON); prognoza se oprește la data evenimentului; zilele până la eveniment calendaristice; date, numere și texte în limba panoului; inițiala sursei în loc de emoji.
- [x] Analytics: steagurile (top locații, fereastra globului, fișa cumpărătorului) înlocuite cu codul țării; top locații numără o comandă o dată (era fiecare înregistrare purchase, afișată ca „bilete”); statusul evenimentului tradus („On Sale”).
- [x] Analytics: „Reîmprospătează” nu golea cache-ul (cheile din invalidateCache nu aveau sufixul de canal), deci arăta aceleași cifre 5 minute; acum golește toate perioadele și canalele.

### Ambilet: drumul de cumpărare pe mobil (2026-12-03), găsite, nereparate
Găsite la inventarul pentru macheta paginii de eveniment pe mobil (verificarea: `plans/mds/MOBIL_EVENIMENT_VERIFICARE.md`).
- [x] Bannerul „Ai locuri rezervate în coș” trimitea la `/checkout`, care e 404; acum `/finalizare`. Tot la `/checkout` (404) ajungea și clientul care apăsa „Anulează” la Netopia (`cancel_url`): acum ajunge la pagina comenzii, arătată ca neplătită, cu „Încearcă din nou” (`&anulat=1`).
- [x] Beneficiari: cu „date diferite pentru fiecare bilet” bifat, numele și emailul fiecărui bilet sunt obligatorii (email valid); câmpul greșit e marcat și primește focus.
- [x] Card cultural: la alegerea lui apare caseta cu taxa de administrare (procentul din setări, nu 4% fix) și redirecționarea.
- [x] Codul de reducere și în caseta de coș din antet (aceeași validare ca /cos); nu și în plată (decizie 03.12).

### Revizia drumului de cumpărare (2026-12-03): grave, nereparate
Detalii și ordinea propusă: `plans/mds/MOBIL_EVENIMENT_VERIFICARE.md` secțiunea 9.
- [x] G1 Comanda cu emailul altcuiva rescria numele/telefonul contului și seta parola dacă lipsea; la fel înregistrarea pe emailul unui oaspete (seta parola și loga pe loc). Acum: datele se schimbă doar de clientul logat (altfel se completează doar câmpurile goale), parola unui cont existent se setează doar din linkul trimis pe email.
- [ ] G2 Prețul pe dată (spectacole) nu e folosit de server: clientul plătește alt preț decât vede.
- [x] G3 Codul de reducere invalid la plată e scos fără mesaj; totalul nu e comparat înainte de Netopia. Rezolvat: codul introdus care nu se mai aplică oprește comanda cu 422 promo_invalid și motivul (nimic salvat), pagina scoate codul și reafișează totalul; dacă totalul serverului e mai mare decât cel afișat, pagina nu pleacă la plată și cere a doua apăsare cu totalul real (aceeași comandă).
- [x] G4 Plata confirmată după expirare: locuri vândute de două ori, sold card cadou folosit de două ori. Rezolvat în trei straturi: fereastră de plată 120 min pentru toate comenzile (config/payments.php), plata sosită după expirare nu mai reactivează comanda ci se rambursează automat + email client + alertă admin, iar callback-ul și orders:expire-pending lucrează sub același lock pe rând. Reparare istoric: tickets:audit-quota-sold, seating:fix-orphaned-available-seats, orders:clear-paid-stock-release (dry-run implicit). Card refuzat apoi plată cu alt card (357 în 90 de zile): comanda își ia înapoi locurile și stocul dacă sunt încă libere (Order::reclaimReleasedStock, tot sau nimic), altfel rambursare.
- [ ] G5 Taxa de retur și taxa cardului cultural luate din browser. În lucru: serverul calculează taxa de retur (după apply_to) și taxa cardului cultural din setări; CHECKOUT_SERVER_FEES=log notează diferențele, =enforce încasează cifra serverului. De trecut pe enforce după ce logurile arată că formulele coincid.
- [ ] G6 Plata nu verifică cine deține locurile. În lucru: la crearea comenzii locurile sunt blocate pe rând (claimSeatsForOrder); refuzat dacă locul e pe comanda în așteptare a altui client; locul cu rezervarea expirată (liber sau „held” fără rezervare activă) e rezervat din nou pentru comandă; locul din coșul altui vizitator (rezervare activă, altă sesiune) doar notat în log, refuzat cu CHECKOUT_SEAT_OWNER=enforce după ce logurile arată că sesiunile coincid.
- [ ] G5 notă 05.12: taxa de retur nefolosită din 17.10; card cultural verificat pe istoric (407 comenzi în 90 de zile, raport constant 4,84% = 4% + TVA 21%), formula coincide; rămâne de pus CHECKOUT_SERVER_FEES=enforce pe server.
- [ ] G7 Expirarea unei comenzi vechi poate șterge rezervarea nouă a altui client. Rezolvat în cod (de verificat după deploy): releaseSeatsAndRestoreStock nu mai eliberează un loc cu rezervare activă făcută după comandă (alt vizitator l-a luat după ce rezervarea comenzii expirase); marketplace:cleanup-expired-orders elibera „held” fără nicio verificare și fără lock, acum trece prin aceeași expirare ca orders:expire-pending (Order::expireIfDue, sub lock); --fix-seats lasă în pace locurile cu rezervare activă.
- [ ] G8 Comandă plătită fără locuri marcate vândute (doar log). Rezolvat în cod (de verificat după deploy): confirmarea pe grup era tot-sau-nimic, un singur loc indisponibil lăsa tot grupul plătit „held” și apoi de vânzare; acum se reia loc cu loc (PaymentController::confirmSeatsOneByOne, și la comenzile gratuite), locul deja vândut fără bilet valid al altei comenzi e considerat al comenzii, conflictul real e log error + email admin (orders_email).
- [x] G9 Răspunsul „comandă duplicat” blochează clientul. Rezolvat: răspunsul are acum aceeași formă ca o comandă nouă (orders[0] cu download_key, payment_required), pagina merge la plata comenzii existente; tranzacția cererii e închisă explicit.
  - Verificat live 04.12 (MKT-NYWMJ4CJ): al doilea click întoarce aceeași comandă și ajunge la plată; Netopia acceptă a doua inițiere pe aceeași comandă.
- [x] G9b „Înapoi” din Netopia la /finalizare: pagina revine din cache cu butonul blocat pe „Se redirecționează către plată...” și coșul gol; clientul nu are nicio acțiune. Locul rămas pe comanda în așteptare apare ocupat pe hartă pentru el (rezervarea nu e recunoscută ca a lui).
  - Rezolvat: comanda trimisă la plată e ținută în localStorage (AmbiletPendingPayment, 2h); /finalizare cu coș gol oferă „Continuă plata” dacă comanda e încă pending; pagina de comandă neplătită (anulat=1) are „Continuă plata” în locul lui „Încearcă din nou”; /finalizare și /multumim se reîncarcă la revenirea din cache.
  - Verificat live 04.12 (MKT-QC22FRZS): caseta „Continuă plata” pe /finalizare, ajunge la Netopia; „Înapoi” din Netopia reîncarcă pagina cu caseta activă; /multumim cu anulat=1 arată „Continuă plata”; comanda anulată nu e oferită.
- [ ] G10 „Folosește abonamentul” lasă în coș bilete plătibile.
- [ ] G11 Eveniment amânat cu dată nouă nu se poate cumpăra.
- [x] G12 „Doar la intrare” cu hartă: locurile se pot rezerva de pe telefon. Rezolvat: butonul mobil nu mai deschide harta, openSeatSelection/handleCheckout refuză evenimentele doar la intrare; core refuză rezervarea locurilor (cart) și comanda (checkout) pentru door_sales_only, POS-ul are endpoint separat.
- [x] G13 Folosirea codurilor de reducere nu se anulează la comenzi neplătite. Rezolvat: Order::releasePromoUsage (o dată per comandă) la expirare/eșec/anulare, codul organizatorului își pierde rândul de folosire și contorul, cuponul își scade current_uses, „exhausted” revine „active”; reluarea G4 refolosește codul; istoric: orders:release-unpaid-promo-usage (dry-run implicit).
- [~] G14 infirmată la a doua verificare: serverul face o singură comandă pentru tot coșul.
