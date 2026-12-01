<?php

namespace App\Services\GiftCards;

use App\Models\MarketplaceGiftCard;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Folosirea cardului cadou la checkout. Suma se scade din card la crearea
 * comenzii (blocare pe rând, nu se poate cheltui de două ori) și se întoarce
 * dacă comanda nu se plătește sau se anulează / rambursează integral.
 * Organizatorul primește prețul întreg: partea din card e încasată de marketplace.
 */
class GiftCardRedemptions
{
    /** Cardul bun de folosit, blocat pentru tranzacția curentă. Aruncă \DomainException cu mesajul pentru client. */
    public static function lockUsable(int $clientId, string $code, string $pin): MarketplaceGiftCard
    {
        $code = strtoupper(trim($code));
        $card = MarketplaceGiftCard::where('marketplace_client_id', $clientId)
            ->where('code', $code)
            ->lockForUpdate()
            ->first();

        if (!$card || !hash_equals((string) $card->pin, trim($pin))) {
            throw new \DomainException('Codul sau PIN-ul cardului cadou nu e corect.');
        }
        if ($card->status === MarketplaceGiftCard::STATUS_PENDING) {
            throw new \DomainException('Cardul cadou nu e încă activ.');
        }
        if ($card->expires_at && $card->expires_at->isPast()) {
            throw new \DomainException('Cardul cadou a expirat pe ' . $card->expires_at->format('d.m.Y') . '.');
        }
        if (in_array($card->status, [MarketplaceGiftCard::STATUS_CANCELLED, MarketplaceGiftCard::STATUS_REVOKED], true)) {
            throw new \DomainException('Cardul cadou nu mai poate fi folosit.');
        }
        if ((float) $card->balance <= 0) {
            throw new \DomainException('Pe cardul cadou nu a mai rămas nicio sumă.');
        }

        return $card;
    }

    /** Scade suma din card pentru comandă (în aceeași tranzacție cu crearea comenzii). */
    public static function consume(MarketplaceGiftCard $card, float $amount, Order $order): void
    {
        $amount = round($amount, 2);
        $updated = MarketplaceGiftCard::whereKey($card->id)
            ->where('balance', '>=', $amount)
            ->update([
                'balance'       => DB::raw('balance - ' . number_format($amount, 2, '.', '')),
                'usage_count'   => DB::raw('usage_count + 1'),
                'first_used_at' => $card->first_used_at ?? now(),
                'last_used_at'  => now(),
            ]);
        if (!$updated) {
            throw new \DomainException('Suma de pe cardul cadou s-a schimbat. Încearcă din nou.');
        }

        $card->refresh();
        if ((float) $card->balance <= 0) {
            $card->update(['status' => MarketplaceGiftCard::STATUS_USED]);
        }

        $card->transactions()->create([
            'marketplace_client_id' => $card->marketplace_client_id,
            'type'                  => 'redemption',
            'amount'                => -$amount,
            'balance_before'        => round((float) $card->balance + $amount, 2),
            'balance_after'         => (float) $card->balance,
            'currency'              => $card->currency,
            'order_id'              => $order->id,
            'performed_by_customer_id' => $order->marketplace_customer_id,
            'description'           => 'Folosit la comanda ' . $order->order_number,
        ]);
    }

    /**
     * Întoarce pe card suma folosită la comandă (comandă neplătită, anulată
     * sau rambursată integral). Sigur de apelat de mai multe ori.
     * Valabilitatea nu se prelungește.
     */
    public static function returnForOrder(Order $order, string $reason): float
    {
        $amount = round((float) $order->gift_card_amount, 2);
        $codes = (array) ($order->gift_card_codes ?? []);
        if ($amount <= 0 || !$codes) {
            return 0.0;
        }

        return DB::transaction(function () use ($order, $amount, $codes, $reason) {
            $card = MarketplaceGiftCard::where('marketplace_client_id', $order->marketplace_client_id)
                ->where('code', $codes[0])
                ->lockForUpdate()
                ->first();
            if (!$card) {
                return 0.0;
            }

            $used = -(float) $card->transactions()->where('order_id', $order->id)->where('type', 'redemption')->sum('amount');
            $back = (float) $card->transactions()->where('order_id', $order->id)->where('type', 'refund')->sum('amount');
            $left = round(min($amount, $used) - $back, 2);
            if ($left <= 0) {
                return 0.0;
            }

            $card->refund($left, $order, null, $reason);

            return $left;
        });
    }
}
