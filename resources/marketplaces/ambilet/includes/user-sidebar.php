<?php
/**
 * User Dashboard Sidebar
 *
 * Variables available:
 * - $currentPage: Current page name for highlighting
 */

// Iconițe după macheta aprobată 02.12.2026 (contur 1.8, capete rotunjite)
$userMenuIcons = [
    'home' => '<path d="M3 11l9-8 9 8M5 9.5V20h5v-6h4v6h5V9.5"/>',
    'ticket' => '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/><path d="M14 6v12" stroke-dasharray="2 2"/>',
    'card' => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 10h18M7 15h4"/>',
    'bag' => '<path d="M6 2h12l2 4v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6z"/><path d="M4 6h16M9 11h6"/>',
    'file' => '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
    'coin' => '<circle cx="12" cy="12" r="9"/><path d="M14.5 9a2.5 2.5 0 00-2.5-1.5c-1.4 0-2.5.8-2.5 2s1.1 1.7 2.5 2 2.5.8 2.5 2-1.1 2-2.5 2A2.5 2.5 0 019.5 15M12 6v1.5M12 16.5V18"/>',
    'gift' => '<path d="M20 12v8H4v-8M2 7h20v5H2zM12 22V7M12 7a3 3 0 10-3-3c0 2 3 3 3 3zm0 0a3 3 0 113-3c0 2-3 3-3 3z"/>',
    // Invită prieteni: un om și semnul plus, pe același contur ca restul
    'invite' => '<circle cx="9.5" cy="8" r="3.5"/><path d="M3 20a6.5 6.5 0 0113 0"/><path d="M19 7.5v6M16 10.5h6"/>',
    'heart' => '<path d="M12 20.5l-1.3-1.2C5.6 14.7 2.5 11.9 2.5 8.4A4.9 4.9 0 017.4 3.5c1.7 0 3.4.8 4.6 2.1a6.2 6.2 0 014.6-2.1 4.9 4.9 0 014.9 4.9c0 3.5-3.1 6.3-8.2 10.9z"/>',
    'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>',
    'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 01-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 010-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 014 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 010 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
    'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 015 .5c0 1.7-2.5 2-2.5 3.5M12 17h.01"/>',
    'out' => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l-5-5 5-5M5 12h12"/>',
    'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'spark' => '<path d="M12 3l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.4z"/><path d="M19 16l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>',
];
$userMenuIcon = function (string $name) use ($userMenuIcons): string {
    return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($userMenuIcons[$name] ?? '') . '</svg>';
};

// Meniul pe grupuri, după macheta aprobată 03.12.2026
$userMenuItems = [
    ['group' => 'Contul tău'],
    ['page' => 'dashboard', 'url' => '/cont', 'label' => 'Panou', 'icon' => 'home'],
];
// Recap-ul anului: în meniu doar când e pornit din config
if (RECAP_PUBLIC) {
    $userMenuItems[] = ['page' => 'recap', 'url' => '/cont/recap', 'label' => 'Recap ' . date('Y'), 'icon' => 'spark'];
}
$userMenuItems = [...$userMenuItems,
    ['group' => 'Bilete și plăți'],
    ['page' => 'tickets', 'url' => '/cont/bilete', 'label' => 'Biletele mele', 'icon' => 'ticket'],
];
// Abonamente: în meniu doar în modul test; la lansare intră în listă
if (!empty($_COOKIE['amb_pass_test'])) {
    $userMenuItems[] = ['page' => 'passes', 'url' => '/cont/abonamente', 'label' => 'Abonamente', 'icon' => 'card'];
}
$userMenuItems[] = ['page' => 'orders', 'url' => '/cont/comenzi', 'label' => 'Comenzi', 'icon' => 'bag'];
$userMenuItems[] = ['page' => 'invoices', 'url' => '/cont/facturi', 'label' => 'Facturi', 'icon' => 'file'];
$userMenuItems[] = ['group' => 'Beneficii'];
$userMenuItems[] = ['page' => 'rewards', 'url' => '/cont/puncte', 'label' => 'Puncte & Recompense', 'icon' => 'coin'];
// Carduri cadou: în meniu după lansare (sau în modul test)
if (GIFT_CARDS_PUBLIC || !empty($_COOKIE['amb_pass_test'])) {
    $userMenuItems[] = ['page' => 'gift-cards', 'url' => '/cont/carduri-cadou', 'label' => 'Carduri cadou', 'icon' => 'gift'];
}
$userMenuItems[] = ['page' => 'referrals', 'url' => '/cont/invitatii', 'label' => 'Invită prieteni', 'icon' => 'invite'];
$userMenuItems[] = ['group' => 'Despre tine'];
$userMenuItems[] = ['page' => 'watchlist', 'url' => '/cont/favorite', 'label' => 'Favorite', 'icon' => 'heart'];
$userMenuItems[] = ['page' => 'profile', 'url' => '/cont/profil', 'label' => 'Profil', 'icon' => 'user'];
$userMenuItems[] = ['page' => 'settings', 'url' => '/cont/setari', 'label' => 'Setări', 'icon' => 'gear'];
$userMenuItems[] = ['page' => 'help', 'url' => '/cont/ajutor', 'label' => 'Ajutor', 'icon' => 'help'];
$currentPage = $currentPage ?? 'dashboard';
?>

