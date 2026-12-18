<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Event;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Models\Order;
use App\Services\Passes\PassMode;
use App\Services\Passes\PassReservations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Abonamentele clientului autentificat și rezervările din ele. */
class PassAccountController extends BaseController
{
    /** Doar acest abonament (intrarea cu cod și email, fără cont). */
    protected ?MarketplacePass $onlyPass = null;

    public function __construct(protected PassReservations $reservations)
    {
    }

    public function index(Request $request): JsonResponse
    {
        [$client, $customer] = $this->who($request);

        $passes = MarketplacePass::where('marketplace_client_id', $client->id)
            ->where('marketplace_customer_id', $customer->id)
            ->when($this->onlyPass, fn ($q) => $q->where('id', $this->onlyPass->id))
            ->where('status', 'active')
            ->with(['product.events', 'organizer'])
            ->latest('id')
            ->get();
        $tester = $this->isTester($request, $client);

        return $this->success([
            'open'   => $this->isOpen($request, $client),
            'passes' => $passes->map(function (MarketplacePass $pass) use ($tester) {
                $history = MarketplacePassRedemption::where('pass_id', $pass->id)
                    ->with(['event', 'order', 'pass.product'])->latest('id')->get();

                $active = $this->reservations->upcoming($pass);

                return [
                    'id'                => $pass->id,
                    'code'              => $pass->code,
                    'name'              => $pass->name,
                    'category'          => $pass->category,
                    'organizer'         => $pass->organizer?->name,
                    'entries_total'     => $pass->entries_total,
                    'entries_used'      => $pass->entries_used,
                    'entries_remaining' => $pass->entriesRemaining(),
                    'max_per_event'     => $pass->max_entries_per_event,
                    'max_active'        => (int) ($pass->product?->max_active_events ?? 0),
                    'active_events'     => $active->pluck('event_id')->unique()->count(),
                    'cancel_hours'      => $pass->product?->cancel_hours,
                    'valid_until'       => $pass->valid_until->format('Y-m-d'),
                    'test'              => !empty($pass->meta['test']),
                    'events'            => $this->eligibleEvents($pass, $tester, $active),
                    'reservations'      => $history->map(function ($r) use ($pass) {
                        $start = $r->event ? PassReservations::startsAt($r->event) : null;
                        $tickets = $r->order ? $r->order->tickets()->get(['seat_label', 'checked_in_at']) : collect();
                        $hours = (int) ($pass->product?->cancel_hours ?? 24);

                        return [
                            'id'           => $r->id,
                            'quantity'     => $r->quantity,
                            'event'        => $r->event ? $this->eventData($r->event) : null,
                            'seats'        => $tickets->pluck('seat_label')->filter()->values()->all(),
                            'order_number' => $r->order?->order_number,
                            'cancelled'    => (bool) $r->cancelled_at,
                            'can_cancel'   => $this->reservations->canCancel($r),
                            // amânat fără dată nouă: încă viitor
                            'past'         => $r->event
                                ? (($r->event->is_postponed && !$r->event->postponed_date) ? false : !(PassReservations::endsAt($r->event)?->isFuture() ?? false))
                                : true,
                            'checked_in'   => $tickets->whereNotNull('checked_in_at')->isNotEmpty(),
                            'cancel_until' => $start?->copy()->subHours($hours)->toIso8601String(),
                        ];
                    })->all(),
                ];
            })->all(),
        ]);
    }

