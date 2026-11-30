<?php
// Ecranul live de vânzări AmBilet: login cu parolă, apoi dashboard.html cu setările de mai jos.
require __DIR__ . '/bootstrap.php';

live_headers();
live_session();

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: /live/');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    if (!live_throttle($ip)) {
        $error = 'Prea multe încercări. Mai încearcă peste 15 minute.';
    } elseif (LIVE_PASSWORD_HASH !== '' && hash_equals($_SESSION['live_csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))
        && password_verify((string) ($_POST['password'] ?? ''), LIVE_PASSWORD_HASH)) {
        session_regenerate_id(true);
        $_SESSION['live_ok'] = true;
        $_SESSION['live_exp'] = time() + 3600 * LIVE_SESSION_HOURS;
        header('Location: /live/');
        exit;
    } else {
        live_throttle($ip, true);
        usleep(600000);
        $error = 'Parolă greșită.';
    }
}

if (live_authed()) {
    // Culorile din tailwind (primary, primary-light, secondary, accent, success, warning, error, border) + Plus Jakarta Sans
    $config = [
        'brand' => 'AMBILET', 'subtitle' => 'Live vânzări',
        'locale' => 'ro-RO', 'currency' => 'RON', 'timeZone' => 'Europe/Bucharest',
        'feedUrl' => '/live/api.php', 'pollMs' => 6000,
        'font' => ['family' => 'Plus Jakarta Sans', 'href' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap'],
        'labels' => ['hero' => 'Total vânzări', 'feed' => 'Comenzi live', 'sale' => 'Vânzare nouă', 'customer' => 'Client nou'],
        'kpis' => [
            ['key' => 'orders', 'label' => 'Comenzi', 'format' => 'int'],
            ['key' => 'tickets', 'label' => 'Bilete vândute', 'format' => 'int'],
            ['key' => 'aov', 'label' => 'Valoare medie comandă', 'format' => 'money'],
            ['key' => 'newCustomers', 'label' => 'Clienți noi', 'format' => 'int'],
        ],
        'colors' => [
            'bg' => '#0d1320', 'bg2' => '#1E293B', 'panel-bg' => '#1E293B',
            'accent' => '#C41E3A', 'pos' => '#10B981', 'cust' => '#F59E0B', 'neg' => '#EF4444',
        ],
        'globe' => [
            'center' => [21, 38], 'zoom' => 1.1, 'focusZoom' => 1.3,
            'sphere' => ['#334155', '#1E293B', '#0d1320'],
            'dot' => '#E2E8F0', 'border' => '#E2E8F0', 'rim' => '#C41E3A', 'glow' => '#A51C30', 'hot' => '#E67E22',
            'mapPath' => '/live/vendor',
            'country' => ['id' => '642', 'name' => 'România'], // comutatorul Glob / România
        ],
    ];
    $html = (string) file_get_contents(__DIR__ . '/dashboard.html');
    $inject = '<base href="/live/"><script>window.DASH_CONFIG=' . json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script>';
    header('Content-Type: text/html; charset=utf-8');
    echo str_replace('<!--DASH_CONFIG-->', $inject, $html);
    exit;
}

$_SESSION['live_csrf'] = $_SESSION['live_csrf'] ?? bin2hex(random_bytes(16));
$noPass = LIVE_PASSWORD_HASH === '';
?><!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>AmBilet · Live</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0}
html,body{height:100%}
body{min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;color:#F8FAFC;background:radial-gradient(120% 90% at 55% 45%,#1E293B 0%,#0d1320 62%)}
form{width:min(360px,90vw);padding:28px;border-radius:20px;background:rgba(255,255,255,.04);border:1px solid rgba(226,232,240,.1);display:grid;gap:14px;animation:in .3s cubic-bezier(.16,1,.3,1)}
@keyframes in{from{opacity:0;transform:scale(.97)}}
.b{font-weight:700;letter-spacing:.22em;font-size:14px}
p{color:#94a3b8;font-size:14px}
input{width:100%;padding:12px 14px;border-radius:12px;border:1px solid rgba(226,232,240,.14);background:rgba(0,0,0,.25);color:inherit;font:inherit;font-size:16px;outline:none;transition:border-color .15s}
input:focus{border-color:#C41E3A}
button{padding:12px;border-radius:12px;border:0;background:#A51C30;color:#fff;font:inherit;font-weight:600;cursor:pointer;transition:transform .15s cubic-bezier(.16,1,.3,1),background .15s}
button:hover{background:#C41E3A}
button:active{transform:scale(.97)}
.e{color:#EF4444;font-size:13px}
</style>
</head>
<body>
<form method="post" autocomplete="off">
  <div class="b">AMBILET</div>
  <p>Vânzări live. Introdu parola.</p>
  <?php if ($noPass): ?><p class="e">Parola nu e setată (live_password_hash în data/secrets.php).</p><?php endif; ?>
  <input type="password" name="password" placeholder="Parolă" autofocus required aria-label="Parolă">
  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['live_csrf']) ?>">
  <?php if ($error): ?><div class="e" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <button type="submit">Intră</button>
</form>
</body>
</html>
