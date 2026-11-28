<?php

namespace App\Filament\Marketplace\Resources\PageResource\Pages;

use App\Filament\Marketplace\Resources\PageResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListPages extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = PageResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Pagini'));
    }

    /** Vederi pe publicare, cu numarul de pagini din fiecare. */
    public function getTabs(): array
    {
        $count = fn (?bool $published = null) => function () use ($published) {
            $query = static::getResource()::getEloquentQuery();
            if ($published !== null) {
                $query->where('is_published', $published);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'published' => Tab::make(__('Publicate'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_published', true))
                ->badge($count(true)),
            'draft' => Tab::make(__('Ciorne'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_published', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Pagină nouă'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
