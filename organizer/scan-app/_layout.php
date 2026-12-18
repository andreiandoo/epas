<?php
/**
 * Scan App Layout — Mobile-first dark theme for /organizator/scan-vechi/*
 *
 * NOT to be confused with the main organizer panel layout (head.php + organizer-sidebar.php).
 * This is a separate, additive-only mini-app that replicates the Tixello Android scanner
 * app for iOS users who cannot install the APK.
 *
 * Usage at the top of each scan-app page (e.g. panou.php, scanare.php):
 *   $scanPage      = 'panou';                              // active tab key
 *   $scanPageTitle = 'Panou';                              // header text
 *   require __DIR__ . '/_layout.php';                      // emits <head>+<body open>+<main open>
 *   // ... page content ...
 *   require __DIR__ . '/_layout_end.php';                  // emits </main>+nav+</body>
 *
 * DO NOT include head.php or organizer-sidebar.php from here — this layout is
 * intentionally self-contained so the scanner UI has no dependency on the main
 * panel layout's heavy SEO head, Tailwind organizer.css bundle, or sidebar.
 */

require_once dirname(__DIR__, 2) . '/includes/config.php';

$scanPage      = $scanPage      ?? 'panou';
$scanPageTitle = $scanPageTitle ?? 'Aplicație Scan';

// Two apps share these pages:
//   /organizator/scan-vechi/*  → organizer app
//   /venue/scan-vechi/*        → venue-owner app (.htaccess adds ?venue=1). Same
//                          tabs as the Android app for venues: Evenimente,
//                          Scanare, Vânzare, Setări.
$scanVenue = ($_GET['venue'] ?? '') === '1';
$scanBase  = $scanVenue ? '/venue/scan-vechi' : '/organizator/scan-vechi';

$tabs = $scanVenue ? [
    'evenimente'   => ['label' => 'Evenimente', 'href' => '/venue/scan-vechi/evenimente'],
    'scanare'      => ['label' => 'Scanare',    'href' => '/venue/scan-vechi/scanare'],
    'vanzare'      => ['label' => 'Vânzare',    'href' => '/venue/scan-vechi/vanzare'],
    'setari-scan'  => ['label' => 'Setări',     'href' => '/venue/scan-vechi/setari'],
] : [
    'panou'        => ['label' => 'Panou',    'href' => '/organizator/scan-vechi/panou'],
    'scanare'      => ['label' => 'Scanare',  'href' => '/organizator/scan-vechi/scanare'],
    'vanzare'      => ['label' => 'Vânzare',  'href' => '/organizator/scan-vechi/vanzare'],
    'rapoarte'     => ['label' => 'Rapoarte', 'href' => '/organizator/scan-vechi/rapoarte'],
    'setari-scan'  => ['label' => 'Setări',   'href' => '/organizator/scan-vechi/setari-scan'],
];
?><!DOCTYPE html>
<html lang="ro" class="scanapp-html">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, maximum-scale=1, user-scalable=no">
    <meta name="theme-color" content="#0A0A0F">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Aplicație Scan">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="format-detection" content="telephone=no">

    <link rel="preconnect" href="https://core.tixello.com" crossorigin>
    <link rel="dns-prefetch" href="https://core.tixello.com">
    <link rel="dns-prefetch" href="https://cdn.jsdelivr.net">

    <link rel="manifest" href="<?= $scanBase ?>/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/organizator/scan-vechi/icon.php?size=180">
    <link rel="icon" type="image/png" sizes="192x192" href="/organizator/scan-vechi/icon.php?size=192">

    <title><?= htmlspecialchars($scanPageTitle) ?> — Aplicație Scan</title>

    <link rel="stylesheet" href="/assets/css/scan-app.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/scan-app.css') ?>">

    <!-- AmbiletAuth + AmbiletAPI from main panel (shared, additive use only) -->
    <script src="/assets/js/auth.js"></script>
    <script src="/assets/js/api.js"></script>
    <style>:where(.amb-icon){display:inline-block;width:1em;height:1em;vertical-align:-0.125em;flex-shrink:0}</style>
    <script src="<?= asset('assets/js/utils/icons.js') ?>"></script>

    <script>
      window.SCAN_APP = window.SCAN_APP || {
        page: <?= json_encode($scanPage) ?>,
        apiBase: <?= json_encode(API_BASE_URL) ?>,
        apiEnv: <?= json_encode(API_ENV) ?>,
        coreUrl: <?= json_encode(CORE_URL) ?>,
        storageUrl: <?= json_encode(STORAGE_URL) ?>,
        version: '0.3.0',
        venue: <?= $scanVenue ? 'true' : 'false' ?>,
        base: <?= json_encode($scanBase) ?>
      };
    </script>
