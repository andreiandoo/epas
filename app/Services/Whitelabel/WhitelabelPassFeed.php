<?php

namespace App\Services\Whitelabel;

use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplacePassRedemption;
use App\Services\Passes\PassMode;
use App\Services\Passes\PassOrders;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Abonamentele pentru site-ul propriu al organizatorului (ex. pluginul Qfeel).
 *
 * Doar citire. Catalogul (tipurile de abonament, cu prețuri și stoc) și
 * abonamentele vândute, cu clientul, intrările și rezervările. Abonamentele de
 * probă (plată simulată) nu apar niciodată.
 */
class WhitelabelPassFeed
{
    public const MAX_PRODUCTS = 300;
    public const MAX_PER_PAGE = 200;
    public const MAX_EVENT_IDS = 300;

    public function __construct(protected MarketplaceClient $client)
    {
    }

    // ------------------------------------------------------------- catalog

    /** Toate abonamentele organizatorilor, mai puțin ciornele. */
    public function products(array $organizerIds): array
    {
        return $this->productQuery($organizerIds)
            ->where('status', '!=', 'draft')
            ->orderBy('id')
            ->limit(self::MAX_PRODUCTS)
            ->get()
            ->map(fn (MarketplacePassProduct $p) => $this->productPayload($p))
            ->values()
            ->all();
    }

    /** Un abonament. Lipsă sau al altcuiva arată la fel („deleted"). */
    public function product(array $organizerIds, int $id): array
    {
        $product = $this->productQuery($organizerIds)->whereKey($id)->first();

        if (!$product) {
            return ['id' => $id, 'status' => 'deleted'];
        }
        if ($product->status === 'draft') {
            return ['id' => $product->id, 'status' => 'draft'];
        }

        return $this->productPayload($product);
    }

