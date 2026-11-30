# Ecran live de vânzări (ambilet.ro/live/)

Ecran de tip TV pentru vânzările marketplace-ului. Arată:
- totalul lunii, cu variația față de luna trecută până în același moment;
- comenzile și biletele, valoarea medie și clienții noi;
- „azi” față de aceeași zi din săptămâna trecută;
- vânzările pe zile și ritmul cumulat;
- un glob cu orașele și ultimele comenzi, care apar live.

Accesul e cu parolă.

## Cum funcționează

```
browser ──(sesiune)──▶ ambilet.ro/live/api.php ──(X-API-Key + X-Live-Token)──▶ core: GET /api/marketplace-client/live-dashboard
```

- **Core:** `app/Http/Controllers/Api/MarketplaceClient/LiveDashboardController.php`.
  - Doar citire, cu cache de 10 secunde per marketplace.
  - Datele sunt ale marketplace-ului din cheia API, deci aceeași rută merge pentru orice marketplace.
  - „Vândut” are aceeași regulă ca pagina Incomes: status paid/confirmed/completed, după `paid_at`, fără comenzile de test (`TestPos::ORDER_SOURCES`) și fără importuri.
- **Oprit implicit:** cât timp `LIVE_DASHBOARD_TOKEN` lipsește din `.env`, ruta răspunde 404. Cheile whitelabel primesc 404 întotdeauna.
- **Fără date personale:** nu ajung nume, emailuri sau telefoane. Orașul e al cumpărătorului (`marketplace_customers.city` sau adresa de facturare din setări); dacă lipsește, se folosește orașul locației evenimentului.
- **Clienți noi:** conturi cu parolă, plus cumpărătorii creați la checkout care au cel puțin o comandă plătită.
- **Fără modificări în fluxul de comenzi:** nu există observer, job sau webhook nou.
- **Ambilet:** fișierele sunt în `resources/marketplaces/ambilet/live/` (index.php = login + pagina, api.php = proxy, dashboard.html = interfața, vendor/ = harta).
  - Secretele stau în `data/secrets.php`, pe server.
  - Limita de încercări de login se ține în `data/live-throttle.json`.

## Activare

1. **Core `.env`:** `LIVE_DASHBOARD_TOKEN=<șir lung aleator>`, generat cu `php -r "echo bin2hex(random_bytes(24));"`. Apoi `php artisan config:cache`.
2. **ambilet.ro, `data/secrets.php`:** adaugi:
   ```php
   'live_password_hash' => '<rezultatul: php -r "echo password_hash(\'PAROLA\', PASSWORD_DEFAULT);">',
   'live_token' => '<același șir ca LIVE_DASHBOARD_TOKEN>',
   ```
3. **Deploy:** core (pull + config:cache + route:cache), apoi `deploy-ambilet.bat`.
4. Deschizi `https://ambilet.ro/live/`. Pe TV: dublu-click intră pe tot ecranul, iar cursorul dispare singur.

Pentru verificarea aspectului fără date reale, după login deschizi `/live/?demo`.

## Glob / România

Comutatorul de sub hartă schimbă globul cu harta României. Pe hartă, fiecare comandă din lună apare ca un punct, grupat în jurul orașului cumpărătorului. Lângă oraș se vede numărul de comenzi, iar legenda arată câte comenzi vin din afara țării. Comenzile noi apar cu ping pe oraș. Alegerea se ține minte în browser. Pentru un link direct pe un TV: `/live/?view=country`.

Orașele se recunosc după nume:
- reședințele de județ;
- localitățile mari din jurul Bucureștiului;
- sectoarele Bucureștiului;
- câteva orașe din diaspora;
- texte de tipul „Mun. București, Sector 3”.

Un oraș necunoscut nu apare pe hartă, dar intră în totaluri. Lista e `CITY` în `dashboard.html`.

## Altă platformă

Pe alt marketplace (bilete.online, viaqui):
1. Copiezi folderul `live/`.
2. În `index.php` schimbi brandul, culorile, `globe.center` și moneda.
3. Pui `live_token` și `live_password_hash` în `data/secrets.php` al site-ului.

Core-ul nu are nevoie de nimic în plus.

Interfața are o sursă de referință separată de acest repo, generică, cu mod demo. Când o îmbunătățești acolo, copiezi `dashboard.html` aici.
