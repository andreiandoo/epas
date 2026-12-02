<?php

namespace App\Services\GiftCards;

use App\Jobs\SendGiftCardEmailJob;
use App\Models\MarketplaceGiftCard;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Comanda unui card cadou: fără eveniment și fără organizator (cardul e
 * vândut de marketplace; banii se consumă apoi pe evenimentele
 * organizatorilor). Cardul se activează doar din confirmarea plății.
 */
class GiftCardOrders
{
    public const SOURCE = 'marketplace_gift_card';
    public const ORDER_TYPE = 'gift_card';
    public const SETTING = 'gift_cards_mode';

    public const MIN_AMOUNT = 25;
    public const MAX_AMOUNT = 2000;
    public const PRESETS = [50, 100, 250, 500];
    public const VALIDITY_MONTHS = 12;

    /** Ocaziile alese la cumpărare; schimbă titlul emailului și al paginii de deschidere. */
    public const OCCASIONS = ['birthday', 'christmas', 'thank_you', 'congratulations'];

    /** Trimis „de mână”: cumpărătorul primește linkul și îl dă mai departe (WhatsApp etc.). */
    public const DELIVERY_LINK = 'link';

    /** Cheia din linkul de deschidere a cadoului. Cine are linkul vede codul și PIN-ul, ca în email. */
    public static function revealKey(MarketplaceGiftCard $card): string
    {
        return substr(hash_hmac('sha256', 'gift-reveal|' . $card->id . '|' . $card->code, (string) config('app.key')), 0, 32);
    }

    public static function revealPath(MarketplaceGiftCard $card): string
    {
        return '/cadou?c=' . $card->id . '&k=' . self::revealKey($card);
    }

    public static function isGiftCardOrder(Order $order): bool
    {
        return ($order->meta['order_type'] ?? null) === self::ORDER_TYPE;
    }

    /** Plată confirmată: cardurile devin active, iar cele fără dată programată pleacă imediat. */
    public static function activate(Order $order): int
    {
        $count = 0;
        $cards = MarketplaceGiftCard::where('purchase_order_id', $order->id)
            ->where('status', MarketplaceGiftCard::STATUS_PENDING)
            ->get();

        foreach ($cards as $card) {
            $done = DB::transaction(function () use ($card) {
                $fresh = MarketplaceGiftCard::whereKey($card->id)->lockForUpdate()->first();
                if (!$fresh || $fresh->status !== MarketplaceGiftCard::STATUS_PENDING) {
                    return false;
                }
                $fresh->activate();
                $fresh->transactions()->create([
                    'marketplace_client_id' => $fresh->marketplace_client_id,
                    'type'                  => 'purchase',
                    'amount'                => $fresh->initial_amount,
                    'balance_before'        => 0,
                    'balance_after'         => $fresh->initial_amount,
                    'currency'              => $fresh->currency,
                    'order_id'              => $fresh->purchase_order_id,
                    'description'           => 'Card cumpărat',
                ]);

                return true;
            });

            if (!$done) {
                continue;
            }
            $count++;
            $card->refresh();
            if ($card->delivery_method === self::DELIVERY_LINK) {
                // cumpărătorul are linkul din confirmare și de pe pagina comenzii
                $card->update(['is_delivered' => true, 'delivered_at' => now()]);
                continue;
            }
            if (!$card->scheduled_delivery_at || $card->scheduled_delivery_at->isPast()) {
                SendGiftCardEmailJob::dispatch($card, SendGiftCardEmailJob::TYPE_DELIVERY);
            }
        }

        return $count;
    }

    /** Comandă anulată / rambursată înainte de folosire: cardurile nefolosite se anulează. */
    public static function cancel(Order $order): int
    {
        $count = 0;
        foreach (MarketplaceGiftCard::where('purchase_order_id', $order->id)->get() as $card) {
            if ($card->status === MarketplaceGiftCard::STATUS_PENDING
                || ($card->status === MarketplaceGiftCard::STATUS_ACTIVE && (float) $card->balance >= (float) $card->initial_amount)) {
                $card->cancel('Comanda cardului a fost anulată sau rambursată');
                $count++;
            }
        }

        return $count;
    }

    /** Cheia din linkul de întoarcere de la plată; fără ea nu se arată detaliile. */
    public static function accessKey(string $orderNumber): string
    {
        return substr(hash_hmac('sha256', 'gift-order|' . $orderNumber, (string) config('app.key')), 0, 32);
    }
}
