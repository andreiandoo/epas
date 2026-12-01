<?php

namespace App\Console\Commands;

use App\Jobs\SendGiftCardEmailJob;
use App\Models\MarketplaceGiftCard;
use Illuminate\Console\Command;

class ProcessScheduledGiftCards extends Command
{
    protected $signature = 'gift-cards:process-scheduled';
    protected $description = 'Send scheduled gift card emails and process expiry reminders';

    public function handle(): int
    {
        $this->info('Processing scheduled gift card deliveries...');

        // Send scheduled deliveries
        $scheduledCards = MarketplaceGiftCard::where('status', MarketplaceGiftCard::STATUS_ACTIVE)
            ->where('is_delivered', false)
            ->where('delivery_method', 'email')
            ->where('scheduled_delivery_at', '<=', now())
            ->get();

        foreach ($scheduledCards as $giftCard) {
            // jobul marchează cardul livrat după ce emailul a plecat
            SendGiftCardEmailJob::dispatch($giftCard, SendGiftCardEmailJob::TYPE_DELIVERY);
            $this->line("Sent gift card {$giftCard->code} to {$giftCard->recipient_email}");
        }

        $this->info("Sent {$scheduledCards->count()} scheduled gift cards.");

        // Check for expiring cards (7 days warning)
        $this->info('Checking for expiring gift cards...');

        $expiringCards = MarketplaceGiftCard::where('status', MarketplaceGiftCard::STATUS_ACTIVE)
            ->where('balance', '>', 0)
            ->whereBetween('expires_at', [now(), now()->addDays(7)])
            ->get()
            // o singură reamintire pe card
            ->filter(fn ($c) => empty($c->metadata['expiry_reminded_at']));

        foreach ($expiringCards as $giftCard) {
            $giftCard->update(['metadata' => array_merge((array) $giftCard->metadata, ['expiry_reminded_at' => now()->toIso8601String()])]);
            SendGiftCardEmailJob::dispatch($giftCard, SendGiftCardEmailJob::TYPE_EXPIRY_REMINDER);
            $this->line("Sent expiry reminder for gift card {$giftCard->code}");
        }

        $this->info("Sent {$expiringCards->count()} expiry reminders.");

        // Mark expired cards
        $this->info('Marking expired gift cards...');

        // soldul rămas la expirare intră în registru (venitul marketplace-ului)
        $expiredCount = 0;
        foreach (MarketplaceGiftCard::where('status', MarketplaceGiftCard::STATUS_ACTIVE)->where('expires_at', '<', now())->get() as $card) {
            $left = (float) $card->balance;
            $card->update(['status' => MarketplaceGiftCard::STATUS_EXPIRED]);
            $card->transactions()->create([
                'marketplace_client_id' => $card->marketplace_client_id,
                'type'                  => 'expiry',
                'amount'                => -$left,
                'balance_before'        => $left,
                'balance_after'         => $left,
                'currency'              => $card->currency,
                'description'           => 'Card expirat, sold rămas nefolosit',
            ]);
            $expiredCount++;
        }

        $this->info("Marked {$expiredCount} gift cards as expired.");

        return self::SUCCESS;
    }
}
