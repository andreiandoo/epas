<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Favorite';
$currentPage = 'watchlist';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<link rel="stylesheet" href="<?= asset('assets/css/account-passes-tickets.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/account-favorites.css') ?>">

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="favorites-root">
        <div class="ab-head">
            <div>
                <h1>Favorite</h1>
                <p class="sub">Evenimente, artiști și locații pe care le urmărești</p>
            </div>
        </div>

        <div class="ab-tabs" role="tablist" aria-label="Favorite">
            <button type="button" role="tab" id="tab-btn-events" aria-selected="true" aria-controls="tab-events" data-tab="events">Evenimente<span class="n num" id="events-count">0</span></button>
            <button type="button" role="tab" id="tab-btn-artists" aria-selected="false" aria-controls="tab-artists" data-tab="artists">Artiști<span class="n num" id="artists-count">0</span></button>
            <button type="button" role="tab" id="tab-btn-venues" aria-selected="false" aria-controls="tab-venues" data-tab="venues">Locații<span class="n num" id="venues-count">0</span></button>
        </div>

        <div id="tab-events" role="tabpanel" aria-labelledby="tab-btn-events" class="ab" style="gap:16px">
            <!-- Întâi favoritul care se termină: ultimele bilete -->
            <div class="ab-hot" id="fav-hot" hidden></div>
            <div class="ab-toolbar" id="events-toolbar" hidden>
                <div class="ab-filters" role="group" aria-label="Ordonează">
                    <button type="button" aria-pressed="true" data-sort="soon">Cele mai apropiate</button>
                    <button type="button" aria-pressed="false" data-sort="added">Adăugate recent</button>
                    <button type="button" aria-pressed="false" data-sort="price">Preț crescător</button>
                </div>
                <div class="ab-filters"><button type="button" aria-pressed="false" data-only-available>Doar cu bilete disponibile</button></div>
            </div>
            <div class="ab-favgrid" id="events-grid"><p class="ab-loading">Se încarcă favoritele...</p></div>
        </div>

        <div id="tab-artists" role="tabpanel" aria-labelledby="tab-btn-artists" hidden>
            <div class="ab-favgrid" id="artists-grid"></div>
        </div>

        <div id="tab-venues" role="tabpanel" aria-labelledby="tab-btn-venues" hidden>
            <div class="ab-favgrid" id="venues-grid"></div>
        </div>

        <p class="ab-quiet-note"><span id="notif-banner" hidden><?= amb_icon('bell', 'i') ?>Primești notificări pentru <span id="notification-count" class="num">0</span> favorite când apar bilete sau se apropie sold out-ul. <a href="/cont/setari#notificari">Gestionează</a></span>
            <span>Scoți ceva din favorite cu inima de pe card; ai câteva secunde să anulezi.</span></p>
    </div>
    <div id="ab-toast-slot" aria-live="polite"></div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-favorites.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
