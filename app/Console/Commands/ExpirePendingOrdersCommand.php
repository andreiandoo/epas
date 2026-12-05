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
        $expired = Order::where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        if ($expired->isEmpty()) {
            return self::SUCCESS;
        }

        $success = 0;
        $failed = 0;

        foreach ($expired as $order) {
            try {
                $this->expireOrder($order);
                $success++;
            } catch (\Throwable $e) {
                $failed++;
                Log::channel('marketplace')->error('Failed to expire order', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($success > 0 || $failed > 0) {
            $msg = "Expired {$success} pending orders" . ($failed > 0 ? " ({$failed} failed)" : '');
            Log::channel('marketplace')->info($msg);
            $this->info($msg . '.');
        }

        return self::SUCCESS;
    }

    protected function expireOrder(Order $order): void
    {
        $order->expireIfDue();
    }
}
