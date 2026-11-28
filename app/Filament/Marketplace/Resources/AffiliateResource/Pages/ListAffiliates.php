<?php

namespace App\Filament\Marketplace\Resources\AffiliateResource\Pages;

use App\Filament\Marketplace\Resources\AffiliateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListAffiliates extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = AffiliateResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Afiliați'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();
        $tab = \Filament\Schemas\Components\Tabs\Tab::class;

        return [
            'all' => $tab::make(__('Toți'))->badge($count()),
            'pending' => $tab::make(__('În așteptare'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'pending'))
                ->badge($count('pending'))
                ->badgeColor('warning'),
            'active' => $tab::make(__('Activi'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'active'))
                ->badge($count('active'))
                ->badgeColor('success'),
            'suspended' => $tab::make(__('Suspendați'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'suspended'))
                ->badge($count('suspended')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Afiliat nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
