<?php

namespace App\Services\Orders;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Order;
use App\Services\GiftCards\GiftCardEmail;

/**
 * "Your payment arrived after the reservation expired, the money is coming back" — sent when a
 * processor confirms a payment for an order that was no longer reserved (no tickets are issued,
 * the payment is refunded automatically). Same frame as the other marketplace emails.
 */
class LatePaymentRefundEmail extends GiftCardEmail
{
    public const SLUG = 'late_payment_refund';

    public function send(Order $order, bool $refunded): void
    {
        $client = $order->marketplaceClient;
        $email = (string) $order->customer_email;
        if (! $client || $email === '') {
            return;
        }

        $event = $order->event ?? $order->tickets()->with('event')->first()?->event;
        $title = $event ? ($event->getTranslation('title', 'ro') ?: (string) $event->getTranslation('title', 'en')) : '';
        $amount = $this->money($order->total, $order->currency);
        $firstName = trim(explode(' ', (string) $order->customer_name)[0] ?? '');

        $subject = 'Plata pentru comanda ' . $order->order_number . ' îți este returnată';
        $body = $this->title('Plata a ajuns după expirarea rezervării')
            . $this->p('Salut' . ($firstName !== '' ? ', ' . e($firstName) : '') . '! Plata ta de <b>' . $amount . '</b>'
                . ($title !== '' ? ' pentru <b>' . e($title) . '</b>' : '')
                . ' a fost confirmată de bancă după ce rezervarea biletelor expirase, așa că biletele nu au fost emise.')
            . $this->p($refunded
                ? 'Am inițiat deja returnarea integrală a sumei. Banii apar în cont în câteva zile lucrătoare, în funcție de bancă.'
                : 'Îți returnăm integral suma în cel mai scurt timp; te anunțăm când returnarea e făcută.')
            . ($event ? $this->button($this->domain($client) . '/bilete/' . rawurlencode((string) $event->slug), 'Vezi evenimentul') : '')
            . $this->small('Comanda ' . e($order->order_number) . '. Nu e nevoie să faci nimic pentru returnare.');

        BaseController::sendViaMarketplace($client, $email, (string) ($order->customer_name ?? ''), $subject,
            $this->layout($client, $body), [
                'template_slug' => self::SLUG,
                'marketplace_customer_id' => $order->marketplace_customer_id,
            ]);
    }
}
