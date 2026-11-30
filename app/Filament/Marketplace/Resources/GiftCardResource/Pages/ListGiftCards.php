<?php

namespace App\Filament\Marketplace\Resources\GiftCardResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardResource;
use App\Models\MarketplaceGiftCard;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListGiftCards extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = GiftCardResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Carduri cadou'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => function () use ($status) {
            $query = static::getResource()::getEloquentQuery();
            if ($status !== null) {
                $query->where('status', $status);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        $tab = fn (string $label, string $status) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status))
            ->badge($count($status));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => $tab('În așteptare', MarketplaceGiftCard::STATUS_PENDING),
            'active' => $tab('Active', MarketplaceGiftCard::STATUS_ACTIVE),
            'used' => $tab('Epuizate', MarketplaceGiftCard::STATUS_USED),
            'expired' => $tab('Expirate', MarketplaceGiftCard::STATUS_EXPIRED),
            'closed' => Tab::make('Anulate / revocate')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [
                    MarketplaceGiftCard::STATUS_CANCELLED,
                    MarketplaceGiftCard::STATUS_REVOKED,
                ]))
                ->badge(function () {
                    return number_format(static::getResource()::getEloquentQuery()
                        ->whereIn('status', [MarketplaceGiftCard::STATUS_CANCELLED, MarketplaceGiftCard::STATUS_REVOKED])
                        ->count(), 0, ',', '.');
                }),
        ];
    }
}
