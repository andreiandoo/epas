<?php

namespace App\Services\Passes;

use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Models\Order;
use App\Models\Seating\EventSeat;
use App\Models\Seating\EventSeatingLayout;
use App\Models\Seating\SeatHold;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Services\Seating\SeatHoldService;
use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rezervarea din abonament: emite bilete de 0 lei pe tipul de bilet din
 * categoria abonamentului, ocupă stocul și locurile, scade intrările.
 * Anularea comenzii (de oriunde) eliberează locurile și întoarce intrările.
 */
class PassReservations
{
    public const SOURCE = 'pass_redemption';
    public const ORDER_TYPE = 'pass_redemption';

    public function __construct(protected SeatHoldService $seats)
    {
    }

    public static function isReservationOrder(Order $order): bool
    {
        return ($order->meta['order_type'] ?? null) === self::ORDER_TYPE;
    }

    // ---------------------------------------------------------------- reguli

    /** "Cat. 1", "categoria I" și "Categoria 1" sunt aceeași categorie. */
    public static function categoryKey(?string $name): string
    {
        $s = Str::lower(Str::ascii((string) $name));
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        $s = preg_replace('/\b(categoria|categorie|category|catg|cat)\b/', 'cat', $s);
        $s = preg_replace('/\bcat(?=\d|[ivx]+\b)/', 'cat ', $s);
        $roman = ['1' => 'i', '2' => 'ii', '3' => 'iii', '4' => 'iv', '5' => 'v'];
        $words = array_map(fn ($w) => $roman[$w] ?? $w, preg_split('/\s+/', trim($s), -1, PREG_SPLIT_NO_EMPTY));

        return implode(' ', $words);
    }

    /** Categoria pusă pe tipul de bilet are prioritate; altfel contează numele. */
    public static function matchesCategory(TicketType $type, string $category): bool
    {
        $set = trim((string) ($type->meta['pass_category'] ?? ''));

        return self::categoryKey($set !== '' ? $set : (string) $type->name) === self::categoryKey($category);
    }

    /** Valoarea intrărilor: preț plătit / număr de intrări, iar ultima ia restul. */
    public static function entriesValue(MarketplacePass $pass, int $quantity): float
    {
        $remaining = (float) $pass->amount_remaining;
        if ($quantity >= $pass->entriesRemaining()) {
            return round($remaining, 2);
        }

        $each = floor((float) $pass->amount_paid / max(1, $pass->entries_total) * 100) / 100;

        return round(min($remaining, $each * $quantity), 2);
    }

    /** Spectacol amânat cu dată nouă stabilită: toate calculele merg pe ea. */
    public static function isMoved(Event $event): bool
    {
        return (bool) $event->is_postponed && $event->postponed_date;
    }

    public static function startsAt(Event $event): ?Carbon
    {
        $moved = self::isMoved($event);
        $date = $moved ? $event->postponed_date : $event->event_date;
        if (!$date) {
            return null; // intervalele și evenimentele pe mai multe zile nu se rezervă încă
        }
        $raw = $moved ? ($event->postponed_start_time ?: $event->start_time) : $event->start_time;
        $time = preg_match('/^\d{1,2}:\d{2}/', (string) $raw, $m) ? $m[0] : '00:00';

        return Carbon::parse($date->format('Y-m-d') . ' ' . $time, MarketplaceTz::DEFAULT_TIMEZONE);
    }

    public static function endsAt(Event $event): ?Carbon
    {
        $start = self::startsAt($event);
        if (!$start) {
            return null;
        }
        $endRaw = self::isMoved($event) ? ($event->postponed_end_time ?: $event->end_time) : $event->end_time;
        if (preg_match('/^\d{1,2}:\d{2}/', (string) $endRaw, $m)) {
            $end = Carbon::parse($start->format('Y-m-d') . ' ' . $m[0], MarketplaceTz::DEFAULT_TIMEZONE);

            return $end->lte($start) ? $end->addDay() : $end;
        }

        return $start->copy()->addHours(2);
    }