<style>
/* Meniul contului: bandă închisă la culoare; pe desktop ocupă toată stânga ecranului */
.amb-acc { --amb-edge: max(16px, calc((100vw - 1280px) / 2)); padding: 24px 16px; }
.amb-acc__main { min-width: 0; }
#user-sidebar { background: #1E293B; }
.amb-side { position: relative; z-index: 1; font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; color: #fff; display: flex; flex-direction: column; gap: 16px; padding: 16px; }
.amb-side svg.i { width: 18px; height: 18px; flex: none; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
.amb-side .who { display: flex; gap: 12px; align-items: center; padding: 0 4px; min-width: 0; }
.amb-side .ava { width: 46px; height: 46px; border-radius: 50%; background: rgba(255,255,255,.12); color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 15px; flex: none; overflow: hidden; box-shadow: 0 0 0 2px #1E293B, 0 0 0 4px #E67E22; }
.amb-side .who b { display: block; font-size: 15px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.amb-side .who small { display: block; color: rgba(255,255,255,.55); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.amb-side .pts { display: flex; align-items: center; justify-content: space-between; gap: 8px; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.08); border-radius: 14px; padding: 11px 14px; font-size: 13px; color: rgba(255,255,255,.65); }
.amb-side .pts > span { display: flex; flex-direction: column; gap: 2px; }
.amb-side .pts b { font-size: 20px; font-weight: 800; color: #fff; }
.amb-side .pts a { color: #FDA4AF; font-weight: 700; text-decoration: none; font-size: 13px; min-height: 32px; display: inline-flex; align-items: center; }
.amb-side nav { display: flex; flex-direction: column; gap: 1px; }
.amb-side nav .grp { font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: rgba(255,255,255,.4); padding: 12px 10px 6px; }
.amb-side nav .grp:first-child { padding-top: 0; }
.amb-side nav a { display: flex; align-items: center; gap: 12px; padding: 6px 10px; min-height: 44px; border-radius: 12px; text-decoration: none; color: rgba(255,255,255,.75); font-weight: 600; font-size: 14px; }
.amb-side nav a .ib { width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; background: rgba(255,255,255,.06); flex: none; }
.amb-side nav a .ib svg.i { width: 17px; height: 17px; }
.amb-side nav a span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.amb-side nav a[aria-current="page"] { background: #fff; color: #1E293B; font-weight: 700; box-shadow: 0 10px 24px -12px rgba(0,0,0,.6); }
.amb-side nav a[aria-current="page"] .ib { background: #A51C30; color: #fff; }
.amb-side .out { border-top: 1px solid rgba(255,255,255,.1); padding-top: 10px; }
.amb-side .out button { display: flex; align-items: center; gap: 10px; width: 100%; padding: 9px 12px; min-height: 44px; border: 0; background: none; border-radius: 10px; color: rgba(255,255,255,.55); font: 500 14px 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; cursor: pointer; text-align: left; }
.amb-side :focus-visible { outline: 2px solid #FDA4AF; outline-offset: 2px; }
.amb-side .x { display: none; }
@media (hover: hover) {
  .amb-side nav a:not([aria-current="page"]):hover { background: rgba(255,255,255,.08); color: #fff; }
  .amb-side .out button:hover { background: rgba(255,255,255,.08); color: #fff; }
}
@media (prefers-reduced-motion: no-preference) { .amb-side nav a, .amb-side .out button { transition: background-color .15s ease, color .15s ease; } }
@media (min-width: 1024px) {
  .amb-acc { display: grid; grid-template-columns: calc(var(--amb-edge) + 272px) minmax(0, 1fr); padding: 0; min-height: calc(100vh - 68px); }
  .amb-acc__main { padding: 32px var(--amb-edge) 72px 36px; }
  #user-sidebar { position: relative !important; width: auto; display: flex; justify-content: flex-end; overflow: clip; transform: none; }
  /* lumina și textura din fundalul meniului */
  #user-sidebar::before { content: ""; position: absolute; right: -120px; bottom: -160px; width: 420px; height: 420px; border-radius: 50%; background: radial-gradient(circle, rgba(165,28,48,.45), rgba(165,28,48,0) 65%); pointer-events: none; }
  #user-sidebar::after { content: ""; position: absolute; inset: 0; background: repeating-linear-gradient(135deg, rgba(255,255,255,.025) 0 1px, transparent 1px 14px); pointer-events: none; }
  .amb-side { position: sticky; top: 76px; align-self: flex-start; width: 272px; padding: 28px 18px 40px 0; }
}
@media (max-width: 1023px) {
  /* butonul „Meniul meu” apărea doar sub 769px; pe tabletă meniul nu avea nicio cale de acces */
  #mobile-sidebar-toggle { display: flex; }
  #mobile-toggle-sentinel { display: block; }
  .amb-side { min-height: 100%; padding: 16px; padding-top: max(16px, env(safe-area-inset-top, 0px)); }
  .amb-side .x { display: grid; place-items: center; position: absolute; top: 12px; right: 12px; width: 44px; height: 44px; border: 0; background: none; color: rgba(255,255,255,.7); border-radius: 10px; cursor: pointer; }
  .amb-side .who { padding-right: 48px; }
}
</style>

<!-- Mobile Sidebar Overlay -->
<div id="sidebar-overlay" class="fixed inset-0 z-40 hidden bg-black/50 lg:hidden"></div>

<!-- Sidebar -->
<aside id="user-sidebar" class="mobile:z-[1000] fixed lg:static inset-y-0 right-0 z-50 w-72 transform translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out flex-shrink-0 overflow-y-auto" aria-label="Meniul contului">
    <div class="amb-side">
        <button id="close-sidebar" class="x" type="button" aria-label="Închide meniul"><?= $userMenuIcon('close') ?></button>

        <div class="who">
            <div class="ava" id="sidebar-user-avatar" aria-hidden="true"><span id="sidebar-user-initials">--</span></div>
            <div style="min-width:0">
                <b id="sidebar-user-name">Contul meu</b>
                <small id="sidebar-user-email"></small>
            </div>
        </div>

        <div class="pts"><span>Punctele tale<b class="num" id="sidebar-user-points">0</b></span><a href="/cont/puncte">Folosește</a></div>

        <nav aria-label="Secțiunile contului">
            <?php foreach ($userMenuItems as $item):
                if (isset($item['group'])): ?>
            <div class="grp"><?= $item['group'] ?></div>
            <?php continue; endif;
                $isActive = $currentPage === $item['page']; ?>
            <a href="<?= $item['url'] ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><span class="ib"><?= $userMenuIcon($item['icon']) ?></span><span><?= $item['label'] ?></span></a>
            <?php endforeach; ?>
        </nav>

        <div class="out">
            <button type="button" onclick="AmbiletAuth.logout();"><?= $userMenuIcon('out') ?><span>Deconectare</span></button>
        </div>
    </div>
</aside>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('user-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const toggleBtn = document.getElementById('mobile-sidebar-toggle');
    const closeBtn = document.getElementById('close-sidebar');

    function openSidebar() {
        sidebar.classList.remove('translate-x-full');
        overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        sidebar.classList.add('translate-x-full');
        overlay.classList.add('hidden');
        document.body.style.overflow = '';
    }

    if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    function updateSidebarUser() {
        if (typeof AmbiletAuth !== 'undefined') {
            const user = AmbiletAuth.getUser();
            if (user) {
                const initials = user.name?.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() || '--';
                const initialsEl = document.getElementById('sidebar-user-initials');
                const nameEl = document.getElementById('sidebar-user-name');
                const emailEl = document.getElementById('sidebar-user-email');
                const pointsEl = document.getElementById('sidebar-user-points');

                if (initialsEl) initialsEl.textContent = initials;
                if (nameEl) nameEl.textContent = user.name || 'Contul meu';
                if (emailEl) emailEl.textContent = user.email || '';
                if (pointsEl) pointsEl.textContent = (user.points || 0).toLocaleString('ro-RO');
            }
        }
    }

    function refreshSidebarPoints() {
        if (typeof AmbiletAPI === 'undefined' || typeof AmbiletAuth === 'undefined') return;
        if (!AmbiletAuth.isLoggedIn || !AmbiletAuth.isLoggedIn()) return;
        if (!AmbiletAPI.customer || !AmbiletAPI.customer.getPoints) return;

        AmbiletAPI.customer.getPoints().then(response => {
            if (!response || !response.success || !response.data) return;
            const pointsData = response.data.points || response.data;
            const balance = pointsData.balance || 0;

            const sidebarEl = document.getElementById('sidebar-user-points');
            if (sidebarEl) sidebarEl.textContent = balance.toLocaleString('ro-RO');
            const headerEl = document.getElementById('header-user-points');
            if (headerEl) headerEl.textContent = balance.toLocaleString('ro-RO');

            if (AmbiletAuth.updateCustomerData) {
                AmbiletAuth.updateCustomerData({ points: balance });
            }
        }).catch(() => {});
    }

    updateSidebarUser();
    setTimeout(updateSidebarUser, 500);
    setTimeout(refreshSidebarPoints, 800);
});
</script>
