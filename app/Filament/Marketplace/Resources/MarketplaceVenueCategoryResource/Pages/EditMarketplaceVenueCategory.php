<?php

namespace App\Filament\Marketplace\Resources\MarketplaceVenueCategoryResource\Pages;

use App\Filament\Marketplace\Resources\MarketplaceVenueCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMarketplaceVenueCategory extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MarketplaceVenueCategoryResource::class;

    protected function recordChromeTitle(): string
    {
        $r = $this->record;
        $name = $r?->getTranslation('name', 'ro') ?: $r?->getTranslation('name', 'en');

        return html_entity_decode((string) ($name ?: ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;

        if (! $r) {
            return [];
        }

        $pills = [$r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
        if ($r->is_featured) {
            $pills[] = [__('Promovat'), 'warn'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        $parent = $r?->parent?->getTranslation('name', 'ro') ?: $r?->parent?->getTranslation('name', 'en');

        return [
            $this->recordChromeCode($r?->slug, '/'),
            $parent ? __('Părinte') . ': ' . html_entity_decode((string) $parent, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
