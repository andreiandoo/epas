<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Passes\PassOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Starea abonamentelor urmează starea comenzii. Ignoră orice altă comandă. */
class PassOrderObserver
{
    public function updated(Order $order): void
    {
        if (!$order->isDirty('status') || !PassOrders::isPassOrder($order)) {
            return;
        }

        $status = $order->status;

        DB::afterCommit(function () use ($order, $status) {
            try {
                if (in_array($status, ['paid', 'confirmed', 'completed'], true)) {
                    PassOrders::activate($order);
                } elseif (in_array($status, ['cancelled', 'refunded'], true)) {
                    PassOrders::cancel($order);
                }
            } catch (\Throwable $e) {
                Log::error('Pass order sync failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        });
    }
}