</head>
<body class="scanapp-body" data-scan-page="<?= htmlspecialchars($scanPage) ?>">

  <script>
    (function () {
      var hasVenue = /(?:^|; )ambilet_venue_token=[^;]+/.test(document.cookie);
      var rt = encodeURIComponent(location.pathname + location.search);
      if (window.SCAN_APP && window.SCAN_APP.venue) {
        // Venue app: logged in through the ambilet_venue_token cookie.
        if (!hasVenue) location.replace('/autentificare?redirect=' + rt);
        return;
      }
      if (typeof AmbiletAuth === 'undefined') return;
      var orgIn = AmbiletAuth.isLoggedIn && AmbiletAuth.isLoggedIn();
      // A venue owner (no organizer session) landing on the organizer app
      // is sent to the venue app instead.
      if (!orgIn && hasVenue) { location.replace('/venue/scan-vechi/evenimente'); return; }
      if (!orgIn) {
        var rt = encodeURIComponent(location.pathname + location.search);
        location.replace('/organizator/login?redirect=' + rt);
      }
    })();
  </script>

  <header class="scanapp-topbar">
    <div class="scanapp-topbar__inner">
      <a class="scanapp-topbar__left" href="<?= $scanVenue ? '/venue/scan-vechi/evenimente' : '/organizator/scan-vechi/panou' ?>" aria-label="Aplicație Scan">
        <img src="/assets/images/ambilet-logo.webp" alt="" class="scanapp-topbar__logo">
      </a>
      <div class="scanapp-topbar__right">
        <div class="scanapp-status-pill scanapp-status-pill--online" id="scanapp-status-pill" role="status">
          <span class="scanapp-pulse-dot"></span>
          <span class="scanapp-status-pill__text" id="scanapp-status-text">Live</span>
        </div>
        <button type="button" class="scanapp-bell" id="scanapp-refresh" aria-label="Reîncarcă datele" title="Reîncarcă datele">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="23 4 23 10 17 10"/>
            <polyline points="1 20 1 14 7 14"/>
            <path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>
          </svg>
        </button>
      </div>
    </div>
  </header>

  <?php
    // EventSelector visibility rules (after user feedback):
    //   panou           → full interactive selector (open picker on tap)
    //   scanare/vanzare → read-only event name strip (no chevron, no click)
    //   rapoarte        → nothing (page has its own past-event selector)
    //   setari-scan     → nothing (no event context)
    $selectorMode = 'hidden';
    if ($scanPage === 'panou')        $selectorMode = 'interactive';
    elseif (in_array($scanPage, ['scanare', 'vanzare'], true)) $selectorMode = 'readonly';
  ?>
  <?php if ($selectorMode === 'interactive'): ?>
  <button type="button" class="scanapp-event-selector scanapp-event-selector--interactive" id="scanapp-event-selector-bar">
    <div class="scanapp-event-selector__content">
      <div class="scanapp-event-selector__title-row">
        <div class="scanapp-event-selector__name" id="scanapp-es-name">Niciun eveniment selectat</div>
        <div class="scanapp-event-selector__badge" id="scanapp-es-badge" hidden>
          <span class="scanapp-pulse-dot scanapp-event-selector__badge-dot" id="scanapp-es-badge-dot"></span>
          <span id="scanapp-es-badge-text">Viitor</span>
        </div>
      </div>
      <div class="scanapp-event-selector__meta" id="scanapp-es-meta">Apasă pentru a alege un eveniment</div>
    </div>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--scanapp-text-tertiary)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
  </button>
  <?php elseif ($selectorMode === 'readonly'): ?>
  <div class="scanapp-event-selector scanapp-event-selector--readonly">
    <div class="scanapp-event-selector__content">
      <div class="scanapp-event-selector__title-row">
        <div class="scanapp-event-selector__name" id="scanapp-es-name">—</div>
        <div class="scanapp-event-selector__badge" id="scanapp-es-badge" hidden>
          <span class="scanapp-pulse-dot scanapp-event-selector__badge-dot" id="scanapp-es-badge-dot"></span>
          <span id="scanapp-es-badge-text">Viitor</span>
        </div>
      </div>
      <div class="scanapp-event-selector__meta" id="scanapp-es-meta">—</div>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($scanVenue && in_array($scanPage, ['scanare', 'vanzare'], true)): ?>
  <!-- Venue app: what the venue collected at the door and owes the organizer
       (filled by assets/js/scan-app/venue.js). Always visible on Scanare /
       Vânzare, like on Android. -->
  <div class="scanapp-handover" id="scanapp-handover" hidden></div>
  <?php endif; ?>

  <main class="scanapp-main">
<?php
// All page content rendered between this and _layout_end.php
?>
