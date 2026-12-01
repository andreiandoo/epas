<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Carduri cadou';
$currentPage = 'gift-cards';
$cssBundle = 'account';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>

    <div class="ab" id="gc-root">
        <div class="ab-head">
            <div>
                <h1>Carduri cadou</h1>
                <p class="sub">Cardurile primite, cu suma rămasă, și cele dăruite de tine.</p>
            </div>
            <a class="ab-btn" href="/card-cadou">Cumpără un card cadou</a>
        </div>
        <p class="ab-note" id="gc-msg" role="status" hidden></p>
        <div id="gc-list"><p class="ab-loading">Se încarcă...</p></div>
    </div>

<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/gift-cards-account.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
