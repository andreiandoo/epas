<?php
/**
 * Abonamente de spectacole: listă, cumpărare și întoarcerea de la plată.
 * Totul trece prin server, cheia API nu ajunge în browser.
 *
 *   /abonamente                     toate abonamentele active
 *   /abonamente?organizator=slug    ale unui organizator
 *   /abonamente?pachet=slug         unul singur (și cele ascunse)
 *   /abonamente?test=cheie          modul test (cookie o zi); ?test=0 iese
 */
require_once 'includes/config.php';
require_once 'includes/api.php';

$pageTitle = 'Abonamente';
$pageDescription = 'Abonamente cu intrări la mai multe spectacole.';
$transparentHeader = false;

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = fn ($v, $c) => number_format((float) $v, 2, ',', '.') . ' ' . ($c === 'RON' ? 'lei' : $c);
$date = fn ($v) => date('d.m.Y', strtotime((string) $v));
// cu valabilitate în luni: „6 luni de la cumpărare”, altfel data fixă
$validity = function ($p) {
    if (empty($p['validity_months'])) {
        return 'până la ' . date('d.m.Y', strtotime((string) $p['valid_until']));
    }
    $from = !empty($p['validity_starts_on']) ? strtotime((string) $p['validity_starts_on']) : null;
    // cine cumpără înainte de „Valabil de la” are lunile de atunci
    return (int) $p['validity_months'] . ' luni ' . ($from && $from > time() ? 'începând cu ' . date('d.m.Y', $from) : 'de la cumpărare');
};
$slugParam = fn ($k) => preg_match('/^[A-Za-z0-9_-]{1,190}$/', (string) ($_GET[$k] ?? '')) ? (string) $_GET[$k] : '';

$baseUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ambilet.ro');