    /** Ce poate face clientul la un eveniment: abonamentele bune și tipurile de bilet din categoria lor. */
    public function event(Request $request, string $eventRef): JsonResponse
    {
        [$client, $customer] = $this->who($request);
        $event = $this->findEvent($client, $eventRef);
        if (!$event || !$this->isOpen($request, $client)) {
            return $this->success(['passes' => []]);
        }

        $types = $event->ticketTypes()->get();
        $tester = $this->isTester($request, $client);
        $passes = MarketplacePass::where('marketplace_client_id', $client->id)
            ->where('marketplace_customer_id', $customer->id)
            ->when($this->onlyPass, fn ($q) => $q->where('id', $this->onlyPass->id))
            ->where('status', 'active')
            ->with('product.events')
            ->get()
            ->filter(fn (MarketplacePass $p) => $p->product?->acceptsEvent($event))
            ->map(function (MarketplacePass $p) use ($types, $event, $tester) {
                $own = $types->filter(fn ($t) => PassReservations::matchesCategory($t, $p->category));
                $left = $this->reservations->entriesLeftForEvent($p, $event);
                $refusal = $this->reservations->refusal($p, $event, $tester);

                // plafonul pentru abonați, arătat înainte de apăsare
                $quotas = $own->map(fn ($t) => PassReservations::quotaLeft($t));
                if ($own->isNotEmpty() && !$quotas->contains(null)) {
                    $left = min($left, (int) $quotas->sum());
                    if ($left < 1 && !$refusal) {
                        $refusal = PassReservations::QUOTA_FULL;
                    }
                }

                return [
                    'id'                => $p->id,
                    'name'              => $p->name,
                    'category'          => $p->category,
                    'entries_remaining' => $p->entriesRemaining(),
                    'left_here'         => $left,
                    'refusal'           => $refusal,
                    'ticket_type_ids'   => $own->pluck('id')->values()->all(),
                ];
            })
            ->filter(fn ($p) => $p['ticket_type_ids'] !== [])
            ->values();

        return $this->success(['passes' => $passes->all()]);
    }

    public function reserve(Request $request): JsonResponse
    {
        [$client, $customer] = $this->who($request);

        $data = $request->validate([
            'pass_id'                  => 'required|integer',
            'event'                    => 'required|string|max:200',
            'items'                    => 'required|array|min:1|max:10',
            'items.*.ticket_type_id'   => 'required|integer',
            'items.*.quantity'         => 'required|integer|min:1|max:50',
            'items.*.seat_uids'        => 'nullable|array|max:50',
            'items.*.seat_uids.*'      => 'string|max:64',
            'items.*.event_seating_id' => 'nullable|integer',
        ]);

        if (!$this->isOpen($request, $client)) {
            return $this->error('Rezervările din abonament nu sunt deschise.', 409);
        }
        if ($this->onlyPass && (int) $data['pass_id'] !== $this->onlyPass->id) {
            return $this->error('Abonamentul nu a fost găsit.', 404);
        }
        $event = $this->findEvent($client, $data['event']);
        if (!$event) {
            return $this->error('Evenimentul nu a fost găsit.', 404);
        }

        try {
            $order = $this->reservations->reserve(
                $client,
                $customer,
                (int) $data['pass_id'],
                $event,
                $data['items'],
                (string) $request->header('X-Session-ID', ''),
                $this->isTester($request, $client)
            );
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 409);
        } catch (\Throwable $e) {
            Log::channel('marketplace')->error('Pass reservation failed', [
                'client_id' => $client->id, 'event_id' => $event->id, 'error' => $e->getMessage(),
            ]);

            return $this->error('Rezervarea nu a putut fi făcută. Încearcă din nou.', 500);
        }

