<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\Order;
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
     * Abonamentele în vânzare. Cu ?product={slug} întoarce și unul ascuns
     * (vândut doar prin link direct).
     */
    public function index(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $slug = (string) $request->query('product', '');
        $organizer = (string) $request->query('organizer', '');

        $products = MarketplacePassProduct::where('marketplace_client_id', $client->id)
            ->when(
                $slug !== '',
                fn ($q) => $q->where('slug', $slug)->whereIn('status', ['active', 'hidden']),
                fn ($q) => $q->where('status', 'active')
            )
            ->when($organizer !== '', fn ($q) => $q->whereHas('organizer', fn ($o) => $o->where('slug', $organizer)))
            ->with(['variants', 'organizer', 'events'])
            ->orderBy('entries_paid')
            ->get()
            ->filter(fn (MarketplacePassProduct $p) => $p->isOnSale()
                && $p->variants->isNotEmpty()
                && $p->organizer?->status === 'active')
            ->values();

        return $this->success([
            'passes' => $products->map(fn (MarketplacePassProduct $p) => $this->present($client, $p))->all(),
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
        ]);
        $quantity = (int) ($data['quantity'] ?? 1);

        try {
            $order = DB::transaction(function () use ($request, $client, $data, $quantity) {
                $product = MarketplacePassProduct::where('marketplace_client_id', $client->id)
                    ->whereIn('status', ['active', 'hidden'])
                    ->whereHas('variants', fn ($q) => $q->where('id', $data['variant_id']))
                    ->lockForUpdate()
                    ->first();
                $organizer = $product
                    ? MarketplaceOrganizer::where('marketplace_client_id', $client->id)->find($product->marketplace_organizer_id)
                    : null;

                if (!$product || !$organizer || $organizer->status !== 'active' || !$product->isOnSale()) {
                    throw new \DomainException('Abonamentul nu mai este în vânzare.');
                }

                if ($product->max_sales) {
                    // Contează și comenzile încă în curs de plată
                    $taken = MarketplacePass::where('pass_product_id', $product->id)
                        ->whereIn('status', ['pending', 'active'])->count();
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
                    ['marketplace_client_id' => $client->id, 'email' => $data['customer']['email']],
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
                    'order_number'                => 'ABO-' . strtoupper(Str::random(8)),
                    'status'                      => 'pending',
                    'payment_status'              => 'pending',
                    'subtotal'                    => $quote['subtotal'],
                    'discount_amount'             => 0,
                    'commission_rate'             => $quote['commission_rate'],
                    'commission_amount'           => $quote['commission'],
                    'total'                       => $total,
                    'processing_fee_cents'        => (int) ($fee['fee_cents'] ?? 0),
                    'processing_fee_passed'       => (bool) ($fee['pass_to_customer'] ?? false),
                    'processing_fee_provider'     => $fee['provider'] ?? null,
                    'processing_fee_percent_rate' => $fee['percent_rate'] ?? null,
                    'processing_fee_fixed_cents'  => $fee['fixed_cents'] ?? null,
                    'currency'                    => $product->currency,
                    'source'                      => PassOrders::SOURCE,
                    'customer_email'              => $customer->email,
                    'customer_name'               => trim($data['customer']['first_name'] . ' ' . $data['customer']['last_name']),
                    'customer_phone'              => $data['customer']['phone'] ?? null,
                    'expires_at'                  => now()->addMinutes(45),
                    'meta'                        => [
                        'order_type'              => PassOrders::ORDER_TYPE,
                        'payment_method'          => 'card',
                        'pass_organizer_id'       => $organizer->id,
                        'pass_product_id'         => $product->id,
                        'pass_name'               => $product->name . ' · ' . $variant->category,
                        'commission_mode'         => $quote['commission_mode'],
                        'commission_added_on_top' => $quote['commission_on_top'],
                        'commission_vat_amount'   => $quote['commission_vat'],
                        'ip_address'              => $data['ip_address'] ?? $request->ip(),
                        'user_agent'              => $data['user_agent'] ?? $request->userAgent(),
                    ],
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
                        'valid_until'              => $product->valid_until,
                        'status'                   => 'pending',
                        // Regulile acceptate la cumpărare
                        'meta'                     => [
                            'entries_paid'   => $product->entries_paid,
                            'entries_bonus'  => $product->entries_bonus,
                            'terms'          => $product->terms,
                            'terms_accepted' => now()->toIso8601String(),
                        ],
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

        return $this->success([
            'order' => [
                'id'           => $order->id,
                'order_number' => $order->order_number,
                'total'        => (float) $order->total,
                'currency'     => $order->currency,
                'key'          => PassOrders::accessKey($order->order_number),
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
            ->where('source', PassOrders::SOURCE)
            ->first();
        if (!$order) {
            return $this->error('Order not found', 404);
        }

        $paid = in_array($order->status, ['paid', 'confirmed', 'completed'], true);

        return $this->success([
            'order_number' => $order->order_number,
            'status'       => $order->status,
            'paid'         => $paid,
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

    protected function present($client, MarketplacePassProduct $product): array
    {
        $title = fn ($event) => (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en'));

        return [
            'slug'                  => $product->slug,
            'name'                  => $product->name,
            'description'           => $product->description,
            'terms'                 => $product->terms,
            'entries_paid'          => $product->entries_paid,
            'entries_bonus'         => $product->entries_bonus,
            'entries_total'         => $product->entriesTotal(),
            'max_entries_per_event' => $product->max_entries_per_event,
            'valid_until'           => $product->valid_until->format('Y-m-d'),
            'currency'              => $product->currency,
            'organizer'             => [
                'name' => $product->organizer->name,
                'slug' => $product->organizer->slug,
            ],
            'events'                => $product->eligibility === 'selected'
                ? $product->events->map($title)->filter()->unique()->values()->all()
                : null,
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