    /** De ce nu se poate rezerva acum la eveniment cu acest abonament; null = se poate. */
    public function refusal(MarketplacePass $pass, Event $event, bool $tester = false): ?string
    {
        $product = $pass->product;
        $start = self::startsAt($event);

        if ($pass->status !== 'active' || !$product) {
            return 'Abonamentul nu este activ.';
        }
        if ($event->is_postponed && !$event->postponed_date) {
            return 'Spectacolul a fost amânat. Poți rezerva după ce se anunță noua dată.';
        }
        if (!$start) {
            return 'Rezervarea din abonament merge doar la spectacole cu o singură dată.';
        }
        if ($start->isPast() || $event->is_cancelled) {
            return 'La acest eveniment nu se mai pot face rezervări.';
        }
        if (($event->is_published === false && !$tester) || $event->is_sold_out) {
            return 'Evenimentul nu mai are locuri disponibile.';
        }
        if ($start->format('Y-m-d') > $pass->valid_until->format('Y-m-d') || !$product->acceptsEvent($event)) {
            return 'Abonamentul nu este valabil la acest eveniment.';
        }
        if ($pass->entriesRemaining() < 1) {
            return 'Nu mai ai intrări pe acest abonament.';
        }

        // Deschiderea rezervărilor și fereastra de zile înainte de spectacol
        $opens = $product->bookingOpensAt($start);
        if ($opens && now()->lt($opens)) {
            $when = $opens->format('d.m.Y') . ($opens->format('H:i') !== '00:00' ? ', ora ' . $opens->format('H:i') : '');

            return 'Rezervările la acest spectacol se deschid pe ' . $when . '.';
        }

        $active = $this->upcoming($pass);
        $others = $active->reject(fn ($r) => $r->event_id === $event->id);

        if ($product->max_active_events && !$active->contains('event_id', $event->id)
            && $others->pluck('event_id')->unique()->count() >= $product->max_active_events) {
            return 'Ai deja ' . $product->max_active_events . ' spectacole rezervate. Poți rezerva din nou după ce participi sau anulezi una.';
        }

        foreach ($others as $r) {
            $from = self::startsAt($r->event);
            if ($from && $from->lt(self::endsAt($event)) && self::endsAt($r->event)->gt($start)) {
                return 'Ai deja o rezervare care se suprapune cu acest spectacol.';
            }
        }

        return null;
    }

    /**
     * La ușă: aceleași reguli de abonament, fără cele de rezervare în avans
     * (eveniment publicat, început, limita de spectacole, suprapuneri).
     * Fereastra de intrare o verifică scanarea.
     */
    public function walkInRefusal(MarketplacePass $pass, Event $event): ?string
    {
        $product = $pass->product;
        $start = self::startsAt($event);

        if ($pass->status !== 'active' || !$product) {
            return 'Abonamentul nu este activ.';
        }
        if (!$start) {
            return 'Intrarea cu abonamentul merge doar la spectacole cu o singură dată.';
        }
        if ($event->is_cancelled) {
            return 'Spectacolul este anulat.';
        }
        if ($start->format('Y-m-d') > $pass->valid_until->format('Y-m-d') || !$product->acceptsEvent($event)) {
            return 'Abonamentul nu este valabil la acest spectacol.';
        }
        if ($pass->entriesRemaining() < 1) {
            return 'Nu mai sunt intrări pe abonament.';
        }

        return null;
    }

    /**
     * Tipurile de bilet pe care se intră la ușă cu abonamentul: din categoria lui,
     * cu bifa pornită. Șir = motivul pentru care nu se poate.
     *
     * @return \Illuminate\Support\Collection<int, TicketType>|string
     */
    public static function walkInTypes(MarketplacePass $pass, Event $event)
    {
        $own = $event->ticketTypes()->get()->filter(fn ($t) => self::matchesCategory($t, $pass->category));
        $open = $own->filter(fn ($t) => !empty($t->meta['pass_walkin']))->values();
        if ($open->isEmpty()) {
            return $own->isEmpty()
                ? 'Spectacolul nu are locuri în categoria „' . $pass->category . '”.'
                : 'La acest spectacol nu se intră la ușă cu abonamentul. Rezervarea se face din cont.';
        }
        $open->each->loadMissing(['seatingRows.section', 'seatingSections']);

        return $open;
    }

    public static function isSeated(TicketType $type): bool
    {
        $type->loadMissing(['seatingRows', 'seatingSections']);

        return $type->seatingRows->isNotEmpty() || $type->seatingSections->isNotEmpty();
    }

