<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceGiftCard;
use App\Models\Order;
use App\Services\GiftCards\GiftCardEmail;
use App\Services\GiftCards\GiftCardOrders;
use App\Services\Passes\PassMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cumpărarea cardurilor cadou: comandă proprie, plată prin procesator,
 * activare doar din confirmarea plății (GiftCardOrderObserver).
 */
class GiftCardShopController extends BaseController
{
    public const DESIGNS = ['red', 'dark', 'purple', 'gold', 'green', 'pink'];

    /** Designul cardului vine din sumă: Bilet, Scenă, Concert, Premieră, Gală. */
    public const TIERS = ['bilet' => 25, 'scena' => 100, 'concert' => 250, 'premiera' => 500, 'gala' => 1000];

    public static function tierFor(float $amount): string
    {
        $tier = 'bilet';
        foreach (self::TIERS as $slug => $from) {
            if ($amount >= $from) {
                $tier = $slug;
            }
        }

        return $tier;
    }

    public function options(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $key = $request->query('test');
        $key = is_string($key) ? $key : null;

        return $this->success([
            'open'            => PassMode::isOpenFor($client, $key, GiftCardOrders::SETTING),
            'test'            => PassMode::isTester($client, $key, GiftCardOrders::SETTING),
            'presets'         => GiftCardOrders::PRESETS,
            'min'             => GiftCardOrders::MIN_AMOUNT,
            'max'             => GiftCardOrders::MAX_AMOUNT,
            'validity_months' => GiftCardOrders::VALIDITY_MONTHS,
            'designs'         => self::DESIGNS,
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $data = $request->validate([
            'amount'              => 'required|numeric|min:' . GiftCardOrders::MIN_AMOUNT . '|max:' . GiftCardOrders::MAX_AMOUNT,
            // vechiul câmp de culoare se mai acceptă, dar designul îl dă suma
            'design'              => 'nullable|string|max:20',
            'recipient_name'      => 'nullable|string|max:120',
            'recipient_email'     => ['required', 'email', 'max:255', 'regex:/^[\x21-\x7E]+@/'],
            'message'             => 'nullable|string|max:200',
            'from_name'           => 'nullable|string|max:120',
            'send_at'             => 'nullable|date',
            'customer'            => 'required|array',
            'customer.email'      => ['required', 'email', 'max:255', 'regex:/^[\x21-\x7E]+@/'],
            'customer.first_name' => 'required|string|max:255',
            'customer.last_name'  => 'required|string|max:255',
            'customer.phone'      => 'nullable|string|max:50',
            'payment_method'      => 'nullable|string|in:card,card_cultural',
            'invoice_company'     => 'nullable|array',
            'invoice_company.cui' => 'nullable|string|max:20',
            'accept_terms'        => 'required|accepted',
            'ip_address'          => 'nullable|ip',
            'user_agent'          => 'nullable|string|max:500',
            'test_key'            => 'nullable|string|max:64',
            'simulate'            => 'nullable|boolean',
        ]);

        $key = $data['test_key'] ?? null;
        if (!PassMode::isOpenFor($client, $key, GiftCardOrders::SETTING)) {
            return $this->error('Cardurile cadou nu sunt încă în vânzare.', 409);
        }
        $tester = PassMode::isTester($client, $key, GiftCardOrders::SETTING);
        $simulate = !empty($data['simulate']) && $tester;

        $amount = round((float) $data['amount'], 2);
        $sendAt = null;
        if (!empty($data['send_at'])) {
            $sendAt = Carbon::parse($data['send_at'], 'Europe/Bucharest')->utc();
            if ($sendAt->isPast()) {
                $sendAt = null;
            } elseif ($sendAt->gt(now()->addYear())) {
                return $this->error('Data trimiterii poate fi cel mult peste un an.', 422);
            }
        }

        $company = null;
        if (!empty($data['invoice_company']['cui'])) {
            try {
                $company = app(\App\Services\Invoicing\CompanyInvoiceService::class)->lookupCompany((string) $data['invoice_company']['cui']);
            } catch (\InvalidArgumentException $e) {
                return $this->error($e->getMessage(), 422);
            } catch (\Throwable $e) {
                // ANAF picat: păstrăm CUI-ul, firma se verifică la emitere
                $company = ['cui' => preg_replace('/^RO/i', '', preg_replace('/\s+/', '', (string) $data['invoice_company']['cui'])), 'verified_at' => null];
            }
        }

        try {
            $order = DB::transaction(function () use ($request, $client, $data, $amount, $sendAt, $simulate, $tester, $company) {
                $customer = MarketplaceCustomer::firstOrCreate(
                    ['marketplace_client_id' => $client->id, 'email' => $data['customer']['email']],
                    [
                        'first_name' => $data['customer']['first_name'],
                        'last_name'  => $data['customer']['last_name'],
                        'phone'      => $data['customer']['phone'] ?? null,
                        'status'     => 'active',
                    ]
                );
                $buyerName = trim($data['customer']['first_name'] . ' ' . $data['customer']['last_name']);

                $order = Order::create([
                    'marketplace_client_id'    => $client->id,
                    'marketplace_organizer_id' => null,
                    'marketplace_customer_id'  => $customer->id,
                    'event_id'                 => null,
                    'order_number'             => ($simulate ? 'TEST-' : 'CAD-') . strtoupper(Str::random(8)),
                    'status'                   => $simulate ? 'completed' : 'pending',
                    'payment_status'           => $simulate ? 'test' : 'pending',
                    'paid_at'                  => $simulate ? now() : null,
                    'subtotal'                 => $simulate ? 0 : $amount,
                    'discount_amount'          => 0,
                    'commission_rate'          => 0,
                    'commission_amount'        => 0,
                    'total'                    => $simulate ? 0 : $amount,
                    'currency'                 => 'RON',
                    'source'                   => $simulate ? 'test_order' : GiftCardOrders::SOURCE,
                    'customer_email'           => $customer->email,
                    'customer_name'            => $buyerName,
                    'customer_phone'           => $data['customer']['phone'] ?? null,
                    'expires_at'               => $simulate ? null : now()->addMinutes(45),
                    'meta'                     => array_filter([
                        'order_type'          => GiftCardOrders::ORDER_TYPE,
                        'payment_method'      => $simulate ? 'test' : ($data['payment_method'] ?? 'card'),
                        'gift_card_amount_value' => $amount,
                        'gift_card_tester'    => $tester,
                        // Factură pe firmă: o emite marketplace-ul la plată, prin
                        // același flux ca la bilete (CompanyInvoiceService)
                        'gift_card_invoice'   => $company,
                        'company_billing'     => $simulate ? null : $company,
                        'invoice_requested'   => ($company && !$simulate) ? true : null,
                        'invoice_requested_via' => ($company && !$simulate) ? 'gift_card_checkout' : null,
                        'invoice_requested_at'  => ($company && !$simulate) ? now()->toIso8601String() : null,
                        'ip_address'          => $data['ip_address'] ?? $request->ip(),
                        'user_agent'          => $data['user_agent'] ?? $request->userAgent(),
                    ], fn ($v) => $v !== null),
                ]);

                MarketplaceGiftCard::create([
                    'marketplace_client_id' => $client->id,
                    'initial_amount'        => $amount,
                    'balance'               => $amount,
                    'currency'              => 'RON',
                    'purchaser_id'          => $customer->id,
                    'purchaser_email'       => $customer->email,
                    'purchaser_name'        => trim((string) ($data['from_name'] ?? '')) ?: $buyerName,
                    'purchase_order_id'     => $order->id,
                    'recipient_email'       => strtolower(trim($data['recipient_email'])),
                    'recipient_name'        => $data['recipient_name'] ?? null,
                    'personal_message'      => $data['message'] ?? null,
                    'delivery_method'       => MarketplaceGiftCard::DELIVERY_EMAIL,
                    'scheduled_delivery_at' => $sendAt,
                    'status'                => MarketplaceGiftCard::STATUS_PENDING,
                    // 12 luni de la cumpărare
                    'expires_at'            => now()->addMonths(GiftCardOrders::VALIDITY_MONTHS),
                    'design_template'       => self::tierFor($amount),
                    'metadata'              => array_filter([
                        'test'           => $simulate ?: null,
                        'terms_accepted' => now()->toIso8601String(),
                    ]),
                ]);

                return $order;
            });
        } catch (\Throwable $e) {
            Log::channel('marketplace')->error('Gift card checkout failed', ['client_id' => $client->id, 'error' => $e->getMessage()]);

            return $this->error('Comanda nu a putut fi înregistrată. Încearcă din nou.', 500);
        }

        // Plata simulată (doar în modul test): activare și emailuri pe loc
        if ($simulate) {
            try {
                GiftCardOrders::activate($order);
                app(GiftCardEmail::class)->confirmation($order->fresh());
            } catch (\Throwable $e) {
                Log::channel('marketplace')->warning('Test gift card activation failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $this->success([
            'order' => [
                'id'           => $order->id,
                'order_number' => $order->order_number,
                'total'        => (float) $order->total,
                'currency'     => $order->currency,
                'key'          => GiftCardOrders::accessKey($order->order_number),
                'paid'         => $simulate,
            ],
        ], 'Order created', 201);
    }

    /** Starea comenzii, pentru pagina de întoarcere de la plată (fără cod și PIN). */
    /**
     * Ce încape în suma cardului: câte bilete pe categorii, la prețul obișnuit
     * de acum, și evenimente viitoare care costă cel mult suma.
     */
    public function ideas(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $amount = (float) $request->query('amount', 0);
        $amount = max(GiftCardOrders::MIN_AMOUNT, min(GiftCardOrders::MAX_AMOUNT, $amount));

        $pool = collect(\Illuminate\Support\Facades\Cache::remember('gc_ideas_pool_' . $client->id, 1800,
            fn () => app(MarketplaceEventsController::class)->giftCardPool($client)));

        $median = function ($prices) {
            $sorted = collect($prices)->sort()->values();

            return $sorted->isEmpty() ? null : (float) $sorted[intdiv($sorted->count(), 2)];
        };

        // doar categoriile cu destule evenimente, ca prețul obișnuit să însemne ceva
        $categories = $pool->filter(fn ($e) => !empty($e['category']['slug']))
            ->groupBy(fn ($e) => $e['category']['slug'])
            ->filter(fn ($g) => $g->count() >= 3)
            ->map(function ($g, $slug) use ($amount, $median) {
                $typical = $median($g->pluck('price'));

                return [
                    'slug' => $slug,
                    'name' => $g->first()['category']['name'],
                    'events' => $g->count(),
                    'typical_price' => round($typical, 2),
                    'count' => (int) floor($amount / $typical),
                ];
            })
            ->filter(fn ($c) => $c['count'] >= 1)
            ->sortByDesc('events')
            ->values();

        $typicalAll = $median($pool->pluck('price'));

        // propuneri: cel mult suma, pe rând din fiecare categorie, cele mai apropiate întâi
        $fits = $pool->filter(fn ($e) => $e['price'] <= $amount + 0.001);
        $byCategory = $fits->groupBy(fn ($e) => $e['category']['slug'] ?? '-')->map->values();
        $suggestions = [];
        for ($i = 0; count($suggestions) < 8 && $byCategory->contains(fn ($g) => isset($g[$i])); $i++) {
            foreach ($byCategory as $g) {
                if (isset($g[$i]) && count($suggestions) < 8) {
                    $e = $g[$i];
                    $e['tickets'] = (int) min(10, floor($amount / $e['price']));
                    $suggestions[] = $e;
                }
            }
        }
        usort($suggestions, fn ($a, $b) => strcmp($a['starts_at'], $b['starts_at']));

        return $this->success([
            'amount' => $amount,
            'tier' => self::tierFor($amount),
            'categories' => $categories,
            'any' => $typicalAll ? [
                'typical_price' => round($typicalAll, 2),
                'count' => (int) floor($amount / $typicalAll),
                'events' => $pool->count(),
            ] : null,
            'fitting_events' => $fits->count(),
            'suggestions' => $suggestions,
        ]);
    }

    public function order(Request $request, string $orderNumber): JsonResponse
    {
        $client = $this->requireClient($request);

        if (!hash_equals(GiftCardOrders::accessKey($orderNumber), (string) $request->query('k', ''))) {
            return $this->error('Order not found', 404);
        }

        $order = Order::where('marketplace_client_id', $client->id)
            ->where('order_number', $orderNumber)
            ->whereIn('source', [GiftCardOrders::SOURCE, 'test_order'])
            ->first();
        if (!$order || !GiftCardOrders::isGiftCardOrder($order)) {
            return $this->error('Order not found', 404);
        }

        $paid = in_array($order->status, ['paid', 'confirmed', 'completed'], true);

        return $this->success([
            'order_number' => $order->order_number,
            'status'       => $order->status,
            'paid'         => $paid,
            'cards'        => MarketplaceGiftCard::where('purchase_order_id', $order->id)->get()->map(fn ($c) => [
                'amount'         => (float) $c->initial_amount,
                'recipient_name' => $c->recipient_name,
                'recipient'      => $c->recipient_email,
                'send_at'        => $c->scheduled_delivery_at?->toIso8601String(),
                'expires_at'     => $c->expires_at->format('Y-m-d'),
            ])->all(),
        ]);
    }
}
