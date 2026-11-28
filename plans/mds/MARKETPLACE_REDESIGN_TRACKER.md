# Redesign panou marketplace — tracker

Baza: `https://core.tixello.com/marketplace` (în tabel apare doar calea de după ea).
Reper de stil: pagina de decont `/payouts/{id}`. Designurile aprobate sunt în artefactul de redesign.

**Unde suntem:** grupul A implementat (a3f02c757), nedeployat. Designurile B (organizator, client, comandă servicii, tichete suport, artist, conturi artiști) sunt în artefact, pagini noi — aștept aprobarea.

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
| Artiști — listă | `/artists` | 🟡 | editarea artistului rămâne la B |
| Hărți locuri — listă | `/seating-layouts` | 🟡 | editarea la D (designer) |
| Hărți eveniment — listă + editare | `/event-seating-layouts` | ✅ | eveniment afișat |
| Organizatori — listă | `/organizers` | 🟡 | vizualizare/editare la B |
| Deconturi — listă + pagina decontului | `/payouts`, `/payouts/{id}` | ✅ | pagina reper |
| Comenzi servicii — listă | `/service-orders` | 🟡 | vizualizare la B |
| Facturi organizatori — listă | `/organizer-invoices` | 🟡 | editare la B |
| Clienți — listă | `/marketplace-customers` | 🟡 | vizualizare/editare la B |
| Comenzi — listă + vizualizare | `/orders`, `/orders/{id}` | ✅ | `/orders/{id}/edit` neatins |
| Bilete — listă + vizualizare | `/tickets`, `/tickets/{id}` | ✅ | |
| Cereri rambursare — listă | `/refund-requests` | 🟡 | vizualizare la B |
| Asigurări comenzi — listă | `/orders-insurance` | ✅ | |
| Solduri | `/balances` | 🟡 | scos doar instrumentarul vechi |

## B — medii (cele mai folosite, de început cu ele)

| Pagină | URL | Stare | Note |
|---|---|---|---|
| Organizator — vizualizare | `/organizers/{id}` | ⬜ | artefact scurt |
| Organizator — editare | `/organizers/{id}/edit` | ⬜ | |
| Sold organizator | `/organizers/{id}/balance` | ⬜ | poate C |
| Client — vizualizare | `/marketplace-customers/{id}` | ⬜ | artefact scurt |
| Client — editare | `/marketplace-customers/{id}/edit` | ⬜ | |
| Cerere rambursare — vizualizare | `/refund-requests/{id}` | ⬜ | ca rambursarea din comandă |
| Comandă servicii — vizualizare | `/service-orders/{id}` | ⬜ | |
| Factură organizator — editare | `/organizer-invoices/{id}/edit` | ⬜ | |
| Tichete suport — listă | `/support-tickets` | ⬜ | |
| Tichet suport — vizualizare | `/support-tickets/{id}` | ⬜ | fir mesaje |
| Documente organizatori — listă | `/organizer-documents` | ⬜ | |
| Document organizator — vizualizare | `/organizer-documents/{id}` | ⬜ | |
| Plăți în așteptare — listă | `/pending-payments` | ⬜ | doar aspect, nu mutăm nimic |
| Plată în așteptare — vizualizare | `/pending-payments/{id}` | ⬜ | |
| Artist — editare | `/artists/{id}/edit` | ⬜ | |
| Conturi artiști — listă + vizualizare | `/artist-accounts`, `/artist-accounts/{id}` | ⬜ | |
| Comandă — editare | `/orders/{id}/edit` | ⬜ | |
| Coduri cupon | `/coupon-codes-list`, `/coupon-codes-list/{id}`, `/coupon-codes-list/bulk` | ⬜ | |
| Campanii cupoane | `/coupon-codes` | ⬜ | |
| Coduri promo organizatori | `/organizer-promo-codes`, `/organizer-promo-codes/{id}` | ⬜ | |
| Task-uri | `/marketplace-todos`, `/marketplace-todos/{id}` | ⬜ | |
| Leads organizatori | `/organizer-leads`, `/organizer-leads/{id}` | ⬜ | ascuns la AmBilet |
| Newsletter | `/newsletters`, `/newsletters/{id}/edit` | ⬜ | formular mare |
| Liste contacte | `/contact-lists`, `/contact-lists/{id}/edit`, `/contact-lists/{id}/subscribers` | ⬜ | |
| Carduri cadou | `/gift-cards`, `/gift-cards/{id}` | ⬜ | |
| Comenzi card cultural | `/orders-cultural-card` | ⬜ | ca asigurările (A) |
| Rezervări de grup | `/group-bookings`, `/group-bookings/{id}`, `/group-booking` | ⬜ | |
| Seif | `/seif`, `/seif/{id}` | ⬜ | |
| Media library | `/media-libraries`, `/media-libraries/{id}` | ⬜ | |
| Tururi | `/tours`, `/tours/{id}/edit` | ⬜ | |
| Atracții | `/attractions`, `/attractions/{id}/edit` | ⬜ | |
| Șabloane fiscale | `/tax-templates`, `/tax-templates/{id}/edit` | ⬜ | |

