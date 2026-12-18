/* AmBilet Scan (web) service worker. Written by scripts/build-web.js;
 * The version, base path and precache list are filled in at build time.
 *
 * - App files (hashed JS chunks, icons, index.html) are cached at install,
 *   so the app opens with no signal and starts fast.
 * - index.html: network first, cached copy when offline.
 * - Hashed files under _expo/ and assets/: cache first (they never change).
 * - Everything else (the API proxy, core, CDNs): not touched here. Offline
 *   scans and sales are queued by the app itself.
 * - A new version waits until the app asks for it (banner "Versiune nouă"),
 *   so nobody gets reloaded in the middle of a sale.
 */
const VERSION = "2.2.0-dev.20-1797605457083";
const BASE = "/organizator/scan";
const CACHE = 'ambilet-scan-' + VERSION;
const PRECACHE = [
  "/organizator/scan/index.html",
  "/organizator/scan/_expo/static/js/web/__common-9128b5bda44aa6beebd5d81d42934d4c.js",
  "/organizator/scan/_expo/static/js/web/index-1f49289810e7bdfa1b2b460a2805dba5.js",
  "/organizator/scan/_expo/static/js/web/DashboardScreen-2024e18dcf9522dd2fc2e3209f4b3614.js",
  "/organizator/scan/_expo/static/js/web/SalesScreen-248e527a845c86f20f42e7c333cedcd0.js",
  "/organizator/scan/_expo/static/js/web/__expo-metro-runtime-37844bfe9405ed99797bdb43820a0459.js",
  "/organizator/scan/_expo/static/js/web/SettingsScreen-307d7c9121823baa3c7c58cccdfd8b5f.js",
  "/organizator/scan/_expo/static/js/web/index-756f107a6984c0ed4273112c5085a069.js",
  "/organizator/scan/_expo/static/js/web/ReportsScreen-7f9ddd0ecba0ad48ff5748b1c87424f5.js",
  "/organizator/scan/_expo/static/js/web/VenueTicketDetailScreen-1b6d484f87d0b0bdbaf1950cb609faf7.js",
  "/organizator/scan/_expo/static/js/web/VenueEventsScreen-0ceb8f3e6974c8e0ea2bbd2268510322.js",
  "/organizator/scan/_expo/static/js/web/VenueEventDetailScreen-0c2c89d44a723ee1612f5461987c7e3d.js",
  "/organizator/scan/_expo/static/js/web/CheckInScreen-be9b9bdabb494b52bcba1c16467b2e29.js",
  "/organizator/scan/assets/assets/sounds/warning.b1fe4cf7def40298a7f6ecfd44bc23e5.wav",
  "/organizator/scan/assets/assets/sounds/error.b2d7c7bd5fa2c2fe2de503bfbc11de3b.wav",
  "/organizator/scan/assets/assets/sounds/success.6fc8e5768e8a95704c7f33a55836191a.wav",
  "/organizator/scan/assets/assets/logo-header.18d301b542a48dc3386cf4aae94cc30b.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/back-icon.35ba0eaec5a4f5ed12ca16fabeae451d.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/clear-icon.c94f6478e7ae0cdd9f15de1fcb9e5e55@2x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/clear-icon.c94f6478e7ae0cdd9f15de1fcb9e5e55@3x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/close-icon.808e1b1b9b53114ec2838071a7e6daa7@2x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/clear-icon.c94f6478e7ae0cdd9f15de1fcb9e5e55.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/clear-icon.c94f6478e7ae0cdd9f15de1fcb9e5e55@4x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/close-icon.808e1b1b9b53114ec2838071a7e6daa7.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/close-icon.808e1b1b9b53114ec2838071a7e6daa7@4x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/close-icon.808e1b1b9b53114ec2838071a7e6daa7@3x.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/back-icon-mask.0a328cd9c1afd0afe8e3b1ec5165b1b4.png",
  "/organizator/scan/assets/node_modules/@react-navigation/elements/lib/module/assets/search-icon.286d67d3f74808a60a78d3ebf1a5fb57.png",
  "/organizator/scan/apple-touch-icon.png",
  "/organizator/scan/icon-192.png",
  "/organizator/scan/icon-512.png"
];

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const c = await caches.open(CACHE);
    await c.addAll(PRECACHE);
    // Telefon cu aplicatia web veche (cache „scanapp-”): paginile ei nu mai
    // exista la aceasta adresa, deci preluam imediat, fara bannerul de versiune.
    const keys = await caches.keys();
    if (keys.some((k) => k.startsWith('scanapp-'))) await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter((k) => (k.startsWith('ambilet-scan-') && k !== CACHE)
      // cache-ul aplicatiei web vechi de la aceeasi adresa (cea de rezerva are alt prefix)
      || k.startsWith('scanapp-')).map((k) => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  if (event.data === 'skip-waiting') self.skipWaiting();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin || !url.pathname.startsWith(BASE + '/')) return;
  if (url.pathname === BASE + '/sw.js') return;

  if (req.mode === 'navigate' || url.pathname === BASE + '/' || url.pathname === BASE + '/index.html') {
    event.respondWith((async () => {
      try {
        const fresh = await fetch(req);
        const c = await caches.open(CACHE);
        c.put(BASE + '/index.html', fresh.clone());
        return fresh;
      } catch {
        const cached = await caches.match(BASE + '/index.html');
        return cached || Response.error();
      }
    })());
    return;
  }

  event.respondWith((async () => {
    const cached = await caches.match(req);
    if (cached) return cached;
    const res = await fetch(req);
    if (res.ok) {
      const c = await caches.open(CACHE);
      c.put(req, res.clone());
    }
    return res;
  })());
});
