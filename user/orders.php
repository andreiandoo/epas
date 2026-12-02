<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Comenzile mele';
$currentPage = 'orders';
$cssBundle = 'account';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="orders-root">
        <div class="ab-head">
            <div>
                <h1>Comenzile mele</h1>
                <p class="sub num" id="orders-summary">Se încarcă comenzile...</p>
            </div>
        </div>

        <div class="ab-toolbar" id="orders-toolbar" hidden>
            <div class="ab-filters" id="orders-filters" role="group" aria-label="Filtrează după stare"></div>
            <label class="ab-search" id="orders-search-wrap" hidden>
                <svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input id="orders-search" type="search" placeholder="Caută eveniment sau număr comandă" aria-label="Caută în comenzi">
            </label>
        </div>

        <div id="orders-list" class="ab" style="gap:16px"><p class="ab-loading">Se încarcă comenzile...</p></div>
    </div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-orders.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
