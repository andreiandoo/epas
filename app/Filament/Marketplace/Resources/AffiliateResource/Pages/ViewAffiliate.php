<?php

namespace App\Filament\Marketplace\Resources\AffiliateResource\Pages;

use App\Filament\Marketplace\Resources\AffiliateResource;
use App\Services\AffiliateTrackingService;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class ViewAffiliate extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;
    use HasMarketplaceContext;

    protected static string $resource = AffiliateResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: '');
    }

    protected function recordChromePills(): array
    {
        return match ($this->record?->status) {
            'active' => [[__('Activ'), 'ok']],
            'pending' => [[__('În așteptare'), 'warn']],
            'suspended' => [[__('Suspendat'), 'bad']],
            default => [[__('Inactiv'), 'mute']],
        };
    }

    protected function recordChromeMeta(): array
    {
        return [$this->recordChromeCode($this->record?->code), $this->record?->contact_email];
    }

    protected string $view = 'filament.marketplace.pages.view-affiliate';

    protected function hasInfolist(): bool
    {
        return false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }

    protected function getViewData(): array
    {
        $stats = app(AffiliateTrackingService::class)->getAffiliateStats($this->record->id);
        $coupon = $this->record->coupons()->where('active', true)->first();

        // Marketplace public domain for the tracking URL (marketplaces have a single domain column)
        $domain = trim((string) static::getMarketplaceClient()?->domain);
        $domain = preg_replace('#^https?://#', '', rtrim($domain, '/'));
        $baseUrl = $domain !== '' ? 'https://' . $domain : url('/');

        return [
            'affiliate' => $this->record,
            'stats' => $stats,
            'coupon' => $coupon,
            'trackingUrl' => $baseUrl . '?aff=' . $this->record->code,
        ];
    }
}