    /**
     * Locuri propuse la ușă: cele mai din față locuri libere alăturate, în
     * rândurile tipurilor de bilet date; altfel primele libere.
     *
     * @return array{event_seating_id: int|null, seats: array<int, array<string, mixed>>}
     */
    public static function suggestSeats(Event $event, $types, int $quantity): array
    {
        $layout = EventSeatingLayout::where('event_id', $event->id)->orderByDesc('id')->first();
        if (!$layout || $quantity < 1) {
            return ['event_seating_id' => $layout?->id, 'seats' => []];
        }

        $norm = fn ($v) => Str::lower(trim((string) $v));
        $rowMap = [];      // "secțiune|rând" => tip
        $sectionMap = [];  // "secțiune" => tip
        foreach ($types as $type) {
            foreach ($type->seatingRows as $row) {
                $rowMap[$norm($row->section?->name) . '|' . $norm($row->label)] ??= $type->id;
            }
            foreach ($type->seatingSections as $section) {
                $sectionMap[$norm($section->name)] ??= $type->id;
            }
        }

        $groups = [];
        $order = 0;
        foreach (EventSeat::where('event_seating_id', $layout->id)->where('status', 'available')->orderBy('id')->get() as $seat) {
            $typeId = $rowMap[$norm($seat->section_name) . '|' . $norm($seat->row_label)] ?? $sectionMap[$norm($seat->section_name)] ?? null;
            if (!$typeId) {
                continue;
            }
            $key = $seat->section_name . '|' . $seat->row_label;
            $groups[$key] ??= ['order' => $order++, 'row' => (string) $seat->row_label, 'seats' => []];
            $groups[$key]['seats'][] = ['seat' => $seat, 'type' => $typeId];
        }

        // rândurile din față întâi (după eticheta rândului, numeric când se poate)
        uasort($groups, fn ($a, $b) => [is_numeric($a['row']) ? (float) $a['row'] : PHP_INT_MAX, $a['order']]
            <=> [is_numeric($b['row']) ? (float) $b['row'] : PHP_INT_MAX, $b['order']]);

        $out = fn (array $list) => array_map(fn ($e) => [
            'seat_uid'       => $e['seat']->seat_uid,
            'ticket_type_id' => $e['type'],
            'section_name'   => $e['seat']->section_name,
            'row_label'      => $e['seat']->row_label,
            'seat_label'     => $e['seat']->seat_label,
        ], $list);

        foreach ($groups as $group) {
            $list = $group['seats'];
            usort($list, fn ($a, $b) => (float) $a['seat']->seat_label <=> (float) $b['seat']->seat_label);
            for ($i = 0; $i + $quantity <= count($list); $i++) {
                $window = array_slice($list, $i, $quantity);
                $first = (float) $window[0]['seat']->seat_label;
                $last = (float) $window[$quantity - 1]['seat']->seat_label;
                if (is_numeric($window[0]['seat']->seat_label) && $last - $first === (float) ($quantity - 1)) {
                    return ['event_seating_id' => $layout->id, 'seats' => $out($window)];
                }
            }
        }

        // fără locuri alăturate: primele libere
        $all = array_merge(...array_values(array_map(fn ($g) => $g['seats'], $groups)) ?: [[]]);

        return ['event_seating_id' => $layout->id, 'seats' => $out(array_slice($all, 0, $quantity))];
    }

    public const QUOTA_FULL = 'Locurile pentru abonați la acest spectacol s-au epuizat.';

    /** Locuri rămase pentru abonați pe tipul de bilet; null = fără plafon. */
    public static function quotaLeft(TicketType $type): ?int
    {
        $quota = (int) ($type->meta['pass_quota'] ?? 0);
        if ($quota < 1) {
            return null;
        }
        $taken = Ticket::where('ticket_type_id', $type->id)
            ->whereIn('status', ['valid', 'used', 'pending'])
            ->whereNotNull('meta->pass_id')
            ->count();

        return max(0, $quota - $taken);
    }

    public function entriesLeftForEvent(MarketplacePass $pass, Event $event): int
    {
        $used = (int) MarketplacePassRedemption::where('pass_id', $pass->id)
            ->where('event_id', $event->id)->whereNull('cancelled_at')->sum('quantity');

        return max(0, min($pass->max_entries_per_event - $used, $pass->entriesRemaining()));
    }

    /** Rezervările viitoare, neanulate. */
    public function upcoming(MarketplacePass $pass)
    {
        return MarketplacePassRedemption::where('pass_id', $pass->id)
            ->whereNull('cancelled_at')
            ->with('event')
            ->get()
            ->filter(fn ($r) => $r->event && self::endsAt($r->event)?->isFuture())
            ->values();
    }

