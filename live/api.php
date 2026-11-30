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

$ch = curl_init(API_BASE_URL . '/live-dashboard');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . API_KEY, 'X-Live-Token: ' . LIVE_TOKEN],
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($body === false || $code !== 200) {
    http_response_code(502);
    echo json_encode(['error' => 'core', 'status' => $code]);
    exit;
}
echo $body;
