<?php

namespace App\Filament\Marketplace\Resources\AffiliateWithdrawalResource\Pages;

use App\Filament\Marketplace\Resources\AffiliateWithdrawalResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

class ListAffiliateWithdrawals extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = AffiliateWithdrawalResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Retrageri afiliați'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => Tab::make(__('În așteptare'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'pending'))
                ->badge($count('pending'))
                ->badgeColor('warning'),
            'processing' => Tab::make(__('În procesare'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'processing'))
                ->badge($count('processing'))
                ->badgeColor('info'),
            'completed' => Tab::make(__('Finalizate'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'completed'))
                ->badge($count('completed'))
                ->badgeColor('success'),
            'rejected' => Tab::make(__('Respinse'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'rejected'))
                ->badge($count('rejected')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
