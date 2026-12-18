<?php

namespace App\Jobs;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\Order;
use App\Services\Passes\PassReservations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Spectacol amânat: abonații cu rezervare primesc noua dată și află că pot
 * anula oricând, iar intrările se întorc în abonament. Rezervarea rămâne valabilă.
 */
class NotifyPassReservationsPostponedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $eventId)
    {
    }

    public function handle(): void
    {
        $event = Event::find($this->eventId);
        if (!$event || !$event->is_postponed || $event->is_cancelled) {
            return;
        }

        $orders = Order::where('event_id', $event->id)
            ->where('source', PassReservations::SOURCE)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->get();

        foreach ($orders as $order) {
            try {
                $this->notify($order, $event);
            } catch (\Throwable $e) {
                Log::error('Pass reservation postpone notice failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }
    }

    protected function notify(Order $order, Event $event): void
    {
        $marketplace = $order->marketplaceClient;
        if (!$marketplace || !$order->customer_email) {
            return;
        }

        $title = (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en') ?: 'Spectacolul');
        $name = $order->customer_name ?: 'Client';
        $domain = rtrim((string) $marketplace->domain, '/');
        if ($domain !== '' && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }

        $start = PassReservations::isMoved($event) ? PassReservations::startsAt($event) : null;
        $when = $start
            ? 'Noua dată este <b>' . e($start->format('d.m.Y')) . ($start->format('H:i') !== '00:00' ? ', ora ' . e($start->format('H:i')) : '') . '</b>. Rezervarea ta rămâne valabilă pe noua dată.'
            : 'Noua dată urmează să fie anunțată. Rezervarea ta rămâne valabilă.';

        $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px">'
            . '<h1 style="font-size:20px;color:#1e293b">Spectacolul a fost amânat</h1>'
            . '<p style="font-size:15px;color:#475569">Salut ' . e($name) . ', spectacolul <b>' . e($title) . '</b>'
            . ($event->event_date ? ' din ' . e($event->event_date->format('d.m.Y')) : '') . ' a fost amânat de organizator.</p>'
            . '<p style="font-size:15px;color:#475569">' . $when . '</p>'
            . '<p style="font-size:15px;color:#475569">Dacă nu poți ajunge, anulezi rezervarea din cont oricând până la spectacol, iar intrările se întorc în abonament.</p>'
            . '<p style="margin:20px 0"><a href="' . e($domain . '/cont/abonamente') . '" style="background:#A51C30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600">Rezervările mele</a></p>'
            . '<p style="font-size:13px;color:#94a3b8">' . e($marketplace->name) . '</p>'
            . '</div>';

        BaseController::sendViaMarketplace($marketplace, $order->customer_email, $name, 'Spectacol amânat: ' . $title, $html, [
            'marketplace_customer_id' => $order->marketplace_customer_id,
            'order_id'                => $order->id,
            'template_slug'           => 'event_postponed',
        ]);
    }
}
