<?php

namespace App\Filament\Marketplace\Resources\VanityUrlResource\Pages;

use App\Filament\Marketplace\Resources\VanityUrlResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListVanityUrls extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = VanityUrlResource::class;

    public function getTableRecords(): \Illuminate\Contracts\Pagination\Paginator|\Illuminate\Contracts\Pagination\CursorPaginator|\Illuminate\Support\Collection
    {
        $records = parent::getTableRecords();

        // Resolve every target of the page in one query per type
        \App\Models\MarketplaceVanityUrl::preloadTargets($records);

        return $records;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Linkuri scurte'));
    }

    public function getTabs(): array
    {
        $count = fn (?bool $active = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->count();
        $tab = \Filament\Schemas\Components\Tabs\Tab::class;

        return [
            'all' => $tab::make(__('Toate'))->badge($count()),
            'active' => $tab::make(__('Active'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', true))
                ->badge($count(true))
                ->badgeColor('success'),
            'inactive' => $tab::make(__('Inactive'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Link nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