    /** Id-urile abonamentelor organizatorilor, pentru filtrul abonamentelor vândute. */
    public function productIds(array $organizerIds): array
    {
        return $this->productQuery($organizerIds, false)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    protected function productQuery(array $organizerIds, bool $withRelations = true)
    {
        $organizerIds = array_values(array_unique(array_map('intval', $organizerIds)));

        return MarketplacePassProduct::query()
            ->where('marketplace_client_id', $this->client->id)
            ->where(function ($q) use ($organizerIds) {
                $q->whereIn('marketplace_organizer_id', $organizerIds);
                if (MarketplacePassProduct::hasExtraOrganizersTable()) {
                    $q->orWhereHas('extraOrganizers', fn ($o) => $o->whereIn('marketplace_organizers.id', $organizerIds));
                }
            })
            ->when($withRelations, fn ($q) => $q->with(array_merge(
                ['variants', 'organizer', 'events', 'giftEvent', 'giftTicketType'],
                MarketplacePassProduct::hasExtraOrganizersTable() ? ['extraOrganizers'] : []
            )));
    }

    public function productPayload(MarketplacePassProduct $product): array
    {
        $organizer = $product->organizer;
        $stock = $this->stock($product);
        $salesOpen = PassMode::get($this->client) === PassMode::ON;
        $onSale = $salesOpen
            && in_array($product->status, ['active', 'hidden'], true)
            && $product->variants->isNotEmpty()
            && $organizer?->status === 'active'
            && $product->isOnSale()
            && ($stock['available'] === null || $stock['available'] > 0);

        return [
            'id'                    => $product->id,
            'status'                => $product->status === 'active' ? 'on_sale' : $product->status,
            'slug'                  => $product->slug,
            'updated_at'            => $product->updated_at?->toIso8601String(),

            'name'                  => $product->name,
            'kind'                  => $product->kind,
            'kind_label'            => MarketplacePassProduct::KINDS[$product->kind] ?? null,
            'tagline'               => $product->tagline,
            'audience'              => $product->audience,
            'highlights'            => array_values(array_filter((array) $product->highlights)),
            'description_html'      => $this->richText($product->description),
            'terms_html'            => $this->richText($product->terms),
            'gift_text'             => $product->gift_text,
            'accent_color'          => $product->accent_color ?: null,
            'cover_url'             => $this->fileUrl($product->cover_image ?: $organizer?->cover_image),
            'logo_url'              => $this->fileUrl($product->logo_image ?: $organizer?->logo),

            'organizer'             => $organizer ? ['id' => $organizer->id, 'name' => $organizer->name, 'slug' => $organizer->slug] : null,
            'organizer_ids'         => $product->organizerIds(),

            'entries_paid'          => (int) $product->entries_paid,
            'entries_bonus'         => (int) $product->entries_bonus,
            'entries_total'         => $product->entriesTotal(),
            'max_entries_per_event' => (int) $product->max_entries_per_event,
            'max_active_events'     => (int) $product->max_active_events,
            'cancel_hours'          => (int) ($product->cancel_hours ?? 24),
            'valid_until'           => $product->valid_until?->format('Y-m-d'),
            'validity_months'       => $product->validity_months ?: null,
            'validity_starts_on'    => $product->validity_starts_on?->format('Y-m-d'),
            'sales_group'           => $product->sales_group ?: null,
            'sales_start_at'        => $this->localTime($product->sales_start_at),
            'sales_end_at'          => $this->localTime($product->sales_end_at),
            'reservations_open_at'  => $this->localTime($product->reservations_open_at),
            'booking_window_days'   => $product->booking_window_days ?: null,
            'currency'              => $product->currency,

            // price = prețul abonamentului, total = cât plătește clientul (cu comisionul peste preț, dacă e cazul)
            'variants'              => $product->variants->map(fn ($v) => [
                'id'       => $v->id,
                'category' => $v->category,
                'price'    => (float) $v->price,
                'total'    => $organizer ? PassOrders::quoteFor($this->client, $organizer, (float) $v->price, 1)['total'] : (float) $v->price,
            ])->values()->all(),

            'stock'                 => $stock,
            'on_sale'               => $onSale,
            'purchase_url'          => $this->purchaseUrl($product),

            'eligibility'           => [
                'mode'          => $product->eligibility ?: 'all',
                'listed_ids'    => $product->events->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'excluded_titles' => array_values((array) ($product->excluded_titles ?? [])),
                'upcoming_event_ids' => $this->eligibleEventIds($product),
            ],

            'gift'                  => $product->hasGift() ? [
                'event_id'       => (int) $product->gift_event_id,
                'ticket_type_id' => (int) $product->gift_ticket_type_id,
                'tickets'        => (int) $product->gift_tickets,
            ] : null,
        ];
    }

    /** Vândute = active; în plată = comenzi încă neplătite care țin locul. */
    protected function stock(MarketplacePassProduct $product): array
    {
        // cu limită comună, se numără tot grupul
        $counts = $product->passesTaken();
        $sold = $counts['active'];
        $pending = $counts['pending'];
        $max = $product->max_sales ? (int) $product->max_sales : null;

        return [
            'max'       => $max,
            'sold'      => $sold,
            'in_payment' => $pending,
            'available' => $max === null ? null : max(0, $max - $sold - $pending),
        ];
    }

    /** Spectacolele viitoare, publicate, la care se poate folosi abonamentul. */
    protected function eligibleEventIds(MarketplacePassProduct $product): array
    {
        if (!$product->valid_until) {
            return [];
        }
        $query = $product->eligibility === 'selected'
            ? Event::whereIn('id', $product->events->pluck('id'))
            : Event::where('marketplace_client_id', $product->marketplace_client_id)
                ->whereIn('marketplace_organizer_id', $product->organizerIds());

        return $query->where('is_published', true)
            ->where(fn ($q) => $q->where('is_cancelled', false)->orWhereNull('is_cancelled'))
            ->tap(fn ($q) => \App\Services\Passes\PassReservations::whereShowDateBetween($q, now()->toDateString(), $product->valid_until->toDateString()))
            ->orderBy('event_date')
            ->limit(self::MAX_EVENT_IDS)
            ->get(['id', 'marketplace_organizer_id', 'title', 'event_date', 'range_start_date', 'range_end_date', 'is_cancelled', 'is_postponed', 'postponed_date'])
            ->filter(fn (Event $e) => $product->acceptsEvent($e))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function purchaseUrl(MarketplacePassProduct $product): ?string
    {
        $domain = preg_replace('#^(https?:?/?/?|//)#i', '', rtrim((string) $this->client->domain, '/'));

        return $domain !== '' && $product->slug
            ? 'https://' . $domain . '/abonamente?' . http_build_query(['pachet' => $product->slug])
            : null;
    }

    // ------------------------------------------------------ abonamente vândute

    /**
     * Abonamentele vândute (active, anulate, expirate), cele mai vechi
     * modificări întâi, ca site-ul să poată continua cu updated_since.
     */
    public function soldPasses(array $organizerIds, ?Carbon $updatedSince, int $page, int $perPage): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $rows = $this->soldQuery($organizerIds)
            ->when($updatedSince, fn ($q) => $q->where('updated_at', '>=', $updatedSince))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->skip(($page - 1) * $perPage)
            ->take($perPage + 1)
            ->get();

        $hasMore = $rows->count() > $perPage;
        $rows = $rows->take($perPage);

        return [
            'sold_passes' => $this->soldPayloads($rows),
            'page'        => $page,
            'per_page'    => $perPage,
            'has_more'    => $hasMore,
        ];
    }

    /** Un abonament vândut, după cod. Lipsă sau al altcuiva arată la fel. */
    public function soldPass(array $organizerIds, string $code): ?array
    {
        $pass = $this->soldQuery($organizerIds)->where('code', strtoupper(trim($code)))->first();

        return $pass ? $this->soldPayloads(collect([$pass]))[0] : null;
    }

    protected function soldQuery(array $organizerIds)
    {
        return MarketplacePass::query()
            ->where('marketplace_client_id', $this->client->id)
            ->whereIn('pass_product_id', $this->productIds($organizerIds) ?: [0])
            // în plată nu e încă vândut; probele nu sunt vânzări
            ->whereIn('status', ['active', 'cancelled', 'expired'])
            ->whereNull('meta->test')
            ->with(['customer', 'order:id,order_number,customer_phone,paid_at,created_at']);
    }

    protected function soldPayloads(Collection $passes): array
    {
        $redemptions = MarketplacePassRedemption::whereIn('pass_id', $passes->pluck('id')->all() ?: [0])
            ->with(['event:id,title,event_date,start_time,is_postponed,postponed_date,postponed_start_time,is_cancelled', 'order:id,order_number'])
            ->orderBy('id')
            ->get();

        $checkedIn = $redemptions->isEmpty() ? collect() : \App\Models\Ticket::query()
            ->whereIn('order_id', $redemptions->pluck('order_id')->filter()->all() ?: [0])
            ->whereNotNull('checked_in_at')
            ->selectRaw('order_id, COUNT(*) as n')
            ->groupBy('order_id')
            ->pluck('n', 'order_id');

        $byPass = $redemptions->groupBy('pass_id');
        $today = now()->toDateString();

        return $passes->map(function (MarketplacePass $pass) use ($byPass, $checkedIn, $today) {
            $customer = $pass->customer;
            $expired = $pass->status === 'expired'
                || ($pass->status === 'active' && $pass->valid_until && $pass->valid_until->format('Y-m-d') < $today);

            return [
                'code'             => $pass->code,
                'id'               => $pass->id,
                'product_id'       => (int) $pass->pass_product_id,
                'variant_id'       => $pass->pass_variant_id ? (int) $pass->pass_variant_id : null,
                'name'             => $pass->name,
                'category'         => $pass->category,
                'status'           => $expired ? 'expired' : $pass->status,
                'order_number'     => $pass->order?->order_number,
                'purchased_at'     => ($pass->activated_at ?? $pass->order?->paid_at ?? $pass->created_at)?->toIso8601String(),
                'updated_at'       => $pass->updated_at?->toIso8601String(),
                'customer'         => [
                    'first_name' => $customer?->first_name,
                    'last_name'  => $customer?->last_name,
                    'email'      => $customer?->email,
                    'phone'      => $customer?->phone ?: $pass->order?->customer_phone,
                ],
                'entries_total'     => (int) $pass->entries_total,
                'entries_used'      => (int) $pass->entries_used,
                'entries_remaining' => $pass->entriesRemaining(),
                'amount_paid'       => (float) $pass->amount_paid,
                'amount_remaining'  => (float) $pass->amount_remaining,
                'currency'          => $pass->currency,
                'valid_until'       => $pass->valid_until?->format('Y-m-d'),
                'reservations'      => ($byPass[$pass->id] ?? collect())->map(fn (MarketplacePassRedemption $r) => $this->reservationPayload($r, (int) ($checkedIn[$r->order_id] ?? 0)))->values()->all(),
            ];
        })->values()->all();
    }

    protected function reservationPayload(MarketplacePassRedemption $r, int $checkedIn): array
    {
        $event = $r->event;
        $postponed = $event && $event->is_postponed && $event->postponed_date;
        $date = $postponed ? $event->postponed_date : $event?->event_date;
        $time = $postponed ? ($event->postponed_start_time ?? $event->start_time) : $event?->start_time;

        return [
            'id'           => $r->id,
            'event_id'     => (int) $r->event_id,
            'event_title'  => $event ? (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en')) : null,
            'date'         => $date?->format('Y-m-d'),
            'start_time'   => $time ? substr((string) $time, 0, 5) : null,
            'quantity'     => (int) $r->quantity,
            'value'        => (float) $r->value,
            'status'       => $r->cancelled_at ? 'cancelled' : 'active',
            'cancelled_at' => $r->cancelled_at?->toIso8601String(),
            'checked_in'   => $checkedIn,
            'order_number' => $r->order?->order_number,
            'created_at'   => $r->created_at?->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- intern

    protected function localTime($value): ?string
    {
        return $value ? Carbon::parse($value)->format('Y-m-d H:i') : null;
    }

    protected function fileUrl($path): ?string
    {
        if (!is_string($path) || trim($path) === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : Storage::disk('public')->url($path);
    }

    /** Același HTML curățat ca pagina publică. */
    protected function richText(?string $value): ?string
    {
        if ($value === null || trim(strip_tags($value)) === '') {
            return null;
        }
        if ($value === strip_tags($value)) {
            return nl2br(e($value));
        }

        return \Mews\Purifier\Facades\Purifier::clean($value, [
            'HTML.Allowed'           => 'p,br,b,strong,i,em,u,ul,ol,li,h3,h4,a[href|title]',
            'URI.AllowedSchemes'     => ['http' => true, 'https' => true, 'mailto' => true],
            'HTML.TargetBlank'       => true,
            'AutoFormat.RemoveEmpty' => true,
        ]);
    }
}
