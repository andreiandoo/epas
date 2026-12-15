<?php
/**
 * Gift Cards Page - Carduri Cadou
 * Ambilet Marketplace
 */
require_once 'includes/config.php';
require_once 'includes/api.php';
require_once 'includes/gift-card-ui.php';

$pageTitle = 'Carduri cadou';
$pageDescription = 'Dăruiește experiențe, nu obiecte. Cardurile cadou Ambilet sunt valabile pentru biletele la concerte, festivaluri, teatru și multe altele.';
$transparentHeader = false;

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$baseUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ambilet.ro');

// Modul test: aceeași cheie ca la abonamente, păstrată o zi în cookie
$testKey = (string) ($_COOKIE['amb_pass_test'] ?? '');
if (isset($_GET['test'])) {
    $testKey = preg_match('/^[a-f0-9]{24}$/', (string) $_GET['test']) ? (string) $_GET['test'] : '';
    setcookie('amb_pass_test', $testKey, ['expires' => $testKey === '' ? time() - 3600 : time() + 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}
$testKey = preg_match('/^[a-f0-9]{24}$/', $testKey) ? $testKey : '';

$opt = api_get('/gift-cards/shop', array_filter(['test' => $testKey]));
$isOpen = !empty($opt['data']['open']);
$isTester = !empty($opt['data']['test']);
// până la pornirea vânzării, pagina nu se indexează
$noIndex = !$isOpen || $isTester;

// de unde a venit cumpărătorul (?src= din promo-uri); trece prin formular până la comandă
$gcSrc = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_POST['src'] ?? $_GET['src'] ?? '')));

// Hero după sursă: titlul (partea din <span> e accentuată) și textul de sub el.
// Sursele fără intrare aici (meniu, acasă, listări, blog, cont) păstrează textul general.
$gcHero = ['Dăruiește o seară', 'în oraș', 'Pui o sumă pe card, iar cine îl primește își alege singur concertul sau piesa, oricând în următorul an.'];
$gcHeroBySrc = [
    'eveniment'    => ['Nu știi ce i-ar plăcea?', 'Lasă-l să aleagă', 'Pui o sumă pe card, iar cine îl primește își alege singur biletele, la orice concert sau spectacol, oricând în următorul an.'],
    'soldout'      => ['S-au terminat biletele?', 'Dăruiește altă seară', 'Pentru evenimentul ăsta nu mai sunt locuri, dar cu un card cadou își alege alt concert sau altă piesă, oricând în următorul an.'],
    'artist'       => ['Pentru fanul', 'din viața ta', 'Pui o sumă pe card și își ia bilete la concertul pe care îl așteaptă, oricând în următorul an.'],
    'organizator'  => ['Pentru cine nu ratează', 'nicio seară', 'Pui o sumă pe card și își alege singur următorul eveniment, oricând în următorul an.'],
    'locatie'      => ['Pentru cine iese des', 'în oraș', 'Pui o sumă pe card și își alege singur seara, la locul preferat sau oriunde altundeva, oricând în următorul an.'],
    'multumim'     => ['Ai biletele.', 'Ia și pentru altcineva', 'Dacă cineva ar fi vrut să vină cu tine, trimite-i un card cadou. Își alege singur biletele, oricând în următorul an.'],
    'comanda'      => ['Ai biletele.', 'Ia și pentru altcineva', 'Dacă cineva ar fi vrut să vină cu tine, trimite-i un card cadou. Își alege singur biletele, oricând în următorul an.'],
    'cautare'      => ['N-ai găsit ce căutai?', 'Lasă-l să aleagă', 'Pui o sumă pe card, iar cine îl primește își alege singur concertul sau piesa, oricând în următorul an.'],
    '404'          => ['N-ai găsit ce căutai?', 'Lasă-l să aleagă', 'Pui o sumă pe card, iar cine îl primește își alege singur concertul sau piesa, oricând în următorul an.'],
    'secret-santa' => ['Pentru Secret Santa,', 'un cadou sigur', 'Alegi suma din bugetul stabilit, iar colegul își ia bilete la ce vrea el, oricând în următorul an.'],
];
$gcHeroBySeason = [
    'craciun'   => ['De Crăciun, dăruiește', 'o seară în oraș', 'Îl comanzi azi și ajunge pe 24 decembrie dimineața. Cine îl primește își alege singur concertul sau piesa, oricând în următorul an.'],
    'valentine' => ['De Valentine’s,', 'alegeți împreună', 'Pui o sumă pe card și decideți voi unde ieșiți: concert, teatru sau stand-up, oricând în următorul an.'],
    'martie'    => ['De 8 Martie,', 'alege ea', 'Pui o sumă pe card, iar ea își alege spectacolul sau concertul, oricând în următorul an.'],
    'iunie'     => ['De 1 Iunie,', 'un spectacol ales de ei', 'Pui o sumă pe card și copiii își aleg singuri spectacolul, oricând în următorul an.'],
];
// de pe pagina unui artist vine ca artist-{slug}: textul e cel de artist, slug-ul rămâne pentru raport
$gcSrcBase = str_starts_with($gcSrc, 'artist-') ? 'artist' : $gcSrc;
if (isset($gcHeroBySrc[$gcSrcBase])) {
    $gcHero = $gcHeroBySrc[$gcSrcBase];
} elseif (preg_match('/-(craciun|valentine|martie|iunie)$/', $gcSrc, $gcSeasonMatch)) {
    // linkurile de sezon (ex. acasa-banda-craciun) folosesc textul de sezon doar cât ține sezonul
    $gcSeasonNow = function_exists('amb_gc_season') ? amb_gc_season() : null;
    if ($gcSeasonNow && ($gcSeasonNow['key'] ?? '') === $gcSeasonMatch[1]) {
        $gcHero = $gcHeroBySeason[$gcSeasonMatch[1]];
    }
}
$gcSrc = substr($gcSrc, 0, 40);

