<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Passes\PassGifts;
use App\Services\Passes\PassOrders;
use App\Services\Passes\PassReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Starea abonamentelor urmează starea comenzii. Ignoră orice altă comandă. */
class PassOrderObserver
{
    public function updated(Order $order): void
    {
        $isReservation = PassReservations::isReservationOrder($order);
        if (!$order->isDirty('status') || (!$isReservation && !PassOrders::isPassOrder($order))) {
            return;
        }

        $status = $order->status;

        DB::afterCommit(function () use ($order, $status, $isReservation) {
            try {
                // Rezervare anulată sau rambursată din orice loc: intrările se întorc
                if ($isReservation) {
                    if (in_array($status, ['cancelled', 'refunded'], true)) {
                        PassReservations::returnEntries($order);
                    }

                    return;
                }

                if (in_array($status, ['paid', 'confirmed', 'completed'], true)) {
                    if (PassOrders::activate($order) > 0) {
                        \App\Services\Whitelabel\WhitelabelPassNotifier::orderChanged($order);
                    }
                    PassGifts::issueForOrder($order);
                } elseif (in_array($status, ['expired', 'failed'], true)) {
                    // plată abandonată sau refuzată: abonamentul neplătit nu mai ține loc din stoc
                    if (PassOrders::cancelPending($order) > 0) {
                        \App\Services\Whitelabel\WhitelabelPassNotifier::orderChanged($order);
                    }
                } elseif (in_array($status, ['cancelled', 'refunded'], true)) {
                    if (PassOrders::cancel($order) > 0) {
                        \App\Services\Whitelabel\WhitelabelPassNotifier::orderChanged($order);
                    }
                    PassGifts::cancelForOrder($order);
                }
            } catch (\Throwable $e) {
                Log::error('Pass order sync failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        });
    }
}
