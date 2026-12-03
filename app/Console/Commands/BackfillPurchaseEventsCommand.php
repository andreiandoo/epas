<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Platform\CoreCustomerEvent;
use App\Support\Analytics\UserAgentInfo;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The purchase in the analytics tables came only from the browser (thank-you page), so ad
 * blockers, a closed tab or the app lost ~20% of the paid orders: every conversion rate and
 * source split was understated. Paid online orders still without a purchase row 15 minutes
 * after payment get one here, with the buyer's visitor id and the source of their last visit.
 * Nothing is sent to Meta / GA4 / TikTok (the order observer already sends the server Purchase).
 */
class BackfillPurchaseEventsCommand extends Command
{
    protected $signature = 'analytics:backfill-purchases {--hours=48 : How far back to look} {--dry-run}';

    protected $description = 'Add the analytics purchase row for paid online orders the browser never reported';

    private const COPY_FROM_VISIT = [
        'session_id', 'channel', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'gclid', 'fbclid', 'ttclid', 'li_fat_id', 'fbc', 'fbp', 'device_type', 'device_brand', 'browser', 'browser_version',
        'os', 'os_version', 'country_code', 'region', 'city', 'latitude', 'longitude',
    ];

    public function handle(): int
    {
        $from = now()->subHours(max(1, (int) $this->option('hours')));
        $until = now()->subMinutes(15);
        $dry = (bool) $this->option('dry-run');
        $added = 0;

        Order::query()
            ->whereIn('source', ['marketplace', 'marketplace_free'])
            ->whereIn('payment_status', ['paid', 'free'])
            ->whereNotNull('marketplace_client_id')
            ->whereBetween('paid_at', [$from, $until])
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('core_customer_events')
                    ->whereColumn('core_customer_events.order_id', 'orders.id')
                    ->where('core_customer_events.event_type', 'purchase');
            })
            ->orderBy('id')
            ->chunkById(200, function ($orders) use ($dry, &$added) {
                foreach ($orders as $order) {
                    $row = $this->rowFor($order);
                    if ($row === null) {
                        continue;
                    }
                    if (! $dry) {
                        // forceFill: created_at = payment time, so the purchase lands in the right day
                        (new CoreCustomerEvent())->forceFill($row)->save();
                    }
                    $added++;
                }
            });

        $this->info(($dry ? '[dry-run] ' : '') . "Purchases added: {$added}");

        return self::SUCCESS;
    }

    protected function rowFor(Order $order): ?array
    {
        $eventId = $order->event_id
            ?? $order->marketplace_event_id
            ?? $order->tickets()->whereNotNull('event_id')->value('event_id');
        if (! $eventId) {
            return null;
        }

        $meta = is_array($order->meta) ? $order->meta : [];
        $visitorId = $meta['visitor_id'] ?? null;

        // The buyer's last recorded step before paying: same session and traffic source
        $visit = $visitorId
            ? CoreCustomerEvent::where('visitor_id', $visitorId)
                ->where('marketplace_client_id', $order->marketplace_client_id)
                ->where('created_at', '<=', $order->paid_at)
                ->orderByDesc('id')
                ->first()
            : null;

        $row = [
            'marketplace_client_id' => $order->marketplace_client_id,
            'marketplace_event_id' => $eventId,
            'visitor_id' => $visitorId ?: 'order-' . $order->id,
            'session_id' => (string) Str::uuid(),
            'event_type' => CoreCustomerEvent::TYPE_PURCHASE,
            'event_category' => CoreCustomerEvent::CATEGORY_ECOMMERCE,
            'event_action' => 'server_backfill',
            'order_id' => $order->id,
            'event_value' => (float) $order->total,
            'currency' => $order->currency ?? 'RON',
            'channel' => $order->channel ?: 'marketplace',
            'occurred_at' => $order->paid_at,
            'created_at' => $order->paid_at,
            'updated_at' => now(),
        ];

        if ($visit) {
            foreach (self::COPY_FROM_VISIT as $column) {
                if ($visit->{$column} !== null && $visit->{$column} !== '') {
                    $row[$column] = $visit->{$column};
                }
            }
        } else {
            $ua = UserAgentInfo::parse($meta['client_user_agent'] ?? '');
            $row += [
                'device_type' => $ua['device_type'],
                'device_brand' => $ua['device_brand'],
                'browser' => $ua['browser'],
                'browser_version' => $ua['browser_version'],
                'os' => $ua['os'],
                'os_version' => $ua['os_version'],
            ];
        }

        return $row;
    }
}
