<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Contul Meu';
$currentPage = 'dashboard';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<link rel="stylesheet" href="<?= asset('assets/css/account-passes-tickets.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/account-dashboard.css') ?>">

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="dashboard-root">

        <!-- Salut + nivel (discret) -->
        <div class="ab-greet">
            <div style="min-width:0">
                <h1 id="welcome-name">Bună</h1>
                <p class="ab-purpose" id="welcome-sub">Se încarcă biletele tale…</p>
            </div>
            <a class="ab-lvl" href="/cont/puncte" id="level-pill" aria-label="Nivelul tău">
                <span class="n" id="user-level">1</span>
                <span class="tx"><small><b id="user-badge">Bronze</b> · <span class="num" id="level-remaining">500 XP până la nivelul 2</span></small>
                <span class="ab-meter-xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Progres către nivelul următor" id="level-bar"><i id="level-progress" style="width:0%"></i></span></span>
            </a>
        </div>

        <!-- 1. Motivul vizitei: următorul eveniment -->
        <section class="ab-next is-hero" id="next-event" aria-labelledby="next-title" hidden></section>

        <!-- 2. De făcut: rânduri subțiri, doar când e ceva -->
        <section class="ab-alerts" id="todo-section" aria-label="De făcut" hidden><div id="todo-list"></div></section>

        <div class="ab-cols">
            <div class="ab-stack">
                <section class="ab-card" aria-labelledby="up-title" id="upcoming-card">
                    <div class="ab-cardhead"><h2 id="up-title">Mai ai bilete la</h2><a href="/cont/bilete">Toate biletele<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div id="upcoming-events">
                        <div style="padding:0 16px 16px;display:grid;gap:10px"><div class="ab-skel" style="height:56px"></div><div class="ab-skel" style="height:56px"></div></div>
                    </div>
                </section>

                <section class="ab-quiet" aria-labelledby="reco-title">
                    <div class="ab-quiethead"><h2 id="reco-title">Recomandate pentru tine</h2><a href="/evenimente">Vezi toate<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-reco" id="recommended-events">
                        <?php for ($i = 0; $i < 6; $i++): ?>
                        <div><div class="ab-skel" style="aspect-ratio:4/3"></div><div class="ab-skel" style="height:14px;margin-top:8px"></div></div>
                        <?php endfor; ?>
                    </div>
                </section>
            </div>

            <div class="ab-stack">
                <section class="ab-quiet" aria-labelledby="quick-title">
                    <div class="ab-quiethead"><h2 id="quick-title">Scurtături</h2></div>
                    <div class="ab-tiles">
                        <a class="ab-tile" href="/cont/bilete"><span class="ti"><?= amb_icon('download', 'i') ?></span><b>Descarcă biletele</b><small class="num" id="tile-tickets">PDF</small></a>
                        <a class="ab-tile" href="/cont/puncte"><span class="ti"><?= amb_icon('hand-coins', 'i') ?></span><b>Folosește punctele</b><small class="num" id="tile-points">Punctele tale</small></a>
                        <a class="ab-tile" href="/cont/invitatii"><span class="ti"><?= amb_icon('users', 'i') ?></span><b>Invită prieteni</b><small>Primești puncte</small></a>
                        <a class="ab-tile" href="/cont/facturi"><span class="ti"><?= amb_icon('file-text', 'i') ?></span><b>Facturile mele</b><small>Toate comenzile</small></a>
                    </div>
                </section>

                <a class="ab-year" href="/cont/profil" id="year-card" aria-label="Anul tău în cifre, vezi profilul">
                    <div class="hd"><b>Anul tău în cifre · <span id="year-label"><?= date('Y') ?></span></b><span>Profil<?= amb_icon('chevron-right', 'i') ?></span></div>
                    <div class="big"><div><strong class="num" id="year-events">0</strong><small id="year-events-label">evenimente</small></div>
                        <div class="ab-spark" id="year-spark" aria-hidden="true"></div></div>
                    <div class="row3">
                        <div><b class="num" id="year-cities">–</b><span>orașe</span></div>
                        <div><b class="num" id="stat-badges">0</b><span>badge-uri</span></div>
                        <div><b id="year-month">–</b><span>luna de foc</span></div>
                    </div>
                </a>

                <?php require_once dirname(__DIR__) . '/includes/gift-card-ui.php'; ?>
                <?= amb_gc_promo('account', ['src' => 'cont']) ?>

                <section class="ab-quiet" aria-labelledby="badges-title">
                    <div class="ab-quiethead"><h2 id="badges-title">Badge-uri recente</h2><a href="/cont/puncte">Toate<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-badges" id="recent-badges"><div class="ab-skel" style="height:42px"></div></div>
                </section>

                <section class="ab-quiet" aria-labelledby="artists-title">
                    <div class="ab-quiethead"><h2 id="artists-title">Artiștii tăi preferați</h2><a href="/cont/favorite">Toți<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-artists" id="favorite-artists"><span style="color:#64748B;font-size:13px">Se încarcă…</span></div>
                </section>
            </div>
        </div>
    </div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-dashboard.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
