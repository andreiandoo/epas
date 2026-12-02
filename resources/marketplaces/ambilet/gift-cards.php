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
    ];

    if ($f('website') !== '') {
        $error = 'Comanda nu a putut fi trimisă.';
    } elseif ($old['amount'] < 25 || $old['amount'] > 2000) {
        $error = 'Alege o valoare între 25 și 2000 de lei.';
    } elseif (!filter_var($old['recipient_email'], FILTER_VALIDATE_EMAIL)) {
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
            'recipient_email' => $old['recipient_email'],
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
    ['icon' => 'clock', 'title' => 'Alege valoarea', 'description' => 'Selectează suma dorită între 25 și 2000 LEI'],
    ['icon' => 'edit', 'title' => 'Personalizează', 'description' => 'Adaugă un mesaj; designul cardului vine din sumă'],
    ['icon' => 'activity', 'title' => 'Trimite instant', 'description' => 'Cardul ajunge pe email imediat sau la data aleasă'],
    ['icon' => 'heart', 'title' => 'Bucură-te!', 'description' => 'Destinatarul alege evenimentul preferat']
];

// FAQ items
$faqs = [
    ['question' => 'Cât timp este valabil cardul?', 'answer' => '12 luni de la data cumpărării. Suma rămasă nefolosită după această dată nu se mai poate folosi.'],
    ['question' => 'Pentru ce se poate folosi?', 'answer' => 'Pentru biletele la evenimentele de pe Ambilet.ro, de la toți organizatorii. Nu se poate folosi pentru abonamente, activități sau invitații.'],
    ['question' => 'Ce se întâmplă dacă biletele costă mai mult sau mai puțin?', 'answer' => 'Dacă biletele costă mai mult, diferența o plătești cu cardul bancar. Dacă costă mai puțin, restul rămâne pe card pentru o comandă următoare. La o comandă se folosește un singur card cadou.'],
    ['question' => 'Pot returna cardul?', 'answer' => 'Da, în 14 zile de la cumpărare, dacă nu a fost folosit. Dacă un bilet plătit cu cardul se rambursează, banii se întorc pe card, cu aceeași dată de expirare.'],
    ['question' => 'Pot primi factură pe firmă?', 'answer' => 'Da. Bifează „Vreau factură pe firmă” și scrie CUI-ul; datele firmei se iau de la ANAF.']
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

    <!-- Hero Section -->
    <section class="relative px-6 pt-40 pb-20 overflow-hidden text-center bg-gradient-to-br from-slate-800 to-slate-900">
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-primary/40 rounded-full blur-[200px]"></div>
        <div class="relative z-10 max-w-2xl mx-auto">
            <div class="inline-flex items-center gap-2 px-4 py-2 mb-6 text-sm font-semibold text-red-300 border rounded-full bg-primary/20 border-primary/30">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
                Cadoul perfect
            </div>
            <h1 class="mb-4 text-4xl font-extrabold leading-tight text-white md:text-5xl">
                Dăruiește <span class="text-transparent bg-gradient-to-r from-red-400 to-orange-400 bg-clip-text">experiențe</span><br>nu obiecte
            </h1>
            <p class="mb-8 text-lg leading-relaxed text-white/90">Oferă-le celor dragi libertatea de a alege orice eveniment doresc. Cardurile cadou Ambilet sunt valabile pentru concerte, festivaluri, teatru și multe altele.</p>
            <a href="#buy" class="inline-flex items-center gap-2 px-9 py-4 bg-gradient-to-r from-primary to-primary-dark rounded-2xl text-white font-semibold hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/40 transition-all">
                Cumpără un card cadou
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M5 12h14M12 5l7 7-7 7"/>
                </svg>
            </a>
        </div>
    </section>

    <!-- Gift Card Preview -->
    <div class="relative z-10 px-6 -mt-16">
        <div class="gch">
            <?= amb_gc_card(100) ?>
            <?= amb_gc_card(250) ?>
            <?= amb_gc_card(500) ?>
        </div>
    </div>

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
        $selAmount = $old['amount'] ?? 250;
        $isPreset = in_array((int) $selAmount, array_column($amounts, 'value'), true) && floor($selAmount) == $selAmount;
        $scheduled = ($old['delivery'] ?? '') === 'scheduled';
        ?>
        <form method="POST" id="gc-form" novalidate>
        <input type="hidden" name="amount" value="<?= $h($selAmount) ?>">
        <input type="hidden" name="delivery" value="<?= $scheduled ? 'scheduled' : 'instant' ?>">
        <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off" aria-hidden="true">

        <?php if ($isTester): ?>
            <p class="max-w-3xl p-4 mx-auto mb-8 text-sm text-center bg-white border rounded-xl border-amber-300 text-amber-800">Mod test: publicul nu vede formularul. <a class="underline" href="/card-cadou?test=0">Ieși din test</a></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <p class="max-w-3xl p-4 mx-auto mb-8 text-sm text-red-800 border border-red-200 rounded-xl bg-red-50" role="alert"><?= $h($error) ?></p>
        <?php endif; ?>

        <h2 class="mb-4 text-3xl font-extrabold text-center text-secondary">Alege valoarea cardului</h2>
        <p class="mb-12 text-base text-center text-gray-500">Selectează una dintre valorile predefinite sau introdu o sumă personalizată</p>

        <!-- Amount Grid -->
        <div class="grid grid-cols-2 gap-5 mb-8 lg:grid-cols-4" role="radiogroup" aria-label="Valoarea cardului">
            <?php foreach ($amounts as $amount): $on = $isPreset && (int) $selAmount === $amount['value']; ?>
            <button type="button" class="amount-card relative bg-white border-2 border-gray-200 rounded-2xl py-8 px-6 text-center cursor-pointer transition-all hover:border-gray-300 <?= $on ? 'selected !border-primary !bg-red-50' : '' ?>" data-amount="<?= $amount['value'] ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>">
                <?php if (isset($amount['popular'])): ?>
                <span class="absolute -top-2.5 left-1/2 -translate-x-1/2 px-3 py-1 bg-gradient-to-r from-primary to-primary-dark rounded-full text-[11px] font-bold text-white">Popular</span>
                <?php endif; ?>
                <span class="block text-3xl font-extrabold text-secondary mb-1 <?= $on ? '!text-primary' : '' ?>"><?= $amount['value'] ?> LEI</span>
                <span class="block text-sm text-gray-500"><?= $amount['description'] ?></span>
            </button>
            <?php endforeach; ?>
        </div>

        <!-- Custom Amount -->
        <div class="flex flex-col items-center justify-center gap-4 p-6 mb-12 sm:flex-row bg-gray-50 rounded-2xl">
            <label for="customAmount" class="text-sm font-semibold text-gray-600">Sau introdu o sumă personalizată:</label>
            <input type="text" inputmode="numeric" id="customAmount" class="w-36 py-3.5 px-5 bg-white border-2 border-gray-200 rounded-xl text-lg font-bold text-secondary text-center outline-none focus:border-primary" placeholder="300" value="<?= $isPreset ? '' : $h((int) $selAmount) ?>">
            <span class="text-sm text-gray-400" id="customHint">Între 25 LEI și 2000 LEI</span>
        </div>

        <!-- Cardul ales și ce încape în sumă -->
        <div class="gcsel">
            <div class="gcsel__card">
                <div id="gc-preview">
                    <?php foreach (amb_gc_tiers() as $slug => $t): ?>
                        <div data-preview-tier="<?= $slug ?>"<?= amb_gc_tier((float) $selAmount) === $slug ? '' : ' hidden' ?>>
                            <?= amb_gc_card((float) $t['from'], null) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="gcsel__note">Designul se schimbă cu suma: Bilet, Scenă, Concert, Premieră, Gală.</p>
            </div>
            <div id="gc-ideas" class="gci" style="margin-top:0" hidden>
                <div class="gci__head" id="gc-ideas-head" aria-live="polite"></div>
                <div class="gci__note">Socotit cu prețul obișnuit al unui bilet acum pe AmBilet, pentru o persoană.</div>
                <div class="gci__list" id="gc-ideas-list"></div>
            </div>
        </div>

        <!-- Gift Form Section -->
        <div class="p-8 bg-white border border-gray-200 rounded-3xl md:p-12">
            <div class="grid grid-cols-1 gap-12 lg:grid-cols-2">
                <div>
                    <h3 class="flex items-center gap-2 mb-6 text-lg font-bold text-secondary">
                        <span class="flex items-center justify-center text-sm font-bold text-white rounded-lg w-7 h-7 bg-gradient-to-r from-primary to-primary-dark">1</span>
                        Personalizează cardul
                    </h3>
                    <div class="mb-5">
                        <label for="gc-rname" class="block mb-2 text-sm font-semibold text-gray-600">Numele destinatarului</label>
                        <input id="gc-rname" name="recipient_name" type="text" maxlength="120" value="<?= $h($old['recipient_name'] ?? '') ?>" class="w-full py-3.5 px-5 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none transition-all focus:border-primary focus:bg-white" placeholder="Ex: Maria Popescu">
                    </div>
                    <div class="mb-5">
                        <label for="gc-msg" class="block mb-2 text-sm font-semibold text-gray-600">Mesaj personalizat (opțional)</label>
                        <textarea id="gc-msg" name="message" maxlength="200" class="w-full py-3.5 px-5 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none transition-all focus:border-primary focus:bg-white resize-y min-h-[100px]" placeholder="Scrie un mesaj pentru persoana care va primi cardul..."><?= $h($old['message'] ?? '') ?></textarea>
                        <p class="text-xs text-gray-400 mt-1.5"><span id="gc-msg-count">0</span> / 200 de caractere</p>
                    </div>
                    <div class="mb-5">
                        <label for="gc-from" class="block mb-2 text-sm font-semibold text-gray-600">De la</label>
                        <input id="gc-from" name="from_name" type="text" maxlength="120" value="<?= $h($old['from_name'] ?? '') ?>" class="w-full py-3.5 px-5 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none transition-all focus:border-primary focus:bg-white" placeholder="Numele tău">
                    </div>
                </div>

                <div>
                    <h3 class="flex items-center gap-2 mb-6 text-lg font-bold text-secondary">
                        <span class="flex items-center justify-center text-sm font-bold text-white rounded-lg w-7 h-7 bg-gradient-to-r from-primary to-primary-dark">2</span>
                        Livrare și plată
                    </h3>
                    <div class="mb-5">
                        <span class="block mb-2 text-sm font-semibold text-gray-600">Când trimitem cardul?</span>
                        <div class="grid grid-cols-2 gap-3" role="radiogroup" aria-label="Momentul trimiterii">
                            <?php foreach (['instant' => ['Acum', 'Imediat după plată'], 'scheduled' => ['Programat', 'Alegi data']] as $k => [$t, $s]): $on = ($k === 'scheduled') === $scheduled; ?>
                            <button type="button" class="delivery-option p-4 border-2 rounded-xl cursor-pointer text-center transition-all <?= $on ? 'selected !border-primary !bg-red-50' : 'bg-gray-50 border-gray-200' ?>" data-delivery="<?= $k ?>" role="radio" aria-checked="<?= $on ? 'true' : 'false' ?>">
                                <span class="block text-sm font-bold text-secondary"><?= $t ?></span>
                                <span class="block text-xs text-gray-500"><?= $s ?></span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div id="scheduledDelivery" class="p-4 mb-5 border bg-amber-50 border-amber-200 rounded-xl"<?= $scheduled ? '' : ' hidden' ?>>
                        <span class="block mb-3 text-sm font-semibold text-gray-700">Când să plece cardul?</span>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-xs text-gray-500">Data<input type="date" name="send_date" id="deliveryDate" value="<?= $h($old['send_date'] ?? '') ?>" class="w-full px-4 py-3 mt-1.5 text-sm bg-white border border-gray-200 outline-none rounded-xl text-secondary focus:border-primary"></label>
                            <label class="block text-xs text-gray-500">Ora<input type="time" name="send_time" id="deliveryTime" value="<?= $h($old['send_time'] ?? '09:00') ?>" class="w-full px-4 py-3 mt-1.5 text-sm bg-white border border-gray-200 outline-none rounded-xl text-secondary focus:border-primary"></label>
                        </div>
                        <p class="mt-2 text-xs text-amber-700">Cardul pleacă automat la data și ora alese (ora României).</p>
                    </div>
                    <div class="mb-5">
                        <label for="gc-remail" class="block mb-2 text-sm font-semibold text-gray-600">Emailul destinatarului</label>
                        <input id="gc-remail" name="recipient_email" type="email" required autocomplete="off" value="<?= $h($old['recipient_email'] ?? '') ?>" class="w-full py-3.5 px-5 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none transition-all focus:border-primary focus:bg-white" placeholder="email@exemplu.com">
                        <p class="text-xs text-gray-400 mt-1.5">Aici trimitem cardul, cu codul și PIN-ul</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3 mb-5">
                        <label class="block text-sm font-semibold text-gray-600">Prenumele tău<input name="first_name" type="text" required autocomplete="given-name" value="<?= $h($old['first_name'] ?? '') ?>" class="w-full mt-2 py-3.5 px-4 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none focus:border-primary focus:bg-white"></label>
                        <label class="block text-sm font-semibold text-gray-600">Numele tău<input name="last_name" type="text" required autocomplete="family-name" value="<?= $h($old['last_name'] ?? '') ?>" class="w-full mt-2 py-3.5 px-4 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none focus:border-primary focus:bg-white"></label>
                        <label class="block text-sm font-semibold text-gray-600">Emailul tău<input name="email" type="email" required autocomplete="email" value="<?= $h($old['email'] ?? '') ?>" class="w-full mt-2 py-3.5 px-4 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none focus:border-primary focus:bg-white"></label>
                        <label class="block text-sm font-semibold text-gray-600">Telefon<input name="phone" type="tel" autocomplete="tel" value="<?= $h($old['phone'] ?? '') ?>" class="w-full mt-2 py-3.5 px-4 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none focus:border-primary focus:bg-white"></label>
                    </div>
                    <div class="mb-5">
                        <span class="block mb-2 text-sm font-semibold text-gray-600">Plătești cu</span>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center gap-2 p-3 text-sm border border-gray-200 cursor-pointer rounded-xl"><input type="radio" name="payment_method" value="card" <?= ($old['payment_method'] ?? 'card') === 'card' ? 'checked' : '' ?>> Card bancar</label>
                            <label class="flex items-center gap-2 p-3 text-sm border border-gray-200 cursor-pointer rounded-xl"><input type="radio" name="payment_method" value="card_cultural" <?= ($old['payment_method'] ?? '') === 'card_cultural' ? 'checked' : '' ?>> Card cultural</label>
                        </div>
                    </div>
                    <div class="mb-5">
                        <label class="flex items-center gap-2 text-sm text-secondary"><input type="checkbox" name="company" value="1" id="gc-company" <?= !empty($old['company']) ? 'checked' : '' ?>> Vreau factură pe firmă</label>
                        <div id="gc-cui-wrap" class="mt-2"<?= !empty($old['company']) ? '' : ' hidden' ?>>
                            <input name="cui" type="text" placeholder="CUI, ex. RO12345678" value="<?= $h($old['cui'] ?? '') ?>" class="w-full py-3 px-4 bg-gray-50 border border-gray-200 rounded-xl text-base text-secondary outline-none focus:border-primary focus:bg-white">
                            <p class="text-xs text-gray-400 mt-1.5">Datele firmei se iau de la ANAF.</p>
                        </div>
                    </div>

                    <div class="p-6 mt-6 bg-gray-50 rounded-2xl">
                        <h4 class="mb-4 text-base font-bold text-secondary">Sumar comandă</h4>
                        <div class="flex justify-between py-3 text-sm border-b border-gray-200"><span class="text-gray-500">Card cadou Ambilet</span><span class="font-semibold text-secondary amount-display"><?= $h((int) $selAmount) ?> LEI</span></div>
                        <div class="flex justify-between py-3 text-sm border-b border-gray-200"><span class="text-gray-500">Trimitere pe email</span><span class="font-semibold text-secondary" id="gc-when"><?= $scheduled ? 'Programată' : 'Imediat' ?></span></div>
                        <div class="flex justify-between py-3 text-lg font-bold"><span class="text-gray-500">Total</span><span class="text-xl text-primary amount-display"><?= $h((int) $selAmount) ?> LEI</span></div>
                    </div>

                    <label class="flex items-start gap-2 mt-5 text-sm text-gray-600"><input type="checkbox" name="accept_terms" value="1" required class="mt-1"> <span>Accept <a href="/termeni#carduri-cadou" target="_blank" rel="noopener" class="underline">termenii cardurilor cadou</a>. Cardul e valabil 12 luni de la cumpărare și se poate returna în 14 zile, dacă nu a fost folosit.</span></label>
                    <?php if ($isTester): ?>
                        <label class="flex items-start gap-2 p-3 mt-3 text-sm border rounded-xl border-amber-300"><input type="checkbox" name="simulate" value="1" checked class="mt-1"> <span><b>Simulează plata</b> (fără card). Debifează ca să testezi plata reală.</span></label>
                    <?php endif; ?>

                    <button type="submit" id="gc-submit" class="w-full mt-5 py-4 bg-gradient-to-r from-primary to-primary-dark rounded-2xl text-white font-bold flex items-center justify-center gap-2 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/35 transition-all">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                        <span><?= $isTester ? 'Simulează plata' : 'Plătește acum' ?></span>
                    </button>
                </div>
            </div>
        </div>
        </form>
    <?php endif; ?>

        <!-- How it Works -->
        <section class="mt-20">
            <h2 class="mb-4 text-3xl font-extrabold text-center text-secondary">Cum funcționează</h2>
            <p class="mb-12 text-base text-center text-gray-500">În doar 4 pași simpli poți oferi un cadou memorabil</p>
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

        <!-- FAQ Section -->
        <section class="mt-20">
            <h2 class="mb-4 text-3xl font-extrabold text-center text-secondary">Întrebări frecvente</h2>
            <p class="mb-12 text-base text-center text-gray-500">Tot ce trebuie să știi despre cardurile cadou</p>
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
        var tiers = [['bilet', 25], ['scena', 100], ['concert', 250], ['premiera', 500], ['gala', 1000]];
        var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        function preview(v) {
            var tier = 'bilet';
            tiers.forEach(function (t) { if (v >= t[1]) tier = t[0]; });
            document.querySelectorAll('[data-preview-tier]').forEach(function (box) {
                var on = box.dataset.previewTier === tier;
                var was = !box.hidden;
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
        // ce încape în sumă: categorii + evenimente viitoare
        var ideasTimer = null, ideasSeq = 0;
        var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
        var ro = function (n, one, many) { var r = n % 100; return n === 1 ? '1 ' + one : n + ((n >= 20 && (r === 0 || r >= 20)) ? ' de ' : ' ') + many; };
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
                        var parts = [], seen = {};
                        d.categories.forEach(function (c) {
                            var u = unitFor(c.slug);
                            if (!u || seen[u[2]] || parts.length >= 2) return;
                            seen[u[2]] = 1;
                            parts.push('<b>' + esc(ro(c.count, u[1], u[2])) + '</b>');
                        });
                        var firstCount = d.categories.length ? d.categories[0].count : -1;
                        if (d.any && d.any.count > 0 && d.any.count !== firstCount) parts.push('<b>' + esc(ro(d.any.count, 'eveniment', 'evenimente')) + '</b> de tot felul');
                        var sum = ro(Math.round(d.amount), 'leu', 'lei').replace(/^\d+/, function (n) { return fmt(+n); });
                        var head = parts.length
                            ? 'Cu <b>' + esc(sum) + '</b> poți merge la ' + parts.map(function (p, i) { return (i ? (i === parts.length - 1 ? ' sau la ' : ', la ') : '') + p; }).join('') + '.'
                            : 'Cu <b>' + esc(sum) + '</b> ajungi la evenimentele de mai jos.';
                        if (d.suggestions.length) head += ' Câteva care se încadrează acum:';
                        document.getElementById('gc-ideas-head').innerHTML = head;
                        document.getElementById('gc-ideas-list').innerHTML = d.suggestions.map(function (e) {
                            var dt = e.starts_at ? new Date(String(e.starts_at).slice(0, 10) + 'T12:00:00') : null;
                            var when = dt && !isNaN(dt) ? dt.getDate() + ' ' + months[dt.getMonth()] : '';
                            var where = [when, e.venue_city].filter(Boolean).join(' · ');
                            var fit = e.tickets > 1 ? 'ajunge pentru ' + ro(e.tickets, 'bilet', 'bilete') : 'ajunge pentru un bilet';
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
            document.querySelectorAll('.amount-display').forEach(function (el) { el.textContent = v + ' LEI'; });
            preview(+v);
            ideas(+v);
        }
        function pick(group, el) {
            document.querySelectorAll(group).forEach(function (o) {
                var on = o === el;
                o.setAttribute('aria-checked', on ? 'true' : 'false');
                o.classList.toggle('selected', on);
                o.classList.toggle('!border-primary', on);
                o.classList.toggle('!bg-red-50', on); o.classList.toggle('bg-gray-50', !on); o.classList.toggle('border-gray-200', !on);
                var big = o.querySelector('.text-3xl'); if (big) big.classList.toggle('!text-primary', on);
            });
        }
        document.querySelectorAll('.amount-card').forEach(function (card) {
            card.addEventListener('click', function () { pick('.amount-card', card); document.getElementById('customAmount').value = ''; amount(card.dataset.amount); });
        });
        var custom = document.getElementById('customAmount'), hint = document.getElementById('customHint');
        custom.addEventListener('input', function () {
            var v = parseInt(custom.value.replace(/\D/g, ''), 10) || 0;
            var ok = v >= 25 && v <= 2000;
            hint.textContent = custom.value === '' || ok ? 'Între 25 LEI și 2000 LEI' : 'Alege o sumă între 25 și 2000 de lei';
            hint.style.color = custom.value === '' || ok ? '' : '#b91c1c';
            if (ok) { pick('.amount-card', null); amount(v); }
        });
        var box = document.getElementById('scheduledDelivery'), date = document.getElementById('deliveryDate');
        var local = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
        date.min = local(new Date());
        document.querySelectorAll('.delivery-option').forEach(function (o) {
            o.addEventListener('click', function () {
                pick('.delivery-option', o);
                var sch = o.dataset.delivery === 'scheduled';
                set('delivery', o.dataset.delivery);
                box.hidden = !sch;
                document.getElementById('gc-when').textContent = sch ? 'Programată' : 'Imediat';
                if (sch && !date.value) { var t = new Date(); t.setDate(t.getDate() + 1); date.value = local(t); }
            });
        });
        amount(form.querySelector('[name="amount"]').value);
        var msg = document.getElementById('gc-msg'), cnt = document.getElementById('gc-msg-count');
        var count = function () { cnt.textContent = msg.value.length; };
        msg.addEventListener('input', count); count();
        var company = document.getElementById('gc-company');
        company.addEventListener('change', function () { document.getElementById('gc-cui-wrap').hidden = !company.checked; });
        var sim = form.querySelector('[name="simulate"]');
        if (sim) sim.addEventListener('change', function () { document.querySelector('#gc-submit span').textContent = sim.checked ? 'Simulează plata' : 'Plătește acum'; });
        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) { e.preventDefault(); form.reportValidity(); return; }
            var b = document.getElementById('gc-submit');
            setTimeout(function () { b.disabled = true; b.querySelector('span').textContent = 'Se trimite...'; }, 0);
        });
        try {
            if (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.isLoggedIn()) {
                var c = AmbiletAuth.getCustomerData() || {};
                [['first_name', c.first_name], ['last_name', c.last_name], ['email', c.email], ['phone', c.phone]].forEach(function (p) {
                    var i = form.querySelector('[name="' + p[0] + '"]'); if (i && !i.value && p[1]) i.value = p[1];
                });
            }
        } catch (e) {}
    })();
    </script>
</body>
</html>
