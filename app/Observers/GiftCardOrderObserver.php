<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\GiftCards\GiftCardOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Cardurile cadou urmează starea comenzii lor. Ignoră orice altă comandă. */
class GiftCardOrderObserver
{
    public function updated(Order $order): void
    {
        if (!$order->isDirty('status') || !GiftCardOrders::isGiftCardOrder($order)) {
            return;
        }
        $status = $order->status;

        DB::afterCommit(function () use ($order, $status) {
            try {
                if (in_array($status, ['paid', 'confirmed', 'completed'], true)) {
                    GiftCardOrders::activate($order);
                } elseif (in_array($status, ['cancelled', 'refunded'], true)) {
                    GiftCardOrders::cancel($order);
                }
            } catch (\Throwable $e) {
                Log::error('Gift card order sync failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        });
    }
}