// Cheia de test vine din panou și stă în cookie, ca să meargă și pe paginile de eveniment
$testKey = (string) ($_COOKIE['amb_pass_test'] ?? '');
if (isset($_GET['test'])) {
    $testKey = preg_match('/^[a-f0-9]{24}$/', (string) $_GET['test']) ? (string) $_GET['test'] : '';
    setcookie('amb_pass_test', $testKey, [
        'expires'  => $testKey === '' ? time() - 3600 : time() + 86400,
        'path'     => '/',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
$testKey = preg_match('/^[a-f0-9]{24}$/', $testKey) ? $testKey : '';
$isTester = false;
$error = '';
$paymentForm = null;
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field = fn ($k) => trim((string) ($_POST[$k] ?? ''));
    $old = [
        'variant_id' => (int) $field('variant_id'),
        'quantity'   => max(1, min(10, (int) $field('quantity'))),
        'first_name' => $field('first_name'),
        'last_name'  => $field('last_name'),
        'email'      => $field('email'),
        'phone'      => $field('phone'),
    ];

    if ($field('website') !== '') {
        // câmp ascuns, completat doar de roboți
        $error = 'Comanda nu a putut fi trimisă.';
    } elseif (!$old['variant_id'] || $old['first_name'] === '' || $old['last_name'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Alege categoria și completează numele și o adresă de email validă.';
    } elseif (empty($_POST['accept_terms'])) {
        $error = 'Pentru a continua trebuie să accepți termenii abonamentului.';
    } else {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? null);
        $res = api_post('/passes/checkout', [
            'variant_id'   => $old['variant_id'],
            'quantity'     => $old['quantity'],
            'customer'     => [
                'first_name' => $old['first_name'],
                'last_name'  => $old['last_name'],
                'email'      => $old['email'],
                'phone'      => $old['phone'] ?: null,
            ],
            'accept_terms' => true,
            'ip_address'   => filter_var($ip, FILTER_VALIDATE_IP) ?: null,
            'user_agent'   => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
            'test_key'     => $testKey ?: null,
            'simulate'     => !empty($_POST['simulate']),
        ]);
        $order = $res['data']['order'] ?? null;

        if (empty($res['success']) || !$order) {
            $error = $res['message'] ?? $res['error'] ?? 'Comanda nu a putut fi înregistrată.';
        } else {
            $back = $baseUrl . '/abonamente?' . http_build_query(['comanda' => $order['order_number'], 'k' => $order['key']]);
            if (!empty($order['paid'])) {
                header('Location: ' . $back);
                exit;
            }
            $pay = api_post('/orders/' . (int) $order['id'] . '/pay', [
                'return_url' => $back,
                'cancel_url' => $back,
            ]);
            $payData = $pay['data'] ?? [];

            if (empty($pay['success']) || empty($payData['payment_url'])) {
                $error = 'Plata nu a putut fi pornită. Încearcă din nou în câteva minute.';
            } elseif (($payData['method'] ?? '') === 'POST' && !empty($payData['form_data'])) {
                $paymentForm = ['action' => $payData['payment_url'], 'fields' => $payData['form_data']];
            } else {
                header('Location: ' . $payData['payment_url']);
                exit;
            }
        }
    }
}

$orderNumber = $slugParam('comanda');
$orderInfo = null;
$passes = [];
if ($orderNumber !== '') {
    $res = api_get('/passes/orders/' . rawurlencode($orderNumber), ['k' => (string) ($_GET['k'] ?? '')]);
    $orderInfo = !empty($res['success']) ? ($res['data'] ?? null) : null;
} else {
    $res = api_get('/passes', array_filter([
        'organizer' => $slugParam('organizator'),
        'product'   => $slugParam('pachet'),
        'test'      => $testKey,
    ]));
    $passes = $res['data']['passes'] ?? [];
    $isTester = !empty($res['data']['test']);
}

$cssBundle = 'static';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/passes-public.css') . '">';

// ── ajutoare de afișare ──
$hexOk = fn ($c) => is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c);
$accentOf = fn ($p) => $hexOk($p['accent_color'] ?? null) ? $p['accent_color'] : '#A51C30';
$shade = function ($hex, $k) {
    $n = hexdec(substr($hex, 1));
    return sprintf('#%02x%02x%02x', min(255, (int) round(($n >> 16) * $k)), min(255, (int) round((($n >> 8) & 255) * $k)), min(255, (int) round(($n & 255) * $k)));
};
$soft = function ($hex) {
    $n = hexdec(substr($hex, 1));
    return sprintf('rgba(%d,%d,%d,.12)', $n >> 16, ($n >> 8) & 255, $n & 255);
};
$initial = fn ($name) => mb_strtoupper(mb_substr(trim((string) $name), 0, 1)) ?: 'A';
$minVariant = function ($p) {
    $v = null;
    foreach ($p['variants'] as $x) {
        if (!$v || $x['total'] < $v['total']) $v = $x;
    }
    return $v;
};
$fee = fn ($v) => round((float) $v['total'] - (float) ($v['price'] ?? $v['total']), 2);
$basePrice = fn ($v) => (float) ($v['price'] ?? $v['total']);
$perEntry = fn ($p, $v) => $p['entries_total'] ? $v['total'] / $p['entries_total'] : $v['total'];
$entriesLabel = fn ($p) => (int) $p['entries_paid'] . ($p['entries_bonus'] ? '+' . (int) $p['entries_bonus'] : '');
$months = ['ian.', 'feb.', 'mar.', 'apr.', 'mai', 'iun.', 'iul.', 'aug.', 'sep.', 'oct.', 'nov.', 'dec.'];
$shortDate = function ($iso) use ($months) {
    $t = strtotime((string) $iso);
    return $t ? date('j', $t) . ' ' . $months[(int) date('n', $t) - 1] : '';
};
$ICONS = [
    'ticket' => '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/>',
    'pin' => '<path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'cal' => '<path d="M8 3v3M16 3v3M4 9h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/>',
    'check' => '<path d="M5 12l5 5L20 7"/>',
    'gift' => '<path d="M20 12v8H4v-8M2 7h20v5H2zM12 22V7M12 7a3 3 0 10-3-3c0 2 3 3 3 3zm0 0a3 3 0 113-3c0 2-3 3-3 3z"/>',
    'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
    'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M18 20a6 6 0 00-2.5-4.9"/>',
    'spark' => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>',
    'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'undo' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 010 12h-3"/>',
    'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
];
$KIND_ICON = ['copii' => 'users', 'teatru' => 'spark', 'muzica' => 'spark', 'concerte' => 'spark', 'opera' => 'spark', 'comedie' => 'spark', 'altele' => 'ticket'];
$ic = fn ($n, $style = '') => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"' . ($style ? ' style="' . $style . '"' : '') . '>' . ($ICONS[$n] ?? '') . '</svg>';
$logo = fn ($p, $class = '') => !empty($p['logo_url'])
    ? '<span class="' . $class . '"><img src="' . $h($p['logo_url']) . '" alt=""></span>'
    : '<span class="' . $class . '" style="background:' . $h($accentOf($p)) . ';color:#fff">' . $h($initial($p['organizer']['name'])) . '</span>';

$detail = ($slugParam('pachet') !== '' && count($passes) === 1) ? $passes[0] : null;
if ($detail) {
    $pageTitle = $detail['name'] . ' · ' . $detail['organizer']['name'];
    $pageDescription = $detail['tagline'] ?: ('Abonament ' . $detail['organizer']['name'] . ': ' . (int) $detail['entries_total'] . ' intrări la spectacole.');
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <?php include 'includes/head.php'; ?>
    <?php if ($orderInfo && !$orderInfo['paid'] && $orderInfo['status'] === 'pending'): ?>
        <meta http-equiv="refresh" content="8">
    <?php endif; ?>
</head>
<body class="min-h-screen font-body bg-surface text-secondary">
    <?php include 'includes/header.php'; ?>

    <main class="ap">

    <?php if ($paymentForm): ?>
        <div class="ap-gut ap-done">
            <h1 style="font-size:28px;font-weight:800">Te trimitem la plată</h1>
            <form id="pass-pay" method="POST" action="<?= $h($paymentForm['action']) ?>">
                <?php foreach ($paymentForm['fields'] as $name => $value): ?>
                    <input type="hidden" name="<?= $h($name) ?>" value="<?= $h($value) ?>">
                <?php endforeach; ?>
                <button type="submit" class="ap-buybtn" style="max-width:320px">Continuă la plată</button>
            </form>
            <script>document.getElementById('pass-pay').submit();</script>
        </div>

    <?php elseif ($orderNumber !== ''): ?>
        <?php if ($orderInfo && $orderInfo['paid']):
            $op = $orderInfo['product'] ?? null;
            $oacc = $hexOk($op['accent_color'] ?? null) ? $op['accent_color'] : '#A51C30';
            $opens = !empty($op['reservations_open_at']) ? strtotime($op['reservations_open_at']) : null;
            $multi = count($orderInfo['passes']) > 1;
            ?>
            <section class="ap-ty" style="--acc:<?= $h($oacc) ?>">
                <div class="ap-glow"></div>
                <div class="ap-confetti" aria-hidden="true"><?php for ($i = 0; $i < 22; $i++): ?><i style="--x:<?= ($i * 47) % 100 ?>%;--d:<?= 2.4 + ($i % 5) * .35 ?>s;--w:<?= ($i % 7) * .18 ?>s;--c:<?= ['#A51C30', '#E67E22', '#ffffff', '#C41E3A', $h($oacc)][$i % 5] ?>;--r:<?= ($i * 37) % 360 ?>deg"></i><?php endfor; ?></div>
                <div class="ap-gut ap-ty-in">
                    <div class="ap-ty-text">
                        <span class="ap-ty-ok"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                        <h1>Gata! <?= $multi ? 'Abonamentele tale sunt active.' : 'Abonamentul tău e activ.' ?></h1>
                        <p class="lead">Comanda <b><?= $h($orderInfo['order_number']) ?></b> e confirmată.<?= !empty($orderInfo['email']) ? ' Am trimis codul și detaliile la <b>' . $h($orderInfo['email']) . '</b>.' : ' Ți-am trimis detaliile pe email.' ?></p>
                        <div class="ap-ty-cta">
                            <a href="/cont/abonamente" class="ap-go ap-go-lg">Vezi abonamentul în cont <?= $ic('arrow') ?></a>
                            <?php if (!empty($op['slug'])): ?><a href="/abonamente?pachet=<?= $h(rawurlencode($op['slug'])) ?>#spectacole" class="ap-ghost">Vezi spectacolele incluse</a><?php endif; ?>
                        </div>
                        <p class="ap-ty-guest" data-pass-guest>Prima dată pe <?= $h(SITE_NAME) ?>? Setează-ți parola din „Am uitat parola”, cu adresa de email din comandă, ca să intri în cont.</p>
                    </div>
                    <div class="ap-ty-cards">
                        <?php foreach ($orderInfo['passes'] as $k => $pass): ?>
                            <div class="ap-ty-card" style="--bg:linear-gradient(135deg,<?= $h($oacc) ?>,<?= $h($shade($oacc, .5)) ?>);--i:<?= $k ?>">
                                <div class="t"><span><?= $h($op['organizer'] ?? SITE_NAME) ?></span><span class="tag">Abonament</span></div>
                                <h3><?= $h($pass['name']) ?></h3>
                                <div class="code">
                                    <small>Codul abonamentului</small>
                                    <div><b class="num"><?= $h($pass['code']) ?></b><button type="button" data-copy="<?= $h($pass['code']) ?>" aria-label="Copiază codul <?= $h($pass['code']) ?>"><?= $ic('copy') ?><span>Copiază</span></button></div>
                                </div>
                                <div class="f"><span><span class="n num"><?= (int) $pass['entries'] ?></span> intrări</span><span class="c">valabil până la <?= $h($date($pass['valid_until'])) ?></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
            <section class="ap-gut ap-next" aria-labelledby="next-title">
                <h2 id="next-title">Ce urmează</h2>
                <ol class="ap-steps">
                    <li><span class="n">1</span><div><b><?= $opens && $opens > time() ? 'Rezervările se deschid pe ' . $h(date('d.m.Y', $opens)) : 'Rezervi spectacolele din cont' ?></b><span>Pe pagina spectacolului apeși „Folosește abonamentul” și alegi locurile. Biletele vin pe email.</span></div></li>
                    <li><span class="n">2</span><div><b><?= !empty($op['max_entries_per_event']) && $op['max_entries_per_event'] > 1 ? 'Veniți împreună' : 'Un loc pe spectacol' ?></b><span><?= !empty($op['max_entries_per_event']) && $op['max_entries_per_event'] > 1 ? 'Poți folosi până la ' . (int) $op['max_entries_per_event'] . ' intrări la același spectacol, pentru tine și cei care vin cu tine.' : 'Fiecare spectacol folosește o intrare din abonament.' ?></span></div></li>
                    <li><span class="n">3</span><div><b>Te-ai răzgândit? Anulezi din cont</b><span>Cu cel puțin <?= (int) ($op['cancel_hours'] ?? 24) ?> de ore înainte de spectacol, iar intrările revin în abonament.</span></div></li>
                </ol>
                <p class="ap-fine">Abonamentul nu e bilet de intrare. La spectacol intri cu biletele rezervate din el.</p>
            </section>
        <?php else: ?>
        <div class="ap-gut ap-done">
            <?php if ($orderInfo && $orderInfo['status'] === 'pending'): ?>
                <span class="ap-ty-wait" aria-hidden="true"></span>
                <h1>Așteptăm confirmarea plății</h1>
                <p>Pagina se actualizează singură în câteva secunde. Dacă ai închis plata fără să o finalizezi, poți relua comanda.</p>
                <div><a href="/abonamente" class="ap-ghost">Înapoi la abonamente</a></div>
            <?php else: ?>
                <h1>Plata nu a fost finalizată</h1>
                <p>Nu s-a activat niciun abonament și nu ți s-a luat niciun ban. Poți încerca din nou.</p>
                <div><a href="/abonamente" class="ap-go">Înapoi la abonamente <?= $ic('arrow') ?></a></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    <?php elseif ($detail): ?>
        <?php
        $p = $detail;
        $acc = $accentOf($p);
        $show = $p['showcase'] ?? ['count' => 0, 'cities' => [], 'shows' => [], 'reference_price' => null];
        $isOld = in_array($old['variant_id'] ?? 0, array_column($p['variants'], 'id'), true);
        $wanted = in_array((int) ($_GET['categorie'] ?? 0), array_column($p['variants'], 'id'), true) ? (int) $_GET['categorie'] : 0;
        $selectedId = $isOld ? $old['variant_id'] : ($wanted ?: $p['variants'][0]['id']);
        $kindLabel = $p['kind_label'] ?? null;
        ?>
        <section class="ap-dh" style="--acc:<?= $h($acc) ?>">
            <div class="ap-glow"></div>
            <div class="ap-gut">
                <div>
                    <div class="who"><?= $logo($p, 'logo') ?><div><b><?= $h($p['organizer']['name']) ?></b><?php if ($kindLabel): ?><small><?= $h($kindLabel) ?></small><?php endif; ?></div></div>
                    <h1><?= $h($p['name']) ?></h1>
                    <?php if ($p['tagline']): ?><p class="lead"><?= $h($p['tagline']) ?></p><?php endif; ?>
                    <div class="facts">
                        <?php if ($p['audience']): ?><span><?= $ic('users', 'width:15px;height:15px') ?><?= $h($p['audience']) ?></span><?php endif; ?>
                        <span><?= $ic('cal', 'width:15px;height:15px') ?>valabil <?= $h($validity($p)) ?></span>
                    </div>
                    <?php if ($isTester): ?><p class="ap-test">Mod test. Publicul nu vede abonamentele. <a href="/abonamente?test=0">Ieși din test</a></p><?php endif; ?>
                </div>
                <div class="ap-bigcard" style="--bg:linear-gradient(135deg,<?= $h($acc) ?>,<?= $h($shade($acc, .5)) ?>)">
                    <div class="t"><span style="display:flex;align-items:center;gap:8px;min-width:0"><?= $logo($p, 'ap-mark') ?><?= $h($p['organizer']['name']) ?></span><span style="font-size:11px;letter-spacing:.06em;text-transform:uppercase;opacity:.8">Abonament</span></div>
                    <h3><?= $h($p['name']) ?></h3>
                    <div class="f"><span><span class="n num"><?= $h($entriesLabel($p)) ?></span> intrări</span><span class="c"><?= $h(implode(' · ', array_column($p['variants'], 'category'))) ?></span></div>
                </div>
            </div>
        </section>

        <div class="ap-gut ap-dwrap" style="--acc:<?= $h($acc) ?>;--accsoft:<?= $h($soft($acc)) ?>">
            <div class="ap-main">
                <?php
                $gift = $p['gift'] ?? null;
                $giftLine = $p['gift_text'] ?: ($gift ? $gift['tickets'] . ' ' . ($gift['tickets'] === 1 ? 'bilet' : 'bilete') . ' la ' . $gift['event'] . (!empty($gift['date']) ? ', ' . $date($gift['date']) : '') : '');
                $opensAt = !empty($p['reservations_open_at']) ? strtotime($p['reservations_open_at']) : null;
                ?>
                <?php if (!empty($p['highlights']) || $giftLine || $p['description']): ?>
                <section class="ap-sec"><h2>Ce primești</h2>
                    <?php if (!empty($p['highlights'])): ?>
                        <div class="ap-high"><?php foreach ($p['highlights'] as $line): ?><div><?= $ic('check') ?><span><?= $h($line) ?></span></div><?php endforeach; ?></div>
                    <?php endif; ?>
                    <?php if ($giftLine): ?><div class="ap-gift"><?= $ic('gift') ?><span><b>Cadou:</b> <?= $h($giftLine) ?><?= $gift ? '. Biletele vin pe email după cumpărare.' : '' ?></span></div><?php endif; ?>
                    <?php if (!empty($p['description_html'])): ?><div class="desc ap-rich"><?= $p['description_html'] ?></div><?php elseif ($p['description']): ?><p class="desc"><?= nl2br($h($p['description'])) ?></p><?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if (!empty($show['shows'])):
                    $firstShows = 6;
                    $allShows = $show['shows'];
                    ?>
                <section class="ap-sec" id="spectacole" aria-labelledby="shows-title">
                    <div class="ap-sechead"><h2 id="shows-title">Spectacole incluse</h2><span><?= (int) $show['count'] === 1 ? '1 spectacol programat' : (int) $show['count'] . ((int) $show['count'] % 100 >= 20 ? ' de' : '') . ' spectacole programate' ?> până acum</span></div>
                    <div class="ap-showlist" id="ap-showlist">
                        <?php foreach ($allShows as $k => $s): $t = strtotime((string) $s['date']); ?>
                            <a class="ap-show" href="/bilete/<?= $h(rawurlencode((string) $s['slug'])) ?>"<?= $k >= $firstShows ? ' data-more hidden' : '' ?>>
                                <div class="p">
                                    <?php if ($s['image']): ?><img src="<?= $h($s['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                                    <?php if ($t): ?><span class="d"><b class="num"><?= date('j', $t) ?></b><small><?= $h($months[(int) date('n', $t) - 1]) ?></small></span><?php endif; ?>
                                </div>
                                <div class="t">
                                    <b><?= $h($s['title']) ?></b>
                                    <small><?= $ic('pin') ?><span><?= $h(implode(', ', array_filter([!empty($s['time']) ? 'ora ' . $s['time'] : null, $s['city'] ?: $s['venue']]))) ?></span></small>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($allShows) > $firstShows): ?>
                        <button type="button" class="ap-more" aria-expanded="false" aria-controls="ap-showlist" data-show-more>Vezi toate cele <?= count($allShows) ?> de spectacole <?= $ic('arrow') ?></button>
                    <?php endif; ?>
                    <p class="ap-fine">Lista se completează pe măsură ce se programează spectacole noi.<?php if (!empty($p['excluded_titles'])): ?> Nu include spectacolele din <?= count($p['excluded_titles']) === 1 ? 'seria' : 'seriile' ?> <?= $h(implode(', ', array_map(fn ($w) => '„' . $w . '”', (array) $p['excluded_titles']))) ?>.<?php endif; ?></p>
                </section>
                <?php endif; ?>

                <section class="ap-sec"><h2>Bine de știut</h2>
                    <div class="ap-rules">
                        <div><b>Până la <?= (int) $p['max_entries_per_event'] ?> <?= (int) $p['max_entries_per_event'] === 1 ? 'intrare' : 'intrări' ?> pe spectacol</b><span><?= (int) $p['max_entries_per_event'] > 1 ? 'Pentru tine și cei care vin cu tine.' : 'Doar pentru titular.' ?></span></div>
                        <div><b>Rezervi din contul tău</b><span>Alegi spectacolul și locurile pe hartă, când vrei.</span></div>
                        <div><b>Valabil <?= $h($validity($p)) ?></b><span><?= !empty($p['validity_months']) ? 'Cel târziu până pe ' . $h($date($p['valid_until'])) . '. ' : '' ?>Intrările nefolosite până atunci se pierd.</span></div>
                        <div><b>Fără rambursare</b><span>Abonamentul nu se rambursează după cumpărare.</span></div>
                        <?php if ($opensAt && $opensAt > time()): ?><div><b>Rezervările se deschid pe <?= $h(date('d.m.Y', $opensAt)) ?></b><span>Până atunci îl poți cumpăra; spectacolele le rezervi de la această dată.</span></div><?php endif; ?>
                        <?php if (!empty($p['booking_window_days'])): $wd = (int) $p['booking_window_days']; $wdl = $wd === 1 ? '1 zi' : ($wd % 100 >= 1 && $wd % 100 <= 19 ? $wd . ' zile' : $wd . ' de zile'); ?><div><b>Rezervi cu cel mult <?= $wdl ?> înainte</b><span>Rezervarea la fiecare spectacol se deschide cu <?= $wdl ?> înainte de data lui.</span></div><?php endif; ?>
                    </div>
                </section>

                <section class="ap-sec" aria-labelledby="faq-title"><h2 id="faq-title">Întrebări frecvente</h2>
                    <div class="ap-faqs">
                        <details class="ap-faq"><summary>Cum rezerv un spectacol?<i aria-hidden="true"></i></summary><div class="a"><p>Intri în contul tău, alegi spectacolul și apeși „Folosește abonamentul”. Alegi locurile, iar biletele vin pe email și apar în cont.<?= $opensAt && $opensAt > time() ? ' Rezervările se deschid pe ' . $h(date('d.m.Y', $opensAt)) . '.' : '' ?></p></div></details>
                        <details class="ap-faq"><summary>Pot veni cu familia sau cu prietenii?<i aria-hidden="true"></i></summary><div class="a"><p><?= (int) $p['max_entries_per_event'] > 1 ? 'Da. La același spectacol poți folosi până la ' . (int) $p['max_entries_per_event'] . ' intrări, câte una pentru fiecare persoană care vine.' : 'Abonamentul acoperă o intrare pe spectacol, pentru titular.' ?></p></div></details>
                        <details class="ap-faq"><summary>Pot anula o rezervare?<i aria-hidden="true"></i></summary><div class="a"><p>Da, din cont, cu cel puțin <?= (int) ($p['cancel_hours'] ?? 24) ?> de ore înainte de spectacol. Intrările revin în abonament.</p></div></details>
                        <details class="ap-faq"><summary>Ce se întâmplă dacă un spectacol se anulează?<i aria-hidden="true"></i></summary><div class="a"><p>Intrările rezervate se întorc în abonament și le poți folosi la alt spectacol.</p></div></details>
                        <details class="ap-faq"><summary>Pot da biletele altcuiva?<i aria-hidden="true"></i></summary><div class="a"><p>Biletele rezervate se pot transfera din cont. Abonamentul rămâne pe numele tău.</p></div></details>
                    </div>
                </section>

                <?php if ($p['terms']): ?>
                <section class="ap-sec" aria-labelledby="terms-title"><h2 id="terms-title">Termenii abonamentului</h2>
                    <div class="ap-terms ap-rich"><?= $p['terms_html'] ?? nl2br($h($p['terms'])) ?></div>
                </section>
                <?php endif; ?>
            </div>

            <form method="POST" class="ap-buy" id="pass-buy" aria-label="Cumpără abonamentul"<?php if (!empty($p['fee']['on_top'])): ?> data-fee-rate="<?= $h((string) $p['fee']['rate']) ?>" data-fee-vat="<?= $h((string) $p['fee']['vat']) ?>"<?php endif; ?> data-ref="<?= $h((string) ($show['reference_price'] ?? '')) ?>" data-entries="<?= (int) $p['entries_total'] ?>">
                <h2>Alege abonamentul</h2>
                <?php if ($error): ?><p class="ap-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
                <?php $sib = $p['siblings'] ?? []; if (count($sib) > 1):
                    $sibLabel = fn ($x) => preg_match('/(\d+)\s*persoan/u', $x['name'], $m) ? $m[1] . ' persoane' : $x['name'];
                    $allPeople = count(array_filter($sib, fn ($x) => preg_match('/\d+\s*persoan/u', $x['name']))) === count($sib);
                    ?>
                    <nav class="ap-sib" aria-label="<?= $allPeople ? 'Pentru câte persoane' : 'Variante' ?>">
                        <small><?= $allPeople ? 'Pentru câte persoane?' : 'Variante' ?></small>
                        <div style="--n:<?= min(4, count($sib)) ?>">
                            <?php foreach ($sib as $x): ?>
                                <a href="/abonamente?pachet=<?= $h(rawurlencode($x['slug'])) ?>"<?= $x['current'] ? ' aria-current="page"' : '' ?>><b><?= $h($sibLabel($x)) ?></b><span class="num"><?= (int) $x['entries_total'] ?> intrări</span><span class="num"><?= $x['price'] !== null ? $h($money($x['price'], $p['currency'])) : '' ?></span></a>
                            <?php endforeach; ?>
                        </div>
                    </nav>
                <?php endif; ?>
                <fieldset class="ap-opt">
                    <legend class="sr-only">Categoria</legend>
                    <?php foreach ($p['variants'] as $v): ?>
                        <label><input type="radio" name="variant_id" value="<?= (int) $v['id'] ?>" data-total="<?= $h((string) $v['total']) ?>" data-price="<?= $h((string) $basePrice($v)) ?>" required <?= $v['id'] === $selectedId ? 'checked' : '' ?>>
                            <span><b><?= $h($v['category']) ?></b><small><?= (int) $p['entries_total'] ?> intrări</small></span>
                            <span class="pr"><b class="num"><?= $h($money($basePrice($v), $p['currency'])) ?></b><?php if ($fee($v) > 0): ?><small class="num"><?= $h($money($v['total'], $p['currency'])) ?> cu taxa ticketing</small><?php endif; ?><small class="num"><?= $h($money($perEntry($p, $v), $p['currency'])) ?> / intrare</small></span></label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="ap-save num" data-save hidden></p>
                <div class="ap-qty"><span style="font-weight:600">Număr de abonamente</span><div class="st"><button type="button" data-q="-1" aria-label="Mai puține">−</button><b class="num" data-qty-label><?= $isOld ? (int) $old['quantity'] : 1 ?></b><button type="button" data-q="1" aria-label="Mai multe">+</button></div></div>
                <input type="hidden" name="quantity" value="<?= $isOld ? (int) $old['quantity'] : 1 ?>">
                <div class="ap-lines" data-fee-lines hidden><div><span>Preț abonament</span><span class="num" data-price-label></span></div><div><button type="button" class="ap-feebtn" data-fee-toggle aria-expanded="false" aria-controls="ap-fee-split" disabled>Taxa ticketing<i aria-hidden="true"></i></button><span class="num" data-fee-label></span></div><div class="ap-feesplit" id="ap-fee-split" hidden><div class="sub" data-fee-split hidden><span data-comm-name>Comision</span><span class="num" data-comm-label></span></div><div class="sub" data-fee-split hidden><span data-vat-name>TVA</span><span class="num" data-vat-label></span></div></div></div>
                <div class="ap-total"><span>Total</span><b class="num" data-total-label></b></div>
                <div class="ap-who" data-who hidden>
                    <div><small>Cumperi cu contul</small><b data-who-name></b><span data-who-email></span></div>
                    <button type="button" data-who-edit>Modifică</button>
                </div>
                <div class="ap-fields" data-fields>
                    <label>Prenume<input type="text" name="first_name" autocomplete="given-name" required value="<?= $h($isOld ? $old['first_name'] : '') ?>"></label>
                    <label>Nume<input type="text" name="last_name" autocomplete="family-name" required value="<?= $h($isOld ? $old['last_name'] : '') ?>"></label>
                    <label>Email<input type="email" name="email" autocomplete="email" required value="<?= $h($isOld ? $old['email'] : '') ?>"></label>
                    <label>Telefon<input type="tel" name="phone" autocomplete="tel" value="<?= $h($isOld ? $old['phone'] : '') ?>"></label>
                </div>
                <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true" style="display:none">
                <label class="ap-check"><input type="checkbox" name="accept_terms" value="1" required><span>Accept termenii abonamentului și <a href="/termeni" target="_blank" rel="noopener">termenii <?= $h(SITE_NAME) ?></a>.</span></label>
                <?php if ($isTester): ?>
                    <label class="ap-check"><input type="checkbox" name="simulate" value="1" checked><span><b>Simulează plata</b> (fără card). Debifează ca să testezi plata reală.</span></label>
                <?php endif; ?>
                <button type="submit" class="ap-buybtn" data-submit><?= $ic('lock') ?><span><?= $isTester ? 'Simulează plata' : 'Cumpără abonamentul' ?></span></button>
                <p class="ap-fine">Plata se face cu cardul, prin <?= $h(SITE_NAME) ?>. Abonamentul nu e bilet de intrare: cu el îți rezervi locurile la spectacole.</p>
            </form>
        </div>

    <?php else: ?>
        <?php
        $kinds = [];
        $cities = [];
        foreach ($passes as $p) {
            if (!empty($p['kind'])) $kinds[$p['kind']] = $p['kind_label'] ?? $p['kind'];
            foreach (($p['showcase']['cities'] ?? []) as $c) $cities[$c] = true;
        }
        $fanPos = [['-120px', '20px', '-12deg'], ['0px', '-10px', '-2deg'], ['120px', '24px', '9deg']];
        $punch = array_values(array_filter($passes, fn ($p) => !empty($p['showcase']['reference_price'])));
        ?>
        <section class="ap-dark">
            <div class="ap-glow"></div>
            <div class="ap-gut ap-lh">
                <div>
                    <h1>Plătești o dată.<br><em>Rezervi toată stagiunea.</em></h1>
                    <p class="lead">Abonamente oferite direct de teatre, filarmonici și organizatori. Îți alegi spectacolele când vrei, cu locul pe hartă.</p>
                    <?php if ($isTester): ?><p class="ap-test">Mod test. Publicul nu vede abonamentele. <a href="/abonamente?test=0">Ieși din test</a></p><?php endif; ?>
                </div>
                <?php if ($passes): ?>
                <div class="ap-fan" aria-label="Abonamente de la organizatori">
                    <?php foreach (array_slice($passes, 0, 3) as $k => $p): $acc = $accentOf($p); $pos = $fanPos[count($passes) === 1 ? 1 : $k]; $min = $minVariant($p); ?>
                        <a class="card" href="/abonamente?pachet=<?= $h(rawurlencode($p['slug'])) ?>" style="--bg:linear-gradient(135deg,<?= $h($acc) ?>,<?= $h($shade($acc, .55)) ?>);--ink:<?= $h($shade($acc, .6)) ?>;--x:<?= $pos[0] ?>;--y:<?= $pos[1] ?>;--r:<?= $pos[2] ?>;z-index:<?= $k === 1 ? 3 : 2 ?>">
                            <div class="top"><span class="org"><?= $logo($p, 'ap-mark') ?><span><?= $h($p['organizer']['name']) ?></span></span><?php if (!empty($p['kind_label'])): ?><span class="kind"><?= $h($p['kind_label']) ?></span><?php endif; ?></div>
                            <h3><?= $h($p['name']) ?></h3>
                            <div class="foot"><span><?= $h($entriesLabel($p)) ?> intrări</span><span>de la <?= $h($money($basePrice($min), $p['currency'])) ?></span></div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($error): ?><div class="ap-gut" style="padding-top:16px"><p class="ap-error" role="alert"><?= $h($error) ?></p></div><?php endif; ?>

        <?php if ($passes): ?>
        <div class="ap-bar"><div class="ap-gut">
            <div class="ap-chips" role="group" aria-label="Tip"><button type="button" aria-pressed="true" data-kind="">Toate</button><?php foreach ($kinds as $k => $label): ?><button type="button" aria-pressed="false" data-kind="<?= $h($k) ?>"><?= $h($label) ?></button><?php endforeach; ?></div>
            <select id="ap-city" aria-label="Oraș"><option value="">Toate orașele</option><?php foreach (array_keys($cities) as $c): ?><option><?= $h($c) ?></option><?php endforeach; ?></select>
        </div></div>
        <?php endif; ?>

        <section class="ap-gut ap-grid" aria-label="Abonamente">
            <?php if (!$passes): ?>
                <p class="ap-empty">Momentan nu sunt abonamente în vânzare.</p>
            <?php endif; ?>
            <?php foreach ($passes as $p):
                $acc = $accentOf($p);
                $min = $minVariant($p);
                $sc = $p['showcase'] ?? ['count' => 0, 'cities' => [], 'shows' => []];
                ?>
                <a class="ap-card" href="/abonamente?pachet=<?= $h(rawurlencode($p['slug'])) ?>" data-kind="<?= $h($p['kind'] ?? '') ?>" data-cities="<?= $h(implode('|', $sc['cities'] ?? [])) ?>" style="--acc:<?= $h($acc) ?>">
                    <div class="ap-cover">
                        <?php if (!empty($p['cover_url'])): ?><img src="<?= $h($p['cover_url']) ?>" alt="" loading="lazy"><?php else: ?><svg class="art" width="100%" height="100%" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="g<?= $h($p['slug']) ?>" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="<?= $h($acc) ?>"/><stop offset="1" stop-color="<?= $h($shade($acc, .5)) ?>"/></linearGradient></defs><rect width="100%" height="100%" fill="url(#g<?= $h($p['slug']) ?>)"/><circle cx="80%" cy="28%" r="80" fill="rgba(255,255,255,.14)"/><circle cx="8%" cy="92%" r="64" fill="rgba(0,0,0,.10)"/></svg><?php endif; ?>
                        <span class="who"><?= $logo($p, 'ap-mark') ?><span><?= $h($p['organizer']['name']) ?></span></span>
                        <?php if (!empty($p['kind_label'])): ?><span class="kind"><?= $h($p['kind_label']) ?></span><?php endif; ?>
                        <div class="entries"><b class="num"><?= $h($entriesLabel($p)) ?></b><span>intrări<?= $p['entries_bonus'] ? ', ' . (int) $p['entries_bonus'] . ' cadou' : '' ?></span></div>
                    </div>
                    <div class="ap-body">
                        <h2><?= $h($p['name']) ?></h2>
                        <?php if (!empty($p['audience'])): ?><span class="ap-aud"><?= $ic($KIND_ICON[$p['kind'] ?? ''] ?? 'users', 'width:15px;height:15px') ?><?= $h($p['audience']) ?></span><?php endif; ?>
                        <div class="ap-meta">
                            <?php if (!empty($sc['cities'])): ?><span><?= $ic('pin') ?><?= $h(implode(', ', array_slice($sc['cities'], 0, 3))) ?></span><?php endif; ?>
                            <span><?= $ic('cal') ?><?= $h(!empty($p['validity_months']) ? (int) $p['validity_months'] . ' luni' : 'până la ' . $date($p['valid_until'])) ?></span>
                        </div>
                        <?php if (!empty($sc['shows'])): ?>
                            <div class="ap-shows" aria-label="Câteva spectacole incluse">
                                <?php foreach (array_slice($sc['shows'], 0, 3) as $s): ?><div class="p"><?php if ($s['image']): ?><img src="<?= $h($s['image']) ?>" alt="" loading="lazy"><?php else: ?><span><?= $h($s['title']) ?></span><?php endif; ?></div><?php endforeach; ?>
                                <?php if ($sc['count'] > 3): ?><div class="more">+<?= (int) $sc['count'] - 3 ?><br><small style="font-weight:600">spectacole</small></div><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="ap-price">
                            <div><small>de la</small><b class="num"><?= $h($money($basePrice($min), $p['currency'])) ?></b><?php if ($fee($min) > 0): ?><div class="per num"><?= $h($money($min['total'], $p['currency'])) ?> cu taxa ticketing</div><?php endif; ?></div>
                            <span class="ap-go">Detalii <?= $ic('arrow') ?></span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
            <p class="ap-empty" data-none hidden>Niciun abonament pentru filtrele alese.</p>
        </section>

        <?php if ($punch):
            $maxShows = min(100, max(24, max(array_map(fn ($p) => (int) $p['entries_total'], $punch))));
            ?>
        <section class="ap-gut ap-punch" aria-labelledby="punch-title" id="ap-punch">
            <div class="ap-ticket">
                <div class="l">
                    <div><h2 id="punch-title">Câte spectacole vezi într-un an?</h2><p class="hint">Spune-ne cu câte persoane mergi și cât de des. Îți calculăm câte intrări îți trebuie și abonamentul care le acoperă.</p></div>
                    <fieldset class="ap-people">
                        <legend>Câte persoane vin la spectacol?</legend>
                        <div>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <label><input type="radio" name="ap-people" value="<?= $i ?>"<?= $i === 2 ? ' checked' : '' ?>><span class="num"><?= $i ?></span></label>
                            <?php endfor; ?>
                        </div>
                    </fieldset>
                    <div class="ap-range">
                        <label for="ap-shows"><span>Spectacole pe an</span><span class="num" data-shows-label>6</span></label>
                        <input id="ap-shows" type="range" min="1" max="<?= $maxShows ?>" value="6">
                        <div class="ap-ticks" aria-hidden="true"><span>1</span><span><?= $maxShows ?></span></div>
                    </div>
                    <div class="ap-eq" aria-live="polite"><span class="num" data-eq-people>2</span><small>persoane</small><i>×</i><span class="num" data-eq-shows>6</span><small>spectacole</small><i>=</i><b class="num" data-eq-entries>12</b><small>intrări</small></div>
                </div>
                <div class="r" aria-live="polite">
                    <div class="ap-cmp">
                        <div class="row"><span data-single-label>Bilete cumpărate separat</span><b class="num" data-single></b></div>
                        <div class="bar2"><i style="width:100%"></i></div>
                        <div class="row"><span>Cu abonamentul potrivit</span><b class="num" data-pass></b></div>
                        <div class="bar2 pass"><i data-pass-bar></i></div>
                        <div class="row big"><span data-saved-label>Economisești</span><b class="num" data-saved></b></div>
                    </div>
                    <div class="ap-pick" data-pick>
                        <small>Îți recomandăm</small>
                        <b data-pick-name></b>
                        <span data-pick-meta></span>
                    </div>
                    <p class="note" data-note></p>
                    <a class="ap-go" data-cmp-link href="#">Vezi abonamentul <?= $ic('arrow') ?></a>
                </div>
            </div>
            <script type="application/json" id="ap-punch-data"><?= json_encode(array_map(fn ($p) => [
                'name' => $p['name'], 'slug' => $p['slug'], 'entries' => (int) $p['entries_total'],
                'ref' => (float) $p['showcase']['reference_price'], 'price' => $basePrice($minVariant($p)),
                'per_event' => (int) $p['max_entries_per_event'],
            ], $punch), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        </section>
        <?php endif; ?>
    <?php endif; ?>
    </main>

    <?php include 'includes/footer.php'; ?>
    <?php include 'includes/scripts.php'; ?>
    <script>
    (function () {
        // sume exacte, cu bani; calculul în bani evită erorile de virgulă mobilă
        var lei = function (n) { return (Math.round(n * 100) / 100).toLocaleString('ro-RO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' lei'; };
        var bani = function (n) { return Math.round(Number(n) * 100); };

        // Filtrele listei (tip, oraș), fără reîncărcare
        var state = { kind: '', city: '' };
        function filter() {
            var shown = 0;
            document.querySelectorAll('.ap-card').forEach(function (card) {
                var ok = (!state.kind || card.dataset.kind === state.kind)
                    && (!state.city || (card.dataset.cities || '').split('|').indexOf(state.city) !== -1);
                card.hidden = !ok;
                if (ok) shown++;
            });
            var none = document.querySelector('[data-none]');
            if (none) none.hidden = shown > 0;
        }
        document.querySelectorAll('[data-kind]').forEach(function (b) {
            if (b.tagName !== 'BUTTON') return;
            b.addEventListener('click', function () {
                state.kind = b.dataset.kind;
                document.querySelectorAll('button[data-kind]').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
                filter();
            });
        });
        var city = document.getElementById('ap-city');
        if (city) city.addEventListener('change', function () { state.city = city.value; filter(); });

        // Calculatorul: persoane × spectacole = intrări; alegem cea mai ieftină acoperire
        var data = document.getElementById('ap-punch-data');
        if (data) {
            var list = JSON.parse(data.textContent || '[]');
            var range = document.getElementById('ap-shows');
            var q = function (s) { return document.querySelector(s); };
            var intrari = function (n) { return n === 1 ? '1 intrare' : n + (n % 100 >= 20 || n % 100 === 0 ? ' de intrări' : ' intrări'); };
            function draw() {
                var shows = Number(range.value);
                var people = Number((document.querySelector('[name="ap-people"]:checked') || {}).value || 1);
                var n = shows * people;
                // abonamentele care permit toate persoanele la același spectacol
                var ok = list.filter(function (p) { return !p.per_event || p.per_event >= people; });
                if (!ok.length) ok = list;
                var best = null;
                ok.forEach(function (p) {
                    var k = Math.ceil(n / p.entries), cost = k * p.price;
                    if (!best || cost < best.cost || (cost === best.cost && k < best.k)) best = { p: p, k: k, cost: cost };
                });
                if (!best) return;
                range.style.setProperty('--fill', ((shows - 1) / Math.max(1, Number(range.max) - 1) * 100) + '%');
                q('[data-shows-label]').textContent = shows;
                q('[data-eq-people]').textContent = people;
                q('[data-eq-people]').nextElementSibling.textContent = people === 1 ? 'persoană' : 'persoane';
                q('[data-eq-shows]').textContent = shows;
                q('[data-eq-shows]').nextElementSibling.textContent = shows === 1 ? 'spectacol' : 'spectacole';
                q('[data-eq-entries]').textContent = n;
                q('[data-eq-entries]').nextElementSibling.textContent = n === 1 ? 'intrare' : 'intrări';
                var single = n * best.p.ref, saved = Math.round((single - best.cost) * 100) / 100;
                q('[data-single-label]').textContent = intrari(n) + ' cumpărate separat';
                q('[data-single]').textContent = lei(single);
                q('[data-pass]').textContent = lei(best.cost);
                q('[data-pass-bar]').style.width = Math.max(4, Math.min(100, best.cost / Math.max(single, best.cost) * 100)) + '%';
                q('[data-saved-label]').textContent = saved > 0 ? 'Economisești' : 'Diferență';
                q('[data-saved]').textContent = (saved < 0 ? '-' : '') + lei(Math.abs(saved));
                q('[data-saved]').classList.toggle('neg', saved < 0);
                q('[data-pick-name]').textContent = (best.k > 1 ? best.k + ' × ' : '') + best.p.name;
                q('[data-pick-meta]').textContent = intrari(best.k * best.p.entries) + ' în total, ' + lei(best.cost)
                    + (best.k * best.p.entries > n ? ' (îți rămân ' + intrari(best.k * best.p.entries - n) + ')' : '');
                var even = Math.ceil(best.p.price / best.p.ref);
                q('[data-note]').textContent = (saved < 0 ? 'Pentru ' + intrari(n) + ' biletele separate costă mai puțin. Abonamentul merită de la ' + intrari(even) + '. ' : saved === 0 ? 'Costă la fel ca biletele separate, iar intrările rămase le folosești când vrei. ' : '')
                    + 'Comparăm cu prețul obișnuit al unui bilet (' + lei(best.p.ref) + '), fără taxa ticketing.';
                q('[data-cmp-link]').href = '/abonamente?pachet=' + encodeURIComponent(best.p.slug);
            }
            range.addEventListener('input', draw);
            document.querySelectorAll('[name="ap-people"]').forEach(function (r) { r.addEventListener('change', draw); });
            draw();
        }

        var more = document.querySelector('[data-show-more]');
        if (more) more.addEventListener('click', function () {
            document.querySelectorAll('#ap-showlist [data-more]').forEach(function (el) { el.hidden = false; });
            more.setAttribute('aria-expanded', 'true');
            more.hidden = true;
            var next = document.querySelector('#ap-showlist [data-more]');
            if (next) next.focus();
        });

        // Copierea codului de abonament
        document.querySelectorAll('[data-copy]').forEach(function (b) {
            b.addEventListener('click', function () {
                var label = b.querySelector('span');
                var done = function () { label.textContent = 'Copiat'; setTimeout(function () { label.textContent = 'Copiază'; }, 1800); };
                if (navigator.clipboard) navigator.clipboard.writeText(b.dataset.copy).then(done, function () {});
            });
        });

        function whenAuth(fn) {
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
            else fn();
        }

        // Formularul de cumpărare: total, economie, date din cont
        var form = document.getElementById('pass-buy');
        if (form) {
            var qtyInput = form.querySelector('[name="quantity"]');
            var ref = Number(form.dataset.ref || 0), entries = Number(form.dataset.entries || 1);
            function total() {
                var v = form.querySelector('[name="variant_id"]:checked');
                var t = v ? Number(v.dataset.total) : 0;
                var n = Number(qtyInput.value) || 1;
                var totalB = v ? bani(v.dataset.total) * n : 0, priceB = v ? bani(v.dataset.price || v.dataset.total) * n : 0;
                // taxa ticketing = comision + TVA pe comision, rotunjite ca la checkout
                var rate = Number(form.dataset.feeRate || 0), vat = Number(form.dataset.feeVat || 0), commB = 0, vatB = 0;
                if (v && rate > 0) {
                    commB = Math.round(priceB * rate / 100);
                    vatB = Math.round(commB * vat / 100);
                    totalB = priceB + commB + vatB;
                }
                var pctTxt = function (x) { return String(x).replace('.', ','); };
                form.querySelectorAll('[data-fee-split]').forEach(function (el) { el.hidden = !(commB > 0); });
                // „Taxa ticketing” se deschide doar când avem din ce să o împărțim
                var feeBtn = form.querySelector('[data-fee-toggle]');
                feeBtn.disabled = !(commB > 0);
                if (feeBtn.disabled) { feeBtn.setAttribute('aria-expanded', 'false'); form.querySelector('#ap-fee-split').hidden = true; }
                if (commB > 0) {
                    form.querySelector('[data-comm-name]').textContent = 'Comision ' + pctTxt(rate) + '%';
                    form.querySelector('[data-comm-label]').textContent = lei(commB / 100);
                    form.querySelector('[data-vat-name]').textContent = 'TVA ' + pctTxt(vat) + '% la comision';
                    form.querySelector('[data-vat-label]').textContent = lei(vatB / 100);
                    form.querySelectorAll('[data-fee-split]')[1].hidden = !(vatB > 0);
                }
                form.querySelector('[data-qty-label]').textContent = n;
                form.querySelector('[data-total-label]').textContent = lei(totalB / 100);
                // prețul abonamentului și comisionul, separat
                var lines = form.querySelector('[data-fee-lines]');
                lines.hidden = !(totalB > priceB);
                form.querySelector('[data-price-label]').textContent = lei(priceB / 100);
                form.querySelector('[data-fee-label]').textContent = lei((totalB - priceB) / 100);
                var save = form.querySelector('[data-save]');
                var pct = ref > 0 ? Math.round((1 - (t / entries) / ref) * 100) : 0;
                save.hidden = !(pct > 0);
                if (pct > 0) save.textContent = 'Cu aprox. ' + pct + '% mai puțin decât biletele cumpărate separat.';
            }
            form.addEventListener('change', total);
            form.querySelector('[data-fee-toggle]').addEventListener('click', function () {
                var open = this.getAttribute('aria-expanded') !== 'true';
                this.setAttribute('aria-expanded', open ? 'true' : 'false');
                form.querySelector('#ap-fee-split').hidden = !open;
            });
            form.querySelectorAll('[data-q]').forEach(function (b) {
                b.addEventListener('click', function () {
                    qtyInput.value = Math.max(1, Math.min(10, (Number(qtyInput.value) || 1) + Number(b.dataset.q)));
                    total();
                });
            });
            var sim = form.querySelector('[name="simulate"]');
            if (sim) sim.addEventListener('change', function () {
                form.querySelector('[data-submit] span').textContent = sim.checked ? 'Simulează plata' : 'Cumpără abonamentul';
            });
            form.addEventListener('submit', function () {
                var b = form.querySelector('[data-submit]');
                setTimeout(function () { b.disabled = true; b.querySelector('span').textContent = 'Se trimite...'; }, 0);
            });
            // auth.js e încărcat cu defer, deci datele contului sunt disponibile abia la DOMContentLoaded
            whenAuth(function () {
              try {
                if (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.isLoggedIn()) {
                    var c = (AmbiletAuth.isCustomer && AmbiletAuth.isCustomer() && AmbiletAuth.getCustomerData()) || null;
                    if (!c && AmbiletAuth.getCurrentUser) {
                        // cont de organizator: persoana de contact
                        var u = AmbiletAuth.getCurrentUser() || {};
                        var parts = String(u.contact_name || '').trim().split(/\s+/);
                        c = {
                            first_name: u.representative_first_name || (parts.length > 1 ? parts.slice(0, -1).join(' ') : parts[0]) || '',
                            last_name: u.representative_last_name || (parts.length > 1 ? parts[parts.length - 1] : ''),
                            email: u.email, phone: u.phone
                        };
                    }
                    c = c || {};
                    [['first_name', c.first_name], ['last_name', c.last_name], ['email', c.email], ['phone', c.phone]].forEach(function (pair) {
                        var input = form.querySelector('[name="' + pair[0] + '"]');
                        if (input && !input.value && pair[1]) input.value = pair[1];
                    });
                    // Logat, cu datele complete: arătăm doar cine cumpără, câmpurile rămân ascunse
                    var val = function (n) { return form.querySelector('[name="' + n + '"]').value.trim(); };
                    var who = form.querySelector('[data-who]'), fields = form.querySelector('[data-fields]');
                    if (who && fields && val('first_name') && val('last_name') && /\S+@\S+\.\S+/.test(val('email')) && !form.querySelector('.ap-error')) {
                        who.querySelector('[data-who-name]').textContent = val('first_name') + ' ' + val('last_name');
                        who.querySelector('[data-who-email]').textContent = val('email');
                        who.hidden = false;
                        fields.hidden = true;
                        who.querySelector('[data-who-edit]').addEventListener('click', function () {
                            who.hidden = true;
                            fields.hidden = false;
                            fields.querySelector('input').focus();
                        });
                    }
                }
              } catch (e) {}
            });
            total();
        }

        whenAuth(function () {
            try {
                if (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.isLoggedIn()) {
                    document.querySelectorAll('[data-pass-guest]').forEach(function (el) { el.hidden = true; });
                }
            } catch (e) {}
        });
    })();
    </script>
</body>
</html>
