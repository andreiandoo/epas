<?php
// Ecranul live de vânzări (ambilet.ro/live/): setări comune pentru index.php și api.php.
// Secretele vin din data/secrets.php (doar pe server):
//   'live_password_hash' => hash-ul parolei de acces (password_hash)
//   'live_token'         => același șir ca LIVE_DASHBOARD_TOKEN din .env-ul core
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'bootstrap.php') { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/includes/config.php';

$liveSecrets = is_file(AMBILET_ROOT . '/data/secrets.php') ? (array) require AMBILET_ROOT . '/data/secrets.php' : [];
define('LIVE_PASSWORD_HASH', (string) ($liveSecrets['live_password_hash'] ?? ''));
define('LIVE_TOKEN', (string) ($liveSecrets['live_token'] ?? ''));
define('LIVE_SESSION_HOURS', 12);

function live_session(): void
{
    session_name('amb_live');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/live/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_start();
}

function live_authed(): bool
{
    return !empty($_SESSION['live_ok']) && ($_SESSION['live_exp'] ?? 0) > time();
}

/** Max 5 parole greșite / 15 minute / IP. */
function live_throttle(string $ip, bool $fail = false): bool
{
    $f = AMBILET_ROOT . '/data/live-throttle.json';
    $d = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    $now = time();
    foreach ($d as $k => $v) {
        if (($v['t'] ?? 0) < $now - 900) unset($d[$k]);
    }
    $key = hash('sha256', $ip);
    if ($fail) {
        $d[$key] = ['n' => ($d[$key]['n'] ?? 0) + 1, 't' => $now];
        @file_put_contents($f, json_encode($d), LOCK_EX);
    }
    return ($d[$key]['n'] ?? 0) < 5;
}

function live_headers(): void
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
}
