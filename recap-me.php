<?php
/**
 * /recapul-meu/{token} — linkul privat din emailul de final de an.
 * Pornește direct cu Povestea anului, pe tot ecranul; la final, omul alege modelul,
 * ce văd prietenii și unde îl trimite. Fără cont.
 * ?dezabonare=1 arată butonul de dezabonare (confirmat prin POST, ca scannerele de email să nu-l apese).
 */
require_once 'includes/config.php';
require_once 'includes/api.php';

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$code = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($_GET['c'] ?? '')));

$snap = null;
if (strlen($code) >= 16 && strlen($code) <= 32) {
    $res = api_get('/recap/private/' . $code);
    $snap = !empty($res['success']) ? ($res['data'] ?? null) : null;
}
$recap = $snap['recap'] ?? null;
$ok = $recap && !empty($recap['events']);
$unsubscribed = !empty($snap['unsubscribed']);
$askUnsub = !empty($_GET['dezabonare']);
$year = (int) ($recap['year'] ?? date('Y'));
$first = trim(explode(' ', trim((string) ($recap['name'] ?? '')))[0] ?? '');
$events = (int) ($recap['events'] ?? 0);
$seri = $events === 1 ? 'O seară' : $events . ($events >= 20 ? ' de' : '') . ' seri';

$pageTitle = 'Recap-ul tău ' . $year;
$noIndex = true;
$cssBundle = 'static';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/recap.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap-me.css') . '">';
$bodyClass = 'rx';
$models = ['A' => 'Povestea anului', 'B' => 'Bonul anului', 'C' => 'Afișul meu', 'D' => 'Pașaportul meu'];

// head.php scrie singur <html>, <head> și <body class="$bodyClass">
include 'includes/head.php';
?>
<?php if (!$ok): ?>
    <main class="rx-gate is-static">
        <div class="rx-gate__in">
            <img class="rx-logo" src="/assets/brand/ambilet-logo.svg" alt="AmBilet">
            <h1 class="rx-h1">Linkul acesta nu mai merge.</h1>
            <p class="rx-sub">Verifică dacă l-ai deschis întreg din email. Recap-ul îl găsești și în contul tău.</p>
            <a class="rx-btn rx-btn--light" href="/cont/recap">Deschide recap-ul din cont</a>
        </div>
    </main>