    public function canCancel(MarketplacePassRedemption $reservation): bool
    {
        $event = $reservation->event;
        $start = $event ? self::startsAt($event) : null;
        $hours = (int) ($reservation->pass?->product?->cancel_hours ?? 24);
        // Spectacol amânat: anulare oricând, până la intrarea în sală
        $inTime = $event && $event->is_postponed
            ? (!self::isMoved($event) || $start->isFuture())
            : ($start && now()->lt($start->copy()->subHours($hours)));

        return !$reservation->cancelled_at
            && $inTime
            && !Ticket::where('order_id', $reservation->order_id)->whereNotNull('checked_in_at')->exists();
    }

    /** Spectacolele cu data (sau data amânată) în interval, pentru listele de spectacole eligibile. */
    public static function whereShowDateBetween($query, string $from, string $to)
    {
        return $query->where(function ($q) use ($from, $to) {
            $q->where(function ($w) use ($from, $to) {
                $w->where(fn ($x) => $x->whereNull('is_postponed')->orWhere('is_postponed', false)->orWhereNull('postponed_date'))
                    ->whereDate('event_date', '>=', $from)->whereDate('event_date', '<=', $to);
            })->orWhere(function ($w) use ($from, $to) {
                $w->where('is_postponed', true)->whereNotNull('postponed_date')
                    ->whereDate('postponed_date', '>=', $from)->whereDate('postponed_date', '<=', $to);
            });
        });
    }

    // ---------------------------------------------------------------- acțiuni

