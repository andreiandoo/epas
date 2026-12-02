<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/gift-card-ui.php';
$pageTitle = 'Carduri cadou';
$currentPage = 'gift-cards';
$cssBundle = 'account';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">' . amb_gc_css();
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
            <a class="ab-btn primary" href="/card-cadou?src=cont-carduri"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg> Cumpără un card cadou</a>
        </div>
        <p class="ab-note" id="gc-msg" role="status" hidden></p>
        <div id="gc-list"><p class="ab-loading">Se încarcă...</p></div>
    </div>
    <?php // designul fiecărei trepte, completat de script cu suma cardului ?>
    <?php foreach (amb_gc_tiers() as $slug => $t): ?>
    <template data-gc-tier="<?= $slug ?>"><?= amb_gc_card((float) $t['from']) ?></template>
    <?php endforeach; ?>

<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/gift-cards-account.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