$error = '';
$old = [];
$paymentForm = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isOpen) {
    $f = fn ($k) => trim((string) ($_POST[$k] ?? ''));
    $old = [
        'amount' => (float) str_replace(',', '.', $f('amount')), 'design' => $f('design'), 'delivery' => $f('delivery'),
        'send_date' => $f('send_date'), 'send_time' => $f('send_time') ?: '09:00',
        'recipient_name' => $f('recipient_name'), 'recipient_email' => $f('recipient_email'), 'message' => $f('message'), 'from_name' => $f('from_name'),
        'first_name' => $f('first_name'), 'last_name' => $f('last_name'), 'email' => $f('email'), 'phone' => $f('phone'),
        'payment_method' => $f('payment_method') === 'card_cultural' ? 'card_cultural' : 'card',
        'company' => !empty($_POST['company']), 'cui' => $f('cui'),
        'occasion' => in_array($f('occasion'), ['birthday', 'christmas', 'thank_you', 'congratulations'], true) ? $f('occasion') : '',
    ];
    $byLink = $old['delivery'] === 'link';

    if ($f('website') !== '') {
        $error = 'Comanda nu a putut fi trimisă.';
    } elseif ($old['amount'] < 25 || $old['amount'] > 2000) {
        $error = 'Alege o valoare între 25 și 2000 de lei.';
    } elseif (!$byLink && !filter_var($old['recipient_email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Scrie adresa de email a destinatarului, ca să primească cardul.';
    } elseif ($old['first_name'] === '' || $old['last_name'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Completează numele tău și o adresă de email validă pentru confirmare.';
    } elseif ($old['delivery'] === 'scheduled' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $old['send_date'])) {
        $error = 'Alege data la care să plece cardul.';
    } elseif ($old['company'] && $old['cui'] === '') {
        $error = 'Scrie CUI-ul firmei pentru factură.';
    } elseif (empty($_POST['accept_terms'])) {
        $error = 'Pentru a continua trebuie să accepți termenii.';
    } else {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? null);
        $res = api_post('/gift-cards/shop/checkout', array_filter([
            'amount'          => $old['amount'],
            'design'          => $old['design'] ?: null,
            'recipient_name'  => $old['recipient_name'] ?: null,
            'recipient_email' => $byLink ? null : $old['recipient_email'],
            'send_mode'       => $byLink ? 'link' : 'email',
            'occasion'        => $old['occasion'] ?: null,
            'src'             => $gcSrc ?: null,
            'message'         => $old['message'] ?: null,
            'from_name'       => $old['from_name'] ?: null,
            'send_at'         => $old['delivery'] === 'scheduled' ? $old['send_date'] . ' ' . $old['send_time'] : null,
            'customer'        => array_filter(['first_name' => $old['first_name'], 'last_name' => $old['last_name'], 'email' => $old['email'], 'phone' => $old['phone'] ?: null]),
            'payment_method'  => $old['payment_method'],
            'invoice_company' => $old['company'] ? ['cui' => $old['cui']] : null,
            'accept_terms'    => true,
            'ip_address'      => filter_var($ip, FILTER_VALIDATE_IP) ?: null,
            'user_agent'      => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
            'test_key'        => $testKey ?: null,
            'simulate'        => !empty($_POST['simulate']),
        ], fn ($v) => $v !== null));
        $order = $res['data']['order'] ?? null;

        if (empty($res['success']) || !$order) {
            $error = $res['message'] ?? $res['error'] ?? 'Comanda nu a putut fi înregistrată.';
        } else {
            $back = $baseUrl . '/card-cadou?' . http_build_query(['comanda' => $order['order_number'], 'k' => $order['key']]);
            if (!empty($order['paid'])) {
                header('Location: ' . $back);
                exit;
            }
            $pay = api_post('/orders/' . (int) $order['id'] . '/pay', ['return_url' => $back, 'cancel_url' => $back]);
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

// Întoarcerea de la plată
$orderNumber = preg_match('/^[A-Z0-9-]{6,30}$/', (string) ($_GET['comanda'] ?? '')) ? (string) $_GET['comanda'] : '';
$orderInfo = null;
if ($orderNumber !== '') {
    $res = api_get('/gift-cards/shop/orders/' . rawurlencode($orderNumber), ['k' => (string) ($_GET['k'] ?? '')]);
    $orderInfo = !empty($res['success']) ? ($res['data'] ?? null) : null;
    $noIndex = true;
}
$money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' lei';
// Predefined amounts
$amounts = [
    ['value' => 50, 'description' => 'Pentru un film sau spectacol'],
    ['value' => 100, 'description' => 'Pentru un concert local'],
    ['value' => 250, 'description' => 'Pentru orice eveniment', 'popular' => true],
    ['value' => 500, 'description' => 'Pentru experiențe premium']
];

// How it works steps
$steps = [
    ['icon' => 'clock', 'title' => 'Alege suma', 'description' => 'Între 25 și 2.000 de lei'],
    ['icon' => 'edit', 'title' => 'Scrie un mesaj', 'description' => 'Pentru cel care îl primește'],
    ['icon' => 'activity', 'title' => 'Trimite instant', 'description' => 'Cardul ajunge pe email imediat sau la data aleasă'],
    ['icon' => 'heart', 'title' => 'Bucură-te!', 'description' => 'Destinatarul alege evenimentul preferat']
];

// FAQ items
$faqs = [
    ['question' => 'Cât timp este valabil cardul?', 'answer' => '12 luni de la data cumpărării. Suma rămasă nefolosită după această dată nu se mai poate folosi.'],
    ['question' => 'Pentru ce se poate folosi?', 'answer' => 'Pentru biletele la evenimentele de pe Ambilet.ro, de la toți organizatorii. Nu se poate folosi pentru abonamente, activități sau invitații.'],
    ['question' => 'Ce se întâmplă dacă biletele costă mai mult sau mai puțin?', 'answer' => 'Dacă biletele costă mai mult, diferența o plătești cu cardul bancar. Dacă costă mai puțin, restul rămâne pe card pentru o comandă următoare. La o comandă se folosește un singur card cadou.'],
    ['question' => 'Pot returna cardul?', 'answer' => 'Da, în 14 zile de la cumpărare, dacă nu a fost folosit. Dacă un bilet plătit cu cardul se rambursează, banii se întorc pe card, cu aceeași dată de expirare.']
];
$cssBundle = 'static';
$headExtra = ($headExtra ?? '') . amb_gc_css();
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <?php include 'includes/head.php'; ?>
</head>
<body class="min-h-screen font-body bg-surface text-secondary">
    <?php include 'includes/header.php'; ?>

    <!-- Hero -->
    <section class="gcx-hero">
        <span class="gcx-hero__glow" aria-hidden="true"></span>
        <div class="gcx-hero__in">
            <h1 class="gcx-hero__title"><?= $h($gcHero[0]) ?> <span><?= $h($gcHero[1]) ?></span></h1>
            <p class="gcx-hero__lede"><?= $h($gcHero[2]) ?></p>
            <a href="#buy" class="gcp-btn">Alege cardul <?= amb_gc_svg('arrow', 18, ' style="transform:rotate(90deg)"') ?></a>
        </div>
        <div class="gch gcx-hero__cards" aria-hidden="true">
            <?= amb_gc_card(100) ?>
            <?= amb_gc_card(250) ?>
            <?= amb_gc_card(500) ?>
        </div>
    </section>

    <main class="max-w-6xl px-6 py-20 mx-auto" id="buy">
    <?php if ($paymentForm): ?>
        <div class="max-w-xl p-8 mx-auto text-center bg-white border border-gray-200 rounded-3xl">
            <h2 class="mb-4 text-2xl font-extrabold text-secondary">Te trimitem la plată</h2>
            <form id="gc-pay" method="POST" action="<?= $h($paymentForm['action']) ?>">
                <?php foreach ($paymentForm['fields'] as $name => $value): ?><input type="hidden" name="<?= $h($name) ?>" value="<?= $h($value) ?>"><?php endforeach; ?>
                <button type="submit" class="px-8 py-4 font-bold text-white rounded-2xl bg-gradient-to-r from-primary to-primary-dark">Continuă la plată</button>
            </form>
            <script>document.getElementById('gc-pay').submit();</script>
        </div>
    <?php elseif ($orderNumber !== ''): ?>
        <div class="max-w-xl p-8 mx-auto bg-white border border-gray-200 rounded-3xl">
            <?php if ($orderInfo && $orderInfo['paid']): ?>
                <h2 class="mb-2 text-2xl font-extrabold text-secondary">Mulțumim! Cardul cadou e plătit</h2>
                <p class="mb-5 text-gray-500">Comanda <?= $h($orderInfo['order_number']) ?>. Confirmarea a plecat pe emailul tău.</p>
                <?php foreach ($orderInfo['cards'] as $c): ?>
                    <div class="mb-5" style="--gcd-notch:#ffffff">
                        <?= amb_gc_card((float) $c['amount'], null, 'max-width:340px;margin:0 auto 12px') ?>
                        <div class="text-sm text-center text-gray-600">Pentru <?= $h($c['recipient_name'] ?: $c['recipient']) ?> · <?= $c['send_at'] && strtotime($c['send_at']) > time() ? 'pleacă pe ' . $h(date('d.m.Y, H:i', strtotime($c['send_at']))) : 'trimis pe email' ?></div>
                        <div class="mt-1 text-xs text-center text-gray-500">Valabil până la <?= $h(date('d.m.Y', strtotime($c['expires_at']))) ?></div>
                        <?php if (!empty($c['reveal_path'])):
                            $revealUrl = $baseUrl . $c['reveal_path'];
                            $waText = 'Ți-am pregătit un cadou: ' . $revealUrl; ?>
                        <div class="gcx-share">
                            <p class="gcx-share__lede"><?= ($c['send_mode'] ?? '') === 'link' ? 'Trimite-i linkul cadoului. Cine îl deschide vede cardul, mesajul tău și codul.' : 'Linkul cadoului, dacă vrei să i-l trimiți și pe mesaj:' ?></p>
                            <a class="gcx-share__wa" href="https://wa.me/?text=<?= rawurlencode($waText) ?>" target="_blank" rel="noopener">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                Trimite pe WhatsApp
                            </a>
                            <div class="gcx-share__row">
                                <button type="button" class="gcx-share__btn" data-copy-link="<?= $h($revealUrl) ?>">Copiază linkul</button>
                                <a class="gcx-share__btn" href="<?= $h($revealUrl) ?>" target="_blank" rel="noopener">Vezi cum arată</a>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <a href="/evenimente" class="inline-flex items-center gap-2 px-6 py-3 mt-3 font-bold text-white rounded-xl bg-primary">Descoperă evenimente</a>
            <?php elseif ($orderInfo && $orderInfo['status'] === 'pending'): ?>
                <meta http-equiv="refresh" content="8">
                <h2 class="mb-2 text-2xl font-extrabold text-secondary">Așteptăm confirmarea plății</h2>
                <p class="text-gray-500">Pagina se actualizează singură. Cardul pleacă imediat ce plata e confirmată.</p>
            <?php else: ?>
                <h2 class="mb-2 text-2xl font-extrabold text-secondary">Plata nu a fost finalizată</h2>
                <p class="mb-4 text-gray-500">Nu s-a emis niciun card. Poți încerca din nou.</p>
                <a href="/card-cadou#buy" class="font-semibold text-primary">Înapoi la carduri cadou</a>
            <?php endif; ?>
        </div>
    <?php elseif (!$isOpen): ?>
        <div class="max-w-xl p-8 mx-auto text-center bg-white border border-gray-200 rounded-3xl">
            <h2 class="mb-2 text-2xl font-extrabold text-secondary">Cardurile cadou vin în curând</h2>
            <p class="text-gray-500">Pregătim vânzarea. Revino în câteva zile.</p>
        </div>
    <?php else:
        // ?suma= și ?livrare=link vin din paginile care trimit aici (ex. Secret Santa)
        $qSum = (int) ($_GET['suma'] ?? 0);
        $selAmount = $old['amount'] ?? ($qSum >= 25 && $qSum <= 2000 ? $qSum : 250);
        $isPreset = in_array((int) $selAmount, array_column($amounts, 'value'), true) && floor($selAmount) == $selAmount;
        $delivery = in_array($old['delivery'] ?? ($_GET['livrare'] ?? ''), ['scheduled', 'link'], true) ? ($old['delivery'] ?? $_GET['livrare']) : 'instant';
        $scheduled = $delivery === 'scheduled';
        $byLinkSel = $delivery === 'link';
        $occasion = $old['occasion'] ?? '';
        $occasions = ['' => 'Fără un motiv anume', 'birthday' => 'Zi de naștere', 'christmas' => 'Crăciun', 'thank_you' => 'Mulțumesc', 'congratulations' => 'Felicitări'];
        $pay = $old['payment_method'] ?? 'card';
        ?>
        <form method="POST" id="gc-form" class="gcx" novalidate>
            <input type="hidden" name="amount" value="<?= $h($selAmount) ?>">
            <input type="hidden" name="delivery" value="<?= $h($delivery) ?>">
            <input type="hidden" name="src" value="<?= $h($gcSrc) ?>">
            <input type="hidden" name="occasion" value="<?= $h($occasion) ?>">
            <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off" aria-hidden="true">

            <div class="gcx__main">
                <?php if ($isTester): ?>
                    <p class="gcx-flash">Mod test: publicul nu vede formularul. <a href="/card-cadou?test=0">Ieși din test</a></p>
                <?php endif; ?>
                <?php if ($error): ?>
                    <p class="gcx-flash gcx-flash--err" role="alert"><?= $h($error) ?></p>
                <?php endif; ?>

                <section class="gcx-step">
                    <div class="gcx-step__head"><span class="gcx-step__n">1</span><h2>Alege suma</h2></div>
                    <div class="gcx-amts" role="radiogroup" aria-label="Valoarea cardului">
                        <?php foreach ($amounts as $amount): $on = $isPreset && (int) $selAmount === $amount['value']; ?>
                        <button type="button" class="gcx-amt amount-card<?= $on ? ' is-on' : '' ?>" data-amount="<?= $amount['value'] ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>" aria-label="<?= $amount['value'] ?> lei">
                            <?= amb_gc_card((float) $amount['value']) ?>
                            <?php if (isset($amount['popular'])): ?><span class="gcx-amt__pop">Popular</span><?php endif; ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="gcx-custom<?= $isPreset ? '' : ' is-on' ?>" id="gc-custom">
                        <label for="customAmount">Altă sumă</label>
                        <div class="gcx-custom__field"><input type="text" inputmode="numeric" id="customAmount" placeholder="300" value="<?= $isPreset ? '' : $h((int) $selAmount) ?>" autocomplete="off"><span>lei</span></div>
                        <span class="gcx-custom__hint" id="customHint">între 25 și 2.000</span>
                    </div>
                    <?php $md = date('m-d'); if ($md >= '11-01' || $md <= '01-06'): ?>
                    <a class="gcx-santa" href="/secret-santa">Faci Secret Santa? Uite cum îl dai la petrecere <?= amb_gc_svg('arrow', 16) ?></a>
                    <?php endif; ?>
                    <div id="gc-ideas" class="gcx-ideas" hidden>
                        <div class="gcx-ideas__head" id="gc-ideas-head" aria-live="polite"></div>
                        <div class="gci__list" id="gc-ideas-list"></div>
                    </div>
                </section>

                <section class="gcx-step">
                    <div class="gcx-step__head"><span class="gcx-step__n">2</span><h2>Pentru cine e</h2></div>
                    <div class="gcx-chips" role="radiogroup" aria-label="Ocazia">
                        <?php foreach ($occasions as $k => $label): $on = $occasion === $k; ?>
                        <button type="button" class="gcx-chip occasion-option<?= $on ? ' is-on' : '' ?>" data-occasion="<?= $k ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>"><?= $label ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="gcx-fields">
                        <label class="gcx-field">Numele lui sau al ei<input id="gc-rname" name="recipient_name" type="text" maxlength="120" value="<?= $h($old['recipient_name'] ?? '') ?>" placeholder="Maria"></label>
                        <label class="gcx-field" id="gc-remail-wrap"<?= $byLinkSel ? ' hidden' : '' ?>>Emailul la care ajunge cardul<input id="gc-remail" name="recipient_email" type="email"<?= $byLinkSel ? '' : ' required' ?> autocomplete="off" value="<?= $h($old['recipient_email'] ?? '') ?>" placeholder="maria@exemplu.ro"></label>
                        <label class="gcx-field gcx-field--full">Mesajul tău <small><span id="gc-msg-count">0</span>/200</small><textarea id="gc-msg" name="message" maxlength="200" placeholder="La mulți ani! Alege tu unde mergem."><?= $h($old['message'] ?? '') ?></textarea></label>
                        <label class="gcx-field gcx-field--full">Semnat de<input id="gc-from" name="from_name" type="text" maxlength="120" value="<?= $h($old['from_name'] ?? '') ?>" placeholder="Andrei"></label>
                    </div>
                </section>

                <section class="gcx-step">
                    <div class="gcx-step__head"><span class="gcx-step__n">3</span><h2>Cum ajunge</h2></div>
                    <div class="gcx-seg gcx-seg--3" role="radiogroup" aria-label="Cum ajunge cardul">
                        <?php foreach (['instant' => ['Pe email, acum', 'imediat după plată'], 'scheduled' => ['Pe email, într-o zi anume', 'alegi data și ora'], 'link' => ['Îl trimit eu', 'pe WhatsApp sau mesaj']] as $k => [$t, $d]): $on = $k === $delivery; ?>
                        <button type="button" class="gcx-opt delivery-option<?= $on ? ' is-on' : '' ?>" data-delivery="<?= $k ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>"><b><?= $t ?></b><span><?= $d ?></span></button>
                        <?php endforeach; ?>
                    </div>
                    <div id="scheduledDelivery" class="gcx-fields gcx-sched"<?= $scheduled ? '' : ' hidden' ?>>
                        <label class="gcx-field">Data<input type="date" name="send_date" id="deliveryDate" value="<?= $h($old['send_date'] ?? '') ?>"></label>
                        <label class="gcx-field">Ora (România)<input type="time" name="send_time" id="deliveryTime" value="<?= $h($old['send_time'] ?? '09:00') ?>"></label>
                    </div>
                </section>

                <section class="gcx-step">
                    <div class="gcx-step__head"><span class="gcx-step__n">4</span><h2>Datele tale</h2></div>
                    <div class="gcx-fields">
                        <label class="gcx-field">Prenume<input name="first_name" type="text" required autocomplete="given-name" value="<?= $h($old['first_name'] ?? '') ?>"></label>
                        <label class="gcx-field">Nume<input name="last_name" type="text" required autocomplete="family-name" value="<?= $h($old['last_name'] ?? '') ?>"></label>
                        <label class="gcx-field">Email<input name="email" type="email" required autocomplete="email" value="<?= $h($old['email'] ?? '') ?>"></label>
                        <label class="gcx-field">Telefon<input name="phone" type="tel" autocomplete="tel" value="<?= $h($old['phone'] ?? '') ?>"></label>
                    </div>
                    <span class="gcx-label">Plătești cu</span>
                    <div class="gcx-seg">
                        <label class="gcx-opt"><input type="radio" name="payment_method" value="card" <?= $pay === 'card' ? 'checked' : '' ?>><b>Card bancar</b><span>Visa, Mastercard, Apple Pay, Google Pay</span></label>
                        <label class="gcx-opt"><input type="radio" name="payment_method" value="card_cultural" <?= $pay === 'card_cultural' ? 'checked' : '' ?>><b>Card cultural</b><span>tichetele culturale de pe card</span></label>
                    </div>
                    <label class="gcx-check"><input type="checkbox" name="accept_terms" value="1" required> <span>Accept <a href="/termeni#carduri-cadou" target="_blank" rel="noopener">termenii cardurilor cadou</a>. Cardul e valabil 12 luni și îl poți returna în 14 zile, dacă nu a fost folosit.</span></label>
                    <?php if ($isTester): ?>
                        <label class="gcx-check gcx-check--test"><input type="checkbox" name="simulate" value="1" checked> <span><b>Simulează plata</b> (fără card). Debifează ca să testezi plata reală.</span></label>
                    <?php endif; ?>
                    <div class="gcx-pay gcx-paybox--mobile">
                        <div class="gcx-pay__row"><span>Card cadou</span><b class="amount-display"><?= $h(number_format((float) $selAmount, 0, ',', '.')) ?> LEI</b></div>
                        <div class="gcx-pay__row"><span>Ajunge</span><b class="gc-when"><?= $byLinkSel ? 'prin linkul tău' : ($scheduled ? 'la data aleasă' : 'imediat după plată') ?></b></div>
                        <div class="gcx-pay__total"><span>Total</span><big class="amount-display"><?= $h(number_format((float) $selAmount, 0, ',', '.')) ?> LEI</big></div>
                        <button type="submit" class="gcx-submit gc-submit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg><span><?= $isTester ? 'Simulează plata' : 'Plătește acum' ?></span></button>
                        <p class="gcx-pay__safe"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg> Plată securizată</p>
                    </div>
                </section>
            </div>

            <aside class="gcx__side">
                <div class="gcx-sticky">
                    <div class="gcx-stage">
                        <span class="gcx-stage__glow" aria-hidden="true"></span>
                        <div id="gc-preview">
                            <?php foreach (amb_gc_tiers() as $slug => $t): ?>
                                <div data-preview-tier="<?= $slug ?>"<?= amb_gc_tier((float) $selAmount) === $slug ? '' : ' hidden' ?>>
                                    <?= amb_gc_card((float) $t['from'], null) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="gcx-note">
                            <div class="gcx-note__occ" id="pv-occ" hidden></div>
                            <div class="gcx-note__to">Pentru <b id="pv-to">cineva drag</b></div>
                            <p class="gcx-note__msg" id="pv-msg" hidden></p>
                            <div class="gcx-note__from" id="pv-from" hidden></div>
                        </div>
                    </div>
                    <div class="gcx-pay">
                        <div class="gcx-pay__row"><span>Card cadou</span><b class="amount-display"><?= $h(number_format((float) $selAmount, 0, ',', '.')) ?> LEI</b></div>
                        <div class="gcx-pay__row"><span>Ajunge</span><b class="gc-when"><?= $byLinkSel ? 'prin linkul tău' : ($scheduled ? 'la data aleasă' : 'imediat după plată') ?></b></div>
                        <div class="gcx-pay__total"><span>Total</span><big class="amount-display"><?= $h(number_format((float) $selAmount, 0, ',', '.')) ?> LEI</big></div>
                        <button type="submit" class="gcx-submit gc-submit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg><span><?= $isTester ? 'Simulează plata' : 'Plătește acum' ?></span></button>
                        <p class="gcx-pay__safe"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg> Plată securizată</p>
                    </div>
                </div>
            </aside>
        </form>
    <?php endif; ?>

        <!-- How it Works -->
        <section class="mt-20">
            <h2 class="mb-4 text-3xl font-extrabold text-center text-secondary">Cum funcționează</h2>
            <div class="mb-12"></div>
            <div class="grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-4">
                <?php foreach ($steps as $index => $step): ?>
                <div class="relative text-center">
                    <?php if ($index < count($steps) - 1): ?>
                    <div class="hidden lg:block absolute top-10 left-[calc(50%+50px)] w-[calc(100%-100px)] h-0.5 bg-gray-200"></div>
                    <?php endif; ?>
                    <div class="relative z-10 flex items-center justify-center w-20 h-20 mx-auto mb-5 text-white bg-gradient-to-r from-primary to-primary-dark rounded-2xl">
                        <?php if ($step['icon'] === 'clock'): ?>
                        <svg class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>
                        </svg>
                        <?php elseif ($step['icon'] === 'edit'): ?>
                        <svg class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                        </svg>
                        <?php elseif ($step['icon'] === 'activity'): ?>
                        <svg class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                        </svg>
                        <?php elseif ($step['icon'] === 'heart'): ?>
                        <svg class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                        </svg>
                        <?php endif; ?>
                    </div>
                    <h3 class="mb-2 text-lg font-bold text-secondary"><?= $step['title'] ?></h3>
                    <p class="text-sm leading-relaxed text-gray-500"><?= $step['description'] ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Soldul unui card primit -->
        <section class="gcx-bal" id="sold">
            <div class="gcx-bal__txt">
                <h2>Ai primit un card cadou?</h2>
                <p>Vezi cât mai ai pe el și până când e valabil.</p>
            </div>
            <form class="gcx-bal__form" id="gc-balance" novalidate>
                <label class="gcx-field">Codul<input id="gc-bal-code" type="text" autocomplete="off" autocapitalize="characters" placeholder="GC-XXXX-XXXX-XXXX" required></label>
                <label class="gcx-field">PIN<input id="gc-bal-pin" type="text" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="123456" required></label>
                <button type="submit" class="gcp-btn gcp-btn--sm">Vezi soldul</button>
                <p class="gcx-bal__out" id="gc-balance-out" role="status" hidden></p>
            </form>
        </section>

        <!-- FAQ Section -->
        <section class="mt-20">
            <h2 class="mb-4 text-3xl font-extrabold text-center text-secondary">Întrebări frecvente</h2>
            <div class="mb-12"></div>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <?php foreach ($faqs as $faq): ?>
                <div class="p-6 bg-white border border-gray-200 rounded-2xl">
                    <h3 class="flex items-start gap-2 mb-2 text-base font-bold text-secondary">
                        <svg class="w-5 h-5 text-primary flex-shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                        <?= $faq['question'] ?>
                    </h3>
                    <p class="text-sm leading-relaxed text-gray-500 pl-7"><?= $faq['answer'] ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <?php include 'includes/footer.php'; ?>
    <?php include 'includes/scripts.php'; ?>

    <script>
    (function () {
        var form = document.getElementById('gc-form');
        if (!form) return;
        var set = function (n, v) { form.querySelector('[name="' + n + '"]').value = v; };
        var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
        var ro = function (n, one, many) { var r = n % 100; return n === 1 ? '1 ' + one : fmt(n) + ((n >= 20 && (r === 0 || r >= 20)) ? ' de ' : ' ') + many; };

        function pick(group, el) {
            document.querySelectorAll(group).forEach(function (o) {
                var on = o === el;
                o.classList.toggle('is-on', on);
                o.setAttribute('aria-checked', on ? 'true' : 'false');
            });
        }

        // cardul din dreapta: designul după sumă
        var tiers = [['bilet', 25], ['scena', 100], ['concert', 250], ['premiera', 500], ['gala', 1000]];
        function preview(v) {
            var tier = 'bilet';
            tiers.forEach(function (t) { if (v >= t[1]) tier = t[0]; });
            document.querySelectorAll('[data-preview-tier]').forEach(function (box) {
                var on = box.dataset.previewTier === tier, was = !box.hidden;
                box.hidden = !on;
                if (!on) return;
                var amt = box.querySelector('.gcd__amt');
                if (amt) amt.textContent = fmt(v) + ' LEI';
                var card = box.querySelector('.gcd');
                if (card) {
                    card.setAttribute('aria-label', 'Card cadou AmBilet de ' + fmt(v) + ' lei');
                    if (!was) { card.classList.remove('gcd--swap'); void card.offsetWidth; card.classList.add('gcd--swap'); }
                }
            });
        }

        // ce încape în sumă
        var ideasTimer = null, ideasSeq = 0;
        var units = [
            [/moto/, 'festival moto', 'festivaluri moto'], [/festival/, 'festival', 'festivaluri'],
            [/concert|muzic/, 'concert', 'concerte'], [/teatru/, 'piesă de teatru', 'piese de teatru'],
            [/stand-up|standup|comedy/, 'show de stand-up', 'show-uri de stand-up'],
            [/copii/, 'spectacol pentru copii', 'spectacole pentru copii'], [/dans/, 'spectacol de dans', 'spectacole de dans'],
            [/spectacol/, 'spectacol', 'spectacole'], [/sport/, 'eveniment sportiv', 'evenimente sportive'],
            [/expozit/, 'expoziție', 'expoziții'], [/conferint/, 'conferință', 'conferințe'], [/workshop/, 'workshop', 'workshop-uri']
        ];
        var unitFor = function (slug) { for (var i = 0; i < units.length; i++) if (units[i][0].test(slug || '')) return units[i]; return null; };
        var months = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        function ideas(v) {
            clearTimeout(ideasTimer);
            ideasTimer = setTimeout(function () {
                var seq = ++ideasSeq;
                fetch('/api/proxy.php?action=gift-cards.ideas&amount=' + encodeURIComponent(v), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (seq !== ideasSeq) return;
                        var d = res && res.data, box = document.getElementById('gc-ideas');
                        if (!d || (!d.categories.length && !d.suggestions.length)) { box.hidden = true; return; }
                        var parts = [], counts = {}, seen = {};
                        d.categories.forEach(function (c) {
                            var u = unitFor(c.slug);
                            if (!u || seen[u[2]] || parts.length >= 2) return;
                            seen[u[2]] = 1;
                            counts[c.count] = 1;
                            parts.push('<b>' + esc(ro(c.count, u[1], u[2])) + '</b>');
                        });
                        if (d.any && d.any.count > 0 && !counts[d.any.count]) parts.push('<b>' + esc(ro(d.any.count, 'eveniment', 'evenimente')) + '</b> de tot felul');
                        var sum = ro(Math.round(d.amount), 'leu', 'lei');
                        var head = parts.length
                            ? 'Cu <b>' + esc(sum) + '</b> ajunge la ' + parts.map(function (p, i) { return (i ? (i === parts.length - 1 ? ' sau la ' : ', la ') : '') + p; }).join('') + '.'
                            : 'Cu <b>' + esc(sum) + '</b> ajunge la evenimente ca acestea:';
                        if (parts.length && d.suggestions.length) head += ' De exemplu:';
                        document.getElementById('gc-ideas-head').innerHTML = head;
                        document.getElementById('gc-ideas-list').innerHTML = d.suggestions.map(function (e) {
                            var dt = e.starts_at ? new Date(String(e.starts_at).slice(0, 10) + 'T12:00:00') : null;
                            var when = dt && !isNaN(dt) ? dt.getDate() + ' ' + months[dt.getMonth()] : '';
                            var where = [when, e.venue_city].filter(Boolean).join(' · ');
                            var fit = e.tickets > 1 ? ro(e.tickets, 'bilet', 'bilete') : 'un bilet';
                            return '<a class="gci__ev" href="/bilete/' + encodeURIComponent(e.slug) + '">'
                                + (e.image ? '<img class="gci__img" src="' + esc(e.image) + '" alt="" loading="lazy">' : '<span class="gci__img"></span>')
                                + '<span class="gci__meta"><span class="gci__name">' + esc(e.name) + '</span>'
                                + '<span class="gci__when">' + esc(where) + '</span>'
                                + '<span class="gci__price">de la ' + esc(fmt(e.price)) + ' lei · ' + esc(fit) + '</span></span></a>';
                        }).join('');
                        box.hidden = false;
                    })
                    .catch(function () {});
            }, 350);
        }

        function amount(v) {
            set('amount', v);
            document.querySelectorAll('.amount-display').forEach(function (el) { el.textContent = fmt(v) + ' LEI'; });
            preview(+v);
            ideas(+v);
        }
        var customBox = document.getElementById('gc-custom');
        var custom = document.getElementById('customAmount'), hint = document.getElementById('customHint');
        document.querySelectorAll('.amount-card').forEach(function (card) {
            card.addEventListener('click', function () {
                pick('.amount-card', card);
                custom.value = '';
                customBox.classList.remove('is-on');
                hint.textContent = 'între 25 și 2.000';
                hint.style.color = '';
                amount(card.dataset.amount);
            });
        });
        custom.addEventListener('input', function () {
            custom.value = custom.value.replace(/\D/g, '').slice(0, 4);
            var v = parseInt(custom.value, 10) || 0;
            var ok = v >= 25 && v <= 2000;
            hint.textContent = custom.value === '' || ok ? 'între 25 și 2.000' : 'alege între 25 și 2.000 de lei';
            hint.style.color = custom.value === '' || ok ? '' : '#B91C1C';
            if (ok) { pick('.amount-card', null); customBox.classList.add('is-on'); amount(v); }
        });

        // biletul de pe card: pentru cine, mesajul, semnătura
        var rname = document.getElementById('gc-rname'), msg = document.getElementById('gc-msg'), from = document.getElementById('gc-from');
        var first = form.querySelector('[name="first_name"]'), cnt = document.getElementById('gc-msg-count');
        function note() {
            document.getElementById('pv-to').textContent = rname.value.trim() || 'cineva drag';
            var m = document.getElementById('pv-msg');
            m.hidden = !msg.value.trim();
            m.textContent = '„' + msg.value.trim() + '”';
            var f = document.getElementById('pv-from'), who = from.value.trim() || first.value.trim();
            f.hidden = !who;
            f.textContent = who ? 'de la ' + who : '';
            cnt.textContent = msg.value.length;
        }
        [rname, msg, from, first].forEach(function (el) { el.addEventListener('input', note); });

        // ocazia: titlul de pe bilețel și din email
        var occTitles = { birthday: 'La mulți ani!', christmas: 'Crăciun fericit!', thank_you: 'Îți mulțumesc!', congratulations: 'Felicitări!' };
        document.querySelectorAll('.occasion-option').forEach(function (o) {
            o.addEventListener('click', function () {
                pick('.occasion-option', o);
                set('occasion', o.dataset.occasion);
                var t = occTitles[o.dataset.occasion] || '', el = document.getElementById('pv-occ');
                el.textContent = t;
                el.hidden = !t;
            });
        });
        (function () { var cur = form.querySelector('[name="occasion"]').value, el = document.getElementById('pv-occ'); el.textContent = occTitles[cur] || ''; el.hidden = !occTitles[cur]; })();

        var box = document.getElementById('scheduledDelivery'), date = document.getElementById('deliveryDate');
        var remailWrap = document.getElementById('gc-remail-wrap'), remail = document.getElementById('gc-remail');
        var local = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
        date.min = local(new Date());
        document.querySelectorAll('.delivery-option').forEach(function (o) {
            o.addEventListener('click', function () {
                pick('.delivery-option', o);
                var sch = o.dataset.delivery === 'scheduled', link = o.dataset.delivery === 'link';
                set('delivery', o.dataset.delivery);
                box.hidden = !sch;
                remailWrap.hidden = link;
                remail.required = !link;
                document.querySelectorAll('.gc-when').forEach(function (el) { el.textContent = link ? 'prin linkul tău' : (sch ? 'la data aleasă' : 'imediat după plată'); });
                if (sch && !date.value) { var t = new Date(); t.setDate(t.getDate() + 1); date.value = local(t); }
            });
        });

        var sim = form.querySelector('[name="simulate"]');
        var label = function () { return sim && sim.checked ? 'Simulează plata' : 'Plătește acum'; };
        if (sim) sim.addEventListener('change', function () { document.querySelectorAll('.gc-submit span').forEach(function (s) { s.textContent = label(); }); });
        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) { e.preventDefault(); form.reportValidity(); return; }
            setTimeout(function () { document.querySelectorAll('.gc-submit').forEach(function (b) { b.disabled = true; b.querySelector('span').textContent = 'Se trimite...'; }); }, 0);
        });
        try {
            if (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.isLoggedIn()) {
                var c = AmbiletAuth.getCustomerData() || {};
                [['first_name', c.first_name], ['last_name', c.last_name], ['email', c.email], ['phone', c.phone]].forEach(function (p) {
                    var i = form.querySelector('[name="' + p[0] + '"]'); if (i && !i.value && p[1]) i.value = p[1];
                });
            }
        } catch (e) {}
        // coloana din dreapta: pe ecrane scunde urcă puțin, ca butonul de plată să rămână vizibil
        var sticky = document.querySelector('.gcx-sticky');
        function fit() { if (sticky) sticky.style.top = Math.min(96, window.innerHeight - sticky.offsetHeight - 16) + 'px'; }
        window.addEventListener('resize', fit);
        if (sticky && window.ResizeObserver) new ResizeObserver(fit).observe(sticky);
        amount(form.querySelector('[name="amount"]').value);
        note();
        fit();
    })();
    </script>
    <script>
    (function () {
        // linkul cadoului, după plată
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-copy-link]');
            if (!b || !navigator.clipboard) return;
            navigator.clipboard.writeText(b.getAttribute('data-copy-link')).then(function () {
                b.textContent = 'Link copiat';
                setTimeout(function () { b.textContent = 'Copiază linkul'; }, 2000);
            });
        });

        // soldul unui card primit
        var f = document.getElementById('gc-balance');
        if (!f) return;
        var out = document.getElementById('gc-balance-out');
        var lei = function (n) { return Number(n || 0).toLocaleString('ro-RO', { maximumFractionDigits: 2 }) + ' lei'; };
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var code = document.getElementById('gc-bal-code').value.trim().toUpperCase();
            var pin = document.getElementById('gc-bal-pin').value.trim();
            var show = function (t, ok) { out.hidden = false; out.textContent = t; out.className = 'gcx-bal__out' + (ok ? ' is-ok' : ' is-err'); };
            if (!code || !pin) { show('Scrie codul și PIN-ul din emailul cardului.'); return; }
            var btn = f.querySelector('button');
            btn.disabled = true;
            fetch('/api/proxy.php?action=gift-cards.check', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ code: code, pin: pin }) })
                .then(function (r) { return r.json().then(function (d) { return { status: r.status, d: d }; }); })
                .then(function (res) {
                    var d = res.d && res.d.data;
                    if (res.status === 429) return show('Prea multe încercări. Încearcă din nou peste o oră.');
                    if (!d) return show('Codul sau PIN-ul nu e corect.');
                    var until = d.expires_at ? new Date(d.expires_at).toLocaleDateString('ro-RO') : '';
                    if (d.status === 'expired') return show('Cardul a expirat' + (until ? ' pe ' + until : '') + '.');
                    if (!d.is_usable || !(Number(d.balance) > 0)) return show('Pe card nu mai e nicio sumă de folosit.');
                    show('Mai ai ' + lei(d.balance) + ' pe card' + (until ? ', până pe ' + until : '') + '.', true);
                })
                .catch(function () { show('Nu am putut verifica acum. Încearcă din nou.'); })
                .then(function () { btn.disabled = false; });
        });
    })();
    </script>
</body>
</html>
