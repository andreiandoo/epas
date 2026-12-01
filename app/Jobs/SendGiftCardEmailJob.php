<?php

namespace App\Jobs;

use App\Models\MarketplaceGiftCard;
use App\Services\GiftCards\GiftCardEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Trimite cardul cadou destinatarului sau reamintirea de expirare. */
class SendGiftCardEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public const TYPE_DELIVERY = 'delivery';
    public const TYPE_EXPIRY_REMINDER = 'expiry_reminder';
    public const TYPE_PURCHASE_CONFIRMATION = 'purchase_confirmation';

    public function __construct(protected MarketplaceGiftCard $giftCard, protected string $emailType = self::TYPE_DELIVERY)
    {
    }

    public function handle(GiftCardEmail $email): void
    {
        $card = $this->giftCard->fresh();
        if (!$card) {
            return;
        }

        if ($this->emailType === self::TYPE_EXPIRY_REMINDER) {
            $email->expiryReminder($card);

            return;
        }

        // Doar cardurile plătite pleacă la destinatar
        if ($this->emailType === self::TYPE_DELIVERY && in_array($card->status, [MarketplaceGiftCard::STATUS_ACTIVE, MarketplaceGiftCard::STATUS_USED], true)) {
            $email->delivery($card);
            // marcat după trimitere, nu la programare
            $card->update(['is_delivered' => true, 'delivered_at' => now()]);
        }
    }
}
