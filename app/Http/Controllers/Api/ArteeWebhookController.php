<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Integrations\Artee\ArteeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * POST /api/webhooks/artee
 * Artee anunță că s-a schimbat oferta de merch a unui eveniment → golim cache-ul.
 * Semnătura: X-Artee-Signature = HMAC-SHA256(body, ARTEE_WEBHOOK_SECRET).
 */
class ArteeWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = (string) config('services.artee.webhook_secret');
        $sig = (string) $request->header('X-Artee-Signature');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $sig)) {
            return response()->json(['error' => 'invalid signature'], 401);
        }

        $type = $request->input('type');
        $data = (array) $request->input('data', []);

        if ($type === 'event.products_updated'
            && ($data['source'] ?? null) === config('services.artee.source', 'ambilet')
            && ctype_digit((string) ($data['external_id'] ?? ''))) {
            Cache::forget(ArteeClient::cacheKey((int) $data['external_id']));
        }

        return response()->json(['ok' => true]);
    }
}