<?php else: ?>
    <div class="rx-amb" aria-hidden="true"><i></i><i></i><i></i></div>

    <header class="rx-top">
        <a href="/" class="rx-top__logo"><img src="/assets/brand/ambilet-logo.svg" alt="AmBilet"></a>
        <div class="rx-top__ctrl">
            <button type="button" class="rx-chip" id="rx-sound" aria-pressed="true">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path class="on" d="M11 5 6 9H3v6h3l5 4V5Zm4.5 3.5a5 5 0 0 1 0 7M18 6a8.5 8.5 0 0 1 0 12"/><path class="off" d="M11 5 6 9H3v6h3l5 4V5Zm5 4 5 6m0-6-5 6"/></svg>
                <span>Sunet</span>
            </button>
            <button type="button" class="rx-chip" id="rx-skip">Sari la final</button>
        </div>
    </header>

    <main class="rx-main">
        <div class="rx-story">
            <div class="rcp"><div class="screen" id="rx-screen" tabindex="0" aria-label="Recap animat; atinge pentru capitolul următor"></div></div>
        </div>

        <aside class="rx-panel" id="rx-panel" aria-hidden="true" aria-labelledby="rx-panel-title">
            <div class="rx-panel__in">
                <span class="rx-grab" aria-hidden="true"></span>
                <p class="rx-k">Asta a fost <?= $year ?></p>
                <h2 class="rx-h2" id="rx-panel-title">Alege cum îl arăți</h2>

                <div class="rx-models" role="radiogroup" aria-label="Modelul recap-ului">
                    <?php foreach ($models as $m => $label): ?>
                    <div class="rx-m" role="radio" tabindex="<?= $m === 'A' ? '0' : '-1' ?>" aria-checked="<?= $m === 'A' ? 'true' : 'false' ?>" data-model="<?= $m ?>">
                        <div class="rx-m__th rcp"><div class="screen" data-thumb="<?= $m ?>"></div></div>
                        <b><?= $h($label) ?></b>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="rx-priv">
                    <p class="rx-l">Ce văd prietenii</p>
                    <label class="rx-sw"><input type="checkbox" id="rx-show-name" checked><i aria-hidden="true"></i><span>Numele meu</span></label>
                    <label class="rx-sw"><input type="checkbox" id="rx-show-places" checked><i aria-hidden="true"></i><span>Sălile și orașele</span></label>
                </div>

                <div class="rx-share">
                    <button type="button" class="rx-btn rx-btn--primary" id="rx-wa">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19z"/></svg>Trimite pe WhatsApp
                    </button>
                    <div class="rx-share__row">
                        <button type="button" class="rx-btn" id="rx-native" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0-12-4 4m4-4 4 4M5 13v6h14v-6"/></svg>Distribuie
                        </button>
                        <button type="button" class="rx-btn" id="rx-copy">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg><span>Copiază linkul</span>
                        </button>
                    </div>
                </div>
                <p class="rx-note" id="rx-note" aria-live="polite">Cine deschide linkul vede povestea animată, cu muzică.</p>
                <p class="rx-soon">Video-ul pentru story-ul de Instagram vine în curând.</p>

                <div class="rx-foot">
                    <button type="button" class="rx-link" id="rx-again">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.4-5.7L4 8.6M4 4v4.6h4.6"/></svg>Mai vezi o dată
                    </button>
                    <a class="rx-link" href="/">Mergi pe AmBilet</a>
                </div>
            </div>
        </aside>
    </main>

    <section class="rx-gate" id="rx-gate">
        <div class="rx-beams" aria-hidden="true"><i></i><i></i><i></i></div>
        <div class="rx-gate__in">
            <img class="rx-logo" src="/assets/brand/ambilet-logo.svg" alt="AmBilet">
            <p class="rx-k">Recap <?= $year ?></p>
            <h1 class="rx-h1"><?= $first !== '' ? $h($first) . ', <span class="nw">ți-am</span> pregătit' : '<span class="nw">Ți-am</span> pregătit' ?> <em>anul tău pe scenă.</em></h1>
            <p class="rx-sub"><?= $h($seri) ?>, într-o poveste de un minut. Dă sunetul tare.</p>
            <button type="button" class="rx-play" id="rx-start">
                <span class="rx-play__ring" aria-hidden="true"></span><span class="rx-play__ring" aria-hidden="true"></span>
                <span class="rx-play__btn" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z"/></svg></span>
                <span class="rx-play__t">Pornește povestea</span>
            </button>

            <?php if ($askUnsub || $unsubscribed): ?>
            <div class="rx-unsub" id="rx-unsub">
                <?php if ($unsubscribed): ?>
                <b>Nu-ți mai trimitem emailuri de felul acesta.</b>
                <p>Recap-ul rămâne al tău, aici, cât vrei.</p>
                <?php else: ?>
                <b>Nu mai vrei emailuri de la noi?</b>
                <p>Îți scoatem adresa din emailurile cu noutăți și recomandări. Cele despre comenzi și bilete vin în continuare.</p>
                <div class="rx-unsub__row"><button type="button" class="rx-btn rx-btn--light" id="rx-unsub-btn">Da, dezabonează-mă</button><a class="rx-link" href="/recapul-meu/<?= $h($code) ?>">Rămân abonat</a></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <script>window.AMBILET_CARTO = <?= json_encode(defined('CARTO_API_KEY') ? CARTO_API_KEY : '') ?>;</script>
    <script>window.RECAP_ME = <?= json_encode(['code' => $code, 'recap' => $recap, 'unsub' => $askUnsub && !$unsubscribed], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= asset('assets/js/recap-engine.js') ?>"></script>
    <script src="<?= asset('assets/js/pages/recap-me.js') ?>"></script>
<?php endif; ?>
</body>
</html>
