<?php

namespace App\Observers;

use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplacePassVariant;
use App\Services\Whitelabel\WhitelabelPassNotifier;
use Illuminate\Database\Eloquent\Model;

/**
 * Abonamentele pe site-ul propriu al organizatorului: tipul de abonament și
 * categoriile lui schimbă catalogul, un abonament vândut schimbă stocul și
 * propriile date (intrări, bani, stare).
 */
class WhitelabelPassSyncObserver
{
    /** Câmpurile unui abonament vândut pe care le arată site-ul. */
    private const PASS_WATCHED = [
        'status', 'entries_total', 'entries_used', 'amount_paid', 'amount_remaining', 'valid_until',
        'marketplace_customer_id', 'category', 'name',
    ];

    public function saved(Model $model): void
    {
        if ($model instanceof MarketplacePassProduct) {
            WhitelabelPassNotifier::productChanged($model);
        } elseif ($model instanceof MarketplacePassVariant) {
            WhitelabelPassNotifier::productChanged((int) $model->pass_product_id);
        } elseif ($model instanceof MarketplacePass) {
            if ($model->wasRecentlyCreated || array_intersect(array_keys($model->getChanges()), self::PASS_WATCHED)) {
                WhitelabelPassNotifier::passChanged($model);
            }
            // stocul se schimbă la o vânzare nouă sau când se schimbă starea
            if ($model->wasRecentlyCreated || $model->wasChanged('status')) {
                WhitelabelPassNotifier::productChanged((int) $model->pass_product_id);
            }
        }
    }

    public function deleted(Model $model): void
    {
        if ($model instanceof MarketplacePassProduct) {
            WhitelabelPassNotifier::productChanged($model);
        } elseif ($model instanceof MarketplacePassVariant) {
            WhitelabelPassNotifier::productChanged((int) $model->pass_product_id);
        }
    }
}
