<?php

namespace App\Services\Passes;

use App\Models\MarketplaceClient;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\Order;

/**
 * Comenzile de abonamente: fără eveniment și fără organizator pe comandă.
 * Organizatorul stă pe abonament, ca banii să nu intre în soldul lui la
 * plată; decontarea se face la consum.
 */
class PassOrders
{
    public const SOURCE = 'marketplace_pass';
    public const ORDER_TYPE = 'pass';

    public static function isPassOrder(Order $order): bool
    {
        return ($order->meta['order_type'] ?? null) === self::ORDER_TYPE;
    }

    /**
     * Prețul unei comenzi. Comisionul se calculează pe valoarea abonamentului;
     * dacă e „peste preț", îl plătește cumpărătorul, cu TVA-ul marketplace-ului.
     *
     * @return array{subtotal: float, commission: float, commission_on_top: float, commission_vat: float, total: float}
     */
    public static function quote(float $unitPrice, int $quantity, float $rate, string $mode, float $vatRate = 0.0): array
    {
        $subtotal   = round($unitPrice * $quantity, 2);
        $commission = round($subtotal * $rate / 100, 2);
        $onTop      = $mode === 'added_on_top' ? $commission : 0.0;
        $vat        = ($onTop > 0 && $vatRate > 0) ? round($onTop * $vatRate / 100, 2) : 0.0;

        return [
            'subtotal'          => $subtotal,
            'commission'        => $commission,
            'commission_on_top' => $onTop,
            'commission_vat'    => $vat,
            'total'             => round($subtotal + $onTop + $vat, 2),
        ];
    }

    public static function quoteFor(MarketplaceClient $client, MarketplaceOrganizer $organizer, float $unitPrice, int $quantity): array
    {
        $rate = $organizer->getEffectiveCommissionRate();
        $mode = in_array($organizer->getEffectiveCommissionMode(), ['added_on_top', 'on_top'], true) ? 'added_on_top' : 'included';

        return self::quote($unitPrice, $quantity, $rate, $mode, (float) $client->vatRate())
            + ['commission_rate' => $rate, 'commission_mode' => $mode];
    }

    /** Plată confirmată (și dacă vine târziu, după ce comanda expirase). */
    public static function activate(Order $order): int
    {
        return MarketplacePass::where('order_id', $order->id)
            ->where('status', '!=', 'active')
            ->update(['status' => 'active', 'activated_at' => now(), 'updated_at' => now()]);
    }

    /** Doar abonamentele neactivate; o plată întârziată le reactivează prin activate(). */
    public static function cancelPending(Order $order): int
    {
        return MarketplacePass::where('order_id', $order->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    public static function cancel(Order $order): int
    {
        return MarketplacePass::where('order_id', $order->id)
            ->where('status', '!=', 'cancelled')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /** Cheia din linkul de întoarcere de la plată; fără ea nu se arată codurile. */
    public static function accessKey(string $orderNumber): string
    {
        return substr(hash_hmac('sha256', 'pass-order|' . $orderNumber, (string) config('app.key')), 0, 32);
    }
}
