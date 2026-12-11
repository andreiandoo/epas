<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Event;
use App\Services\Integrations\Artee\ArteeClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/marketplace-client/marketplace-events/{identifier}/merch
 * Merch-ul oficial Artee pentru un eveniment (doar afișare; plata se face pe Artee).
 */
class ArteeMerchController extends BaseController
{
    public function __invoke(Request $request, string $identifier): JsonResponse
    {
        // Postgres: nu amestecăm slug-ul string cu id-ul numeric în același where
        $event = Event::query()
            ->where(function ($q) use ($identifier) {
                $q->where('slug', $identifier);
                if (ctype_digit($identifier)) {
                    $q->orWhere('id', (int) $identifier);
                }
            })
            ->first(['id']);

        if (! $event) {
            return $this->success(['enabled' => false]);
        }

        return $this->success(ArteeClient::eventMerch($event->id));
    }
}
