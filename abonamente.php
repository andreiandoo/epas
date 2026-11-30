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

$input = 'w-full px-4 py-3 bg-white border rounded-xl border-border focus:border-primary focus:outline-none';
$cssBundle = 'static';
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

    <main class="max-w-3xl px-4 pt-32 pb-20 mx-auto">

    <?php if ($paymentForm): ?>
        <h1 class="mb-4 text-2xl font-extrabold">Te trimitem la plată</h1>
        <form id="pass-pay" method="POST" action="<?= $h($paymentForm['action']) ?>">
            <?php foreach ($paymentForm['fields'] as $name => $value): ?>
                <input type="hidden" name="<?= $h($name) ?>" value="<?= $h($value) ?>">
            <?php endforeach; ?>
            <button type="submit" class="px-6 py-3 font-semibold text-white rounded-xl bg-primary">Continuă la plată</button>
        </form>
        <script>document.getElementById('pass-pay').submit();</script>

    <?php elseif ($orderNumber !== ''): ?>
        <?php if ($orderInfo && $orderInfo['paid']): ?>
            <h1 class="mb-2 text-3xl font-extrabold">Abonamentul tău este activ</h1>
            <p class="mb-6 text-muted">Comanda <?= $h($orderInfo['order_number']) ?>. Ți-am trimis detaliile pe email.</p>
            <?php foreach ($orderInfo['passes'] as $pass): ?>
                <div class="p-5 mb-3 bg-white border rounded-2xl border-border">
                    <p class="font-bold"><?= $h($pass['name']) ?> · <?= $h($pass['category']) ?></p>
                    <p class="my-1 text-2xl font-extrabold tracking-widest text-primary"><?= $h($pass['code']) ?></p>
                    <p class="text-sm text-muted"><?= (int) $pass['entries'] ?> intrări · valabil până la <?= $h($date($pass['valid_until'])) ?></p>
                </div>
            <?php endforeach; ?>
            <p class="mt-4 text-sm text-muted">Acesta nu este un bilet de intrare. Locurile la spectacole se rezervă din abonament.</p>
            <a href="/cont/abonamente" class="inline-block px-6 py-3 mt-4 font-semibold text-white rounded-xl bg-primary">Vezi abonamentul în cont</a>
            <p class="mt-2 text-xs text-muted" data-pass-guest>Prima dată pe AmBilet? Setează-ți parola din „Am uitat parola”, cu adresa de email din comandă.</p>
        <?php elseif ($orderInfo && $orderInfo['status'] === 'pending'): ?>
            <h1 class="mb-2 text-3xl font-extrabold">Așteptăm confirmarea plății</h1>
            <p class="text-muted">Pagina se actualizează singură. Dacă ai închis plata fără să o finalizezi, poți relua comanda.</p>
            <a href="/abonamente" class="inline-block mt-4 font-semibold text-primary">Înapoi la abonamente</a>
        <?php else: ?>
            <h1 class="mb-2 text-3xl font-extrabold">Plata nu a fost finalizată</h1>
            <p class="text-muted">Nu s-a activat niciun abonament.</p>
            <a href="/abonamente" class="inline-block mt-4 font-semibold text-primary">Înapoi la abonamente</a>
        <?php endif; ?>

    <?php else: ?>
        <h1 class="mb-2 text-3xl font-extrabold">Abonamente</h1>
        <p class="mb-8 text-muted">Cumperi un număr de intrări și le folosești la spectacolele dorite.</p>

        <?php if ($isTester): ?>
            <div class="p-4 mb-6 text-sm bg-white border rounded-xl border-border">
                <strong class="text-primary">Mod test.</strong> Publicul nu vede aceste abonamente.
                <a href="/abonamente?test=0" class="underline">Ieși din test</a>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="p-4 mb-6 text-red-800 border border-red-200 rounded-xl bg-red-50" role="alert"><?= $h($error) ?></div>
        <?php endif; ?>

        <?php if (!$passes): ?>
            <p class="p-6 bg-white border rounded-2xl border-border text-muted">Momentan nu sunt abonamente în vânzare.</p>
        <?php endif; ?>

        <?php foreach ($passes as $pass): ?>
            <?php
            $ids = array_column($pass['variants'], 'id');
            $isOld = in_array($old['variant_id'] ?? 0, $ids, true);
            // categoria aleasă pe pagina evenimentului
            $wanted = in_array((int) ($_GET['categorie'] ?? 0), $ids, true) ? (int) $_GET['categorie'] : 0;
            ?>
            <section class="p-6 mb-6 bg-white border rounded-2xl border-border">
                <p class="text-sm font-semibold text-primary"><?= $h($pass['organizer']['name']) ?></p>
                <h2 class="text-2xl font-extrabold"><?= $h($pass['name']) ?></h2>
                <p class="mt-1 text-muted">
                    <?= (int) $pass['entries_total'] ?> intrări<?php if ($pass['entries_bonus']): ?> (<?= (int) $pass['entries_paid'] ?> + <?= (int) $pass['entries_bonus'] ?> cadou)<?php endif; ?>
                    · maximum <?= (int) $pass['max_entries_per_event'] ?> pe spectacol
                    · valabil până la <?= $h($date($pass['valid_until'])) ?>
                </p>
                <?php if ($pass['description']): ?>
                    <p class="mt-3"><?= nl2br($h($pass['description'])) ?></p>
                <?php endif; ?>
                <?php if (is_array($pass['events'])): ?>
                    <details class="mt-3 text-sm">
                        <summary class="font-semibold cursor-pointer">Spectacole incluse (<?= count($pass['events']) ?>)</summary>
                        <ul class="pl-5 mt-2 list-disc text-muted">
                            <?php foreach ($pass['events'] as $title): ?><li><?= $h($title) ?></li><?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>

                <details class="mt-5" <?= $isOld || count($passes) === 1 ? 'open' : '' ?>>
                    <summary class="inline-block px-6 py-3 font-semibold text-white cursor-pointer rounded-xl bg-primary" data-pass-buy>Cumpără</summary>
                    <form method="POST" class="mt-5 space-y-4" data-pass-form>
                        <fieldset class="space-y-2">
                            <legend class="mb-2 font-semibold">Categoria</legend>
                            <?php foreach ($pass['variants'] as $i => $variant): ?>
                                <label class="flex items-center justify-between gap-3 p-4 border cursor-pointer rounded-xl border-border">
                                    <span class="flex items-center gap-3">
                                        <input type="radio" name="variant_id" value="<?= (int) $variant['id'] ?>" required
                                            <?= ($isOld ? $old['variant_id'] === $variant['id'] : ($wanted ? $wanted === $variant['id'] : $i === 0)) ? 'checked' : '' ?>>
                                        <?= $h($variant['category']) ?>
                                    </span>
                                    <strong><?= $h($money($variant['total'], $pass['currency'])) ?></strong>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <label class="block">
                            <span class="block mb-1 text-sm font-semibold">Număr de abonamente</span>
                            <input class="<?= $input ?>" type="number" name="quantity" min="1" max="10" value="<?= $isOld ? (int) $old['quantity'] : 1 ?>">
                        </label>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="block"><span class="block mb-1 text-sm font-semibold">Prenume</span>
                                <input class="<?= $input ?>" type="text" name="first_name" autocomplete="given-name" required value="<?= $h($isOld ? $old['first_name'] : '') ?>"></label>
                            <label class="block"><span class="block mb-1 text-sm font-semibold">Nume</span>
                                <input class="<?= $input ?>" type="text" name="last_name" autocomplete="family-name" required value="<?= $h($isOld ? $old['last_name'] : '') ?>"></label>
                            <label class="block"><span class="block mb-1 text-sm font-semibold">Email</span>
                                <input class="<?= $input ?>" type="email" name="email" autocomplete="email" required value="<?= $h($isOld ? $old['email'] : '') ?>"></label>
                            <label class="block"><span class="block mb-1 text-sm font-semibold">Telefon</span>
                                <input class="<?= $input ?>" type="tel" name="phone" autocomplete="tel" value="<?= $h($isOld ? $old['phone'] : '') ?>"></label>
                        </div>
                        <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                        <?php if ($pass['terms']): ?>
                            <div class="p-4 overflow-y-auto text-sm border max-h-40 rounded-xl border-border text-muted"><?= nl2br($h($pass['terms'])) ?></div>
                        <?php endif; ?>
                        <label class="flex items-start gap-3 text-sm">
                            <input type="checkbox" name="accept_terms" value="1" required class="mt-1">
                            <span>Accept termenii abonamentului și <a href="/termeni" target="_blank" rel="noopener" class="underline">termenii <?= $h(SITE_NAME) ?></a>.</span>
                        </label>
                        <?php if ($isTester): ?>
                            <label class="flex items-start gap-3 p-4 text-sm border rounded-xl border-border">
                                <input type="checkbox" name="simulate" value="1" checked class="mt-1">
                                <span><strong>Simulează plata</strong> (fără card). Debifează ca să testezi plata reală.</span>
                            </label>
                        <?php endif; ?>
                        <button type="submit" class="w-full px-6 py-4 font-semibold text-white rounded-xl bg-primary" data-pass-submit><?= $isTester ? 'Simulează plata' : 'Plătește cu cardul' ?></button>
                    </form>
                </details>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
    </main>

    <?php include 'includes/footer.php'; ?>
    <?php include 'includes/scripts.php'; ?>
    <style>details[open] > summary[data-pass-buy] { display: none; }</style>
    <script>
    (function () {
        var data = null;
        try {
            if (typeof AmbiletAuth !== 'undefined' && AmbiletAuth.isLoggedIn()) data = AmbiletAuth.getCustomerData() || {};
        } catch (e) {}

        if (data) {
            document.querySelectorAll('[data-pass-guest]').forEach(function (el) { el.hidden = true; });
        }

        document.querySelectorAll('[data-pass-form]').forEach(function (form) {
            // datele din cont, doar în câmpurile goale
            if (data) {
                [['first_name', data.first_name], ['last_name', data.last_name], ['email', data.email], ['phone', data.phone]]
                    .forEach(function (pair) {
                        var input = form.querySelector('[name="' + pair[0] + '"]');
                        if (input && !input.value && pair[1]) input.value = pair[1];
                    });
            }

            var simulate = form.querySelector('[name="simulate"]');
            var submit = form.querySelector('[data-pass-submit]');
            if (simulate && submit) {
                simulate.addEventListener('change', function () {
                    submit.textContent = simulate.checked ? 'Simulează plata' : 'Plătește cu cardul';
                });
            }
        });
    })();
    </script>
</body>
</html>
