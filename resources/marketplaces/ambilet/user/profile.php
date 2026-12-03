<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Profilul meu';
$currentPage = 'profile';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
$shareSvg = '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="M8.2 10.9l7.6-4.4M8.2 13.1l7.6 4.4"/></svg>';
?>

<link rel="stylesheet" href="<?= asset('assets/css/account-passes-tickets.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/account-dashboard.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/account-profile.css') ?>">

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="profile-root">
        <section class="ab-card ab-cover" aria-label="Profilul tău">
            <div class="band"></div>
            <div class="in">
                <div class="ab-ava-lg" aria-hidden="true"><span id="user-initials">--</span><span class="lvl num" id="user-level">1</span></div>
                <div class="who">
                    <h1 id="user-name">Se încarcă...</h1>
                    <p class="since" id="user-member-since">&nbsp;</p>
                    <div class="chips"><span class="ab-chip red" id="user-type-chip" hidden></span><span class="ab-chip" id="user-level-chip">Nivel 1</span></div>
                </div>
                <div class="actions">
                    <a class="ab-btn" href="/cont/setari#date"><?= amb_icon('pencil', 'i') ?>Editează profilul</a>
                    <button type="button" class="ab-btn" id="share-top"><?= $shareSvg ?>Partajează</button>
                </div>
            </div>
        </section>

        <div class="ab-kpis">
            <div class="ab-card ab-kpi"><b class="num" id="stat-events">–</b><span>Evenimente</span></div>
            <div class="ab-card ab-kpi"><b class="num" id="stat-spent">–</b><span>Lei cheltuiți</span></div>
            <div class="ab-card ab-kpi"><b class="num" id="stat-cities">–</b><span>Orașe vizitate</span></div>
            <div class="ab-card ab-kpi"><b class="num" id="stat-artists">–</b><span>Artiști văzuți</span></div>
        </div>

        <div class="ab-cols">
            <div class="ab-stack">
                <section class="ab-card ab-pad" aria-labelledby="taste-t">
                    <div class="ab-title"><h2 id="taste-t">Profilul tău muzical</h2><span class="hint num" id="taste-hint"></span></div>
                    <div class="ab-persona" id="persona" hidden>
                        <div class="ic" id="persona-icon"><?= amb_icon('sparkles', 'i') ?></div>
                        <div><b id="persona-title"></b><p id="persona-desc"></p></div>
                    </div>
                    <div>
                        <h3 class="ab-h3">Genuri preferate</h3>
                        <div class="ab-bars" id="taste-bars"><p class="ab-loading">Se încarcă...</p></div>
                    </div>
                </section>

                <section class="ab-card ab-pad" aria-labelledby="act-t">
                    <div class="ab-title"><h2 id="act-t">Activitatea ta în <span id="act-year"><?= date('Y') ?></span></h2><span class="hint" id="act-hint"></span></div>
                    <div class="ab-chart-wrap" id="activity-chart"></div>
                </section>

                <section class="ab-card ab-pad" aria-labelledby="top-t">
                    <div class="ab-title"><h2 id="top-t">Artiștii tăi preferați</h2></div>
                    <div class="ab-top-ar" id="top-artists"></div>
                </section>

                <section class="ab-card ab-pad" aria-labelledby="pg-t">
                    <div class="ab-title"><h2 id="pg-t">Genuri muzicale preferate</h2></div>
                    <div class="ab-gchips" id="preferred-genres"></div>
                </section>
            </div>

            <div class="ab-stack">
                <section class="ab-card ab-pad" aria-labelledby="ins-t">
                    <div class="ab-title"><h2 id="ins-t">Pe scurt</h2></div>
                    <div class="ab-insights" id="insights"></div>
                </section>

                <section class="ab-card ab-pad" aria-labelledby="ct-t">
                    <div class="ab-title"><h2 id="ct-t">Orașe vizitate</h2></div>
                    <div class="ab-bars" id="cities"></div>
                </section>

                <section class="ab-card ab-pad" aria-labelledby="bd-t">
                    <div class="ab-title"><h2 id="bd-t">Badge-uri</h2><a class="more" href="/cont/puncte">Vezi toate <?= amb_icon('chevron-right', 'i') ?></a></div>
                    <div class="ab-badges" id="badges"></div>
                </section>

                <section class="ab-share" id="share-section" aria-labelledby="sh-t">
                    <div class="ab-title"><h2 id="sh-t">Partajează profilul</h2></div>
                    <div class="ab-story" id="story" aria-label="Anul tău pe AmBilet">
                        <span class="yr">Anul tău pe AmBilet · <span class="num" id="story-year"><?= date('Y') ?></span></span>
                        <div><div class="big num" id="story-events">0</div><div class="sub" id="story-sub">evenimente</div></div>
                        <div class="grid2">
                            <div>Artistul anului<b id="story-artist">–</b></div>
                            <div>Genul tău<b id="story-genre">–</b></div>
                            <div>Luna de foc<b id="story-month">–</b></div>
                            <div>Nivel<b id="story-level">–</b></div>
                        </div>
                    </div>
                    <p class="ab-muted" id="share-note">Arată-le prietenilor ce concerte ai văzut!</p>
                    <div class="ab-share-btns">
                        <button type="button" class="ab-btn" id="share-img"><?= amb_icon('download', 'i') ?>Salvează imaginea</button>
                        <button type="button" class="ab-btn" id="share-wa">WhatsApp</button>
                        <button type="button" class="ab-btn" id="share-fb">Facebook</button>
                    </div>
                </section>
            </div>
        </div>
    </div>
    <div id="ab-toast-slot" aria-live="polite"></div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-profile.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
