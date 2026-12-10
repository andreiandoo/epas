<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\MarketplaceOrganizer;
use App\Services\Whitelabel\WhitelabelEventFeed;
use App\Services\Whitelabel\WhitelabelPassFeed;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Event sync for an organizer's own site, read only.
 *
 * Works only with the organizer's whitelabel key (wlk_...), and only returns
 * that organizer's events, plus those of the organizers linked to it in
 * admin. The site is told by a signed POST when an event changes
 * (NotifyWhitelabelSiteJob) and comes here to read it.
 */
class WhitelabelSyncController extends BaseController
{
    /** GET whitelabel/sync/events: all upcoming events of the organizer. */
    public function index(Request $request): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        $events = (new WhitelabelEventFeed($this->requireClient($request)))->upcoming($this->organizerIds($organizerId));

        return $this->success([
            'events' => $events,
            'complete' => count($events) < WhitelabelEventFeed::MAX_EVENTS,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** GET whitelabel/sync/events/{id}: one event, or its status if it's gone. */
    public function show(Request $request, int $id): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        return $this->success([
            'event' => (new WhitelabelEventFeed($this->requireClient($request)))->single($this->organizerIds($organizerId), $id),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** GET whitelabel/sync/passes: tipurile de abonament, fără ciorne. */
    public function passes(Request $request): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        $passes = (new WhitelabelPassFeed($this->requireClient($request)))->products($this->organizerIds($organizerId));

        return $this->success([
            'passes' => $passes,
            'complete' => count($passes) < WhitelabelPassFeed::MAX_PRODUCTS,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** GET whitelabel/sync/passes/{id}: un abonament, sau starea lui dacă nu se mai vinde. */
    public function pass(Request $request, int $id): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        return $this->success([
            'pass' => (new WhitelabelPassFeed($this->requireClient($request)))->product($this->organizerIds($organizerId), $id),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** GET whitelabel/sync/sold-passes?updated_since=&page=&per_page= */
    public function soldPasses(Request $request): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        $since = null;
        $raw = $request->query('updated_since');
        if (is_string($raw) && $raw !== '') {
            try {
                $since = Carbon::parse($raw);
            } catch (\Throwable) {
                return $this->error('updated_since must be an ISO 8601 date', 422);
            }
        }

        return $this->success((new WhitelabelPassFeed($this->requireClient($request)))->soldPasses(
            $this->organizerIds($organizerId),
            $since,
            (int) $request->query('page', 1),
            (int) $request->query('per_page', 100),
        ) + ['generated_at' => now()->toIso8601String()]);
    }

    /** GET whitelabel/sync/sold-passes/{code} */
    public function soldPass(Request $request, string $code): JsonResponse
    {
        $organizerId = $this->organizerId($request);
        if (!$organizerId) {
            return $this->error('This endpoint needs an organizer whitelabel key', 403);
        }

        $pass = (new WhitelabelPassFeed($this->requireClient($request)))->soldPass($this->organizerIds($organizerId), $code);
        if (!$pass) {
            return $this->error('Pass not found', 404);
        }

        return $this->success([
            'sold_pass' => $pass,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** @return array<int, int> */
    protected function organizerIds(int $organizerId): array
    {
        return MarketplaceOrganizer::find($organizerId)?->whitelabelOrganizerIds() ?? [$organizerId];
    }

    protected function organizerId(Request $request): ?int
    {
        $id = $request->attributes->get('whitelabel_organizer_id');

        return $id ? (int) $id : null;
    }
}
