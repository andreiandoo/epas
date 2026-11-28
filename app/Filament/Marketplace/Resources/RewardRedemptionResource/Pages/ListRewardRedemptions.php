<?php

namespace App\Filament\Marketplace\Resources\RewardRedemptionResource\Pages;

use App\Filament\Marketplace\Resources\RewardRedemptionResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

class ListRewardRedemptions extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = RewardRedemptionResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Răscumpărări recompense'));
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
            'active' => Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'active'))
                ->badge($count('active'))
                ->badgeColor('success'),
            'used' => Tab::make(__('Folosite'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'used'))
                ->badge($count('used')),
            'cancelled' => Tab::make(__('Anulate'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'cancelled'))
                ->badge($count('cancelled')),
        ];
    }
}
