<?php

namespace App\Filament\Marketplace\Resources\GiftCardResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardResource;
use App\Models\MarketplaceGiftCard;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewGiftCard extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = GiftCardResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->code ?: parent::getTitle());
    }

    protected function recordChromePills(): array
    {
        return [[
            (string) $this->record->status_label,
            match ($this->record->status) {
                MarketplaceGiftCard::STATUS_PENDING => 'warn',
                MarketplaceGiftCard::STATUS_ACTIVE => 'ok',
                MarketplaceGiftCard::STATUS_USED => 'info',
                MarketplaceGiftCard::STATUS_CANCELLED, MarketplaceGiftCard::STATUS_REVOKED => 'bad',
                default => 'mute',
            },
        ]];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->recipient_email,
            $r->expires_at ? __('Expiră') . ' ' . $r->expires_at->format('d.m.Y') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
