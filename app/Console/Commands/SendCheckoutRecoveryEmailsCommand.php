<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\Order;
use App\Services\Orders\CheckoutRecoveryEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * One email for an online order that expired at payment (~640 a month) or that the bank
 * refused (~190), 20 minutes to 6 hours after it ended. Off until "Comenzi neterminate"
 * is switched on in the marketplace Settings (settings.checkout_recovery.enabled).
 *
 * Not sent when: the buyer has since paid (or is paying) for the same event, the event is
 * past / cancelled / sold out, the bank flagged fraud, or the buyer already got one for the
 * same event in the last 7 days.
 */
class SendCheckoutRecoveryEmailsCommand extends Command
{
    protected $signature = 'orders:checkout-recovery {--marketplace= : Only this marketplace id} {--dry-run}';

    protected $description = 'Email buyers whose online order expired at payment or was refused by the bank';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $sent = 0;
        $skipped = [];
        // Buyer + event pairs handled in this run (a dry run marks nothing on the orders)
        $done = [];

        $clients = MarketplaceClient::query()
            ->when($this->option('marketplace'), fn ($q, $id) => $q->whereKey($id))
            ->get()
            // A dry run also covers marketplaces where it is still off: preview before switching it on
            ->filter(fn (MarketplaceClient $c) => $dry || (bool) data_get($c->settings, 'checkout_recovery.enabled', false));

        foreach ($clients as $client) {
            $orders = Order::query()
                ->where('marketplace_client_id', $client->id)
                ->where('source', 'marketplace')
                ->whereIn('status', ['expired', 'failed'])
                ->whereNotNull('customer_email')
                ->whereBetween('updated_at', [now()->subHours(6), now()->subMinutes(20)])
                // Newest attempt first: it carries the buyer's latest reason
                ->orderByDesc('id')
                ->get();

            foreach ($orders as $order) {
                $why = $this->skipReason($order);
                if ($why !== null) {
                    $skipped[$why] = ($skipped[$why] ?? 0) + 1;
                    continue;
                }

                $event = $this->eventOf($order);
                $reason = CheckoutRecoveryEmail::reason($order);
                $pair = mb_strtolower(trim((string) $order->customer_email)) . '|' . $event->id;
                if (isset($done[$pair])) {
                    $skipped['same_run'] = ($skipped['same_run'] ?? 0) + 1;
                    continue;
                }
                $done[$pair] = true;

                if (! $dry) {
                    try {
                        (new CheckoutRecoveryEmail())->send($order, $event, $reason);
                    } catch (\Throwable $e) {
                        Log::warning('Checkout recovery email failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                        continue;
                    }
                    // Marked on the order so it is never sent twice; quietly, no order observers
                    $meta = is_array($order->meta) ? $order->meta : [];
                    $meta['checkout_recovery'] = ['sent_at' => now()->toIso8601String(), 'reason' => $reason, 'event_id' => $event->id];
                    $order->meta = $meta;
                    $order->saveQuietly();
                }
                $sent++;
                $this->line(($dry ? '[dry-run] ' : '') . "#{$order->id} {$order->customer_email} · {$reason} · event {$event->id}");
            }
        }

        $this->info(($dry ? '[dry-run] ' : '') . "Sent: {$sent}" . ($skipped ? ' · skipped: ' . json_encode($skipped) : ''));

        return self::SUCCESS;
    }

    protected function eventOf(Order $order): ?Event
    {
        $eventId = $order->event_id ?? $order->tickets()->whereNotNull('event_id')->value('event_id');

        return $eventId ? Event::find($eventId) : null;
    }

    protected function skipReason(Order $order): ?string
    {
        $meta = is_array($order->meta) ? $order->meta : [];
        if (! empty($meta['checkout_recovery'])) {
            return 'already_sent';
        }
        if (CheckoutRecoveryEmail::reason($order) === null) {
            return 'fraud';
        }

        $event = $this->eventOf($order);
        if (! $event) {
            return 'no_event';
        }
        if ($event->is_cancelled || $event->is_sold_out || $event->isPast()) {
            return 'event_closed';
        }

        $email = mb_strtolower(trim((string) $order->customer_email));
        $sameEvent = fn () => Order::query()
            ->where('marketplace_client_id', $order->marketplace_client_id)
            ->whereRaw('LOWER(customer_email) = ?', [$email])
            ->where('id', '!=', $order->id)
            ->where(fn ($q) => $q->where('event_id', $event->id)
                ->orWhereHas('tickets', fn ($t) => $t->where('event_id', $event->id)));

        // Bought anyway (or is paying right now)
        if ($sameEvent()->where('created_at', '>=', $order->created_at)
            ->where(fn ($q) => $q->whereIn('payment_status', ['paid', 'free'])->orWhere('status', 'pending'))
            ->exists()) {
            return 'bought_after';
        }

        // One email per buyer and event every 7 days (several failed attempts in a row)
        if ($sameEvent()->where('updated_at', '>=', now()->subDays(7))
            ->whereNotNull('meta->checkout_recovery')
            ->exists()) {
            return 'recently_emailed';
        }

        return null;
    }
}
