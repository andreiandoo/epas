<?php

namespace App\Services\Passes;

use App\Http\Controllers\Api\MarketplaceClient\PaymentController;
use App\Models\Event;
use App\Models\MarketplacePass;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Biletele cadou ale abonamentului (ex. petrecerea de Crăciun): la activare,
 * fiecare abonament primește N bilete de 0 lei la evenimentul ales. Nu scad
 * intrări din abonament. Comanda are sursa rezervărilor, deci e exclusă din
 * vânzări și deconturi la fel ca ele.
 */
class PassGifts
{
    public const ORDER_TYPE = 'pass_gift';

    public static function isGiftOrder(Order $order): bool
    {
        return ($order->meta['order_type'] ?? null) === self::ORDER_TYPE;
    }

    /** Emite cadourile pentru abonamentele active ale comenzii. Sigur de apelat de mai multe ori. */
    public static function issueForOrder(Order $passOrder): void
    {
        $passes = MarketplacePass::where('order_id', $passOrder->id)->where('status', 'active')->get();

        foreach ($passes as $pass) {
            try {
                $gift = self::issue($pass);
                if ($gift) {
                    app(PaymentController::class)->sendOrderConfirmationEmail($gift->fresh());
                }
            } catch (\Throwable $e) {
                Log::channel('marketplace')->error('Pass gift failed', ['pass_id' => $pass->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** Comanda cu biletele cadou; null dacă abonamentul nu are cadou sau l-a primit deja. */
    public static function issue(MarketplacePass $pass): ?Order
    {
        return DB::transaction(function () use ($pass) {
            $pass = MarketplacePass::where('id', $pass->id)->lockForUpdate()->first();
            $product = $pass?->product;
            if (!$pass || $pass->status !== 'active' || !$product || !$product->hasGift() || !empty($pass->meta['gift_order_id'])) {
                return null;
            }

            $event = Event::find($product->gift_event_id);
            $type = TicketType::where('id', $product->gift_ticket_type_id)->where('event_id', $product->gift_event_id)->lockForUpdate()->first();
            $customer = $pass->customer;
            if (!$event || !$type || !$customer || $event->is_cancelled) {
                self::mark($pass, ['gift_error' => 'Evenimentul sau tipul de bilet cadou nu mai există.']);

                return null;
            }

            $quantity = (int) $product->gift_tickets;
            try {
                app(PassReservations::class)->takeStock($event, $type, $quantity);
            } catch (\DomainException $e) {
                self::mark($pass, ['gift_error' => 'Nu mai erau locuri la evenimentul cadou.']);

                return null;
            }

            $isTest = !empty($pass->meta['test']);
            $order = Order::create([
                'marketplace_client_id'    => $pass->marketplace_client_id,
                'marketplace_organizer_id' => $event->marketplace_organizer_id,
                'marketplace_customer_id'  => $customer->id,
                'tenant_id'                => $event->tenant_id,
                'event_id'                 => $event->id,
                'order_number'             => 'CAD-' . strtoupper(Str::random(8)),
                'status'                   => 'completed',
                'payment_status'           => 'free',
                'paid_at'                  => now(),
                'subtotal'                 => 0,
                'discount_amount'          => 0,
                'commission_rate'          => 0,
                'commission_amount'        => 0,
                'total'                    => 0,
                'currency'                 => $pass->currency,
                'source'                   => PassReservations::SOURCE,
                'customer_email'           => $customer->email,
                'customer_name'            => trim($customer->first_name . ' ' . $customer->last_name),
                'customer_phone'           => $customer->phone,
                'meta'                     => [
                    'order_type' => self::ORDER_TYPE,
                    'pass_gift'  => $pass->id,
                    'pass_code'  => $pass->code,
                    'pass_test'  => $isTest,
                ],
            ]);

            $item = $order->items()->create([
                'ticket_type_id' => $type->id,
                'name'           => $type->name,
                'quantity'       => $quantity,
                'unit_price'     => 0,
                'total'          => 0,
                'meta'           => ['event_id' => $event->id, 'pass_gift' => $pass->id],
            ]);

            for ($i = 0; $i < $quantity; $i++) {
                Ticket::create([
                    'marketplace_client_id'   => $pass->marketplace_client_id,
                    'tenant_id'               => $event->tenant_id,
                    'order_id'                => $order->id,
                    'order_item_id'           => $item->id,
                    'event_id'                => $event->id,
                    'ticket_type_id'          => $type->id,
                    'marketplace_customer_id' => $customer->id,
                    'code'                    => strtoupper(Str::random(8)),
                    'barcode'                 => Str::uuid()->toString(),
                    'status'                  => 'valid',
                    'price'                   => 0,
                    // nu pass_id: biletele cadou nu ocupă plafonul pentru abonați
                    'meta'                    => ['pass_gift' => $pass->id, 'pass_code' => $pass->code],
                ]);
            }

            self::mark($pass, ['gift_order_id' => $order->id, 'gift_error' => null]);

            return $order;
        });
    }

    /** Abonament anulat sau rambursat: biletele cadou nefolosite se anulează și locurile revin în stoc. */
    public static function cancelForOrder(Order $passOrder): void
    {
        $passes = MarketplacePass::where('order_id', $passOrder->id)->get();

        foreach ($passes as $pass) {
            $giftId = (int) ($pass->meta['gift_order_id'] ?? 0);
            if (!$giftId) {
                continue;
            }

            DB::transaction(function () use ($giftId) {
                $gift = Order::where('id', $giftId)->lockForUpdate()->first();
                if (!$gift || in_array($gift->status, ['cancelled', 'refunded'], true)) {
                    return;
                }

                $tickets = Ticket::where('order_id', $gift->id)->where('status', 'valid')->whereNull('checked_in_at')->get();
                foreach ($tickets->groupBy('ticket_type_id') as $typeId => $group) {
                    TicketType::where('id', $typeId)->where('quota_sold', '>=', $group->count())
                        ->decrement('quota_sold', $group->count());
                }
                Ticket::whereIn('id', $tickets->pluck('id'))->update(['status' => 'cancelled']);

                if (!Ticket::where('order_id', $gift->id)->where('status', 'valid')->exists()) {
                    $gift->update(['status' => 'cancelled']);
                }
            });
        }
    }

    protected static function mark(MarketplacePass $pass, array $values): void
    {
        $pass->update(['meta' => array_filter(array_merge((array) $pass->meta, $values), fn ($v) => $v !== null)]);
    }
}
