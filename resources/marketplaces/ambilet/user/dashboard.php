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

        <!-- Bun venit + nivel -->
        <section class="ab-card ab-hello" aria-label="Bun venit">
            <div class="ab-me">
                <div class="ab-ava-lg" aria-hidden="true"><span id="welcome-initials">--</span><span class="lvl" id="user-level">1</span></div>
                <div style="min-width:0">
                    <p>Bun venit înapoi,</p>
                    <h1 id="welcome-name">--</h1>
                    <div class="chips"><span class="ab-chip red" id="user-badge">Bronze</span><span class="ab-chip" id="user-level-chip">Nivel 1</span></div>
                </div>
            </div>
            <div class="ab-xp">
                <div class="row"><b id="level-title">Nivel 1</b><span class="num" id="level-xp">0 / 500 XP</span></div>
                <div class="ab-meter-xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Progres către nivelul următor" id="level-bar"><i id="level-progress" style="width:0%"></i></div>
                <small class="num" id="level-remaining">500 XP până la nivelul 2</small>
            </div>
        </section>

        <!-- De făcut (se completează doar când e ceva de făcut) -->
        <section id="todo-section" aria-labelledby="todo-title" style="display:flex;flex-direction:column;gap:10px" hidden>
            <h2 id="todo-title" style="font-size:16px;font-weight:800">De făcut</h2>
            <div class="ab-todo" id="todo-list"></div>
        </section>

        <!-- Următorul eveniment -->
        <section class="ab-card ab-next is-compact" id="next-event" aria-labelledby="next-title" hidden></section>

        <!-- Cifre -->
        <div class="ab-stats">
            <a class="ab-card ab-stat" href="/cont/bilete"><div class="top"><b class="num" id="stat-events">0</b><?= amb_icon('ticket', 'i') ?></div><span>Evenimente participat</span></a>
            <a class="ab-card ab-stat" href="/cont/puncte"><div class="top"><b class="num" id="stat-points">0</b><?= amb_icon('hand-coins', 'i') ?></div><span>Puncte acumulate</span></a>
            <a class="ab-card ab-stat" href="/cont/puncte"><div class="top"><b class="num" id="stat-badges">0</b><?= amb_icon('trophy', 'i') ?></div><span>Badge-uri obținute</span></a>
            <a class="ab-card ab-stat" href="/cont/favorite"><div class="top"><b class="num" id="stat-favorites">0</b><?= amb_icon('heart', 'i') ?></div><span>Evenimente favorite</span></a>
        </div>

        <div class="ab-cols">
            <div class="ab-stack">
                <section class="ab-card" aria-labelledby="up-title">
                    <div class="ab-cardhead"><h2 id="up-title">Evenimentele mele următoare</h2><a href="/cont/bilete">Vezi toate<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div id="upcoming-events">
                        <div style="padding:0 16px 16px;display:grid;gap:10px"><div class="ab-skel" style="height:56px"></div><div class="ab-skel" style="height:56px"></div></div>
                    </div>
                </section>

                <section class="ab-card" aria-labelledby="reco-title">
                    <div class="ab-cardhead"><h2 id="reco-title">Recomandate pentru tine</h2><a href="/evenimente">Vezi toate<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-reco" id="recommended-events">
                        <?php for ($i = 0; $i < 6; $i++): ?>
                        <div><div class="ab-skel" style="aspect-ratio:4/3"></div><div class="ab-skel" style="height:14px;margin-top:8px"></div></div>
                        <?php endfor; ?>
                    </div>
                </section>
            </div>

            <div class="ab-stack">
                <?php require_once dirname(__DIR__) . '/includes/gift-card-ui.php'; ?>
                <?= amb_gc_promo('account', ['src' => 'cont']) ?>

                <section class="ab-card" aria-labelledby="quick-title">
                    <div class="ab-cardhead"><h2 id="quick-title">Acțiuni rapide</h2></div>
                    <div class="ab-quick">
                        <a href="/cont/bilete"><span class="ic"><?= amb_icon('download', 'i') ?></span>Descarcă biletele<span class="chev"><?= amb_icon('chevron-right', 'i') ?></span></a>
                        <a href="/evenimente"><span class="ic"><?= amb_icon('search', 'i') ?></span>Descoperă evenimente<span class="chev"><?= amb_icon('chevron-right', 'i') ?></span></a>
                        <a href="/cont/puncte"><span class="ic"><?= amb_icon('hand-coins', 'i') ?></span>Folosește punctele<span class="chev"><?= amb_icon('chevron-right', 'i') ?></span></a>
                    </div>
                </section>

                <section class="ab-card" aria-labelledby="badges-title">
                    <div class="ab-cardhead"><h2 id="badges-title">Badge-uri recente</h2><a href="/cont/puncte">Toate<?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-badges" id="recent-badges"><div class="ab-skel" style="height:42px"></div></div>
                </section>

                <section class="ab-card" aria-labelledby="artists-title">
                    <div class="ab-cardhead"><h2 id="artists-title">Artiștii tăi preferați</h2><a href="/cont/favorite">Toți<?= amb_icon('chevron-right', 'i') ?></a></div>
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