        // Biletele pleacă pe email ca la orice comandă
        try {
            app(PaymentController::class)->sendOrderConfirmationEmail($order->fresh());
        } catch (\Throwable $e) {
            Log::channel('marketplace')->warning('Pass reservation e-mail failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        return $this->success(['order_number' => $order->order_number], 'Reserved', 201);
    }

    public function cancel(Request $request, int $reservationId): JsonResponse
    {
        [$client, $customer] = $this->who($request);

        $reservation = MarketplacePassRedemption::with(['pass.product', 'event'])->find($reservationId);
        if (!$reservation || !$reservation->pass
            || $reservation->pass->marketplace_client_id !== $client->id
            || $reservation->pass->marketplace_customer_id !== $customer->id
            || ($this->onlyPass && $reservation->pass_id !== $this->onlyPass->id)) {
            return $this->error('Rezervarea nu a fost găsită.', 404);
        }
        if (!$this->reservations->canCancel($reservation)) {
            return $this->error('Rezervarea nu mai poate fi anulată.', 409);
        }

        $order = Order::where('id', $reservation->order_id)->where('source', PassReservations::SOURCE)->first();
        if (!$order) {
            return $this->error('Rezervarea nu a fost găsită.', 404);
        }

        // Comanda anulată eliberează singură biletele, locurile și stocul
        $order->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        PassReservations::returnEntries($order);

        return $this->success(null, 'Cancelled');
    }

    /** @return array{0: \App\Models\MarketplaceClient, 1: MarketplaceCustomer} */
    protected function who(Request $request): array
    {
        $client = $this->requireClient($request);
        $customer = $request->user();
        if (!$customer instanceof MarketplaceCustomer || (int) $customer->marketplace_client_id !== (int) $client->id) {
            abort(401, 'Unauthorized');
        }

        return [$client, $customer];
    }

    protected function testKey(Request $request): ?string
    {
        $key = $request->input('test') ?? $request->query('test');

        return is_string($key) ? $key : null;
    }

    protected function isTester(Request $request, $client): bool
    {
        return PassMode::isTester($client, $this->testKey($request), PassMode::RESERVATIONS);
    }

    protected function isOpen(Request $request, $client): bool
    {
        return PassMode::isOpenFor($client, $this->testKey($request), PassMode::RESERVATIONS);
    }

    protected function findEvent($client, string $ref): ?Event
    {
        return Event::where('marketplace_client_id', $client->id)
            ->where(ctype_digit($ref) ? 'id' : 'slug', $ref)
            ->first();
    }

    protected function eventData(Event $event): array
    {
        $title = (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en'));
        $slug = is_array($event->slug) ? ($event->slug['ro'] ?? reset($event->slug)) : $event->slug;

        $venue = $event->venue;
        $venueName = $venue ? $venue->name : null;
        if (is_array($venueName)) {
            $venueName = $venueName['ro'] ?? reset($venueName);
        }

        return [
            'title' => $title,
            'slug'  => $slug,
            // amânat: data nouă, cu cea veche pentru afișare
            'date'  => (PassReservations::isMoved($event) ? $event->postponed_date : ($event->event_date ?? $event->range_start_date))?->format('Y-m-d'),
            'time'  => PassReservations::isMoved($event) ? ($event->postponed_start_time ?: $event->start_time) : $event->start_time,
            'postponed'     => (bool) $event->is_postponed,
            'original_date' => $event->is_postponed ? $event->event_date?->format('Y-m-d') : null,
            'new_date_known' => PassReservations::isMoved($event),
            'venue' => $venueName ?: null,
            'city'  => $venue?->city ?: null,
        ];
    }

    /** Spectacolele viitoare la care merge abonamentul. */
    protected function eligibleEvents(MarketplacePass $pass, bool $tester = false, $active = null): array
    {
        $booked = $active ? $active->pluck('event_id')->all() : [];
        $product = $pass->product;
        if (!$product) {
            return [];
        }

        $query = $product->eligibility === 'selected'
            ? Event::whereIn('id', $product->events->pluck('id'))
            : Event::where('marketplace_client_id', $pass->marketplace_client_id)
                ->whereIn('marketplace_organizer_id', $product->organizerIds() ?: [(int) $pass->marketplace_organizer_id]);

        return PassReservations::whereShowDateBetween($query->with('venue'), now()->toDateString(), $pass->valid_until->toDateString())
            ->orderBy('event_date')
            ->limit(200)
            ->get()
            ->filter(fn (Event $e) => ($tester || $e->is_published !== false) && $product->acceptsEvent($e))
            ->map(function (Event $e) use ($pass, $tester, $booked) {
                $data = $this->eventData($e);
                // ce poate face clientul la spectacol: rezervat, se poate rezerva, sau de ce nu
                if (in_array($e->id, $booked, true)) {
                    $data['state'] = 'booked';
                } else {
                    $reason = $this->reservations->refusal($pass, $e, $tester);
                    $data['state'] = $reason ? 'blocked' : 'open';
                    $data['reason'] = $reason;
                }
                // Nepublicat (doar pentru tester): pagina se deschide în previzualizare
                if ($e->is_published === false) {
                    $data['url'] = '/bilete/' . $data['slug'] . '?preview=1&preview_token='
                        . urlencode(self::generatePreviewToken($e->id, 0, 72));
                }

                return $data;
            })
            ->values()
            ->all();
    }
}
