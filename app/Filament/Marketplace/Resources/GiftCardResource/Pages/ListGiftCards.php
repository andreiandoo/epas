<?php

namespace App\Filament\Marketplace\Resources\GiftCardResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardResource;
use App\Models\MarketplaceGiftCard;
use App\Services\GiftCards\GiftCardOrders;
use App\Services\Passes\PassMode;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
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
        $client = fn () => GiftCardResource::getMarketplaceClient();
        $mode = fn () => $client() ? PassMode::get($client(), GiftCardOrders::SETTING) : PassMode::OFF;

        return [
            Actions\Action::make('giftCardMode')
                ->label(fn () => __('Vânzare') . ': ' . PassMode::LABELS[$mode()])
                ->icon('heroicon-o-power')
                ->color('gray')
                ->modalHeading(__('Vânzarea cardurilor cadou pe site'))
                ->modalDescription(__('Cardurile deja cumpărate rămân valabile oricum. În test, doar cine are linkul de test vede formularul, iar plata poate fi simulată.'))
                ->fillForm(fn () => ['mode' => $mode()])
                ->schema([
                    Forms\Components\Radio::make('mode')->label(__('Vânzarea'))->options(PassMode::LABELS)->required(),
                ])
                ->action(function (array $data) use ($client) {
                    if ($client()) {
                        PassMode::set($client(), $data['mode'], GiftCardOrders::SETTING);
                        Notification::make()->success()->title(__('Setarea a fost salvată'))->send();
                    }
                }),
            Actions\Action::make('giftCardTestLink')
                ->label(__('Deschide linkul de test'))
                ->icon('heroicon-o-beaker')
                ->color('warning')
                ->visible(fn () => $mode() === PassMode::TEST)
                ->url(function () use ($client) {
                    $domain = rtrim((string) $client()?->domain, '/');
                    if ($domain !== '' && !str_starts_with($domain, 'http')) {
                        $domain = 'https://' . $domain;
                    }

                    return $domain . '/card-cadou?test=' . PassMode::testKey($client());
                }, shouldOpenInNewTab: true),
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        // Cards past expires_at still marked "active" count as expired, like isExpired() in the model.
        $scope = fn (?string $status) => function (Builder $query) use ($status): Builder {
            return match ($status) {
                null => $query,
                MarketplaceGiftCard::STATUS_ACTIVE => $query->where('status', $status)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                MarketplaceGiftCard::STATUS_EXPIRED => $query->where(fn ($q) => $q->where('status', $status)
                    ->orWhere(fn ($q) => $q->where('status', MarketplaceGiftCard::STATUS_ACTIVE)->where('expires_at', '<=', now()))),
                default => $query->where('status', $status),
            };
        };

        $count = fn (?string $status = null) => fn () => number_format(
            $scope($status)(static::getResource()::getEloquentQuery())->count(), 0, ',', '.'
        );

        $tab = fn (string $label, string $status) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $scope($status)($query))
            ->badge($count($status));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => $tab('În așteptare', MarketplaceGiftCard::STATUS_PENDING),
            'active' => $tab('Active (listă)', MarketplaceGiftCard::STATUS_ACTIVE),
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
