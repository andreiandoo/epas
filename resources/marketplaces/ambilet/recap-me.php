<?php
/**
 * /recapul-meu/{token} — linkul privat din emailul de final de an.
 * Omul își vede recap-ul fără să se logheze, alege modelul și decide dacă îl distribuie.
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
$unsubscribed = !empty($snap['unsubscribed']);
$askUnsub = !empty($_GET['dezabonare']);
$year = (int) ($recap['year'] ?? date('Y'));
$first = trim(explode(' ', trim((string) ($recap['name'] ?? '')))[0] ?? '');

$pageTitle = 'Recap-ul tău ' . $year;
$noIndex = true;
$cssBundle = 'static';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/account-passes-tickets.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap.css') . '">'
    . '<link rel="stylesheet" href="' . asset('assets/css/recap-page.css') . '">';
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <?php include 'includes/head.php'; ?>
</head>
<body class="min-h-screen font-body bg-surface text-secondary">
    <?php include 'includes/header.php'; ?>

    <main class="rm">
        <div class="ab" id="recap-root">
<?php if (!$recap || empty($recap['events'])): ?>
            <div class="ab-card rp-empty">
                <b>Linkul acesta nu mai merge.</b>
                <p>Verifică dacă l-ai deschis întreg din email. Recap-ul îl găsești oricând și în contul tău.</p>
                <a class="ab-btn primary" href="/cont/recap">Deschide recap-ul din cont</a>
            </div>
<?php else: ?>
            <?php if ($askUnsub || $unsubscribed): ?>
            <div class="ab-card rm-unsub" id="recap-unsub">
                <?php if ($unsubscribed): ?>
                <b>Nu-ți mai trimitem emailuri de felul acesta.</b>
                <p>Recap-ul rămâne al tău, aici, cât vrei.</p>
                <?php else: ?>
                <b>Nu mai vrei emailuri de la noi?</b>
                <p>Îți scoatem adresa din emailurile cu noutăți și recomandări. Cele despre comenzile și biletele tale vin în continuare.</p>
                <div class="rp-ctrl"><button type="button" class="ab-btn primary" id="recap-unsub-btn">Da, dezabonează-mă</button><a class="ab-btn" href="/recapul-meu/<?= $h($code) ?>">Rămân abonat</a></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="ab-head">
                <div>
                    <h1><?= $first !== '' ? $h($first) . ', recap-ul tău ' . $year : 'Recap-ul tău ' . $year ?></h1>
                    <p class="sub">Îl vezi doar tu. Alege cum arată, apoi, dacă vrei, trimite-l prietenilor.</p>
                </div>
            </div>

            <div class="rp" id="recap-main">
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
                            <p class="rp-note" id="recap-share-note">Cine deschide linkul vede recap-ul animat, cu piesa artistului tău. Linkul acesta din email rămâne doar al tău.</p>
                            <div class="rp-soon"><b>Story pentru Instagram și Facebook</b><span>Video-ul vertical, gata de pus pe story, vine în curând.</span></div>
                        </div>
                    </div>
                </div>
            </div>
<?php endif; ?>
        </div>
    </main>

<?php if ($recap && !empty($recap['events'])): ?>
    <script>window.RECAP_ME = <?= json_encode(['code' => $code, 'recap' => $recap], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= asset('assets/js/recap-engine.js') ?>"></script>
    <script src="<?= asset('assets/js/pages/user-recap.js') ?>"></script>
    <?php if ($askUnsub && !$unsubscribed): ?>
    <script>
    document.getElementById('recap-unsub-btn').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        fetch('/api/proxy.php?action=recap.private.unsubscribe&c=' + encodeURIComponent(RECAP_ME.code), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: '{}' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) throw new Error();
                document.getElementById('recap-unsub').innerHTML = '<b>Gata, nu-ți mai trimitem emailuri de felul acesta.</b><p>Recap-ul rămâne al tău, aici, cât vrei.</p>';
            })
            .catch(function () { btn.disabled = false; btn.textContent = 'Nu a mers, încearcă din nou'; });
    });
    </script>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
