<?php

namespace App\Filament\Marketplace\Resources\MarketplacePartnerResource\Pages;

use App\Filament\Marketplace\Resources\MarketplacePartnerResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListMarketplacePartners extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = MarketplacePartnerResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Parteneri media'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'all' => \Filament\Schemas\Components\Tabs\Tab::make(__('Toate'))
                ->badge($count()),
            'active' => \Filament\Schemas\Components\Tabs\Tab::make(__('Activi'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'active'))
                ->badge($count('active')),
            'inactive' => \Filament\Schemas\Components\Tabs\Tab::make(__('Inactivi'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'active'))
                ->badge(fn () => static::getResource()::getEloquentQuery()->where('status', '!=', 'active')->count()),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Partener nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