    /**
     * @param array<int, array{ticket_type_id: int, quantity: int, seat_uids?: array<int, string>, event_seating_id?: int|null}> $lines
     * @throws \DomainException cu mesaj pentru client
     */
    public function reserve(
        MarketplaceClient $client,
        MarketplaceCustomer $customer,
        int $passId,
        Event $event,
        array $lines,
        string $sessionId,
        bool $isTest = false,
        bool $walkIn = false,
        bool $anyCategory = false
    ): Order {
        return DB::transaction(function () use ($client, $customer, $passId, $event, $lines, $sessionId, $isTest, $walkIn, $anyCategory) {
            $pass = MarketplacePass::where('id', $passId)
                ->where('marketplace_client_id', $client->id)
                ->where('marketplace_customer_id', $customer->id)
                ->lockForUpdate()
                ->first();
            if (!$pass) {
                throw new \DomainException('Abonamentul nu a fost găsit.');
            }
            $refusal = $walkIn ? $this->walkInRefusal($pass, $event) : $this->refusal($pass, $event, $isTest);
            if ($refusal) {
                throw new \DomainException($refusal);
            }

            $quantity = array_sum(array_map(fn ($l) => max(0, (int) $l['quantity']), $lines));
            $left = $this->entriesLeftForEvent($pass, $event);
            if ($quantity < 1) {
                throw new \DomainException('Alege cel puțin un loc.');
            }
            if ($quantity > $left) {
                throw new \DomainException($left > 0
                    ? "La acest spectacol mai poți rezerva {$left} intrări din abonament."
                    : 'Ai folosit deja toate intrările permise la acest spectacol.');
            }

            $prepared = array_map(fn ($line) => $this->prepareLine($pass, $event, $line, $sessionId, $anyCategory), $lines);
            $value = self::entriesValue($pass, $quantity);

            $order = Order::create([
                'marketplace_client_id'    => $client->id,
                'marketplace_organizer_id' => $event->marketplace_organizer_id,
                'marketplace_customer_id'  => $customer->id,
                'tenant_id'                => $event->tenant_id,
                'event_id'                 => $event->id,
                'order_number'             => 'REZ-' . strtoupper(Str::random(8)),
                'status'                   => 'completed',
                'payment_status'           => 'free',
                'paid_at'                  => now(),
                'subtotal'                 => 0,
                'discount_amount'          => 0,
                'commission_rate'          => 0,
                'commission_amount'        => 0,
                'total'                    => 0,
                'currency'                 => $pass->currency,
                'source'                   => self::SOURCE,
                'customer_email'           => $customer->email,
                'customer_name'            => trim($customer->first_name . ' ' . $customer->last_name),
                'customer_phone'           => $customer->phone,
                'meta'                     => [
                    'order_type'   => self::ORDER_TYPE,
                    'pass_id'      => $pass->id,
                    'pass_code'    => $pass->code,
                    'pass_test'    => $isTest || !empty($pass->meta['test']),
                    'walk_in'      => $walkIn,
                    'seated_items' => array_values(array_filter(array_map(fn ($p) => $p['seats'] ? [
                        'event_seating_id' => $p['event_seating_id'],
                        'seat_uids'        => array_keys($p['seats']),
                    ] : null, $prepared))),
                ],
            ]);

            foreach ($prepared as $line) {
                $this->takeStock($event, $line['type'], $line['quantity']);

                if ($line['seats']) {
                    $result = $this->seats->confirmPurchase($line['event_seating_id'], array_keys($line['seats']), $sessionId, 0);
                    if (!empty($result['failed'])) {
                        throw new \DomainException('Unul dintre locuri tocmai a fost ocupat. Alege alt loc.');
                    }
                }

                $item = $order->items()->create([
                    'ticket_type_id' => $line['type']->id,
                    'name'           => $line['type']->name,
                    'quantity'       => $line['quantity'],
                    'unit_price'     => 0,
                    'total'          => 0,
                    'meta'           => ['event_id' => $event->id, 'pass_id' => $pass->id],
                ]);

                $seatUids = array_keys($line['seats']);
                for ($i = 0; $i < $line['quantity']; $i++) {
                    $uid = $seatUids[$i] ?? null;
                    $seat = $uid ? $line['seats'][$uid] : null;

                    Ticket::create([
                        'marketplace_client_id'   => $client->id,
                        'tenant_id'               => $event->tenant_id,
                        'order_id'                => $order->id,
                        'order_item_id'           => $item->id,
                        'event_id'                => $event->id,
                        'ticket_type_id'          => $line['type']->id,
                        'marketplace_customer_id' => $customer->id,
                        'code'                    => strtoupper(Str::random(8)),
                        'barcode'                 => Str::uuid()->toString(),
                        'status'                  => 'valid',
                        'price'                   => 0,
                        'seat_label'              => $seat ? $seat['label'] : null,
                        'seat_uid'                => $uid,
                        'meta'                    => array_filter([
                            'pass_id'          => $pass->id,
                            'pass_code'        => $pass->code,
                            'seat_uid'         => $uid,
                            'event_seating_id' => $uid ? $line['event_seating_id'] : null,
                            'section_name'     => $seat['section_name'] ?? null,
                            'row_label'        => $seat['row_label'] ?? null,
                            'seat_number'      => $seat['seat_label'] ?? null,
                            // locul ales de operator în altă categorie decât a abonamentului
                            'category_override' => $line['override'] ? true : null,
                        ], fn ($v) => $v !== null),
                    ]);
                }
            }

            MarketplacePassRedemption::create([
                'pass_id'  => $pass->id,
                'event_id' => $event->id,
                'order_id' => $order->id,
                'quantity' => $quantity,
                'value'    => $value,
            ]);
            $pass->update([
                'entries_used'     => $pass->entries_used + $quantity,
                'amount_remaining' => round((float) $pass->amount_remaining - $value, 2),
            ]);

            return $order;
        });
    }

