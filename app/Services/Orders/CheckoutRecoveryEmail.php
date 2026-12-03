<?php

namespace App\Services\Orders;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\Order;
use App\Services\GiftCards\GiftCardEmail;

/**
 * "Your order did not go through" email, for an order that expired at payment or that the
 * bank refused. Same frame as the other marketplace emails (inherited from GiftCardEmail).
 * The link carries utm_campaign=checkout_recovery, so the recovered orders show up in the
 * event analytics under the Email source.
 */
class CheckoutRecoveryEmail extends GiftCardEmail
{
    public const SLUG = 'checkout_recovery';

    /** What the bank said, in a reason we can explain; null = do not write (suspected fraud). */
    public static function reason(Order $order): ?string
    {
        if ($order->status === 'expired') {
            return 'expired';
        }

        $error = mb_strtolower((string) $order->payment_error);

        return match (true) {
            str_contains($error, 'frauda'), str_contains($error, 'fraud') => null,
            str_contains($error, '3d') => '3ds',
            str_contains($error, 'fonduri'), str_contains($error, 'limita') => 'funds',
            default => 'declined',
        };
    }

    public function send(Order $order, Event $event, string $reason): bool
    {
        $client = $order->marketplaceClient;
        $email = (string) $order->customer_email;
        if (! $client || $email === '') {
            return false;
        }

        [$subject, $html] = $this->build($order, $event, $reason);

        BaseController::sendViaMarketplace($client, $email, (string) ($order->customer_name ?? ''), $subject, $html, [
            'template_slug' => self::SLUG,
            'marketplace_customer_id' => $order->marketplace_customer_id,
        ]);

        return true;
    }

    /** @return array{0: string, 1: string} subject and HTML */
    public function build(Order $order, Event $event, string $reason): array
    {
        $client = $order->marketplaceClient;
        $title = $event->getTranslation('title', 'ro') ?: (string) $event->getTranslation('title', 'en');
        $firstName = trim(explode(' ', (string) $order->customer_name)[0] ?? '');
        $hello = 'Salut' . ($firstName !== '' ? ', ' . e($firstName) : '') . '!';
        $url = $this->domain($client) . '/bilete/' . rawurlencode((string) $event->slug)
            . '?utm_source=email&utm_medium=email&utm_campaign=checkout_recovery';

        [$subject, $lead, $tip] = match ($reason) {
            '3ds' => [
                'Plata pentru ' . $title . ' nu s-a confirmat',
                'Banca nu a confirmat plata la pasul de securitate (3-D Secure), așa că biletele pentru <b>' . e($title) . '</b> nu au fost emise și nu ți s-a luat niciun ban.',
                'Se întâmplă des când plătești din aplicația Facebook sau Instagram. Deschide linkul în Safari sau Chrome și ține aplicația băncii la îndemână pentru confirmare.',
            ],
            'funds' => [
                'Plata pentru ' . $title . ' a fost refuzată',
                'Banca a refuzat plata pentru <b>' . e($title) . '</b> din cauza fondurilor sau a limitei cardului, așa că biletele nu au fost emise.',
                'Poți încerca cu alt card, cu Apple Pay sau Google Pay.',
            ],
            'declined' => [
                'Plata pentru ' . $title . ' nu a trecut',
                'Banca a refuzat plata pentru <b>' . e($title) . '</b>, așa că biletele nu au fost emise și nu ți s-a luat niciun ban.',
                'Verifică datele cardului sau încearcă alt card, Apple Pay ori Google Pay.',
            ],
            default => [
                'Comanda pentru ' . $title . ' nu s-a finalizat',
                'Ai început o comandă pentru <b>' . e($title) . '</b>, dar plata nu s-a finalizat, așa că rezervarea biletelor a expirat.',
                'Biletele încă se vând, dar locurile nu mai sunt ținute pentru tine.',
            ],
        };

        $body = $this->title(e($subject))
            . $this->p($hello . ' ' . $lead)
            . $this->p(e($tip))
            . $this->button($url, 'Reia comanda')
            . $this->small('Primești acest email o singură dată pentru această comandă, începută pe ' . e($client->name) . '. Dacă ai cumpărat între timp, poți să-l ignori.');

        return [$subject, $this->layout($client, $body)];
    }
}
