<?php

namespace App\Support\Marketplace;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\Cache;

/**
 * Cached organizer figures (sales breakdowns, event counters) shown in the marketplace panel.
 * Kept 5 minutes, and dropped as soon as an event, order or ticket type of the organizer changes,
 * so the page never shows figures older than the last sale or refund.
 */
class OrganizerStatsCache
{
    public static function breakdownsKey(int $organizerId): string
    {
        return "organizer:{$organizerId}:breakdowns:v1";
    }

    public static function eventCountsKey(int $organizerId): string
    {
        return "organizer:{$organizerId}:event-counts:v2";
    }

    /** Cifrele all-time din capul panoului organizatorului (net, bilete, vizualizări). */
    public static function dashboardKpisKey(int $organizerId): string
    {
        return "organizer:{$organizerId}:dashboard-kpis:v1";
    }

    public static function forget(?int $organizerId): void
    {
        if (! $organizerId) {
            return;
        }
        Cache::forget(self::breakdownsKey($organizerId));
        Cache::forget(self::eventCountsKey($organizerId));
        Cache::forget(self::dashboardKpisKey($organizerId));
    }

    public static function forgetForEvent(?int $eventId): void
    {
        if ($eventId) {
            self::forget((int) Event::whereKey($eventId)->value('marketplace_organizer_id'));
        }
    }

    public static function register(): void
    {
        $onEvent = function (Event $event) {
            self::forget($event->marketplace_organizer_id);
            if ($event->wasChanged('marketplace_organizer_id')) {
                self::forget($event->getOriginal('marketplace_organizer_id'));
            }
        };
        Event::saved($onEvent);
        Event::deleted($onEvent);

        // Orders: OrderObserver::bustOrganizerBreakdownCache

        TicketType::saved(fn (TicketType $type) => self::forgetForEvent($type->event_id));
        TicketType::deleted(fn (TicketType $type) => self::forgetForEvent($type->event_id));
    }
}
