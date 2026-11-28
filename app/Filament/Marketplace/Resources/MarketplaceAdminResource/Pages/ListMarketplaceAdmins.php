<?php

namespace App\Filament\Marketplace\Resources\MarketplaceAdminResource\Pages;

use App\Filament\Marketplace\Resources\MarketplaceAdminResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListMarketplaceAdmins extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = MarketplaceAdminResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Utilizatori'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($status === 'inactive', fn ($q) => $q->where('status', '!=', 'active'))
            ->count();
        $tab = \Filament\Schemas\Components\Tabs\Tab::class;

        return [
            'all' => $tab::make(__('Toți'))->badge($count()),
            'active' => $tab::make(__('Activi'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'active'))
                ->badge($count('active'))
                ->badgeColor('success'),
            'inactive' => $tab::make(__('Inactivi'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'active'))
                ->badge($count('inactive')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Utilizator nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
