<?php

namespace App\Services\GiftCards;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplaceGiftCard;
use App\Models\Order;

/** Emailurile cardului cadou: confirmarea pentru cumpărător, cardul pentru destinatar, reamintirea de expirare. */
class GiftCardEmail
{
    public function confirmation(Order $order): void
    {
        $client = $order->marketplaceClient;
        $cards = MarketplaceGiftCard::where('purchase_order_id', $order->id)->get();
        if (!$client || !$order->customer_email || $cards->isEmpty()) {
            return;
        }

        $isTest = $order->payment_status === 'test';
        $rows = $cards->map(function (MarketplaceGiftCard $c) {
            $when = $c->scheduled_delivery_at && $c->scheduled_delivery_at->isFuture()
                ? 'pleacă pe ' . $c->scheduled_delivery_at->timezone('Europe/Bucharest')->format('d.m.Y, H:i')
                : 'a plecat acum';

            return '<tr><td style="padding:8px 0;border-bottom:1px solid #e2e8f0">' . $this->money($c->initial_amount, $c->currency)
                . ' pentru <b>' . e($c->recipient_name ?: $c->recipient_email) . '</b> (' . e($c->recipient_email) . ')</td>'
                . '<td style="padding:8px 0;border-bottom:1px solid #e2e8f0;text-align:right;color:#64748b">' . e($when) . '</td></tr>';
        })->implode('');

        $html = $this->layout($client,
            '<h1 style="font-size:22px;color:#1e293b;margin:0 0 12px">Mulțumim pentru cardul cadou</h1>'
            . '<p style="color:#475569">Salut ' . e($order->customer_name ?: '') . ', comanda ' . e($order->order_number) . ' (' . $this->money($order->total, $order->currency) . ') este plătită.</p>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;color:#1e293b">' . $rows . '</table>'
            . '<p style="color:#475569;font-size:14px;margin-top:16px">Destinatarul primește pe email codul cardului și PIN-ul. Cardul e valabil 12 luni de la cumpărare, pentru biletele la evenimentele de pe ' . e($client->name) . '.</p>'
        );

        BaseController::sendViaMarketplace($client, $order->customer_email, (string) ($order->customer_name ?: 'Client'),
            ($isTest ? '[TEST] ' : '') . 'Cardul tău cadou ' . $client->name . ' · comanda ' . $order->order_number, $html, [
                'marketplace_customer_id' => $order->marketplace_customer_id,
                'order_id'                => $order->id,
                'template_slug'           => 'ticket_purchase',
            ]);
    }

    public function delivery(MarketplaceGiftCard $card): void
    {
        $client = $card->marketplaceClient;
        if (!$client || !$card->recipient_email) {
            return;
        }
        $domain = $this->domain($client);
        $from = $card->purchaser_name ?: 'Cineva drag';
        $message = $card->personal_message
            ? '<div style="background:#fbeff1;border-radius:12px;padding:16px;margin:16px 0;color:#1e293b;font-style:italic">„' . nl2br(e($card->personal_message)) . '”<div style="font-style:normal;color:#a51c30;font-weight:700;margin-top:8px">' . e($from) . '</div></div>'
            : '';

        $html = $this->layout($client,
            '<h1 style="font-size:22px;color:#1e293b;margin:0 0 12px">Ai primit un card cadou de ' . $this->money($card->initial_amount, $card->currency) . '</h1>'
            . '<p style="color:#475569">' . e($card->recipient_name ? 'Salut ' . $card->recipient_name . ', ' : '') . e($from) . ' ți-a trimis un card cadou pentru biletele de pe ' . e($client->name) . '.</p>'
            . $message
            . '<div style="background:#1e293b;border-radius:16px;padding:22px;color:#fff;text-align:center;margin:18px 0">'
            . '<div style="font-size:12px;letter-spacing:.1em;text-transform:uppercase;opacity:.7">Codul cardului</div>'
            . '<div style="font-family:monospace;font-size:24px;font-weight:700;letter-spacing:2px;margin:6px 0">' . e($card->code) . '</div>'
            . '<div style="font-size:14px;opacity:.85">PIN: <b style="font-family:monospace;font-size:16px">' . e($card->pin) . '</b></div>'
            . '</div>'
            . '<p style="color:#475569;font-size:14px">Cum îl folosești: alegi biletele pe ' . e($client->name) . ', iar la plată scrii codul și PIN-ul la „Card cadou”. Dacă valoarea biletelor e mai mare, diferența o plătești cu cardul bancar; dacă e mai mică, restul rămâne pe card.</p>'
            . '<p style="margin:20px 0"><a href="' . e($domain) . '/evenimente" style="background:#a51c30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:700">Alege un eveniment</a></p>'
            . '<p style="color:#94a3b8;font-size:13px">Valabil până la ' . $card->expires_at->format('d.m.Y') . '. Păstrează codul și PIN-ul: oricine le are poate folosi cardul.</p>'
        );

        BaseController::sendViaMarketplace($client, $card->recipient_email, (string) ($card->recipient_name ?: ''),
            ($card->metadata['test'] ?? false ? '[TEST] ' : '') . $from . ' ți-a trimis un card cadou ' . $client->name, $html, [
                'template_slug' => 'gift_card_delivery',
            ]);
    }

    public function expiryReminder(MarketplaceGiftCard $card): void
    {
        $client = $card->marketplaceClient;
        $email = $card->recipient?->email ?: $card->recipient_email;
        if (!$client || !$email || (float) $card->balance <= 0) {
            return;
        }

        $html = $this->layout($client,
            '<h1 style="font-size:22px;color:#1e293b;margin:0 0 12px">Cardul tău cadou expiră în curând</h1>'
            . '<p style="color:#475569">Pe cardul ' . e($card->masked_code) . ' mai ai ' . $this->money($card->balance, $card->currency) . ', valabili până la ' . $card->expires_at->format('d.m.Y') . '. După această dată, suma rămasă nu se mai poate folosi.</p>'
            . '<p style="margin:20px 0"><a href="' . e($this->domain($client)) . '/evenimente" style="background:#a51c30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:700">Alege un eveniment</a></p>'
        );

        BaseController::sendViaMarketplace($client, $email, (string) ($card->recipient_name ?: ''),
            'Cardul tău cadou ' . $client->name . ' expiră pe ' . $card->expires_at->format('d.m.Y'), $html, [
                'template_slug' => 'gift_card_delivery',
            ]);
    }

    protected function layout($client, string $body): string
    {
        return '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#fff">' . $body
            . '<p style="color:#94a3b8;font-size:12px;margin-top:24px">' . e($client->name) . '</p></div>';
    }

    protected function money($amount, ?string $currency): string
    {
        return number_format((float) $amount, 2, ',', '.') . ' ' . (($currency ?: 'RON') === 'RON' ? 'lei' : $currency);
    }

    protected function domain($client): string
    {
        $domain = rtrim((string) $client->domain, '/');

        return $domain !== '' && !str_starts_with($domain, 'http') ? 'https://' . $domain : $domain;
    }
}
