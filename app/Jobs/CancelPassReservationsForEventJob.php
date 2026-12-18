<?php

namespace App\Jobs;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\MarketplacePassRedemption;
use App\Models\Order;
use App\Services\Passes\PassReservations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Spectacol anulat: rezervările din abonament se anulează una câte una, prin
 * model, ca să ruleze tot ce urmează (bilete anulate, locuri eliberate,
 * intrări întoarse în abonament). Rularea repetată nu face nimic în plus.
 */
class CancelPassReservationsForEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $eventId)
    {
    }

    public function handle(): void
    {
        $event = Event::find($this->eventId);
        if (!$event || !$event->is_cancelled) {
            return; // anularea a fost retrasă între timp
        }

        $orders = Order::where('event_id', $event->id)
            ->where('source', PassReservations::SOURCE)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->get();

        foreach ($orders as $order) {
            try {
                $entries = (int) MarketplacePassRedemption::where('order_id', $order->id)->whereNull('cancelled_at')->sum('quantity');
                $validUntil = MarketplacePassRedemption::where('order_id', $order->id)->with('pass:id,valid_until')->first()?->pass?->valid_until;

                $order->update([
                    'status'       => 'cancelled',
                    'cancelled_at' => now(),
                    'meta'         => array_merge($order->meta ?? [], ['cancel_reason' => 'event_cancelled']),
                ]);
                PassReservations::returnEntries($order);

                if ($entries > 0) {
                    $this->notify($order, $event, $entries, $validUntil);
                }
            } catch (\Throwable $e) {
                Log::error('Pass reservation cancel on event cancel failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }
    }

    protected function notify(Order $order, Event $event, int $entries, $validUntil): void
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
        $intrari = $entries === 1 ? 'Intrarea s-a întors' : "Cele {$entries} intrări s-au întors";
        $until = $validUntil ? ' până pe ' . $validUntil->format('d.m.Y') : '';

        $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px">'
            . '<h1 style="font-size:20px;color:#1e293b">Spectacolul a fost anulat</h1>'
            . '<p style="font-size:15px;color:#475569">Salut ' . e($name) . ', spectacolul <b>' . e($title) . '</b>'
            . ($event->event_date ? ' din ' . e($event->event_date->format('d.m.Y')) : '') . ' a fost anulat de organizator.</p>'
            . '<p style="font-size:15px;color:#475569">' . e($intrari) . ' în abonament. Le poți folosi la alt spectacol' . e($until) . '.</p>'
            . '<p style="margin:20px 0"><a href="' . e($domain . '/cont/abonamente') . '" style="background:#A51C30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600">Alege alt spectacol</a></p>'
            . '<p style="font-size:13px;color:#94a3b8">' . e($marketplace->name) . '</p>'
            . '</div>';

        BaseController::sendViaMarketplace($marketplace, $order->customer_email, $name, 'Spectacol anulat: ' . $title, $html, [
            'marketplace_customer_id' => $order->marketplace_customer_id,
            'order_id'                => $order->id,
            'template_slug'           => 'event_cancelled',
        ]);
    }
}
