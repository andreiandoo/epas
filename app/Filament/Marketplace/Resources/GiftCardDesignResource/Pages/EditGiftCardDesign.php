<?php

namespace App\Filament\Marketplace\Resources\GiftCardDesignResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardDesignResource;
use App\Models\MarketplaceGiftCard;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditGiftCardDesign extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = GiftCardDesignResource::class;

    protected function recordChromeTitle(): string
    {
        return html_entity_decode((string) ($this->record?->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $pills = [$this->record?->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute']];
        if ($this->record?->is_default) {
            $pills[] = [__('Implicit'), 'info'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $occasion = $r?->occasion;

        return [
            $occasion ? (string) (MarketplaceGiftCard::OCCASIONS[$occasion] ?? $occasion) : null,
            $this->recordChromeCode($r?->slug),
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
