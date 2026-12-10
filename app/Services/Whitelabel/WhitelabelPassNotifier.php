<?php

namespace App\Services\Whitelabel;

use App\Jobs\NotifyWhitelabelSiteJob;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * Anunță site-ul propriu al organizatorului când se schimbă un abonament:
 * pass_product.changed (catalog, prețuri, stoc) și pass.changed (un abonament
 * vândut: activare, anulare, rezervare). Doar la adresa settings.site_sync_passes_url.
 * O eroare aici nu oprește niciodată salvarea.
 */
class WhitelabelPassNotifier
{
    /** Câteva salvări la rând pleacă într-o singură notificare. */
    private const DELAY_SECONDS = 60;

    public static function productChanged(MarketplacePassProduct|int|null $product): void
    {
        self::safely(function () use ($product) {
            if (!$product instanceof MarketplacePassProduct) {
                $product = $product ? MarketplacePassProduct::find($product) : null;
            }
            if (!$product) {
                return;
            }

            foreach (self::siteOwners($product) as $siteOwnerId) {
                NotifyWhitelabelSiteJob::dispatch($siteOwnerId, (int) $product->id, NotifyWhitelabelSiteJob::PASS_PRODUCT_CHANGED)
                    ->delay(now()->addSeconds(self::DELAY_SECONDS));
            }
        });
    }

    public static function passChanged(MarketplacePass $pass): void
    {
        self::safely(function () use ($pass) {
            // în plată nu e încă vândut; probele nu ajung la organizator
            if ($pass->status === 'pending' || !empty(($pass->meta ?? [])['test'])) {
                return;
            }
            $product = $pass->relationLoaded('product') ? $pass->product : MarketplacePassProduct::find($pass->pass_product_id);
            if (!$product) {
                return;
            }

            foreach (self::siteOwners($product) as $siteOwnerId) {
                NotifyWhitelabelSiteJob::dispatch($siteOwnerId, (int) $pass->id, NotifyWhitelabelSiteJob::PASS_CHANGED, $pass->code)
                    ->delay(now()->addSeconds(self::DELAY_SECONDS));
            }
        });
    }

    /** Activarea și anularea se fac printr-un update în masă, fără evenimente de model. */
    public static function orderChanged(Order $order): void
    {
        self::safely(function () use ($order) {
            $passes = MarketplacePass::where('order_id', $order->id)->get();
            foreach ($passes as $pass) {
                self::passChanged($pass);
            }
            foreach ($passes->pluck('pass_product_id')->unique() as $productId) {
                self::productChanged((int) $productId);
            }
        });
    }

    /**
     * Organizatorii cu site care trebuie anunțați: firmele abonamentului și
     * site-urile care le-au asociat, doar cei cu adresă de abonamente.
     *
     * @return array<int, int>
     */
    public static function siteOwners(MarketplacePassProduct $product): array
    {
        $ids = [];
        foreach ($product->organizerIds() as $organizerId) {
            $organizer = MarketplaceOrganizer::find($organizerId);
            if (!$organizer) {
                continue;
            }
            $ids = array_merge($ids, [(int) $organizer->id], MarketplaceOrganizer::whitelabelHostIds($organizer));
        }

        return array_values(array_filter(
            array_unique($ids),
            fn ($id) => NotifyWhitelabelSiteJob::passesUrl(MarketplaceOrganizer::find($id)) !== null
        ));
    }

    private static function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning('Whitelabel pass notification not queued', ['error' => $e->getMessage()]);
        }
    }
}
