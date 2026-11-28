<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Abonamentele mele';
$currentPage = 'passes';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-secondary">Abonamentele mele</h1>
        <p class="text-sm text-muted">Câte intrări mai ai, spectacolele unde le poți folosi și rezervările făcute.</p>
    </div>

    <div id="passes-message" class="mb-4 text-sm font-medium text-primary" role="status"></div>
    <div id="passes-list" class="space-y-4"><p class="text-sm text-muted">Se încarcă...</p></div>

<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/passes-account.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
