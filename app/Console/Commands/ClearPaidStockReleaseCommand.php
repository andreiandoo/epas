<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

/**
 * Paid orders that still carry meta.stock_released_at: they expired, gave their stock and seats
 * back, then the payment landed and revalidated them (before the late-payment refund existed).
 * Their tickets are valid, so the marker is wrong: a later refund/cancel would skip the stock
 * release. Run after tickets:audit-quota-sold and seating:fix-orphaned-available-seats, which
 * put the counters and seats back; this only moves the marker aside (kept as stock_released_was).
 */
class ClearPaidStockReleaseCommand extends Command
{
    protected $signature = 'orders:clear-paid-stock-release {--apply : Write the change (default is a dry run)}';

    protected $description = 'Clear the stock-released marker on orders that ended up paid';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $orders = Order::where('payment_status', 'paid')
            ->whereNotNull('meta->stock_released_at')
            ->get(['id', 'order_number', 'status', 'meta']);

        $this->info(($apply ? 'Clearing' : 'Would clear') . " marker on {$orders->count()} paid orders.");

        foreach ($orders as $order) {
            $meta = $order->meta ?? [];
            $this->line("  {$order->order_number} ({$order->status}) released {$meta['stock_released_at']}");
            if (!$apply) {
                continue;
            }
            $meta['stock_released_was'] = $meta['stock_released_at'];
            unset($meta['stock_released_at']);
            $order->meta = $meta;
            $order->saveQuietly();
        }

        if (!$apply) {
            $this->comment('Dry run. Add --apply to write.');
        }

        return self::SUCCESS;
    }
}
