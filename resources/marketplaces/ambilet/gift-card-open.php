<?php
/**
 * /cadou?c=&k= — pagina de deschidere a cardului cadou (din email sau din linkul
 * trimis de cumpărător). Linkul ține loc de card: arată codul și PIN-ul.
 */
require_once 'includes/config.php';
require_once 'includes/api.php';
require_once 'includes/gift-card-ui.php';

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cardId = (int) ($_GET['c'] ?? 0);
$key = preg_match('/^[a-f0-9]{32}$/', (string) ($_GET['k'] ?? '')) ? (string) $_GET['k'] : '';

$card = null;
if ($cardId > 0 && $key !== '') {
    $res = api_get('/gift-cards/shop/cards/' . $cardId, ['k' => $key]);
    $card = !empty($res['success']) ? ($res['data'] ?? null) : null;
}

$occTitles = ['birthday' => 'La mulți ani!', 'christmas' => 'Crăciun fericit!', 'thank_you' => 'Îți mulțumesc!', 'congratulations' => 'Felicitări!'];
$fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
$day = fn ($d) => $d ? date('d.m.Y', strtotime($d)) : '';

$pageTitle = 'Ai primit un cadou';
$pageDescription = 'Un card cadou AmBilet pentru bilete la evenimente.';
$noIndex = true;
$transparentHeader = false;
$cssBundle = 'static';
$headExtra = amb_gc_css();
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <?php include 'includes/head.php'; ?>
</head>
<body class="min-h-screen font-body bg-surface text-secondary">
    <?php include 'includes/header.php'; ?>

    <main class="gco" id="gco"<?= $card ? ' data-card="' . $cardId . '"' : '' ?>>
        <span class="gco__glow" aria-hidden="true"></span>
        <div class="gco__in">
        <?php if (!$card): ?>
            <div class="gco__off">
                <h1 class="gco__title" style="font-size:30px">Linkul nu mai merge</h1>
                <p class="gco__meta" style="margin-bottom:22px">Verifică dacă l-ai copiat întreg sau cere-i celui care ți l-a trimis să ți-l dea din nou.</p>
                <a class="gcp-btn gcp-btn--sm" href="/card-cadou">Despre cardurile cadou</a>
            </div>
        <?php else:
            $name = trim((string) ($card['recipient_name'] ?? ''));
            $from = trim((string) ($card['from'] ?? ''));
            $occ = $occTitles[$card['occasion'] ?? ''] ?? null;
            $amount = (float) $card['amount'];
            $balance = (float) $card['balance'];
            $usable = !empty($card['is_usable']);
            ?>
            <div class="gco__closed">
                <p class="gco__kick"><?= $from !== '' ? $h($from) . ' ți-a trimis un cadou' : 'Ai primit un cadou' ?></p>
                <h1 class="gco__title"><?= $name !== '' ? $h($name) . ', e pentru tine' : 'E pentru tine' ?></h1>
                <button type="button" class="gco__box" id="gco-open" aria-label="Deschide cadoul">
                    <span class="gco__base"></span>
                    <span class="gco__ribbon-v"></span>
                    <span class="gco__lid"></span>
                    <span class="gco__ribbon-h"></span>
                    <span class="gco__bow"></span>
                </button>
                <button type="button" class="gcp-btn" id="gco-open-btn">Deschide cadoul</button>
            </div>

            <div class="gco__reveal">
                <?php if ($occ): ?><p class="gco__kick" style="font-size:18px;font-weight:700;color:#fff"><?= $h($occ) ?></p><?php endif; ?>
                <h1 class="gco__title"><?= $h($fmt($amount)) ?> de lei pentru bilete</h1>
                <div class="gco__card"><?= amb_gc_card($amount) ?></div>

                <?php if (!empty($card['message'])): ?>
                <div class="gco__msg"><p>„<?= $h($card['message']) ?>”</p><?php if ($from !== ''): ?><span>de la <?= $h($from) ?></span><?php endif; ?></div>
                <?php endif; ?>

                <?php if ($usable && !empty($card['code'])): ?>
                <div class="gco__code">
                    <small>Codul și PIN-ul, pentru plată</small>
                    <div><b><?= $h($card['code']) ?></b> &nbsp;·&nbsp; PIN <b><?= $h($card['pin']) ?></b></div>
                    <button type="button" class="gco__copy" data-copy="<?= $h($card['code']) ?>">Copiază codul</button>
                </div>
                <p class="gco__meta">
                    <?php if ($balance < $amount): ?>Mai ai <?= $h($fmt($balance)) ?> lei din <?= $h($fmt($amount)) ?>. <?php endif; ?>
                    Valabil până pe <?= $h($day($card['expires_at'] ?? '')) ?>. La plată scrii codul și PIN-ul la „Ai un card cadou?”.
                </p>
                <div class="gco__actions">
                    <a class="gcp-btn" href="/evenimente">Alege unde mergi</a>
                    <?php if (!empty($card['claimable'])): ?>
                    <button type="button" class="gco__save" id="gco-save" data-code="<?= $h($card['code']) ?>" data-pin="<?= $h($card['pin']) ?>">Salvează cardul în contul tău</button>
                    <?php endif; ?>
                </div>
                <div class="gco__ideas" id="gco-ideas" hidden>
                    <h2>Câteva idei pentru suma de pe card</h2>
                    <div class="gci__list" id="gco-ideas-list"></div>
                </div>
                <?php elseif (($card['status'] ?? '') === 'expired'): ?>
                <p class="gco__meta">Cardul a expirat pe <?= $h($day($card['expires_at'] ?? '')) ?>.</p>
                <?php elseif (in_array($card['status'] ?? '', ['cancelled', 'revoked'], true)): ?>
                <p class="gco__meta">Cardul a fost anulat.</p>
                <?php else: ?>
                <p class="gco__meta">Suma de pe card a fost folosită integral.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <?php include 'includes/scripts.php'; ?>

    <?php if ($card): ?>
    <script>
    (function () {
        var root = document.getElementById('gco');
        var seenKey = 'gco_open_' + root.dataset.card;
        var balance = <?= json_encode($usable ? max(25, $balance) : 0) ?>;
        var ideasDone = false;

        function open(animate) {
            if (root.classList.contains('is-opening')) return;
            root.classList.add('is-opening');
            // întâi zboară capacul, apoi apare cardul
            setTimeout(function () { root.classList.add('is-open'); }, animate ? 650 : 0);
            try { sessionStorage.setItem(seenKey, '1'); } catch (e) {}
            if (!ideasDone && balance > 0) { ideasDone = true; loadIdeas(); }
        }
        ['gco-open', 'gco-open-btn'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', function () { open(true); });
        });
        try { if (sessionStorage.getItem(seenKey)) open(false); } catch (e) {}

        var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
        var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        var months = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        function loadIdeas() {
            fetch('/api/proxy.php?action=gift-cards.ideas&amount=' + encodeURIComponent(Math.round(balance)), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    var list = (res && res.data && res.data.suggestions) || [];
                    if (!list.length) return;
                    document.getElementById('gco-ideas-list').innerHTML = list.slice(0, 6).map(function (e) {
                        var dt = e.starts_at ? new Date(String(e.starts_at).slice(0, 10) + 'T12:00:00') : null;
                        var when = dt && !isNaN(dt) ? dt.getDate() + ' ' + months[dt.getMonth()] : '';
                        return '<a class="gci__ev" href="/bilete/' + encodeURIComponent(e.slug) + '">'
                            + (e.image ? '<img class="gci__img" src="' + esc(e.image) + '" alt="" loading="lazy">' : '<span class="gci__img"></span>')
                            + '<span class="gci__meta"><span class="gci__name">' + esc(e.name) + '</span>'
                            + '<span class="gci__when">' + esc([when, e.venue_city].filter(Boolean).join(' · ')) + '</span>'
                            + '<span class="gci__price">de la ' + esc(fmt(e.price)) + ' lei</span></span></a>';
                    }).join('');
                    document.getElementById('gco-ideas').hidden = false;
                })
                .catch(function () {});
        }

        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-copy]');
            if (!b || !navigator.clipboard) return;
            navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
                b.textContent = 'Copiat';
                setTimeout(function () { b.textContent = 'Copiază codul'; }, 1600);
            });
        });

        // salvează cardul în cont (doar pentru cardurile trimise prin link)
        var save = document.getElementById('gco-save');
        if (save) save.addEventListener('click', function () {
            if (typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) {
                window.location.href = '/autentificare?redirect=' + encodeURIComponent(location.pathname + location.search);
                return;
            }
            save.disabled = true;
            save.textContent = 'Se salvează...';
            fetch('/api/proxy.php?action=gift-cards.claim', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': 'Bearer ' + AmbiletAuth.getToken() },
                body: JSON.stringify({ code: save.dataset.code, pin: save.dataset.pin })
            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
              .then(function (res) {
                  if (res.ok || /already claimed this/i.test((res.d && res.d.message) || '')) {
                      save.outerHTML = '<a class="gco__save" href="/cont/carduri-cadou">Salvat. Îl găsești în cont, la Carduri cadou</a>';
                  } else {
                      save.disabled = false;
                      save.textContent = 'Nu s-a putut salva. Încearcă din nou';
                  }
              })
              .catch(function () { save.disabled = false; save.textContent = 'Salvează cardul în contul tău'; });
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
