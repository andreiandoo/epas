<?php

namespace App\Support\Marketplace;

use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use Illuminate\Support\Collection;

/**
 * Comenzi cu bilete de la mai mulți organizatori (coș mixt pe marketplace). Comanda
 * rămâne una singură, fără organizator; fiecare organizator vede și primește doar
 * partea lui: biletele de pe evenimentele lui și cota lor din total.
 */
class SharedOrders
{
    /** Biletele de pe evenimentele organizatorului (evenimentul vine și prin tipul de bilet). */
    public static function whereTicketOfOrganizer($ticketQuery, int $organizerId)
    {
        $events = Event::select('id')->where('marketplace_organizer_id', $organizerId);

        return $ticketQuery->where(function ($t) use ($events) {
            $t->whereIn('tickets.event_id', $events)
                ->orWhereIn('tickets.ticket_type_id', TicketType::select('id')->whereIn('event_id', $events));
        });
    }

    /**
     * Id-urile comenzilor comune în care organizatorul are bilete. Interogare separată,
     * ca lista de comenzi să rămână pe index (un OR cu whereHas pe orders e foarte lent).
     *
     * @return array<int, int>
     */
    public static function sharedOrderIds(MarketplaceOrganizer $organizer): array
    {
        $candidates = Order::select('id')
            ->whereNull('marketplace_organizer_id')
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->where(fn ($src) => $src->whereNull('source')->orWhere('source', '!=', 'legacy_import'));

        return self::whereTicketOfOrganizer(Ticket::whereIn('order_id', $candidates), (int) $organizer->id)
            ->distinct()
            ->pluck('order_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Comenzile organizatorului plus comenzile comune în care are bilete. */
    public static function whereVisibleToOrganizer($orderQuery, MarketplaceOrganizer $organizer, ?array $sharedIds = null)
    {
        $sharedIds ??= self::sharedOrderIds($organizer);

        return $orderQuery->where(function ($q) use ($organizer, $sharedIds) {
            $q->where('marketplace_organizer_id', $organizer->id);
            if ($sharedIds) {
                $q->orWhereIn('id', $sharedIds);
            }
        });
    }

    /** Biletele vizibile organizatorului: toate pe comenzile lui, doar ale lui pe comenzile comune. */
    public static function whereTicketVisibleToOrganizer($ticketQuery, int $organizerId, array $sharedIds)
    {
        if (! $sharedIds) {
            return $ticketQuery;
        }

        return $ticketQuery->where(function ($w) use ($organizerId, $sharedIds) {
            $w->whereNotIn('tickets.order_id', $sharedIds)
                ->orWhere(fn ($s) => self::whereTicketOfOrganizer($s->whereIn('tickets.order_id', $sharedIds), $organizerId));
        });
    }

    /** Cererile de ramburs ale organizatorului plus cele pe comenzi comune în care are bilete. */
    public static function whereRefundVisibleToOrganizer($refundQuery, MarketplaceOrganizer $organizer)
    {
        $sharedIds = self::sharedOrderIds($organizer);

        return $refundQuery->where(function ($q) use ($organizer, $sharedIds) {
            $q->where('marketplace_organizer_id', $organizer->id);
            if ($sharedIds) {
                $q->orWhere(fn ($s) => $s->whereNull('marketplace_organizer_id')->whereIn('order_id', $sharedIds));
            }
        });
    }

    public static function isShared(Order $order): bool
    {
        return ! $order->marketplace_organizer_id && $order->marketplace_client_id;
    }

    /** @return array<int, true> */
    public static function organizerEventIds(int $organizerId): array
    {
        // fără cache static: în workerii de coadă ar rămâne vechi
        return Event::where('marketplace_organizer_id', $organizerId)
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    public static function ticketEventId($ticket): ?int
    {
        $id = $ticket->ticketType?->event_id ?? $ticket->event_id ?? $ticket->marketplace_event_id;

        return $id ? (int) $id : null;
    }

    /** Biletele (deja încărcate) ale comenzii care sunt pe evenimentele organizatorului. */
    public static function ticketsFor(Order $order, int $organizerId): Collection
    {
        $events = self::organizerEventIds($organizerId);

        return $order->tickets->filter(fn ($t) => isset($events[self::ticketEventId($t) ?? 0]))->values();
    }

    /**
     * Cota organizatorului din totalul comenzii: după prețul biletelor lui,
     * sau după numărul lor dacă biletele n-au preț.
     */
    public static function ratio(Order $order, Collection $ownTickets): float
    {
        $all = $order->tickets;
        if ($all->isEmpty()) {
            return 0.0;
        }
        $allPrice = (float) $all->sum('price');
        if ($allPrice > 0) {
            return (float) $ownTickets->sum('price') / $allPrice;
        }

        return $ownTickets->count() / $all->count();
    }

    public static function shareOfTotal(Order $order, Collection $ownTickets): float
    {
        return round((float) $order->total * self::ratio($order, $ownTickets), 2);
    }

    /**
     * Pe organizatori: biletele fiecăruia și cota lui din total.
     *
     * @return array<int, array{tickets: Collection, total: float}>
     */
    public static function shares(Order $order): array
    {
        $order->loadMissing('tickets.ticketType:id,event_id');

        $eventIds = $order->tickets->map(fn ($t) => self::ticketEventId($t))->filter()->unique()->values();
        if ($eventIds->isEmpty()) {
            return [];
        }
        $eventOrg = Event::whereIn('id', $eventIds)->pluck('marketplace_organizer_id', 'id');

        $shares = [];
        foreach ($order->tickets->groupBy(fn ($t) => (int) ($eventOrg[self::ticketEventId($t)] ?? 0)) as $orgId => $tickets) {
            if (! $orgId) {
                continue;
            }
            $shares[(int) $orgId] = [
                'tickets' => $tickets->values(),
                'total' => self::shareOfTotal($order, $tickets),
            ];
        }

        return $shares;
    }
}
