<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Recap-ul anului';
$currentPage = 'recap';
$cssBundle = 'account';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap-page.css') . '">';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
$recapYear = (int) date('Y');
?>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="recap-root">
        <div class="ab-head">
            <div>
                <h1>Recap-ul tău <?= $recapYear ?></h1>
                <p class="sub">Anul tău pe scenă, din biletele tale. Alege cum arată, apoi pune-l pe story sau trimite-l pe WhatsApp.</p>
            </div>
        </div>

        <p class="ab-loading" id="recap-loading">Îți pregătim recap-ul…</p>

        <div class="ab-card rp-empty" id="recap-empty" hidden>
            <b>Încă nu ai seri în <?= $recapYear ?>.</b>
            <p>Recap-ul se face din biletele la evenimentele la care ai fost anul acesta.</p>
            <a class="ab-btn primary" href="/evenimente">Descoperă evenimente</a>
        </div>

        <div class="rp" id="recap-main" hidden>
            <div class="rp-pick" role="radiogroup" aria-label="Modelul recap-ului">
                <button type="button" role="radio" aria-checked="true" data-model="A"><i class="th ta"></i><b>Povestea anului</b><span>Capitolele anului tău</span></button>
                <button type="button" role="radio" aria-checked="false" data-model="B"><i class="th tb"></i><b>Bonul anului</b><span>Toate serile, la bon</span></button>
                <button type="button" role="radio" aria-checked="false" data-model="C"><i class="th tc"></i><b>Afișul meu</b><span>Festivalul tău</span></button>
                <button type="button" role="radio" aria-checked="false" data-model="D"><i class="th td"></i><b>Pașaportul meu</b><span>Ștampilele anului</span></button>
            </div>

            <div class="rp-stage">
                <div class="rcp rp-preview"><div class="screen" id="recap-screen" tabindex="0" aria-label="Previzualizare recap; atinge pentru capitolul următor"></div></div>
                <div class="rp-side">
                    <div class="rp-ctrl"><button type="button" class="ab-btn" id="recap-replay">De la capăt</button><button type="button" class="ab-btn" id="recap-sound" aria-pressed="false">Pornește sunetul</button></div>
                    <audio id="recap-audio" preload="none" loop></audio>

                    <div class="ab-card rp-share">
                        <b>Distribuie</b>
                        <label class="rp-sw"><input type="checkbox" id="recap-hide-name"><span>Ascunde numele meu</span></label>
                        <label class="rp-sw"><input type="checkbox" id="recap-hide-places"><span>Ascunde sălile și orașele</span></label>
                        <button type="button" class="ab-btn primary" id="recap-wa">Trimite pe WhatsApp</button>
                        <button type="button" class="ab-btn" id="recap-copy">Copiază linkul</button>
                        <p class="rp-note" id="recap-share-note">Linkul arată recap-ul animat, cu piesa artistului tău, oricui îl deschide.</p>
                        <div class="rp-soon"><b>Story pentru Instagram și Facebook</b><span>Video-ul vertical, gata de pus pe story, vine în curând.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/recap-engine.js') . '"></script>'
    . '<script defer src="' . asset('assets/js/pages/user-recap.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
