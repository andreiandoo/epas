<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Order;
use App\Models\MarketplaceTransaction;
use App\Models\Tenant;
use App\Models\Gamification\ExperienceAction;
use App\Services\PaymentProcessors\PaymentProcessorFactory;
use App\Services\Gamification\ExperienceService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends BaseController
{
    /**
     * Whitelabel orders are created by the organizer's site through its own server,
     * so the order may lack the buyer's IP / browser. The buyer is on the payment
     * page now (the marketplace forwards X-Visitor-IP / X-Visitor-UA), and the
     * return URL is the whitelabel thank-you page the server-side Purchase reports.
     */
    protected function withWhitelabelPaymentSignals(array $meta, Request $request): array
    {
        $returnUrl = \App\Support\WhitelabelOrder::cleanUrl($request->input('return_url'));
        if ($returnUrl) {
            $meta['return_url'] = $returnUrl;
        }

        $ip = trim((string) $request->header('X-Visitor-IP', ''));
        if (empty($meta['client_ip'])
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $meta['client_ip'] = $ip;
        }

        $ua = trim((string) $request->header('X-Visitor-UA', ''));
        if (empty($meta['client_user_agent']) && $ua !== '') {
            $meta['client_user_agent'] = mb_substr($ua, 0, 500);
        }

        return $meta;
    }

    /**
     * Initialize payment for a marketplace order
     */
    public function initiate(Request $request, int $orderId): JsonResponse
    {
        $client = $this->requireClient($request);

        $order = Order::with('event.tenant')
            ->where('id', $orderId)
            ->where('marketplace_client_id', $client->id)
            ->first();

        if (!$order) {
            return $this->error('Order not found', 404);
        }

        if ($order->status !== 'pending') {
            return $this->error('Order is not in pending status', 400);
        }

        if ($order->expires_at && $order->expires_at->isPast()) {
            return $this->error('Order has expired', 400);
        }

        // For marketplace orders, use the marketplace client's payment config
        // The marketplace client processes payments for tenant events they sell
        $defaultPaymentMethod = $client->getDefaultPaymentMethod();

        if (!$defaultPaymentMethod) {
            return $this->error('No payment method configured for this marketplace', 400);
        }

        $paymentConfig = $client->getPaymentMethodSettings($defaultPaymentMethod->slug);

        if (!$paymentConfig) {
            return $this->error('Payment configuration not found', 400);
        }

        // Determine processor type from microservice slug
        $processorType = match ($defaultPaymentMethod->slug) {
            'netopia', 'netopia-payments', 'payment-netopia' => 'netopia',
            'stripe', 'stripe-payments', 'payment-stripe' => 'stripe',
            'euplatesc', 'payment-euplatesc' => 'euplatesc',
            'payu', 'payment-payu' => 'payu',
            default => $defaultPaymentMethod->slug,
        };

        // Log payment config for debugging (mask sensitive values)
        Log::channel('marketplace')->info('Payment config loaded', [
            'order_id' => $order->id,
            'client_id' => $client->id,
            'microservice_slug' => $defaultPaymentMethod->slug,
            'processor_type' => $processorType,
            'config_keys' => array_keys($paymentConfig),
            'has_signature' => !empty($paymentConfig['netopia_signature'] ?? $paymentConfig['signature'] ?? null),
            'has_public_key' => !empty($paymentConfig['netopia_public_key'] ?? $paymentConfig['public_key'] ?? null),
            'has_api_key' => !empty($paymentConfig['netopia_api_key'] ?? $paymentConfig['private_key'] ?? null),
            'mode' => $paymentConfig['mode'] ?? 'not set',
        ]);

        try {
            $processor = PaymentProcessorFactory::makeFromArray($processorType, $paymentConfig);

            // Get event title for description (title is a translatable JSON field)
            $event = $order->event;
            $eventTitle = 'Event';
            if ($event) {
                $title = $event->getTranslation('title', 'ro');
                if (is_string($title) && $title !== '') {
                    $eventTitle = $title;
                } elseif (is_array($title)) {
                    $eventTitle = $title['ro'] ?? $title['en'] ?? reset($title) ?: 'Event';
                }
            }

            $paymentData = $processor->createPayment([
                'order_id' => $order->id,
                // initiateByLink sets a per-attempt id after a declined payment
                // (request attribute, not client input); everyone else sends
                // the order number.
                'order_number' => $request->attributes->get('processor_order_id') ?: $order->order_number,
                'amount' => $order->total,
                'currency' => $order->currency,
                'customer_email' => $order->customer_email,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'description' => \App\Services\Passes\PassOrders::isPassOrder($order)
                    ? 'Abonament ' . ($order->meta['pass_name'] ?? '')
                    : (\App\Services\GiftCards\GiftCardOrders::isGiftCardOrder($order)
                        ? 'Card cadou ' . $client->name
                        : "Bilete pentru {$eventTitle}"),
                'success_url' => $request->input('return_url', $client->domain . '/order-complete'),
                'return_url' => $request->input('return_url', $client->domain . '/order-complete'),
                'cancel_url' => $request->input('cancel_url', $client->domain . '/order-cancelled'),
                'callback_url' => route('api.marketplace-client.payment.callback', [
                    'client' => $client->slug,
                ]),
                'metadata' => [
                    'marketplace_client_id' => $client->id,
                    'marketplace_client_name' => $client->name,
                    'source' => 'marketplace',
                ],
            ]);

            // Update order with payment reference + timestamp the moment the
            // customer was handed off to the processor. The timestamp lands
            // in meta.payment_initiated_at so the order timeline can show
            // "Trimis la procesatorul de plată" — and so operators can
            // tell at a glance whether a stuck pending order ever made it
            // past the checkout button (vs sitting idle in the cart).
            $existingMeta = is_array($order->meta) ? $order->meta : [];
            $existingMeta['payment_initiated_at'] = now()->toIso8601String();
            $existingMeta['payment_initiated_processor'] = $processorType;
            if (\App\Support\WhitelabelOrder::is($order)) {
                $existingMeta = $this->withWhitelabelPaymentSignals($existingMeta, $request);
            }
            $order->update([
                'payment_reference' => $paymentData['reference'] ?? $paymentData['payment_id'] ?? null,
                'payment_processor' => $processorType,
                'meta' => $existingMeta,
            ]);

            // Customer is now being handed off to the payment processor. The order, its stock and
            // its seats stay reserved for the whole payment window (config payments.payment_window_minutes)
            // so a payment cannot land on an order that already expired. Before it was 45 minutes
            // and only for seated orders: 416 payments arrived after the order had expired.
            // Only once we hand off, never for orders that were created but never sent to payment.
            $paymentInProgressWindow = now()->addMinutes(max(15, (int) config('payments.payment_window_minutes', 120)));
            if (!$order->expires_at || $order->expires_at->lt($paymentInProgressWindow)) {
                $order->update(['expires_at' => $paymentInProgressWindow]);
            }
            $seatedItems = is_array($order->meta) ? ($order->meta['seated_items'] ?? []) : [];
            if (!empty($seatedItems)) {
                $extendedSeatCount = 0;
                foreach ($seatedItems as $seatedItem) {
                    if (empty($seatedItem['event_seating_id']) || empty($seatedItem['seat_uids'])) {
                        continue;
                    }
                    $extendedSeatCount += \App\Models\Seating\SeatHold::query()
                        ->where('event_seating_id', $seatedItem['event_seating_id'])
                        ->whereIn('seat_uid', $seatedItem['seat_uids'])
                        ->update(['expires_at' => $paymentInProgressWindow]);
                }
                Log::channel('marketplace')->info('Payment initiate: extended seat holds for payment-in-progress window', [
                    'order_id' => $order->id,
                    'extended_until' => $paymentInProgressWindow->toIso8601String(),
                    'extended_seat_count' => $extendedSeatCount,
                ]);
            }

            Log::channel('marketplace')->info('Payment initiated for marketplace order', [
                'order_id' => $order->id,
                'client_id' => $client->id,
                'processor' => $processorType,
            ]);

            $response = [
                'payment_url' => $paymentData['redirect_url'] ?? $paymentData['payment_url'],
                'payment_reference' => $paymentData['reference'] ?? $paymentData['payment_id'] ?? null,
                'processor' => $processorType,
            ];

            // For processors that require POST form submission (like Netopia)
            if (($paymentData['method'] ?? 'GET') === 'POST' && !empty($paymentData['form_data'])) {
                $response['method'] = 'POST';
                $response['form_data'] = $paymentData['form_data'];
            }

            return $this->success($response, 'Payment initiated');

        } catch (\Exception $e) {
            Log::channel('marketplace')->error('Failed to initiate payment', [
                'order_id' => $order->id,
                'client_id' => $client->id,
                'processor' => $processorType,
                'error' => $e->getMessage(),
                'config_keys_present' => array_keys($paymentConfig),
            ]);

            return $this->error('Failed to initiate payment: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /marketplace-client/orders/pay-by-link
     *
     * Linkul de plată trimis pe email din POS-ul leisure („Via email"):
     * /plata/{order_number}?t={token}. Clientul nu are cont, deci comanda se
     * identifică prin număr + tokenul din meta, nu prin id.
     *
     * Răspunde mereu 200 cu `state` (invalid / paid / expired / failed /
     * declined / pending / ready / error) + `locale`, ca pagina să poată afișa
     * mesajul în limba comenzii. Cu `initiate = false` doar raportează starea
     * (întoarcerea de la procesator) — nu pornește o plată nouă.
     *
     * O plată refuzată nu închide comanda (vezi callback): clientul poate
     * relua plata din același link până la expirarea lui.
     */
    public function initiateByLink(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'order_number' => 'required|string|max:64',
            'token' => 'required|string|max:128',
            'initiate' => 'nullable|boolean',
        ]);

        $order = Order::where('order_number', $validated['order_number'])
            ->where('marketplace_client_id', $client->id)
            ->first();

        $token = $order ? ($order->meta[\App\Services\Leisure\LeisurePosEmail::TOKEN_META_KEY] ?? null) : null;
        if (!$order || !is_string($token) || $token === '' || !hash_equals($token, $validated['token'])) {
            return $this->success(['state' => 'invalid', 'locale' => 'ro']);
        }

        $base = [
            'locale' => \App\Services\Leisure\LeisurePosEmail::locale($order),
            'order_number' => $order->order_number,
        ];

        if ($order->payment_status === 'paid' || in_array($order->status, ['paid', 'completed', 'confirmed'], true)) {
            return $this->success($base + ['state' => 'paid']);
        }
        if ($order->status === 'failed') {
            return $this->success($base + ['state' => 'failed']);
        }
        if ($order->status !== 'pending' || ($order->expires_at && $order->expires_at->isPast())) {
            return $this->success($base + ['state' => 'expired']);
        }
        if (!$request->boolean('initiate', true)) {
            // payment_error e golit la fiecare încercare nouă, deci dacă e setat
            // aici, ultima încercare a fost refuzată.
            return $this->success($base + ['state' => !empty($order->payment_error) ? 'declined' : 'pending']);
        }

        // Clientul pleacă acum la procesator: comanda nu trebuie să expire cât
        // timp el completează datele cardului / 3DS.
        $paymentWindow = now()->addMinutes(max(15, (int) config('payments.payment_window_minutes', 120)));
        $order->update([
            'expires_at' => ($order->expires_at && $order->expires_at->lt($paymentWindow)) ? $paymentWindow : $order->expires_at,
            'payment_error' => null,
        ]);

        // După o plată refuzată, procesatorul primește un id nou per încercare
        // (POS-XXXXXXXXXX-R2, -R3 ...): un id deja refuzat poate fi respins la
        // retrimitere. Callback-ul regăsește comanda după numărul de bază.
        $failedAttempts = (int) ($order->meta['pay_link_failed_attempts'] ?? 0);
        if ($failedAttempts > 0) {
            $request->attributes->set('processor_order_id', $order->order_number . '-R' . ($failedAttempts + 1));
        }

        $initiated = $this->initiate($request, $order->id);
        $payload = $initiated->getData(true);
        if ($initiated->getStatusCode() >= 400 || empty($payload['data']['payment_url'])) {
            return $this->success($base + ['state' => 'error', 'message' => $payload['message'] ?? null]);
        }

        return $this->success($base + ['state' => 'ready'] + $payload['data']);
    }

    /**
     * Handle payment callback from payment processor
     */
    public function callback(Request $request, string $clientSlug): JsonResponse|\Illuminate\Http\Response
    {
        Log::channel('marketplace')->info('Payment callback received', [
            'client_slug' => $clientSlug,
            'request_keys' => array_keys($request->all()),
        ]);

        try {
            // Find marketplace client first (needed to decrypt Netopia callbacks)
            $client = \App\Models\MarketplaceClient::where('slug', $clientSlug)->first();
            if (!$client) {
                Log::channel('marketplace')->error('Marketplace client not found for callback', [
                    'client_slug' => $clientSlug,
                ]);
                return $this->error('Client not found', 404);
            }

            // Determine processor type
            $defaultPaymentMethod = $client->getDefaultPaymentMethod();
            if (!$defaultPaymentMethod) {
                throw new \Exception('No payment method configured for client: ' . $clientSlug);
            }

            $processorType = match ($defaultPaymentMethod->slug) {
                'netopia', 'netopia-payments', 'payment-netopia' => 'netopia',
                'stripe', 'stripe-payments', 'payment-stripe' => 'stripe',
                'euplatesc', 'payment-euplatesc' => 'euplatesc',
                'payu', 'payment-payu' => 'payu',
                default => $defaultPaymentMethod->slug,
            };

            $paymentConfig = $client->getPaymentMethodSettings($defaultPaymentMethod->slug);
            if (!$paymentConfig) {
                throw new \Exception('Payment configuration not found for callback');
            }

            $processor = PaymentProcessorFactory::makeFromArray($processorType, $paymentConfig);

            // Process the callback (decrypt for Netopia, verify for others)
            try {
                $result = $processor->processCallback($request->all(), $request->headers->all());
            } catch (\Throwable $decryptError) {
                Log::channel('marketplace')->error('Callback: processCallback failed', [
                    'error' => $decryptError->getMessage(),
                    'error_class' => get_class($decryptError),
                    'file' => $decryptError->getFile() . ':' . $decryptError->getLine(),
                ]);
                throw $decryptError;
            }

            Log::channel('marketplace')->info('Payment callback processed', [
                'client_slug' => $clientSlug,
                'processor' => $processorType,
                'status' => $result['status'],
                'order_id_from_callback' => $result['order_id'] ?? $result['payment_id'] ?? 'unknown',
            ]);

            // Check if this callback is for a service order (SVC- prefix)
            $callbackOrderId = $result['order_id'] ?? $result['payment_id'] ?? null;
            if ($callbackOrderId && str_starts_with((string) $callbackOrderId, 'SVC-')) {
                return $this->handleServiceOrderCallback($result, $client, $callbackOrderId);
            }

            // Find order using the order ID from the decrypted callback data
            $orderId = $request->input('order_id') ?? $request->input('orderId');
            $orderNumber = $request->input('order_number') ?? $request->input('orderNumber');

            // Leisure POS „Via email": a retry after a declined payment is sent to
            // the processor as {order_number}-R{n} (see initiateByLink).
            $retryBaseNumber = ($callbackOrderId && preg_match('/^(POS-[A-Z0-9]{10})-R\d+$/', (string) $callbackOrderId, $retryMatch))
                ? $retryMatch[1]
                : null;

            $order = Order::where(function ($q) use ($callbackOrderId, $orderId, $orderNumber, $retryBaseNumber) {
                    // Try callback order ID as order_number first (Netopia uses our order_number as ID)
                    if ($callbackOrderId) {
                        $q->where('order_number', $callbackOrderId)
                          ->orWhere('payment_reference', $callbackOrderId);
                    }
                    if ($retryBaseNumber) {
                        $q->orWhere('order_number', $retryBaseNumber);
                    }
                    if ($orderId) {
                        $q->orWhere('id', $orderId);
                    }
                    if ($orderNumber) {
                        $q->orWhere('order_number', $orderNumber);
                    }
                })
                ->where('marketplace_client_id', $client->id)
                ->first();

            if (!$order) {
                Log::channel('marketplace')->error('Order not found for payment callback', [
                    'client_slug' => $clientSlug,
                    'callback_order_id' => $callbackOrderId,
                    'request_order_id' => $orderId,
                    'request_order_number' => $orderNumber,
                ]);
                return $this->error('Order not found', 404);
            }

            Log::channel('marketplace')->info('Order found for callback', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'current_status' => $order->status,
                'callback_status' => $result['status'],
            ]);

            if ($result['status'] === 'success') {
                // SECURITY FIX: Idempotency check - prevent double-spending via webhook replay.
                //
                // Must return Netopia's XML success ack here, not a JSON 200.
                // Netopia treats any non-XML body (or any error_code != 0) as
                // a temporary failure and retries the callback indefinitely
                // — that's why orders showed "Plătită" (paid, but pending
                // confirmation in Netopia's view) instead of "Confirmată".
                // Same XML ack as the happy path below.
                if ($order->payment_status === 'paid') {
                    \Log::info('Payment callback received for already paid order', [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                    ]);
                    return $this->netopiaResponse(0);
                }

                // The order is no longer reserved (expired / cancelled, stock and seats given back):
                // its tickets must not come back to life on someone else's seat or on sold-out stock.
                // The payment is refunded automatically and the customer is told; never revalidated.
                // Checked under the same row lock orders:expire-pending takes, and the order is claimed
                // (expiry pushed out) in that lock, so the expiry run can't release it mid-activation.
                $reclaimed = false;
                $late = DB::transaction(function () use ($order, &$reclaimed) {
                    $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                    if (!$locked) {
                        return null;
                    }
                    // Declined card, then paid with another card in the same processor session:
                    // the failure gave the stock back. Taken back only if all of it is still free.
                    if ($locked->status === 'failed' && !empty(($locked->meta ?? [])['stock_released_at'])) {
                        if (!$locked->reclaimReleasedStock()) {
                            return $locked;
                        }
                        $reclaimed = true;
                    }
                    if (in_array($locked->status, ['expired', 'cancelled'], true)
                        || !empty(($locked->meta ?? [])['stock_released_at'])) {
                        return $locked;
                    }
                    $claimUntil = now()->addMinutes(30);
                    if (!$locked->expires_at || $locked->expires_at->lt($claimUntil)) {
                        $locked->expires_at = $claimUntil;
                        $locked->saveQuietly();
                    }
                    return null;
                });
                if ($reclaimed) {
                    $order->refresh();
                }
                if ($late) {
                    $this->refundLatePayment($late, $processor, $result, $callbackOrderId ?? null);
                    return $this->netopiaResponse(0);
                }

                // Activate tickets FIRST so a misbehaving OrderObserver can't
                // strand them in 'pending'. The order update below fires the
                // observer chain (notifySale, trackPurchase, ...); if any
                // listener throws and isn't caught, code after the update
                // doesn't run. We saw exactly that on 78 paid orders where
                // notifySale threw on a typo'd relation. Bypass the observer
                // for the ticket flip — DB::table avoids triggering Ticket
                // observers and is idempotent under retries.
                DB::table('tickets')
                    ->where('order_id', $order->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'valid', 'updated_at' => now()]);

                // Payment successful - save transaction ID from processor
                $paidUpdate = [
                    'status' => 'completed',
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                    'payment_reference' => $result['transaction_id'] ?? $result['payment_id'] ?? $order->payment_reference,
                ];
                // Netopia's own id for this payment: what their support asks for
                // and what their status lookups expect.
                if (!empty($result['metadata']['purchase_id'])) {
                    $paidMeta = is_array($order->meta) ? $order->meta : [];
                    $paidMeta['netopia_purchase_id'] = (string) $result['metadata']['purchase_id'];
                    $paidUpdate['meta'] = $paidMeta;
                }
                $order->update($paidUpdate);

                // Confirm seat purchases (held → sold) now that payment is confirmed
                $seatedItems = $reclaimed ? [] : ($order->meta['seated_items'] ?? []); // reclaimed seats are already sold
                if (!empty($seatedItems)) {
                    $seatHoldService = app(\App\Services\Seating\SeatHoldService::class);

                    foreach ($seatedItems as $seatedItem) {
                        try {
                            $confirmResult = $seatHoldService->confirmPurchase(
                                $seatedItem['event_seating_id'],
                                $seatedItem['seat_uids'],
                                'payment-confirmed',
                                (int) ($order->total * 100)
                            );

                            if (!empty($confirmResult['failed'])) {
                                // The batch is all-or-nothing: one seat that can't be sold left the
                                // whole paid group 'held', back on sale once the hold ran out.
                                $this->confirmSeatsOneByOne($order, (int) $seatedItem['event_seating_id'], (array) $seatedItem['seat_uids'], $seatHoldService);
                            } else {
                                Log::channel('marketplace')->info('Seats confirmed after payment', [
                                    'order_id' => $order->id,
                                    'event_seating_id' => $seatedItem['event_seating_id'],
                                    'confirmed_count' => count($confirmResult['confirmed']),
                                ]);
                            }
                        } catch (\Exception $e) {
                            // Log but don't fail the payment callback - payment is already confirmed
                            Log::channel('marketplace')->error('Failed to confirm seats after payment', [
                                'order_id' => $order->id,
                                'event_seating_id' => $seatedItem['event_seating_id'],
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }

                // Record financial transactions for organizer balance
                if ($order->marketplace_organizer_id && $order->marketplace_client_id) {
                    $organizer = $order->marketplaceOrganizer;
                    $commissionRate = $organizer->getEffectiveCommissionRate();
                    // The marketplace's own VAT (on the on-top commission and the
                    // insurance fee) is never the organizer's money.
                    // partea plătită cu card cadou e tot a organizatorului (marketplace-ul a încasat-o)
                    $grossAmount = (float) $order->total + (float) ($order->gift_card_amount ?? 0)
                        - (float) ($order->meta['commission_vat_amount'] ?? 0)
                        - (float) ($order->meta['insurance_vat'] ?? 0)
                        - (float) ($order->meta['cultural_card_vat'] ?? 0);
                    $commissionAmount = round($grossAmount * $commissionRate / 100, 2);

                    MarketplaceTransaction::recordSale(
                        $order->marketplace_client_id,
                        $order->marketplace_organizer_id,
                        $grossAmount,
                        $commissionAmount,
                        $order->id,
                        $order->currency
                    );

                    // Update organizer stats
                    $organizer->updateStats();
                }

                // Send webhook notification
                if ($order->marketplaceClient) {
                    dispatch(function () use ($order) {
                        app(\App\Services\MarketplaceWebhookService::class)->orderConfirmed(
                            $order->marketplaceClient,
                            [
                                'order_id' => $order->id,
                                'order_number' => $order->order_number,
                                'status' => 'completed',
                                'payment_status' => 'paid',
                                'paid_at' => $order->paid_at->toIso8601String(),
                            ]
                        );
                    })->afterResponse();
                }

                // Send order confirmation email with embedded tickets
                if ($order->customer_email && $order->marketplaceClient) {
                    try {
                        $this->sendOrderConfirmationEmail($order);
                    } catch (\Throwable $e) {
                        Log::channel('marketplace')->error('Failed to send order confirmation email', [
                            'order_id' => $order->id,
                            'error' => $e->getMessage(),
                            'file' => $e->getFile() . ':' . $e->getLine(),
                        ]);
                    }

                    // Send individual ticket emails to beneficiaries (attendees with different email)
                    try {
                        $this->sendBeneficiaryEmails($order);
                    } catch (\Throwable $e) {
                        Log::channel('marketplace')->error('Failed to send beneficiary emails', [
                            'order_id' => $order->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                // Award XP for ticket purchase (gamification)
                $this->awardPurchaseXp($order);

                // Send SMS ticket confirmation (if marketplace has SMS service active)
                if ($order->customer_phone && $order->marketplaceClient && !\App\Services\Passes\PassOrders::isPassOrder($order)
                    && !\App\Services\GiftCards\GiftCardOrders::isGiftCardOrder($order)) {
                    \App\Jobs\SendTicketConfirmationSmsJob::dispatch($order->id);
                }

                Log::channel('marketplace')->info('Payment completed for marketplace order', [
                    'order_id' => $order->id,
                    'client_slug' => $clientSlug,
                ]);

                return $this->netopiaResponse(0);

            } else {
                // Payment failed or pending.
                //
                // Idempotency: refuse to downgrade an order that is already
                // in a paid / refunded terminal state. Netopia can deliver
                // late or duplicate IPNs (we've seen them arrive on the
                // back of refund attempts, carrying the *original* payment
                // confirmation under an action our processCallback maps to
                // 'failed'); without this guard the late callback corrupts
                // a paid order to status='failed', wipes payment_status to
                // 'failed', and removes the Refund button from the admin.
                // Mirrors the same idempotency the success branch above
                // already enforces for already-paid orders.
                if (in_array($order->status, ['paid', 'completed', 'confirmed', 'refunded', 'partially_refunded'])) {
                    // A 'refunded' (credit) IPN is Netopia echoing a refund we
                    // started ourselves — expected, so it stays out of the
                    // warning-level error dashboard.
                    $lateLevel = $result['status'] === 'refunded' ? 'info' : 'warning';
                    Log::channel('marketplace')->log($lateLevel, 'Late/duplicate Netopia callback for already-finalized order — ignoring', [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'current_status' => $order->status,
                        'callback_status' => $result['status'],
                        'callback_error' => $result['metadata']['error_message'] ?? $result['message'] ?? null,
                    ]);

                    // A credit notice may also come from a refund made directly in
                    // the Netopia panel. Checked a few minutes later, so a refund we
                    // started ourselves has time to commit and is recognised.
                    if ($result['status'] === 'refunded' && $processorType === 'netopia' && $order->status !== 'refunded') {
                        Log::channel('marketplace')->info('Netopia credit notice', [
                            'order_id' => $order->id,
                            'processed_amount' => $result['metadata']['processed_amount'] ?? null,
                            'original_amount' => $result['metadata']['original_amount'] ?? null,
                            'purchase_id' => $result['metadata']['purchase_id'] ?? null,
                            'fields' => $result['metadata']['mobilpay_fields'] ?? [],
                        ]);
                        \App\Jobs\RecordProcessorCreditJob::dispatch(
                            $order->id,
                            isset($result['metadata']['processed_amount']) ? (float) $result['metadata']['processed_amount'] : null,
                            $result['metadata']['purchase_id'] ?? null,
                            'netopia'
                        )->delay(now()->addMinutes(3));
                    }

                    return $this->netopiaResponse(0);
                }

                $errorMessage = $result['metadata']['error_message'] ?? $result['message'] ?? 'Payment failed';
                $isFailed = $result['status'] !== 'pending';

                // Leisure POS „Via email": a declined card must not kill the
                // payment link — the customer retries from the same e-mail. The
                // order stays pending (still holding its slots) until the link
                // expires; orders:expire-pending cancels it then.
                if (
                    $isFailed
                    && $order->status === 'pending'
                    && \App\Services\Leisure\LeisurePosEmail::isPosEmailOrder($order)
                    && (!$order->expires_at || $order->expires_at->isFuture())
                ) {
                    // Netopia's 'paid' / 'paid_pending' with error code 0 mean
                    // "authorised, confirmation follows" — not a refusal.
                    $callbackAction = (string) ($result['metadata']['action'] ?? '');
                    $callbackErrorCode = (string) ($result['metadata']['error_code'] ?? '');
                    $authorisedOnly = in_array($callbackAction, ['paid', 'paid_pending'], true) && $callbackErrorCode === '0';

                    if (!$authorisedOnly) {
                        $retryMeta = is_array($order->meta) ? $order->meta : [];
                        $retryMeta['pay_link_failed_attempts'] = (int) ($retryMeta['pay_link_failed_attempts'] ?? 0) + 1;
                        $order->update([
                            'payment_error' => $errorMessage ?: 'Payment failed',
                            'meta' => $retryMeta,
                        ]);
                    }

                    Log::channel('marketplace')->info('POS via-email payment not completed — order kept pending for retry', [
                        'order_id' => $order->id,
                        'client_slug' => $clientSlug,
                        'status' => $result['status'],
                        'action' => $callbackAction,
                        'error' => $errorMessage,
                    ]);

                    return $this->netopiaResponse(0);
                }

                // Netopia authorised the money (paid / paid_pending / confirmed_pending) and the
                // 'confirmed' notice follows, sometimes after a fraud review. Keep the order and its
                // seats reserved until then, so the confirmation doesn't land on an expired order.
                $netopiaAction = (string) ($result['metadata']['action'] ?? '');
                if (!$isFailed && $processorType === 'netopia'
                    && in_array($netopiaAction, ['paid', 'paid_pending', 'confirmed_pending'], true)) {
                    $holdUntil = now()->addMinutes(max(60, (int) config('payments.authorized_hold_minutes', 1440)));
                    $extended = DB::transaction(function () use ($order, $holdUntil, $netopiaAction) {
                        $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                        if (!$locked || $locked->status !== 'pending' || !empty(($locked->meta ?? [])['stock_released_at'])) {
                            return false;
                        }
                        $meta = is_array($locked->meta) ? $locked->meta : [];
                        $meta['payment_authorized_at'] ??= now()->toIso8601String();
                        $meta['payment_authorized_action'] = $netopiaAction;
                        $locked->meta = $meta;
                        $locked->payment_status = 'pending';
                        $locked->payment_error = null;
                        if (!$locked->expires_at || $locked->expires_at->lt($holdUntil)) {
                            $locked->expires_at = $holdUntil;
                        }
                        $locked->saveQuietly();
                        return true;
                    });

                    if ($extended) {
                        foreach ((array) (($order->fresh()->meta ?? [])['seated_items'] ?? []) as $seatedItem) {
                            if (empty($seatedItem['event_seating_id']) || empty($seatedItem['seat_uids'])) {
                                continue;
                            }
                            \App\Models\Seating\SeatHold::where('event_seating_id', $seatedItem['event_seating_id'])
                                ->whereIn('seat_uid', $seatedItem['seat_uids'])
                                ->where('expires_at', '<', $holdUntil)
                                ->update(['expires_at' => $holdUntil]);
                        }
                    }

                    Log::channel('marketplace')->info('Netopia payment authorised, awaiting confirmation', [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'action' => $netopiaAction,
                        'order_status' => $order->status,
                        'reservation_extended_until' => $extended ? $holdUntil->toIso8601String() : null,
                    ]);

                    return $this->netopiaResponse(0);
                }

                $order->update([
                    'status' => $isFailed ? 'failed' : $order->status,
                    'payment_status' => $isFailed ? 'failed' : 'pending',
                    'payment_error' => $errorMessage,
                    'payment_reference' => $result['transaction_id'] ?? $result['payment_id'] ?? $order->payment_reference,
                ]);

                // Leisure POS „Via email": a failed payment ends the order, so the
                // physical units it held for its interval go back on sale.
                if ($isFailed && \App\Services\Leisure\LeisurePosEmail::isPosEmailOrder($order)) {
                    \App\Models\LeisureResourceLock::where('order_id', $order->id)
                        ->where('status', 'active')
                        ->update(['status' => 'released']);
                }

                // info, not warning — payment failures (3DS rejection,
                // insufficient funds, declined cards) are normal business
                // events. Customer sees the message and can retry. Keep
                // the audit trail in marketplace.log but don't surface
                // these in the system_errors dashboard.
                Log::channel('marketplace')->info('Payment failed/pending for marketplace order', [
                    'order_id' => $order->id,
                    'client_slug' => $clientSlug,
                    'status' => $result['status'],
                    'error' => $errorMessage,
                ]);

                return $this->netopiaResponse(0);
            }

        } catch (\Throwable $e) {
            Log::channel('marketplace')->error('Error processing payment callback', [
                'client_slug' => $clientSlug,
                'order_id' => isset($order) ? $order->id : null,
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Return temporary error so Netopia retries
            return $this->netopiaResponse(1, $e->getMessage());
        }
    }

    /**
     * Return Netopia-expected XML response for IPN
     * error_code 0 = OK, error_type 1 = temp error (retry), 2 = permanent error
     */
    protected function netopiaResponse(int $errorCode = 0, string $message = 'OK'): \Illuminate\Http\Response
    {
        // Netopia error_type semantics:
        //   0 = success (no retry, mark transaction Confirmată)
        //   1 = temporary error (retry the callback)
        //   2 = permanent error (no retry, mark Eșuată)
        // The previous "0 ? '1' : '1'" was a copy-paste bug that made every
        // success response look temporary to Netopia, so callbacks looped
        // forever and orders stayed "Plătită" instead of being acked into
        // "Confirmată".
        $errorType = $errorCode === 0 ? '0' : '1';
        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
             . '<crc error_type="' . $errorType . '" error_code="' . $errorCode . '">' . htmlspecialchars($message) . '</crc>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Check payment status for an order
     */
    /**
     * A processor confirmed a payment for an order that had already expired (its seats and stock
     * were given back). The tickets are not issued: the whole amount is refunded through the same
     * processor, the customer gets an email, the marketplace gets an alert, and a failed refund is
     * left flagged for a manual one. Runs at most once per order (meta.late_payment).
     */
    protected function refundLatePayment(Order $order, $processor, array $result, ?string $callbackOrderId): void
    {
        $meta = is_array($order->meta) ? $order->meta : [];
        if (!empty($meta['late_payment'])) {
            return; // processor retry of the same confirmation
        }

        $reference = $callbackOrderId ?: ($order->payment_reference ?: $order->order_number);
        $amount = round((float) $order->total, 2);
        $refund = ['success' => false, 'error' => 'not attempted'];
        try {
            $refund = $processor->refundPayment((string) $reference, $amount, 'Plata a sosit după expirarea rezervării');
        } catch (\Throwable $e) {
            $refund = ['success' => false, 'error' => $e->getMessage()];
        }
        $refunded = (bool) ($refund['success'] ?? false);

        $meta['late_payment'] = [
            'received_at' => now()->toIso8601String(),
            'transaction_id' => $result['transaction_id'] ?? $result['payment_id'] ?? null,
            'amount' => $amount,
            'reference' => $reference,
            'refunded' => $refunded,
            'refund_id' => $refund['refund_id'] ?? null,
            'refund_error' => $refunded ? null : ($refund['error'] ?? 'unknown'),
            'needs_manual_refund' => ! $refunded,
        ];
        $order->meta = $meta;
        if ($refunded) {
            $order->payment_status = 'refunded';
        }
        // Quietly: the order stays expired; no ticket, stock, purchase-tracking or invoice side effects.
        $order->saveQuietly();

        $log = [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'amount' => $amount,
            'refunded' => $refunded,
            'refund_error' => $meta['late_payment']['refund_error'],
        ];
        if ($refunded) {
            Log::channel('marketplace')->warning('Late payment on an expired order: refunded automatically', $log);
        } else {
            Log::channel('marketplace')->error('Late payment on an expired order: AUTOMATIC REFUND FAILED, refund manually', $log);
        }

        try {
            (new \App\Services\Orders\LatePaymentRefundEmail())->send($order, $refunded);
        } catch (\Throwable $e) {
            Log::channel('marketplace')->warning('Late payment email failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        try {
            $client = $order->marketplaceClient;
            if ($client) {
                $what = $refunded ? 'a fost rambursată automat' : 'NU s-a putut rambursa automat: fă rambursarea manual din Netopia';
                (new \App\Services\MarketplaceEmailService($client))->sendAdminNotification(
                    slug: 'admin_late_payment',
                    settingKey: 'orders_email',
                    variables: ['order_number' => $order->order_number, 'amount' => $amount],
                    fallbackSubject: 'Plată sosită după expirare: ' . $order->order_number,
                    fallbackHtml: '<p>Plata de <b>' . number_format($amount, 2, ',', '.') . ' lei</b> pentru comanda <b>'
                        . e($order->order_number) . '</b> a sosit după ce rezervarea expirase. Biletele nu au fost emise; plata '
                        . $what . '.</p>',
                );
            }
        } catch (\Throwable $e) {
            Log::channel('marketplace')->warning('Late payment admin alert failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Paid order whose seat group could not be sold in one go: sell every seat that still can be,
     * then sort out the rest. A seat already sold with no other order's live ticket on it is
     * already this order's. A seat another order owns (or blocked/disabled) is a real conflict:
     * logged as an error and sent to the admins, the customer has paid for it.
     */
    public function confirmSeatsOneByOne(Order $order, int $eventSeatingId, array $seatUids, \App\Services\Seating\SeatHoldService $seatHoldService): void
    {
        $confirmed = [];
        $conflicts = [];
        foreach (array_values(array_unique(array_filter($seatUids))) as $uid) {
            try {
                $one = $seatHoldService->confirmPurchase($eventSeatingId, [$uid], 'payment-confirmed', 0);
            } catch (\Throwable $e) {
                $one = ['confirmed' => [], 'failed' => [['seat_uid' => $uid]]];
            }
            if (!empty($one['confirmed'])) {
                $confirmed[] = $uid;
                continue;
            }

            $seat = \App\Models\Seating\EventSeat::where('event_seating_id', $eventSeatingId)->where('seat_uid', $uid)->first(['status']);
            $otherOrders = \App\Models\Ticket::query()
                ->where('order_id', '!=', $order->id)
                ->whereIn('status', ['valid', 'used'])
                ->where('seat_uid', $uid)
                ->where('meta->event_seating_id', (string) $eventSeatingId)
                ->pluck('order_id')
                ->unique()
                ->values()
                ->all();
            if ($seat && $seat->status === 'sold' && !$otherOrders) {
                continue; // already sold to this order
            }
            $conflicts[] = ['seat_uid' => $uid, 'status' => $seat?->status ?? 'missing', 'other_orders' => $otherOrders];
        }

        Log::channel('marketplace')->warning('Some seats could not be confirmed after payment', [
            'order_id' => $order->id,
            'event_seating_id' => $eventSeatingId,
            'confirmed_one_by_one' => $confirmed,
            'conflicts' => $conflicts,
        ]);

        if (!$conflicts) {
            return;
        }

        $otherNumbers = Order::whereIn('id', collect($conflicts)->pluck('other_orders')->flatten()->unique())->pluck('order_number')->all();
        Log::channel('marketplace')->error('Paid order has seats it could not get', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'event_seating_id' => $eventSeatingId,
            'conflicts' => $conflicts,
            'other_orders' => $otherNumbers,
        ]);

        try {
            $client = $order->marketplaceClient;
            if ($client) {
                $seats = collect($conflicts)->pluck('seat_uid')->implode(', ');
                (new \App\Services\MarketplaceEmailService($client))->sendAdminNotification(
                    slug: 'admin_paid_seat_conflict',
                    settingKey: 'orders_email',
                    variables: ['order_number' => $order->order_number, 'seats' => $seats],
                    fallbackSubject: 'Comandă plătită fără loc: ' . $order->order_number,
                    fallbackHtml: '<p>Comanda <b>' . e($order->order_number) . '</b> a fost plătită, dar locurile <b>' . e($seats)
                        . '</b> nu au putut fi trecute ca vândute'
                        . ($otherNumbers ? ' (sunt pe comanda ' . e(implode(', ', $otherNumbers)) . ')' : '')
                        . '. Verifică locurile și contactează clientul (alte locuri sau rambursare).</p>',
                );
            }
        } catch (\Throwable $e) {
            Log::channel('marketplace')->warning('Seat conflict admin alert failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    public function status(Request $request, int $orderId): JsonResponse
    {
        $client = $this->requireClient($request);

        $order = Order::where('id', $orderId)
            ->where('marketplace_client_id', $client->id)
            ->first();

        if (!$order) {
            return $this->error('Order not found', 404);
        }

        return $this->success([
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'is_expired' => $order->expires_at && $order->expires_at->isPast(),
        ]);
    }

    /**
     * Send order confirmation email with embedded ticket details
     */
    public function sendOrderConfirmationEmail(Order $order): void
    {
        // Test POS smoke-test sales skip customer + admin email entirely.
        // The organizer is standing at their POS trying to exercise the
        // sell + print flow; emailing pos@ambilet.ro or bilete@ambilet.ro
        // every 10 lei test sale is noise (and admin_new_order to
        // bilete@ambilet.ro would trigger the operator's real inbox).
        if (($order->source ?? null) === 'pos_test') {
            return;
        }

        // Leisure POS „Via email" orders get their tickets in the language the
        // operator picked (ro / hu / en), not the Romanian event e-mail below.
        if (\App\Services\Leisure\LeisurePosEmail::isPosEmailOrder($order)) {
            app(\App\Services\Leisure\LeisurePosEmail::class)->sendTickets($order);
            return;
        }

        // Activity orders (access tickets, experiences, packages) have their
        // own e-mail: this one is built around events.
        if (\App\Services\Activities\BookingDescriber::isActivityOrder($order)) {
            app(\App\Services\Activities\ActivityOrderEmail::class)->send($order);
            return;
        }

        // Abonamentele au emailul lor: nu au eveniment și nici bilete
        if (\App\Services\Passes\PassOrders::isPassOrder($order)) {
            app(\App\Services\Passes\PassOrderEmail::class)->send($order);
            return;
        }

        // Cardul cadou: confirmarea pentru cumpărător (destinatarul primește cardul separat)
        if (\App\Services\GiftCards\GiftCardOrders::isGiftCardOrder($order)) {
            app(\App\Services\GiftCards\GiftCardEmail::class)->confirmation($order);
            return;
        }

        $marketplace = $order->marketplaceClient;
        $order->load(['tickets.marketplaceEvent', 'tickets.marketplaceTicketType', 'tickets.ticketType', 'marketplaceEvent']);

        $customerName = $order->customer_name ?? 'Client';
        $customerEmail = $order->customer_email;
        $marketplaceName = $marketplace->name;
        $orderNumber = $order->order_number;
        $currency = $order->currency ?? 'RON';

        // Calculate total including insurance
        $insuranceAmount = $order->meta['insurance_amount'] ?? 0;
        $totalAmount = number_format($order->total, 2, ',', '.') . ' ' . $currency;

        // Resolve event data — fallback chain: ticket → order → Event model
        $resolveEvent = function ($ticket) use ($order) {
            // 1. From ticket's marketplace_event_id
            if ($ticket->marketplaceEvent) {
                return $ticket->marketplaceEvent;
            }
            // 2. From order's marketplace_event_id
            if ($order->marketplaceEvent) {
                return $order->marketplaceEvent;
            }
            // 3. From ticket's event_id via Event model → build a fake object with matching fields
            $eventId = $ticket->event_id ?? $order->event_id;
            if ($eventId) {
                $event = \App\Models\Event::find($eventId);
                if ($event) {
                    // Check if there's a MarketplaceEvent with same event_id
                    $mke = \App\Models\MarketplaceEvent::where('marketplace_client_id', $order->marketplace_client_id)
                        ->where('id', $eventId)
                        ->first();
                    if ($mke) {
                        return $mke;
                    }
                    // Build starts_at from event_date + start_time
                    $startsAt = null;
                    $eventDate = $event->event_date ?? $event->range_start_date;
                    $startTime = $event->start_time ?? $event->range_start_time ?? '00:00';
                    if ($eventDate) {
                        $dateStr = $eventDate instanceof \Carbon\Carbon ? $eventDate->format('Y-m-d') : $eventDate;
                        $startsAt = \Carbon\Carbon::parse($dateStr . ' ' . $startTime);
                    }
                    $doorsOpenAt = null;
                    if ($eventDate && $event->door_time) {
                        $dateStr = $eventDate instanceof \Carbon\Carbon ? $eventDate->format('Y-m-d') : $eventDate;
                        $doorsOpenAt = \Carbon\Carbon::parse($dateStr . ' ' . $event->door_time);
                    }

                    $venueName = '';
                    if ($event->venue) {
                        $vName = $event->venue->name;
                        $venueName = is_array($vName) ? ($vName['ro'] ?? $vName['en'] ?? reset($vName) ?: '') : ($vName ?? '');
                    }

                    return (object) [
                        'name' => is_array($event->title) ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title)) : ($event->title ?? $event->name ?? 'Eveniment'),
                        'starts_at' => $startsAt,
                        'ends_at' => $event->ends_at ?? null,
                        'doors_open_at' => $doorsOpenAt,
                        'venue_name' => $venueName,
                        'venue_city' => $event->venue?->city ?? '',
                    ];
                }
            }
            return null;
        };

        // Group tickets by marketplace event.
        // Skip "umbrella" tickets pentru pachete (meta.is_package_umbrella=true) — acele
        // bilete exista in DB doar pentru raportare (Per tip bilet in raport pastreaza
        // pretul pachetului), dar NU trebuie afisate customer-ului. Componentele reale
        // (meta.from_package=true) sunt cele scanabile la intrare si le vede clientul.
        $ticketsByEvent = [];
        foreach ($order->tickets as $ticket) {
            $meta = is_array($ticket->meta ?? null) ? $ticket->meta : [];
            if (!empty($meta['is_package_umbrella'])) continue;

            $event = $resolveEvent($ticket);
            $eventKey = $ticket->marketplace_event_id ?? $ticket->event_id ?? 0;
            if (!isset($ticketsByEvent[$eventKey])) {
                $ticketsByEvent[$eventKey] = [
                    'event' => $event,
                    'tickets' => [],
                ];
            }
            $ticketsByEvent[$eventKey]['tickets'][] = $ticket;
        }

        // Build tickets HTML
        $ticketsHtml = '';
        foreach ($ticketsByEvent as $group) {
            $event = $group['event'];
            $eventName = $event->name ?? 'Eveniment';
            $eventDate = $event?->starts_at?->format('d.m.Y') ?? '';
            $eventStartTime = $event?->starts_at?->format('H:i') ?? '';
            $doorsOpenTime = $event?->doors_open_at?->format('H:i') ?? '';
            $venueName = $event->venue_name ?? '';
            $venueCity = $event->venue_city ?? '';

            $ticketsHtml .= '<div style="margin-bottom:30px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;">';

            // Event header
            $ticketsHtml .= '<div style="background:#1a1a2e;color:#ffffff;padding:20px 24px;">';
            $ticketsHtml .= '<h2 style="margin:0 0 8px;font-size:20px;font-weight:700;">' . e($eventName) . '</h2>';
            $locationParts = array_filter([$venueName, $venueCity]);
            if ($locationParts) {
                $ticketsHtml .= '<p style="margin:0 0 4px;font-size:14px;color:#b0b0cc;">' . e(implode(', ', $locationParts)) . '</p>';
            }
            $dateParts = [];
            if ($eventDate) $dateParts[] = $eventDate;
            if ($doorsOpenTime) $dateParts[] = 'Deschidere porți: ' . $doorsOpenTime;
            if ($eventStartTime) $dateParts[] = 'Ora început: ' . $eventStartTime;
            if ($dateParts) {
                $ticketsHtml .= '<p style="margin:0;font-size:14px;color:#b0b0cc;">' . e(implode(' | ', $dateParts)) . '</p>';
            }
            $ticketsHtml .= '</div>';

            // Individual tickets
            foreach ($group['tickets'] as $ticket) {
                $ticketCode = $ticket->code ?? $ticket->barcode ?? '';
                $attendeeName = $ticket->attendee_name ?? $customerName;
                $ttName = $ticket->marketplaceTicketType?->name ?? $ticket->ticketType?->name ?? '';
                $ticketTypeName = is_array($ttName) ? ($ttName['ro'] ?? $ttName['en'] ?? reset($ttName) ?: '') : ($ttName ?: 'Bilet');
                // Offer invitation: "Invitatie – ofertă 2+1 Presale"
                $ticketTypeName = \App\Services\Marketplace\BuyXGetYOffer::displayName($ticket, $ticketTypeName);
                $ticketPrice = number_format($ticket->price ?? 0, 2, ',', '.') . ' ' . ($order->currency ?? 'RON');
                $seatDetails = $ticket->getSeatDetails();
                $ticketSeries = $ticket->meta['ticket_series'] ?? null;

                // The white quiet zone lives inside the image (qzone, in modules):
                // dark-mode mail apps darken the email background but leave images alone.
                $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
                    'size' => '300x300',
                    'data' => $ticket->getVerifyUrl(),
                    'color' => '000000',
                    'bgcolor' => 'ffffff',
                    'qzone' => '4',
                    'margin' => '0',
                    'format' => 'png',
                ]);

                // Use table layout for email client compatibility (Outlook, Gmail don't support flexbox)
                $ticketsHtml .= '<table style="width:100%;border-top:1px dashed #d0d0d0;" cellpadding="0" cellspacing="0"><tr>';

                // Left: QR code
                $ticketsHtml .= '<td style="padding:20px 20px 20px 24px;width:180px;vertical-align:top;text-align:center;">';
                $ticketsHtml .= '<img src="' . $qrUrl . '" alt="QR Code" width="180" height="180" style="display:block;width:180px;height:180px;background:#ffffff;" />';
                $ticketsHtml .= '<p style="margin:6px 0 0;font-size:12px;color:#666;font-family:monospace;">' . e($ticketCode) . '</p>';
                if ($ticketSeries) {
                    $ticketsHtml .= '<p style="margin:2px 0 0;font-size:11px;color:#888;font-family:monospace;">Serie: ' . e($ticketSeries) . '</p>';
                }
                $ticketsHtml .= '</td>';

                // Right: ticket details
                $ticketsHtml .= '<td style="padding:20px 24px 20px 0;vertical-align:top;">';
                if ($ticketTypeName) {
                    $ticketsHtml .= '<p style="margin:0 0 6px;font-size:16px;font-weight:700;color:#1a1a2e;">' . e($ticketTypeName) . '</p>';
                }
                $ticketsHtml .= '<table style="border-collapse:collapse;font-size:14px;color:#333;" cellpadding="0" cellspacing="0">';

                $ticketsHtml .= '<tr><td style="padding:3px 12px 3px 0;color:#888;">Beneficiar:</td><td style="padding:3px 0;font-weight:600;">' . e($attendeeName) . '</td></tr>';
                $ticketsHtml .= '<tr><td style="padding:3px 12px 3px 0;color:#888;">Preț:</td><td style="padding:3px 0;">' . $ticketPrice . '</td></tr>';

                if ($ticketSeries) {
                    $ticketsHtml .= '<tr><td style="padding:3px 12px 3px 0;color:#888;">Serie:</td><td style="padding:3px 0;font-weight:600;font-family:monospace;">' . e($ticketSeries) . '</td></tr>';
                }

                if ($seatDetails) {
                    $seatParts = [];
                    if (!empty($seatDetails['section_name'])) $seatParts[] = $seatDetails['section_name'];
                    if (!empty($seatDetails['row_label'])) $seatParts[] = 'Rând ' . $seatDetails['row_label'];
                    if (!empty($seatDetails['seat_number'])) $seatParts[] = 'Loc ' . $seatDetails['seat_number'];
                    if ($seatParts) {
                        $ticketsHtml .= '<tr><td style="padding:3px 12px 3px 0;color:#888;">Loc:</td><td style="padding:3px 0;font-weight:600;">' . e(implode(' / ', $seatParts)) . '</td></tr>';
                    }
                }

                $ticketsHtml .= '</table>';
                $ticketsHtml .= '</td>';
                $ticketsHtml .= '</tr></table>';
            }

            $ticketsHtml .= '</div>';
        }

        // Collect first event info for template variables
        $firstGroup = reset($ticketsByEvent);
        $firstEvent = $firstGroup['event'] ?? null;
        $firstEventName = $firstEvent->name ?? 'Eveniment';
        $firstEventDate = $firstEvent?->starts_at?->format('d.m.Y') ?? '';
        $firstEventTime = $firstEvent?->starts_at?->format('H:i') ?? '';
        $firstVenueName = $firstEvent->venue_name ?? '';
        $firstVenueCity = $firstEvent->venue_city ?? '';
        $firstVenueLocation = implode(', ', array_filter([$firstVenueName, $firstVenueCity]));
        $ticketCount = $order->tickets->count();

        // Build download URL — direct PDF download via proxy
        $marketplaceDomain = rtrim($marketplace->domain ?? '', '/');
        if ($marketplaceDomain && !str_starts_with($marketplaceDomain, 'http')) {
            $marketplaceDomain = 'https://' . $marketplaceDomain;
        }
        // The key (k) proves the link came from this email: order numbers alone
        // could be guessed. Sites that don't check it just ignore it.
        $downloadUrl = $marketplaceDomain
            ? $marketplaceDomain . '/api/proxy.php?action=order.download-tickets-pdf&order=' . urlencode($orderNumber)
                . '&k=' . \App\Support\OrderAccessKey::make($orderNumber)
            : '';

        // Yahoo Mail often hides images until the reader allows them: say so above the QR codes
        $ticketsHtml = $this->hiddenImagesNotice($customerEmail) . $ticketsHtml;

        // Build full email HTML (fallback when no template configured)
        $subject = "Confirmare comandă #{$orderNumber} — {$firstEventName}";

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>';
        $html .= '<body style="margin:0;padding:0;background:#f4f4f8;font-family:Arial,Helvetica,sans-serif;">';
        $html .= '<div style="max-width:640px;margin:0 auto;padding:24px 16px;">';

        // Header
        $html .= '<div style="text-align:center;padding:20px 0;">';
        $html .= '<h1 style="margin:0;font-size:24px;color:#1a1a2e;">' . e($marketplaceName) . '</h1>';
        $html .= '</div>';

        // Greeting
        $html .= '<div style="background:#ffffff;border-radius:12px;padding:24px;margin-bottom:20px;">';
        $html .= '<p style="margin:0 0 12px;font-size:16px;color:#333;">Salut, <strong>' . e($customerName) . '</strong>!</p>';
        $html .= '<p style="margin:0 0 12px;font-size:15px;color:#555;">Mulțumim pentru achiziție! Comanda ta <strong>#' . e($orderNumber) . '</strong> a fost confirmată.</p>';
        $html .= '<p style="margin:0;font-size:15px;color:#555;">Mai jos găsești biletele tale. Prezintă codul QR la intrarea în eveniment.</p>';
        $html .= '</div>';

        // Event info summary
        $html .= '<div style="background:#ffffff;border-radius:12px;padding:20px 24px;margin-bottom:20px;">';
        $html .= '<table style="width:100%;border-collapse:collapse;font-size:14px;" cellpadding="0" cellspacing="0">';
        $html .= '<tr><td style="padding:6px 0;color:#888;width:100px;">Eveniment:</td><td style="padding:6px 0;font-weight:600;">' . e($firstEventName) . '</td></tr>';
        if ($firstEventDate) {
            $html .= '<tr><td style="padding:6px 0;color:#888;">Data:</td><td style="padding:6px 0;">' . e($firstEventDate) . ($firstEventTime ? ' · ' . e($firstEventTime) : '') . '</td></tr>';
        }
        if ($firstVenueLocation) {
            $html .= '<tr><td style="padding:6px 0;color:#888;">Locație:</td><td style="padding:6px 0;">' . e($firstVenueLocation) . '</td></tr>';
        }
        $html .= '</table>';
        $html .= '</div>';

        // Tickets
        $html .= $ticketsHtml;

        // Download button
        if ($downloadUrl) {
            $html .= '<div style="text-align:center;margin:24px 0;">';
            $html .= '<a href="' . e($downloadUrl) . '" style="display:inline-block;background:#1a1a2e;color:#ffffff;font-size:16px;font-weight:700;padding:14px 32px;border-radius:8px;text-decoration:none;">Descarcă biletele</a>';
            $html .= '</div>';
        }

        // Order details section
        $discountAmount = (float) ($order->discount_amount ?? 0);
        $promoCodeMeta = $order->meta['promo_code'] ?? null;
        $commissionAmount = (float) ($order->commission_amount ?? 0);
        $commissionMode = $order->meta['commission_mode'] ?? 'included';
        $subtotalFormatted = number_format((float) $order->subtotal, 2, ',', '.') . ' ' . $currency;
        $orderDate = $order->paid_at ?? $order->created_at;

        $html .= '<div style="background:#ffffff;border-radius:12px;padding:20px 24px;margin-top:20px;">';
        $html .= '<h3 style="margin:0 0 12px;font-size:16px;font-weight:700;color:#1a1a2e;">Detalii comandă</h3>';
        $html .= '<table style="width:100%;border-collapse:collapse;font-size:14px;" cellpadding="0" cellspacing="0">';
        $html .= '<tr><td style="padding:6px 0;color:#888;width:150px;">Nr. comandă:</td><td style="padding:6px 0;font-weight:600;">#' . e($orderNumber) . '</td></tr>';
        $html .= '<tr><td style="padding:6px 0;color:#888;">Data comenzii:</td><td style="padding:6px 0;">' . $orderDate->format('d.m.Y H:i') . '</td></tr>';
        $html .= '<tr><td style="padding:6px 0;color:#888;">Nr. bilete:</td><td style="padding:6px 0;">' . $ticketCount . '</td></tr>';

        // Items breakdown
        $commissionDetails = $order->meta['commission_details'] ?? [];
        if (!empty($commissionDetails)) {
            $html .= '<tr><td colspan="2" style="padding:10px 0 4px;"><hr style="border:none;border-top:1px solid #eee;margin:0;"></td></tr>';
            foreach ($commissionDetails as $detail) {
                $itemName = $detail['ticket_type'] ?? 'Bilet';
                $itemQty = $detail['quantity'] ?? 1;
                $itemTotal = number_format($detail['total'] ?? 0, 2, ',', '.') . ' ' . $currency;
                $html .= '<tr><td style="padding:3px 0;color:#555;">' . e($itemName) . ' × ' . $itemQty . '</td><td style="padding:3px 0;text-align:right;">' . $itemTotal . '</td></tr>';
            }
        }

        $html .= '<tr><td colspan="2" style="padding:10px 0 4px;"><hr style="border:none;border-top:1px solid #eee;margin:0;"></td></tr>';
        $html .= '<tr><td style="padding:4px 0;color:#888;">Subtotal:</td><td style="padding:4px 0;text-align:right;">' . $subtotalFormatted . '</td></tr>';

        // Marketplace VAT snapshot (set on orders placed while the marketplace is a VAT payer)
        $vatRate = (float) ($order->meta['vat_rate'] ?? 0);
        $commissionVat = (float) ($order->meta['commission_vat_amount'] ?? 0);
        $insuranceVat = (float) ($order->meta['insurance_vat'] ?? 0);
        // VAT on the cultural card surcharge counts in the "din care TVA" total
        $culturalCardVat = (float) ($order->meta['cultural_card_vat'] ?? 0);
        $vatRateLabel = rtrim(rtrim(number_format($vatRate, 2, ',', ''), '0'), ',');

        // Commission (only the part added on top of the price is charged to the customer)
        if ($vatRate > 0) {
            $onTopCommission = (float) ($order->meta['commission_on_top_amount'] ?? 0);
            if ($onTopCommission > 0) {
                $html .= '<tr><td style="padding:4px 0;color:#888;">Comision serviciu:</td><td style="padding:4px 0;text-align:right;">' . number_format($onTopCommission, 2, ',', '.') . ' ' . $currency . '</td></tr>';
            }
            if ($commissionVat > 0) {
                $html .= '<tr><td style="padding:4px 0;color:#888;">TVA comision serviciu (' . $vatRateLabel . '%):</td><td style="padding:4px 0;text-align:right;">' . number_format($commissionVat, 2, ',', '.') . ' ' . $currency . '</td></tr>';
            }
        } elseif ($commissionAmount > 0 && $commissionMode !== 'included') {
            $commissionFormatted = number_format($commissionAmount, 2, ',', '.') . ' ' . $currency;
            $html .= '<tr><td style="padding:4px 0;color:#888;">Comision serviciu:</td><td style="padding:4px 0;text-align:right;">' . $commissionFormatted . '</td></tr>';
        }

        // Insurance (gross; its VAT shown alongside)
        if ($insuranceAmount > 0) {
            $insuranceFormatted = number_format($insuranceAmount, 2, ',', '.') . ' ' . $currency;
            $insuranceVatNote = $insuranceVat > 0 ? ' <span style="color:#888;font-size:12px;">(incl. TVA ' . number_format($insuranceVat, 2, ',', '.') . ')</span>' : '';
            $html .= '<tr><td style="padding:4px 0;color:#888;">Asigurare retur:</td><td style="padding:4px 0;text-align:right;">' . $insuranceFormatted . $insuranceVatNote . '</td></tr>';
        }

        // Discount
        if ($discountAmount > 0) {
            $discountFormatted = '-' . number_format($discountAmount, 2, ',', '.') . ' ' . $currency;
            $discountLabel = 'Reducere';
            if ($promoCodeMeta && isset($promoCodeMeta['code'])) {
                $promoValue = '';
                if (($promoCodeMeta['type'] ?? '') === 'percentage') {
                    $promoValue = ' (' . ((float) ($promoCodeMeta['value'] ?? 0)) . '%)';
                }
                $discountLabel = 'Reducere cod ' . e($promoCodeMeta['code']) . $promoValue;
            }
            $html .= '<tr><td style="padding:4px 0;color:#16a34a;">' . $discountLabel . '</td><td style="padding:4px 0;text-align:right;color:#16a34a;">' . $discountFormatted . '</td></tr>';
        }

        // Loyalty points paid with
        $pointsDiscount = (float) ($order->points_discount ?? 0);
        if ($pointsDiscount > 0) {
            $html .= '<tr><td style="padding:4px 0;color:#16a34a;">Plătit cu ' . (int) $order->points_used . ' puncte</td><td style="padding:4px 0;text-align:right;color:#16a34a;">-' . number_format($pointsDiscount, 2, ',', '.') . ' ' . $currency . '</td></tr>';
        }

        // Partea plătită cu un card cadou
        $giftCardPaid = (float) ($order->gift_card_amount ?? 0);
        if ($giftCardPaid > 0) {
            $html .= '<tr><td style="padding:4px 0;color:#16a34a;">Plătit cu cardul cadou</td><td style="padding:4px 0;text-align:right;color:#16a34a;">-' . number_format($giftCardPaid, 2, ',', '.') . ' ' . $currency . '</td></tr>';
        }

        // Total
        $html .= '<tr style="border-top:2px solid #1a1a2e;"><td style="padding:10px 0 6px;font-weight:700;font-size:16px;">Total plătit:</td><td style="padding:10px 0 6px;text-align:right;font-weight:700;font-size:16px;color:#1a1a2e;">' . $totalAmount . '</td></tr>';
        if ($commissionVat + $insuranceVat + $culturalCardVat > 0) {
            $html .= '<tr><td style="padding:2px 0;color:#888;font-size:12px;">din care TVA (' . $vatRateLabel . '%):</td><td style="padding:2px 0;text-align:right;color:#888;font-size:12px;">' . number_format($commissionVat + $insuranceVat + $culturalCardVat, 2, ',', '.') . ' ' . $currency . '</td></tr>';
        }
        $html .= '</table>';
        $html .= '</div>';

        // Footer
        $html .= '<div style="text-align:center;padding:24px 0;font-size:12px;color:#999;">';
        $html .= '<p style="margin:0;">Acest email a fost trimis de ' . e($marketplaceName) . '</p>';
        $html .= '</div>';

        $html .= '</div></body></html>';

        // Try to use marketplace email template
        $template = \App\Models\MarketplaceEmailTemplate::where('marketplace_client_id', $marketplace->id)
            ->where('slug', 'ticket_purchase')
            ->where('is_active', true)
            ->first();

        if ($template) {
            // Build total_amount that includes insurance for template display
            $templateTotalAmount = $totalAmount;
            $insuranceLabel = '';
            if ($insuranceAmount > 0) {
                $insuranceLabel = number_format($insuranceAmount, 2, ',', '.') . ' ' . $currency
                    . ($insuranceVat > 0 ? ' (incl. TVA ' . number_format($insuranceVat, 2, ',', '.') . ' ' . $currency . ')' : '');
            }
            // The stored ticket_purchase templates only print {{total_amount}}:
            // carry the marketplace VAT paid there, wherever the template uses it.
            $templateVatTotal = $commissionVat + $insuranceVat + $culturalCardVat;
            if ($templateVatTotal > 0) {
                $templateTotalAmount .= ' (din care TVA ' . $vatRateLabel . '%: ' . number_format($templateVatTotal, 2, ',', '.') . ' ' . $currency . ')';
            }

            $vars = [
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'order_number' => $orderNumber,
                'event_name' => $firstEventName,
                'event_date' => $firstEventDate . ($firstEventTime ? ' · ' . $firstEventTime : ''),
                'venue_name' => $firstVenueName,
                'venue_city' => $firstVenueCity,
                'venue_location' => $firstVenueLocation,
                'ticket_count' => (string) $ticketCount,
                'total_amount' => $templateTotalAmount,
                'insurance_amount' => $insuranceLabel,
                // Marketplace VAT paid by the customer (empty on orders without VAT)
                'vat_rate' => $vatRate > 0 ? $vatRateLabel . '%' : '',
                'commission_vat' => $commissionVat > 0 ? number_format($commissionVat, 2, ',', '.') . ' ' . $currency : '',
                'insurance_vat' => $insuranceVat > 0 ? number_format($insuranceVat, 2, ',', '.') . ' ' . $currency : '',
                'vat_total' => ($commissionVat + $insuranceVat + $culturalCardVat) > 0 ? number_format($commissionVat + $insuranceVat + $culturalCardVat, 2, ',', '.') . ' ' . $currency : '',
                'marketplace_name' => $marketplaceName,
                'tickets_list' => $ticketsHtml,
                'download_url' => $downloadUrl,
            ];
            $rendered = $template->render($vars);
            if (!empty($rendered['subject'])) {
                $subject = $rendered['subject'];
            }
            if (!empty($rendered['body_html'])) {
                $html = $rendered['body_html'];
            }
        }

        // Send email via shared helper
        $this->sendMarketplaceEmail($marketplace, $customerEmail, $customerName, $subject, $html, [
            'marketplace_customer_id' => $order->marketplace_customer_id,
            'order_id' => $order->id,
            'template_slug' => 'ticket_purchase',
        ]);

        // Notify marketplace admin (if configured) — sends the same full email
        // the customer receives, prefixed with an admin banner that lists the
        // event/venue/customer/order details and a link to the dashboard.
        try {
            $eventTitle = '';
            $eventDateForBanner = $firstEventDate . ($firstEventTime ? ' · ' . $firstEventTime : '');
            if ($order->event) {
                $eventTitle = is_array($order->event->title)
                    ? ($order->event->title['ro'] ?? $order->event->title['en'] ?? reset($order->event->title) ?: '')
                    : ($order->event->title ?? '');
            }
            if (!$eventTitle) {
                $eventTitle = $firstEventName ?? '';
            }

            $row = fn (string $label, string $value) =>
                '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;white-space:nowrap;">' . e($label) . '</td>'
                . '<td style="padding:4px 0;"><strong>' . $value . '</strong></td></tr>';

            $bannerRows = '';
            $bannerRows .= $row('Comandă', e($order->order_number ?? (string) $order->id));
            $bannerRows .= $row('Status', e($order->status ?? '-') . ' / ' . e($order->payment_status ?? '-'));
            $bannerRows .= $row('Plătită la', $order->paid_at ? e($order->paid_at->format('d.m.Y H:i')) : '-');
            $bannerRows .= $row('Total', e(number_format((float) ($order->total ?? 0), 2)) . ' ' . e($order->currency ?? 'RON'));
            $bannerRows .= $row('Bilete', (string) $order->tickets()->count());
            $bannerRows .= $row('Plată', e($order->payment_processor ?? $order->payment_method ?? '-')
                . ($order->payment_reference ? ' · ref ' . e($order->payment_reference) : ''));
            $bannerRows .= $row('Eveniment', e($eventTitle));
            $bannerRows .= $row('Data eveniment', e($eventDateForBanner ?: '-'));
            $bannerRows .= $row('Venue', e(($firstVenueName ?? '') . ($firstVenueCity ? ' · ' . $firstVenueCity : '')));
            $bannerRows .= $row('Client', e($customerName ?: '-'));
            $bannerRows .= $row('Email client', e($customerEmail ?: '-'));
            if (!empty($order->customer_phone)) {
                $bannerRows .= $row('Telefon', e($order->customer_phone));
            }

            $viewUrl = url("/marketplace/orders/{$order->id}");
            $banner = '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:16px 20px;margin:0 0 24px;font-family:Arial,sans-serif;color:#1f2937;">'
                . '<div style="font-size:11px;text-transform:uppercase;letter-spacing:0.5px;color:#2563eb;font-weight:700;margin-bottom:8px;">Notificare admin · comandă nouă plătită</div>'
                . '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px;width:100%;">' . $bannerRows . '</table>'
                . '<p style="margin:14px 0 0;"><a href="' . e($viewUrl) . '" style="display:inline-block;background:#2563eb;color:#fff;padding:8px 16px;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;">Vezi comanda în dashboard</a></p>'
                . '<hr style="border:none;border-top:1px solid #bfdbfe;margin:16px 0 0;">'
                . '<p style="margin:8px 0 0;font-size:11px;color:#64748b;">Mai jos găsești emailul exact pe care l-a primit clientul.</p>'
                . '</div>';

            $adminHtml = $banner . $html;

            // Rezervările de probă din abonamente nu anunță echipa
            if ((\App\Services\Passes\PassReservations::isReservationOrder($order) || \App\Services\Passes\PassGifts::isGiftOrder($order))
                && !empty($order->meta['pass_test'])) {
                return;
            }

            $emailService = new \App\Services\MarketplaceEmailService($marketplace);
            $emailService->sendAdminNotification(
                slug: 'admin_new_order',
                settingKey: 'orders_email',
                variables: [
                    'order_number' => $order->order_number ?? $order->id,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'total_amount' => number_format((float) ($order->total ?? 0), 2),
                    'currency' => $order->currency ?? 'RON',
                    'tickets_count' => $order->tickets()->count(),
                    'event_name' => $eventTitle,
                    'view_url' => $viewUrl,
                ],
                fallbackSubject: '[Admin] Comandă nouă: ' . ($order->order_number ?? $order->id) . ' · ' . ($eventTitle ?: 'eveniment'),
                fallbackHtml: $adminHtml,
            );
        } catch (\Throwable $e) {
            Log::warning('Admin order notification failed: ' . $e->getMessage(), ['order_id' => $order->id]);
        }
    }

    /**
     * Send individual ticket emails to beneficiaries (attendees with a different email from the order customer)
     */
    /**
     * Note for mailboxes that hide images by default (Yahoo and its sister
     * domains): the QR codes are images, so tell the reader how to show them.
     * Plain text, so it's visible exactly when the images are not.
     */
    private function hiddenImagesNotice(?string $email, bool $mentionDownload = true): string
    {
        $domain = strtolower(substr(strrchr((string) $email, '@') ?: '', 1));
        $isYahoo = $domain !== '' && (
            preg_match('/^yahoo\.[a-z.]+$/', $domain) || in_array($domain, ['ymail.com', 'rocketmail.com'], true)
        );
        if (!$isYahoo) {
            return '';
        }

        $text = 'Nu vezi codurile QR? Yahoo Mail ascunde uneori imaginile. '
            . 'Apasă pe <strong>„Afișează imaginile”</strong> (sau „Show images”), deasupra mesajului, '
            . 'ori activează afișarea imaginilor din setările Yahoo Mail.';
        if ($mentionDownload) {
            $text .= ' Poți folosi și butonul <strong>„Descarcă biletele”</strong> din acest email.';
        }

        return '<div style="background:#fff8e6;border:1px solid #f5d27a;border-radius:10px;padding:14px 18px;margin:0 0 20px;'
            . 'font-size:14px;line-height:1.5;color:#5c4400;">' . $text . '</div>';
    }

    public function sendBeneficiaryEmails(Order $order): void
    {
        $marketplace = $order->marketplaceClient;
        if (!$marketplace) {
            return;
        }

        $order->load(['tickets.marketplaceEvent', 'tickets.marketplaceTicketType']);
        $customerEmail = strtolower(trim($order->customer_email ?? ''));
        $marketplaceName = $marketplace->name;
        $sentEmails = []; // Track already-sent emails to avoid duplicates

        foreach ($order->tickets as $ticket) {
            $attendeeEmail = strtolower(trim($ticket->attendee_email ?? ''));

            // Skip tickets without attendee email or where attendee = customer
            if (!$attendeeEmail || $attendeeEmail === $customerEmail || isset($sentEmails[$attendeeEmail])) {
                continue;
            }

            $event = $ticket->marketplaceEvent;
            $eventName = $event->name ?? 'Eveniment';
            $eventDate = $event?->starts_at?->format('d.m.Y') ?? '';
            $eventStartTime = $event?->starts_at?->format('H:i') ?? '';
            $venueName = $event->venue_name ?? '';
            $venueCity = $event->venue_city ?? '';
            $attendeeName = $ticket->attendee_name ?? 'Participant';
            $ticketTypeName = $ticket->marketplaceTicketType?->name ?? 'Bilet';
            $ticketCode = $ticket->code ?? $ticket->barcode ?? '';
            $ticketSeries = $ticket->meta['ticket_series'] ?? null;
            $seatDetails = $ticket->getSeatDetails();

            // Quiet zone inside the image so the code still scans in dark mode
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
                'size' => '300x300',
                'data' => $ticket->getVerifyUrl(),
                'color' => '000000',
                'bgcolor' => 'ffffff',
                'qzone' => '4',
                'margin' => '0',
                'format' => 'png',
            ]);

            $locationLine = '';
            $locationParts = array_filter([$venueName, $venueCity]);
            if ($locationParts) {
                $locationLine = '<p style="margin:0 0 4px;font-size:14px;color:#b0b0cc;">' . e(implode(', ', $locationParts)) . '</p>';
            }

            $dateLine = '';
            $dateParts = [];
            if ($eventDate) $dateParts[] = $eventDate;
            if ($eventStartTime) $dateParts[] = 'Ora: ' . $eventStartTime;
            if ($dateParts) {
                $dateLine = '<p style="margin:0;font-size:14px;color:#b0b0cc;">' . e(implode(' | ', $dateParts)) . '</p>';
            }

            $seatLine = '';
            if ($seatDetails) {
                $sp = [];
                if (!empty($seatDetails['section_name'])) $sp[] = $seatDetails['section_name'];
                if (!empty($seatDetails['row_label'])) $sp[] = 'Rând ' . $seatDetails['row_label'];
                if (!empty($seatDetails['seat_number'])) $sp[] = 'Loc ' . $seatDetails['seat_number'];
                if ($sp) {
                    $seatLine = '<tr><td style="padding:3px 12px 3px 0;color:#888;">Loc:</td><td style="padding:3px 0;font-weight:600;">' . e(implode(' / ', $sp)) . '</td></tr>';
                }
            }

            $seriesLine = '';
            if ($ticketSeries) {
                $seriesLine = '<tr><td style="padding:3px 12px 3px 0;color:#888;">Serie:</td><td style="padding:3px 0;font-weight:600;font-family:monospace;">' . e($ticketSeries) . '</td></tr>';
            }

            $seriesQrLine = $ticketSeries ? '<p style="margin:2px 0 0;font-size:11px;color:#888;font-family:monospace;">Serie: ' . e($ticketSeries) . '</p>' : '';

            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
                . '<body style="margin:0;padding:0;background:#f4f4f8;font-family:Arial,Helvetica,sans-serif;">'
                . '<div style="max-width:640px;margin:0 auto;padding:24px 16px;">'
                . '<div style="text-align:center;padding:20px 0;"><h1 style="margin:0;font-size:24px;color:#1a1a2e;">' . e($marketplaceName) . '</h1></div>'
                . '<div style="background:#ffffff;border-radius:12px;padding:24px;margin-bottom:20px;">'
                . '<p style="margin:0 0 12px;font-size:16px;color:#333;">Salut, <strong>' . e($attendeeName) . '</strong>!</p>'
                . '<p style="margin:0 0 16px;font-size:15px;color:#555;">Ai primit un bilet pentru evenimentul de mai jos. Prezintă codul QR la intrare.</p>'
                . '</div>'
                . $this->hiddenImagesNotice($attendeeEmail, false)
                . '<div style="margin-bottom:20px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;">'
                . '<div style="background:#1a1a2e;color:#ffffff;padding:20px 24px;">'
                . '<h2 style="margin:0 0 8px;font-size:20px;font-weight:700;">' . e($eventName) . '</h2>'
                . $locationLine . $dateLine
                . '</div>'
                . '<table style="width:100%;" cellpadding="0" cellspacing="0"><tr>'
                . '<td style="padding:20px 20px 20px 24px;width:180px;vertical-align:top;text-align:center;">'
                . '<img src="' . $qrUrl . '" alt="QR Code" width="180" height="180" style="display:block;width:180px;height:180px;background:#ffffff;" />'
                . '<p style="margin:6px 0 0;font-size:12px;color:#666;font-family:monospace;">' . e($ticketCode) . '</p>'
                . $seriesQrLine
                . '</td>'
                . '<td style="padding:20px 24px 20px 0;vertical-align:top;">'
                . '<p style="margin:0 0 6px;font-size:16px;font-weight:700;color:#1a1a2e;">' . e($ticketTypeName) . '</p>'
                . '<table style="border-collapse:collapse;font-size:14px;color:#333;" cellpadding="0" cellspacing="0">'
                . '<tr><td style="padding:3px 12px 3px 0;color:#888;">Beneficiar:</td><td style="padding:3px 0;font-weight:600;">' . e($attendeeName) . '</td></tr>'
                . $seriesLine
                . $seatLine
                . '</table>'
                . '</td>'
                . '</tr></table>'
                . '</div>'
                . '<div style="text-align:center;padding:16px 0;font-size:12px;color:#999;"><p style="margin:0;">Acest email a fost trimis de ' . e($marketplaceName) . '</p></div>'
                . '</div></body></html>';

            try {
                $this->sendMarketplaceEmail($marketplace, $attendeeEmail, $attendeeName, "Biletul tău pentru {$eventName}", $html, [
                    'order_id' => $order->id,
                    'template_slug' => 'beneficiary_ticket',
                ]);
                $sentEmails[$attendeeEmail] = true;
            } catch (\Throwable $e) {
                Log::channel('marketplace')->error('Failed to send beneficiary email', [
                    'order_id' => $order->id,
                    'attendee_email' => $attendeeEmail,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Handle payment callback for service orders (SVC- prefix)
     */
    protected function handleServiceOrderCallback(array $result, \App\Models\MarketplaceClient $client, string $reference): \Illuminate\Http\Response
    {
        $serviceOrder = \App\Models\ServiceOrder::where('order_number', $reference)
            ->where('marketplace_client_id', $client->id)
            ->first();

        if (! $serviceOrder) {
            Log::channel('marketplace')->error('ServiceOrder not found for callback', [
                'reference' => $reference,
                'client_id' => $client->id,
            ]);
            return $this->netopiaResponse(0); // ACK to avoid retries
        }

        if ($result['status'] === 'success') {
            // Idempotency: don't process twice
            if ($serviceOrder->payment_status === \App\Models\ServiceOrder::PAYMENT_PAID) {
                return $this->netopiaResponse(0);
            }

            $serviceOrder->payment_method = 'card'; // confirmed by the card processor
            $serviceOrder->markAsPaid($result['transaction_id'] ?? $result['payment_id'] ?? null);
            $serviceOrder->activate(); // marks event as featured

            Log::channel('marketplace')->info('ServiceOrder payment confirmed and activated', [
                'order_number' => $reference,
                'client_id'    => $client->id,
            ]);
        } else {
            $serviceOrder->update([
                'payment_status' => \App\Models\ServiceOrder::PAYMENT_FAILED,
            ]);

            Log::channel('marketplace')->warning('ServiceOrder payment failed', [
                'order_number' => $reference,
                'status'       => $result['status'],
            ]);
        }

        return $this->netopiaResponse(0);
    }

    /**
     * Award XP for ticket purchase (and first purchase bonus)
     */
    protected function awardPurchaseXp(Order $order): void
    {
        // Only award XP if we have a marketplace customer
        if (!$order->marketplace_customer_id || !$order->marketplace_client_id) {
            return;
        }

        try {
            $experienceService = app(ExperienceService::class);
            $customerId = $order->marketplace_customer_id;
            $marketplaceClientId = $order->marketplace_client_id;
            $purchaseAmount = (float) $order->total;

            // Award ticket_purchase XP (based on amount spent)
            $experienceService->awardActionXpForMarketplace(
                $marketplaceClientId,
                $customerId,
                ExperienceAction::ACTION_TICKET_PURCHASE,
                $purchaseAmount,
                [
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'description' => [
                        'en' => "Ticket purchase - Order #{$order->order_number}",
                        'ro' => "Achiziție bilete - Comanda #{$order->order_number}",
                    ],
                ]
            );

            // Check for first purchase bonus
            $previousOrders = Order::where('marketplace_customer_id', $customerId)
                ->where('marketplace_client_id', $marketplaceClientId)
                ->where('id', '!=', $order->id)
                ->where('payment_status', 'paid')
                ->count();

            if ($previousOrders === 0) {
                // This is their first successful purchase - award first_purchase bonus
                $experienceService->awardActionXpForMarketplace(
                    $marketplaceClientId,
                    $customerId,
                    ExperienceAction::ACTION_FIRST_PURCHASE,
                    $purchaseAmount,
                    [
                        'reference_type' => Order::class,
                        'reference_id' => $order->id,
                        'description' => [
                            'en' => "First purchase bonus",
                            'ro' => "Bonus primă achiziție",
                        ],
                    ]
                );
            }

            Log::channel('marketplace')->info('XP awarded for purchase', [
                'order_id' => $order->id,
                'customer_id' => $customerId,
                'amount' => $purchaseAmount,
                'is_first_purchase' => $previousOrders === 0,
            ]);

        } catch (\Exception $e) {
            // Log but don't fail the payment callback for XP issues
            Log::channel('marketplace')->warning('Failed to award XP for purchase', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