## C — grele (artefact întâi, una câte una)

| Pagină | URL | Stare | Note |
|---|---|---|---|
| Încasări | `/incomes` | ⬜ | prioritar |
| Raport vânzări | `/sales-report` | ⬜ | prioritar |
| Defalcare vânzări | `/sales-breakdown` | ⬜ | |
| Analiză vânzări | `/sales-analysis` | ⬜ | |
| Defalcare facturare Tixello | `/billing-breakdown` | ⬜ | |
| Rapoarte organizatori | `/organizer-reports` | ⬜ | |
| Rapoarte fiscale | `/tax-reports` | ⬜ | |
| Rapoarte registru fiscal | `/tax-registry-reports` | ⬜ | |
| Raport TVA eveniment | `/event-tax-report/{event}` | ⬜ | |
| Statistici all-time | `/all-time-stats` | ⬜ | |
| Analytics | `/analytics-dashboard` | ⬜ | |
| Analytics eveniment organizator | `/organizer-event-analytics` | ⬜ | |
| Eveniment — statistici / analytics | `/events/{id}/statistics`, `/events/{id}/analytics` | ⬜ | |
| Eveniment — capacități zilnice | `/events/{id}/daily-capacities` | ⬜ | |
| Eveniment — istoric / bilete externe / import | `/events/{id}/activity-log`, `/events/{id}/external-tickets`, `/events/import` | ⬜ | |
| Invitații | `/invitations` | ⬜ | |
| Raport abuz invitații | `/invitation-abuse-report` | ⬜ | |
| Campanii SMS | `/sms-campaigns` | ⬜ | |
| Notificări SMS / WhatsApp | `/sms-notifications`, `/whatsapp-notifications` | ⬜ | |
| Notificări | `/notifications` | ⬜ | |
| Consolă chat / statistici chat | `/chat-console`, `/chat-stats` | ⬜ | |
| Setări | `/settings` | ⬜ | multe tab-uri |
| Configurare plăți | `/payment-config` | ⬜ | |
| Configurare contabilitate | `/accounting-config` | ⬜ | |
| Setări email | `/email-settings` | ⬜ | |
| Tracking | `/tracking-settings` | ⬜ | |
| Asigurare bilete | `/ticket-insurance` | ⬜ | |
| Microservicii + setări | `/microservices`, `/microservices/{slug}/settings` | ⬜ | |
| Profil | `/profile` | ⬜ | |
| Utilizare locații | `/venue-usage` | ⬜ | |
| Artiști / locații partenere | `/partner-artists`, `/partner-venues` | ⬜ | |
| Resetare parole în masă | `/bulk-password-reset` | ⬜ | |
| Log activitate / Documentație / Manual | `/activity-log`, `/documentation`, `/manual` | ⬜ | |

## A — rapide (listă + editare simplă, pe grupuri)

| Grup | Pagini (listă · editare `/{id}/edit`) | Stare |
|---|---|---|
| Taxonomii | `/event-categories` · `/marketplace-venue-categories` · `/ticket-types` · `/interests` · `/attraction-types` · `/traveler-types` | ✅ (de verificat pe live) |
| Geo | `/cities` · `/counties` · `/regions` · `/city-intents` | ✅ (de verificat pe live) |
| Conținut | `/hero-banners` · `/blog-articles` · `/blog-categories` · `/kb-articles` · `/kb-categories` · `/pages` · `/system-updates` | ✅ (de verificat pe live) |
| Comunicare | `/email-templates` · `/email-logs` (+ `/{id}`) · `/contact-tags` · `/unsubscribes` | ✅ (de verificat pe live) |
| Setări | `/users` · `/marketplace-admins` · `/support-departments` · `/support-problem-types` · `/vanity-urls` · `/tax-registry` · `/domains` | ⬜ |
| Echipă organizator | `/marketplace-organizer-team-members/{id}/edit` | ⬜ |
| Chat | `/chat-canned-responses` · `/chat-blocklists` · `/chat-holidays` · `/chat-operator-schedules` | ✅ (de verificat pe live) |
| Gamification | `/gamification-badges` · `/gamification-rewards` · `/gamification-redemptions` · `/gamification-customer-badges` · `/gamification-customer-levels` · `/gamification-experience` · `/gamification-xp-actions` · `/gamification-settings` · `/customer-points` | ✅ (de verificat pe live) |
| Instrumente | `/gift-card-designs` · `/media-partners` · `/service-pricing` · `/ticket-templates` · `/partner-ads` · `/partner-articles` | ⬜ |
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

## Probleme găsite pe drum

Regula: după fiecare tură de pagini notez aici problemele găsite; le reparăm după ce se termină UI/UX (sau când se cere explicit). Bifat = reparat.

- [x] `/affiliates/{id}`: pagina cerea view-ul `filament.marketplace.pages.view-affiliate`, care nu exista, iar URL-ul de tracking folosea `domains()` (inexistent pe marketplace). Reparat: view marketplace + domeniul marketplace-ului.
- [x] `AffiliateResource` și `AffiliateConversionResource`: `toolbarActions()` apelat de două ori. Reparat: un singur apel, „Aprobă selectate” revine la afiliați.
