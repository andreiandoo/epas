<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'orders:expire-pending';
    protected $description = 'Expire pending orders that have passed their expires_at time';

    public function handle(): int
    {
        $success = 0;
        $failed = 0;

        // Paid or refunded orders are never expired (expireIfDue skips them), so they are left out here instead of
        // being loaded and row-locked again on every run. In chunks, so a backlog does not sit in memory at once.
        Order::where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->where(fn ($q) => $q->whereNull('payment_status')->orWhereNotIn('payment_status', ['paid', 'refunded']))
            ->chunkById(200, function ($orders) use (&$success, &$failed) {
                foreach ($orders as $order) {
                    try {
                        if ($this->expireOrder($order)) {
                            $success++;
                        }
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::channel('marketplace')->error('Failed to expire order', [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        if ($success > 0 || $failed > 0) {
            $msg = "Expired {$success} pending orders" . ($failed > 0 ? " ({$failed} failed)" : '');
            Log::channel('marketplace')->info($msg);
            $this->info($msg . '.');
        }

        return self::SUCCESS;
    }

    protected function expireOrder(Order $order): bool
    {
        return $order->expireIfDue();
    }
}
