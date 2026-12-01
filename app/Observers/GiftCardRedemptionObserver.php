<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\GiftCards\GiftCardRedemptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Comanda plătită (parțial) cu un card cadou: dacă nu se plătește sau se
 * anulează / rambursează integral, suma se întoarce pe card (o singură dată).
 */
class GiftCardRedemptionObserver
{
    private const RETURN_ON = ['expired', 'failed', 'cancelled', 'abandoned', 'refunded'];

    private const REASONS = [
        'expired'   => 'a expirat neplătită',
        'failed'    => 'nu s-a plătit',
        'cancelled' => 'a fost anulată',
        'abandoned' => 'a fost abandonată',
        'refunded'  => 'a fost rambursată',
    ];

    public function updated(Order $order): void
    {
        if (!$order->isDirty('status') || (float) $order->gift_card_amount <= 0 || !in_array($order->status, self::RETURN_ON, true)) {
            return;
        }
        $orderId = $order->id;
        $status = $order->status;

        DB::afterCommit(function () use ($orderId, $status) {
            try {
                $fresh = Order::find($orderId);
                if ($fresh) {
                    GiftCardRedemptions::returnForOrder($fresh, 'Întors pe card: comanda ' . $fresh->order_number . ' ' . (self::REASONS[$status] ?? $status));
                }
            } catch (\Throwable $e) {
                Log::error('Gift card return failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        });
    }
}
