<?php
/**
 * /recap/{cod} — linkul public al recap-ului (WhatsApp). Prima atingere pornește
 * animația și playerul Spotify al artistului preferat (browserele nu pornesc sunetul singure).
 */
require_once 'includes/config.php';
require_once 'includes/api.php';

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$code = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($_GET['c'] ?? '')));

$share = null;
if (strlen($code) >= 8) {
    $res = api_get('/recap/' . $code);
    $share = !empty($res['success']) ? ($res['data'] ?? null) : null;
}
$recap = $share['recap'] ?? null;
$model = $share['model'] ?? 'A';
$name = trim((string) ($recap['name'] ?? ''));
$events = (int) ($recap['events'] ?? 0);
$year = (int) ($recap['year'] ?? date('Y'));
$spotify = $recap['top'][0][3] ?? null;
$spotify = is_string($spotify) && preg_match('/^[A-Za-z0-9]{22}$/', $spotify) ? $spotify : null;

$pageTitle = $recap ? ($name !== '' ? "{$name}: anul pe scenă, recap AmBilet {$year}" : "Anul pe scenă, recap AmBilet {$year}") : 'Recap AmBilet';
$pageDescription = $recap ? ($events === 1 ? 'O seară pe scenă, în recap-ul AmBilet.' : "{$events} seri pe scenă, în recap-ul AmBilet. Tu câte ai avut?") : 'Recap-ul anului pe AmBilet.';
$noIndex = true;
$cssBundle = 'static';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/recap.css') . '"><link rel="stylesheet" href="' . asset('assets/css/recap-page.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap-me.css') . '">';
$bodyClass = 'rv';
// head.php scrie singur <html>, <head> și <body class="$bodyClass">
include 'includes/head.php';
?>
<?php if (!$recap): ?>
    <div class="rv-miss">
        <img src="/assets/brand/ambilet-logo.svg" alt="AmBilet" height="48">
        <b>Recap-ul acesta nu mai există.</b>
        <a href="/cont/recap">Vezi-l pe al tău</a>
    </div>
<?php else: ?>
    <div class="rx-amb" aria-hidden="true"><i></i><i></i><i></i></div>
    <main class="rv-main">
    <div class="rv-col">
    <div class="rv-stage">
        <div class="rcp"><div class="screen" id="rv-screen" aria-label="Recap animat; atinge pentru capitolul următor"></div></div>
        <button type="button" class="rv-tap" id="rv-tap">
            <img src="/assets/brand/ambilet-logo.svg" alt="AmBilet">
            <b><?= $name !== '' ? $h($name) . ': anul pe scenă, ' . $year : 'Anul pe scenă, ' . $year ?></b>
            <span>Atinge ca să-l vezi<?= $spotify ? ', cu sunet' : '' ?></span>
            <i aria-hidden="true"></i>
        </button>
    </div>
    <?php if ($spotify): ?><div class="rv-spot" id="rv-spot"></div><?php endif; ?>
    </div>

    <aside class="rv-inv" aria-labelledby="rv-inv-title">
        <img class="rv-inv__logo" src="/assets/brand/ambilet-logo.svg" alt="AmBilet">
        <p class="rv-inv__k">Recap <?= $year ?></p>
        <h2 class="rv-inv__h" id="rv-inv-title">Și tu ai avut un an pe scenă.</h2>
        <p class="rv-inv__p">Îți facem povestea lui din biletele tale de pe AmBilet: serile, sălile, artiștii, animate și cu muzică. Durează câteva secunde.</p>
        <ul class="rv-inv__models" aria-label="Patru modele din care alegi">
            <li><i class="t1"></i><span>Povestea mea</span></li>
            <li><i class="t2"></i><span>Contabil eveniment</span></li>
            <li><i class="t3"></i><span>Festivalul meu</span></li>
            <li><i class="t4"></i><span>Oriunde, spectator</span></li>
        </ul>
        <a class="rx-btn rx-btn--primary rv-inv__go" href="/cont/recap">Vreau recap-ul meu
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a>
        <p class="rv-inv__small">Intri în contul tău AmBilet și e gata. Nu ai cont? <a href="/inregistrare?redirect=/cont/recap">Îți faci unul într-un minut.</a></p>
        <a class="rv-inv__more" href="/evenimente">Vezi ce urmează în <?= $year + 1 ?></a>
    </aside>
    </main>

    <script>window.AMBILET_CARTO = <?= json_encode(defined('CARTO_API_KEY') ? CARTO_API_KEY : '') ?>;</script>
    <script>window.RV = <?= json_encode(['model' => $model, 'recap' => $recap, 'spotify' => $spotify], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= asset('assets/js/recap-engine.js') ?>"></script>
    <script>
    (function () {
        var player = AmbRecap.mount(document.getElementById('rv-screen'), RV.model, RV.recap, { loop: true });
        var spot = null;
        if (RV.spotify) {
            // playerul oficial Spotify, pregătit dinainte, ca la atingere să pornească pe loc
            window.onSpotifyIframeApiReady = function (API) {
                API.createController(document.getElementById('rv-spot'), { uri: 'spotify:artist:' + RV.spotify, width: '100%', height: 80 }, function (c) { spot = c; });
            };
            var s = document.createElement('script');
            s.src = 'https://open.spotify.com/embed/iframe-api/v1';
            s.async = true;
            document.body.appendChild(s);
        }
        document.getElementById('rv-tap').addEventListener('click', function () {
            this.style.display = 'none';
            player.play();
            if (spot) { try { spot.play(); } catch (e) { /* playerul rămâne vizibil, cu butonul lui */ } }
            else { var a = new Audio(AmbRecap.track(RV.recap.persona_key, RV.model)); a.loop = true; a.play().catch(function () {}); }
        });
    })();
    </script>
<?php endif; ?>
</body>
</html>
