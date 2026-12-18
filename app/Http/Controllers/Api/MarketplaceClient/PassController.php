<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Event;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\Order;
use App\Services\Passes\PassMode;
use App\Services\Passes\PassOrderEmail;
use App\Services\Passes\PassOrders;
use App\Services\Payments\ProcessingFeeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PassController extends BaseController
{
    /**
     * Abonamentele în vânzare. ?product={slug} întoarce și unul ascuns (vândut
     * doar prin link direct); ?event={slug} doar pe cele valabile la eveniment.
     * Cu vânzarea oprită lista e goală; în test cere ?test={cheie}.
     */
    public function index(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $slug = (string) $request->query('product', '');
        $organizer = (string) $request->query('organizer', '');
        $eventRef = (string) $request->query('event', '');
        $testKey = $request->query('test');
        $testKey = is_string($testKey) ? $testKey : null;
        $tester = PassMode::isTester($client, $testKey);
        $empty = ['passes' => [], 'test' => $tester];
        // Site-ul propriu al organizatorului vede doar abonamentele lui
        $siteOrganizers = $this->siteOrganizerIds($request);

        if (!PassMode::isOpenFor($client, $testKey)) {
            return $this->success($empty);
        }

        $event = null;
        if ($eventRef !== '') {
            $event = Event::where('marketplace_client_id', $client->id)
                ->where(ctype_digit($eventRef) ? 'id' : 'slug', $eventRef)
                ->first();
            if (!$event) {
                return $this->success($empty);
            }
        }

        // Testerul vede și ascunsele; publicul doar pe cele în vânzare
        $statuses = ($tester || $slug !== '') ? ['active', 'hidden'] : ['active'];

        $products = MarketplacePassProduct::where('marketplace_client_id', $client->id)
            ->whereIn('status', $statuses)
            ->when($slug !== '', fn ($q) => $q->where('slug', $slug))
            ->when($organizer !== '', fn ($q) => $q->where(function ($w) use ($organizer) {
                $w->whereHas('organizer', fn ($o) => $o->where('slug', $organizer));
                if (MarketplacePassProduct::hasExtraOrganizersTable()) {
                    $w->orWhereHas('extraOrganizers', fn ($o) => $o->where('slug', $organizer));
                }
            }))
            ->with(array_merge(['variants', 'organizer', 'events'], MarketplacePassProduct::hasExtraOrganizersTable() ? ['extraOrganizers'] : []))
            ->orderBy('sort_order')->orderBy('entries_paid')
            ->get()
            ->filter(fn (MarketplacePassProduct $p) => $p->isOnSale()
                && $p->variants->isNotEmpty()
                && PassMode::organizerAllowed($p->organizer?->status, $tester)
                && ($siteOrganizers === null || array_intersect($p->organizerIds(), $siteOrganizers))
                // pe pagina unui spectacol dinainte de „Valabil de la”, abonamentul apare doar ca invitație
                && (!$event || $p->acceptsEvent($event, null, true)))
            ->values();

        return $this->success([
            'passes' => $products->map(fn (MarketplacePassProduct $p) => $this->present($client, $p, $tester, $slug !== ''))->all(),
            'test'   => $tester,
            // pe pagina evenimentului: dacă spectacolul e înainte de deschiderea rezervărilor
            'event'  => $event ? ['date' => $event->event_date?->format('Y-m-d')] : null,
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $data = $request->validate([
            'variant_id'          => 'required|integer',
            'quantity'            => 'nullable|integer|min:1|max:10',
            'customer'            => 'required|array',
            'customer.email'      => ['required', 'email', 'max:255', 'regex:/^[\x21-\x7E]+@/'],
            'customer.first_name' => 'required|string|max:255',
            'customer.last_name'  => 'required|string|max:255',
            'customer.phone'      => 'nullable|string|max:50',
            'accept_terms'        => 'required|accepted',
            'ip_address'          => 'nullable|ip',
            'user_agent'          => 'nullable|string|max:500',
            'test_key'            => 'nullable|string|max:64',
            'simulate'            => 'nullable|boolean',
        ]);
        $quantity = (int) ($data['quantity'] ?? 1);

        if (!PassMode::isOpenFor($client, $data['test_key'] ?? null)) {
            return $this->error('Abonamentul nu mai este în vânzare.', 409);
        }
        $tester = PassMode::isTester($client, $data['test_key'] ?? null);
        // Plata simulată există doar în modul test, cu cheia lui
        $simulate = !empty($data['simulate']) && $tester;
        $siteOrganizers = $this->siteOrganizerIds($request);

        try {
            $order = DB::transaction(function () use ($request, $client, $data, $quantity, $simulate, $tester, $siteOrganizers) {
                $product = MarketplacePassProduct::where('marketplace_client_id', $client->id)
                    ->whereIn('status', ['active', 'hidden'])
                    ->whereHas('variants', fn ($q) => $q->where('id', $data['variant_id']))
                    ->lockForUpdate()
                    ->first();
                $organizer = $product
                    ? MarketplaceOrganizer::where('marketplace_client_id', $client->id)->find($product->marketplace_organizer_id)
                    : null;

                if (!$product || !$organizer || !PassMode::organizerAllowed($organizer->status, $tester) || !$product->isOnSale()) {
                    throw new \DomainException('Abonamentul nu mai este în vânzare.');
                }
                if ($siteOrganizers !== null && !array_intersect($product->organizerIds(), $siteOrganizers)) {
                    throw new \DomainException('Abonamentul nu mai este în vânzare.');
                }

                if ($product->max_sales) {
                    // Limita comună: blochează tot grupul, ca două abonamente din el să nu treacă peste
                    if ($product->sales_group) {
                        MarketplacePassProduct::whereIn('id', $product->salesGroupIds())->orderBy('id')->lockForUpdate()->get(['id']);
                    }
                    // Contează și comenzile încă în curs de plată
                    $taken = array_sum($product->passesTaken());
                    if ($taken + $quantity > $product->max_sales) {
                        throw new \DomainException('Nu mai sunt destule abonamente disponibile.');
                    }
                }

                $variant = $product->variants()->findOrFail($data['variant_id']);
                $quote = PassOrders::quoteFor($client, $organizer, (float) $variant->price, $quantity);

                $total = $quote['total'];
                $fee = app(ProcessingFeeCalculator::class)->compute($client, $organizer, 'stripe', (int) round($total * 100));
                if (($fee['pass_to_customer'] ?? false) && ($fee['fee_cents'] ?? 0) > 0) {
                    $total = round($total + $fee['fee_cents'] / 100, 2);
                }

                $customer = MarketplaceCustomer::firstOrCreate(
                    ['marketplace_client_id' => $client->id, 'email' => MarketplaceCustomer::normalizeEmail($data['customer']['email'])],
                    [
                        'first_name' => $data['customer']['first_name'],
                        'last_name'  => $data['customer']['last_name'],
                        'phone'      => $data['customer']['phone'] ?? null,
                        'status'     => 'active',
                    ]
                );

                $order = Order::create([
                    'marketplace_client_id'       => $client->id,
                    'marketplace_organizer_id'    => null,
                    'marketplace_customer_id'     => $customer->id,
                    'event_id'                    => null,
                    'order_number'                => ($simulate ? 'TEST-' : 'ABO-') . strtoupper(Str::random(8)),
                    'status'                      => $simulate ? 'completed' : 'pending',
                    'payment_status'              => $simulate ? 'test' : 'pending',
                    'paid_at'                     => $simulate ? now() : null,
                    'subtotal'                    => $simulate ? 0 : $quote['subtotal'],
                    'discount_amount'             => 0,
                    'commission_rate'             => $quote['commission_rate'],
                    'commission_amount'           => $simulate ? 0 : $quote['commission'],
                    'total'                       => $simulate ? 0 : $total,
                    'processing_fee_cents'        => $simulate ? 0 : (int) ($fee['fee_cents'] ?? 0),
                    'processing_fee_passed'       => (bool) ($fee['pass_to_customer'] ?? false),
                    'processing_fee_provider'     => $fee['provider'] ?? null,
                    'processing_fee_percent_rate' => $fee['percent_rate'] ?? null,
                    'processing_fee_fixed_cents'  => $fee['fixed_cents'] ?? null,
                    'currency'                    => $product->currency,
                    'source'                      => $simulate ? 'test_order' : PassOrders::SOURCE,
                    'customer_email'              => $customer->email,
                    'customer_name'               => trim($data['customer']['first_name'] . ' ' . $data['customer']['last_name']),
                    'customer_phone'              => $data['customer']['phone'] ?? null,
                    'expires_at'                  => $simulate ? null : now()->addMinutes(45),
                    'meta'                        => [
                        'order_type'              => PassOrders::ORDER_TYPE,
                        'payment_method'          => $simulate ? 'test' : 'card',
                        // fără notificări către echipă pentru probe
                        'pass_tester'             => $tester,
                        'pass_organizer_id'       => $organizer->id,
                        'pass_product_id'         => $product->id,
                        'pass_name'               => $product->name . ' · ' . $variant->category,
                        'commission_mode'         => $quote['commission_mode'],
                        'commission_added_on_top' => $quote['commission_on_top'],
                        'commission_vat_amount'   => $quote['commission_vat'],
                        'ip_address'              => $data['ip_address'] ?? $request->ip(),
                        'user_agent'              => $data['user_agent'] ?? $request->userAgent(),
                    ] + \App\Support\WhitelabelOrder::checkoutMeta($request),
                ]);

                $commissionEach = round($quote['commission'] / $quantity, 2);
                for ($i = 0; $i < $quantity; $i++) {
                    MarketplacePass::create([
                        'marketplace_client_id'    => $client->id,
                        'marketplace_organizer_id' => $organizer->id,
                        'pass_product_id'          => $product->id,
                        'pass_variant_id'          => $variant->id,
                        'marketplace_customer_id'  => $customer->id,
                        'order_id'                 => $order->id,
                        'name'                     => $product->name,
                        'category'                 => $variant->category,
                        'entries_total'            => $product->entriesTotal(),
                        'max_entries_per_event'    => $product->max_entries_per_event,
                        'amount_paid'              => $variant->price,
                        'amount_remaining'         => $variant->price,
                        'commission_amount'        => $commissionEach,
                        'currency'                 => $product->currency,
                        'valid_until'              => $product->validUntilFor(),
                        'status'                   => $simulate ? 'active' : 'pending',
                        'activated_at'             => $simulate ? now() : null,
                        // Regulile acceptate la cumpărare
                        'meta'                     => [
                            'entries_paid'   => $product->entries_paid,
                            'entries_bonus'  => $product->entries_bonus,
                            'terms'          => $product->terms,
                            'terms_accepted' => now()->toIso8601String(),
                        ] + ($simulate ? ['test' => true] : []),
                    ]);
                }

                return $order;
            });
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 409);
        } catch (\Throwable $e) {
            Log::channel('marketplace')->error('Pass checkout failed', ['client_id' => $client->id, 'error' => $e->getMessage()]);

            return $this->error('Comanda nu a putut fi înregistrată. Încearcă din nou.', 500);
        }

        if ($simulate) {
            try {
                app(PassOrderEmail::class)->send($order->fresh());
            } catch (\Throwable $e) {
                Log::channel('marketplace')->warning('Test pass e-mail failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
            \App\Services\Passes\PassGifts::issueForOrder($order);
        }

        return $this->success([
            'order' => [
                'id'           => $order->id,
                'order_number' => $order->order_number,
                'total'        => (float) $order->total,
                'currency'     => $order->currency,
                'key'          => PassOrders::accessKey($order->order_number),
                'paid'         => $simulate,
            ],
        ], 'Order created', 201);
    }

    /** Starea comenzii, pentru pagina de întoarcere de la plată. */
    public function order(Request $request, string $orderNumber): JsonResponse
    {
        $client = $this->requireClient($request);

        if (!hash_equals(PassOrders::accessKey($orderNumber), (string) $request->query('k', ''))) {
            return $this->error('Order not found', 404);
        }

        $order = Order::where('marketplace_client_id', $client->id)
            ->where('order_number', $orderNumber)
            ->whereIn('source', [PassOrders::SOURCE, 'test_order'])
            ->first();
        if (!$order || !PassOrders::isPassOrder($order)) {
            return $this->error('Order not found', 404);
        }
        $siteOrganizers = $this->siteOrganizerIds($request);
        if ($siteOrganizers !== null) {
            $product = MarketplacePassProduct::find($order->meta['pass_product_id'] ?? 0);
            if (!$product || !array_intersect($product->organizerIds(), $siteOrganizers)) {
                return $this->error('Order not found', 404);
            }
        }

        $paid = in_array($order->status, ['paid', 'confirmed', 'completed'], true);
        $product = $product ?? MarketplacePassProduct::with('organizer')->find($order->meta['pass_product_id'] ?? 0);

        return $this->success([
            'order_number' => $order->order_number,
            'status'       => $order->status,
            'paid'         => $paid,
            'total'        => (float) $order->total,
            'currency'     => $order->currency,
            'email'        => $order->customer_email,
            // prezentarea abonamentului cumpărat
            'product'      => $product ? [
                'slug'                  => $product->slug,
                'name'                  => $product->name,
                'organizer'             => $product->organizer?->name,
                'accent_color'          => $product->accent_color ?: null,
                'cover_url'             => $this->imageUrl($product->cover_image ?: $product->organizer?->cover_image),
                'logo_url'              => $this->imageUrl($product->logo_image ?: $product->organizer?->logo),
                'entries_paid'          => (int) $product->entries_paid,
                'entries_bonus'         => (int) $product->entries_bonus,
                'max_entries_per_event' => (int) $product->max_entries_per_event,
                'cancel_hours'          => (int) ($product->cancel_hours ?? 24),
                'reservations_open_at'  => $product->reservations_open_at ? \Carbon\Carbon::parse($product->reservations_open_at)->format('Y-m-d H:i') : null,
            ] : null,
            'passes'       => $paid
                ? MarketplacePass::where('order_id', $order->id)->get()->map(fn (MarketplacePass $p) => [
                    'code'        => $p->code,
                    'name'        => $p->name,
                    'category'    => $p->category,
                    'entries'     => $p->entries_total,
                    'valid_until' => $p->valid_until->format('Y-m-d'),
                ])->all()
                : [],
        ]);
    }

    /**
     * Cerere venită cu cheia whitelabel a unui organizator: organizatorul și
     * firmele asociate lui. Null pentru site-ul marketplace-ului.
     */
    protected function siteOrganizerIds(Request $request): ?array
    {
        $id = (int) $request->attributes->get('whitelabel_organizer_id');
        if (!$id) {
            return null;
        }

        return MarketplaceOrganizer::find($id)?->whitelabelOrganizerIds() ?? [$id];
    }

    protected function imageUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : \Illuminate\Support\Facades\Storage::disk('public')->url($path);
    }

    /**
     * Spectacolele incluse (primele), orașele și prețul obișnuit al unui bilet
     * din categoriile abonamentului, pentru comparația „economisești”.
     */
    protected function showcase(MarketplacePassProduct $product, bool $tester = false, bool $full = false): array
    {
        // In test mode unpublished events count too, so the demo looks like the real page.
        $key = 'pass-showcase:' . $product->id . ':' . $product->updated_at?->timestamp . ':' . implode('-', $product->organizerIds()) . ':' . $product->eligibility . ':' . md5($product->events->pluck('id')->sort()->implode(',')) . ($tester ? ':test' : '') . ($full ? ':full' : '');

        return \Illuminate\Support\Facades\Cache::remember($key, 600, function () use ($product, $tester, $full) {
            $query = $product->eligibility === 'selected'
                ? Event::whereIn('id', $product->events->pluck('id'))
                : Event::where('marketplace_client_id', $product->marketplace_client_id)
                    ->whereIn('marketplace_organizer_id', $product->organizerIds());

            $from = now()->toDateString();
            if ($product->validity_starts_on) {
                $from = max($from, $product->validity_starts_on->format('Y-m-d'));
            } elseif ($product->reservations_open_at) {
                $from = max($from, \Carbon\Carbon::parse($product->reservations_open_at)->toDateString());
            }

            $events = \App\Services\Passes\PassReservations::whereShowDateBetween($query, $from, $product->valid_until->toDateString())
                ->when(!$tester, fn ($q) => $q->where('is_published', true))
                ->where(fn ($q) => $q->where('is_cancelled', false)->orWhereNull('is_cancelled'))
                ->with(['venue', 'ticketTypes'])
                ->orderBy('event_date')
                ->limit(200)
                ->get()
                ->filter(fn (Event $e) => $product->acceptsEvent($e))
                ->values();

            $categories = $product->variants->pluck('category')->all();
            $prices = $events->flatMap(fn (Event $e) => $e->ticketTypes
                ->filter(fn ($t) => collect($categories)->contains(fn ($c) => \App\Services\Passes\PassReservations::matchesCategory($t, $c)))
                ->map(fn ($t) => (int) $t->price_cents)
                ->filter(fn ($c) => $c > 0));

            $venueName = function ($venue) {
                $name = $venue?->name;

                return is_array($name) ? ($name['ro'] ?? reset($name)) : $name;
            };

            return [
                'count'           => $events->count(),
                'cities'          => $events->map(fn ($e) => $e->venue?->city)->filter()->unique()->values()->all(),
                'reference_price' => $product->reference_ticket_price !== null
                    ? (float) $product->reference_ticket_price
                    : ($prices->isNotEmpty() ? round($prices->avg() / 100, 2) : null),
                // lista scurtă pe carduri, toată lista pe pagina abonamentului
                'shows'           => $events->take($full ? 200 : 8)->map(fn (Event $e) => [
                    'title' => (string) ($e->getTranslation('title', 'ro') ?: $e->getTranslation('title', 'en')),
                    'slug'  => is_array($e->slug) ? ($e->slug['ro'] ?? reset($e->slug)) : $e->slug,
                    'date'  => (\App\Services\Passes\PassReservations::isMoved($e) ? $e->postponed_date : $e->event_date)?->format('Y-m-d'),
                    'time'  => ($t = \App\Services\Passes\PassReservations::isMoved($e) ? ($e->postponed_start_time ?: $e->start_time) : $e->start_time) ? substr((string) $t, 0, 5) : null,
                    'venue' => $venueName($e->venue),
                    'city'  => $e->venue?->city,
                    'image' => $this->imageUrl($e->poster_url ?: $e->hero_image_url),
                ])->values()->all(),
            ];
        });
    }

    /** Abonamentele din același grup de vânzare, în vânzare acum, cu prețul de pornire. */
    protected function siblings($client, MarketplacePassProduct $product, bool $tester): array
    {
        if (!$product->sales_group) {
            return [];
        }

        return MarketplacePassProduct::where('marketplace_client_id', $product->marketplace_client_id)
            ->where('sales_group', $product->sales_group)
            ->whereIn('status', $tester ? ['active', 'hidden'] : ['active'])
            ->with(['variants', 'organizer'])
            ->orderBy('sort_order')->orderBy('entries_paid')
            ->get()
            ->filter(fn (MarketplacePassProduct $p) => $p->id === $product->id || ($p->isOnSale() && $p->variants->isNotEmpty()))
            ->map(function (MarketplacePassProduct $p) use ($client, $product) {
                $variant = $p->variants->sortBy('price')->first();

                return [
                    'slug'          => $p->slug,
                    'name'          => $p->name,
                    'audience'      => $p->audience,
                    'entries_total' => $p->entriesTotal(),
                    'price'         => $variant ? (float) $variant->price : null,
                    'total'         => $variant ? PassOrders::quoteFor($client, $p->organizer, (float) $variant->price, 1)['total'] : null,
                    'current'       => $p->id === $product->id,
                ];
            })
            ->values()->all();
    }

    /** Formatare de text și linkuri; textul simplu (abonamentele vechi) își păstrează rândurile. */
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

    protected function present($client, MarketplacePassProduct $product, bool $tester = false, bool $full = false): array
    {
        $title = fn ($event) => (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en'));

        return [
            'slug'                  => $product->slug,
            'name'                  => $product->name,
            'description'           => $product->description,
            'terms'                 => $product->terms,
            // HTML curățat; textul vechi, fără etichete, păstrează rândurile
            'description_html'      => $this->richText($product->description),
            'terms_html'            => $this->richText($product->terms),
            'entries_paid'          => $product->entries_paid,
            'entries_bonus'         => $product->entries_bonus,
            'entries_total'         => $product->entriesTotal(),
            'max_entries_per_event' => $product->max_entries_per_event,
            'cancel_hours'          => (int) ($product->cancel_hours ?? 24),
            'valid_until'           => $product->valid_until->format('Y-m-d'),
            // luni de la cumpărare, cel târziu valid_until; null = data fixă
            'validity_months'       => $product->validity_months ?: null,
            'validity_starts_on'    => $product->validity_starts_on?->format('Y-m-d'),
            'currency'              => $product->currency,
            'organizer'             => [
                'name' => $product->organizer->name,
                'slug' => $product->organizer->slug,
            ],
            // prezentarea: ce lipsește se ia de la organizator
            'kind'                  => $product->kind,
            'kind_label'            => MarketplacePassProduct::KINDS[$product->kind] ?? null,
            'tagline'               => $product->tagline,
            'audience'              => $product->audience,
            'highlights'            => array_values(array_filter((array) $product->highlights)),
            'gift_text'             => $product->gift_text,
            // biletele cadou emise la cumpărare
            'gift'                  => $product->hasGift() && $product->giftEvent ? [
                'tickets' => (int) $product->gift_tickets,
                'event'   => $title($product->giftEvent),
                'date'    => $product->giftEvent->event_date?->format('Y-m-d'),
            ] : null,
            // reguli de rezervare
            'reservations_open_at'  => $product->reservations_open_at ? \Carbon\Carbon::parse($product->reservations_open_at)->format('Y-m-d H:i') : null,
            'booking_window_days'   => $product->booking_window_days ?: null,
            'accent_color'          => $product->accent_color ?: null,
            'cover_url'             => $this->imageUrl($product->cover_image ?: $product->organizer->cover_image),
            'logo_url'              => $this->imageUrl($product->logo_image ?: $product->organizer->logo),
            'showcase'              => $this->showcase($product, $tester, $full),
            // celelalte variante cu limită comună (ex. 2, 3 sau 4 persoane), pentru alegere pe pagină
            'siblings'              => $full ? $this->siblings($client, $product, $tester) : [],
            'excluded_titles'       => array_values((array) ($product->excluded_titles ?? [])),
            'events'                => $product->eligibility === 'selected'
                ? $product->events->map($title)->filter()->unique()->values()->all()
                : null,
            // ca pagina să arate taxa ticketing pe comision și TVA, calculat ca la checkout
            'fee'                   => (function () use ($client, $product) {
                $q = PassOrders::quoteFor($client, $product->organizer, 100, 1);

                return [
                    'rate'   => (float) $q['commission_rate'],
                    'vat'    => (float) $client->vatRate(),
                    'on_top' => $q['commission_mode'] === 'added_on_top',
                ];
            })(),
            // total = cât plătește cumpărătorul pentru un abonament
            'variants'              => $product->variants->map(fn ($v) => [
                'id'       => $v->id,
                'category' => $v->category,
                'price'    => (float) $v->price,
                'total'    => PassOrders::quoteFor($client, $product->organizer, (float) $v->price, 1)['total'],
            ])->all(),
        ];
    }
}