    /** Întoarce intrările în abonament. Sigur de apelat de mai multe ori. */
    public static function returnEntries(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $reservations = MarketplacePassRedemption::where('order_id', $order->id)
                ->whereNull('cancelled_at')->lockForUpdate()->get();

            foreach ($reservations as $r) {
                $pass = MarketplacePass::where('id', $r->pass_id)->lockForUpdate()->first();
                $r->update(['cancelled_at' => now()]);
                $pass?->update([
                    'entries_used'     => max(0, $pass->entries_used - $r->quantity),
                    'amount_remaining' => round((float) $pass->amount_remaining + (float) $r->value, 2),
                ]);
            }
        });
    }

    // ---------------------------------------------------------------- intern

    /** Verifică tipul de bilet, categoria și locurile unei linii. */
    protected function prepareLine(MarketplacePass $pass, Event $event, array $line, string $sessionId, bool $anyCategory = false): array
    {
        $type = TicketType::where('id', (int) $line['ticket_type_id'])->where('event_id', $event->id)->lockForUpdate()->first();
        if (!$type) {
            throw new \DomainException('Tipul de bilet nu aparține acestui spectacol.');
        }
        $override = !self::matchesCategory($type, $pass->category);
        if ($override && !$anyCategory) {
            throw new \DomainException('Abonamentul tău este pentru „' . $pass->category . '”. Alege locuri din această categorie.');
        }

        $quantity = (int) $line['quantity'];

        // plafonul pentru abonați ține de categoria abonamentului
        $quotaLeft = $override ? null : self::quotaLeft($type);
        if ($quotaLeft !== null && $quantity > $quotaLeft) {
            throw new \DomainException(self::QUOTA_FULL);
        }

        $seatUids = array_values(array_unique(array_filter((array) ($line['seat_uids'] ?? []))));
        $type->loadMissing(['seatingRows.section', 'seatingSections']);
        $needsSeats = $type->seatingRows->isNotEmpty() || $type->seatingSections->isNotEmpty();

        if (!$needsSeats && !$seatUids) {
            return ['type' => $type, 'quantity' => $quantity, 'seats' => [], 'event_seating_id' => null, 'override' => $override];
        }

        $layoutId = (int) ($line['event_seating_id'] ?? 0);
        if (count($seatUids) !== $quantity || !EventSeatingLayout::where('id', $layoutId)->where('event_id', $event->id)->exists()) {
            throw new \DomainException('Alege locurile pe harta sălii, câte unul pentru fiecare intrare.');
        }

        $found = EventSeat::where('event_seating_id', $layoutId)->whereIn('seat_uid', $seatUids)->get()->keyBy('seat_uid');
        $seats = [];
        foreach ($seatUids as $uid) {
            $seat = $found->get($uid);
            // Liber, sau ținut chiar de acest vizitator
            $free = $seat && ($seat->status === 'available' || ($seat->status === 'held'
                && SeatHold::where('event_seating_id', $layoutId)->where('seat_uid', $uid)->where('session_uid', $sessionId)->exists()));
            if (!$free) {
                throw new \DomainException('Unul dintre locuri nu mai este liber. Alege alt loc.');
            }
            if (!$this->seatBelongsTo($type, $seat)) {
                throw new \DomainException('Unul dintre locuri nu face parte din tipul de bilet ales.');
            }
            $seats[$uid] = [
                'section_name' => $seat->section_name,
                'row_label'    => $seat->row_label,
                'seat_label'   => $seat->seat_label,
                'label'        => trim(implode(', ', array_filter([
                    $seat->section_name,
                    $seat->row_label ? 'rând ' . $seat->row_label : null,
                    $seat->seat_label ? 'loc ' . $seat->seat_label : null,
                ]))) ?: $uid,
            ];
        }

        return ['type' => $type, 'quantity' => $quantity, 'seats' => $seats, 'event_seating_id' => $layoutId, 'override' => $override];
    }

    /** Locul trebuie să fie într-un rând (sau o secțiune) al tipului de bilet. */
    protected function seatBelongsTo(TicketType $type, EventSeat $seat): bool
    {
        $norm = fn ($v) => Str::lower(trim((string) $v));

        if ($type->seatingRows->isNotEmpty()) {
            return $type->seatingRows->contains(fn ($row) => $norm($row->label) === $norm($seat->row_label)
                && $norm($row->section?->name) === $norm($seat->section_name));
        }
        if ($type->seatingSections->isNotEmpty()) {
            return $type->seatingSections->contains(fn ($s) => $norm($s->name) === $norm($seat->section_name));
        }

        return true;
    }

    /** Aceleași limite de stoc ca la vânzarea normală. */
    public function takeStock(Event $event, TicketType $type, int $quantity): void
    {
        $soldOut = new \DomainException('Nu mai sunt destule locuri în categoria ta la acest spectacol.');

        if ($event->general_quota !== null && !$type->is_independent_stock) {
            $sold = (int) $event->ticketTypes()->where('is_independent_stock', false)->sum('quota_sold');
            if ($event->general_quota - $sold < $quantity) {
                throw $soldOut;
            }
        }

        if ($type->quota_total !== null && $type->quota_total >= 0) {
            $affected = TicketType::where('id', $type->id)
                ->whereRaw('(COALESCE(quota_sold, 0) + ?) <= quota_total', [$quantity])
                ->update(['quota_sold' => DB::raw('COALESCE(quota_sold, 0) + ' . $quantity)]);
            if ($affected === 0) {
                throw $soldOut;
            }
        }
    }
}
