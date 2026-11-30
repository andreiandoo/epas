<?php
// Datele ecranului live: le cere de la core (doar cu sesiune validă) și le dă mai departe.
require __DIR__ . '/bootstrap.php';

live_headers();
header('Content-Type: application/json; charset=utf-8');

live_session();
if (!live_authed()) {
    http_response_code(401);
    echo '{"error":"unauthorized"}';
    exit;
}
session_write_close();

if (LIVE_TOKEN === '') {
    http_response_code(503);
    echo '{"error":"live_token missing in data/secrets.php"}';
    exit;
}

$period = in_array($_GET['period'] ?? '', ['today', '7d', 'month', '48h'], true) ? $_GET['period'] : 'month';
$ch = curl_init(API_BASE_URL . '/live-dashboard?period=' . $period);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . API_KEY, 'X-Live-Token: ' . LIVE_TOKEN],
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($body === false || $code !== 200) {
    // 503, nu 502: Cloudflare înlocuiește răspunsurile 502 cu pagina lui și se pierde motivul
    $msg = is_string($body) ? (json_decode($body, true)['message'] ?? null) : null;
    http_response_code(503);
    echo json_encode([
        'error' => 'core',
        'status' => $code,
        'message' => $msg !== null ? mb_substr((string) $msg, 0, 200) : null,
        'curl' => $curlError !== '' ? $curlError : null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
echo $body;
