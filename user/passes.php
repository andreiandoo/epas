<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Abonamentele mele';
$currentPage = 'passes';
$cssBundle = 'account';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>

    <div class="ab" id="passes-root">
        <div class="ab-head">
            <div>
                <h1>Abonamentele mele</h1>
                <p class="sub">Câte intrări mai ai, unde le poți folosi și ce ai rezervat.</p>
            </div>
            <a class="ab-btn" href="/abonamente">Cumpără un abonament</a>
        </div>
        <div id="passes-list"><p class="ab-loading">Se încarcă...</p></div>
    </div>

<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/passes-account.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
