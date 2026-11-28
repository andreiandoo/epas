<?php

namespace App\Filament\Marketplace\Resources\KbArticleResource\Pages;

use App\Filament\Marketplace\Resources\KbArticleResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListKbArticles extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = KbArticleResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Articole bază de cunoștințe'));
    }

    /** Vederi dupa vizibilitate, cu numarul de articole din fiecare. */
    public function getTabs(): array
    {
        $count = fn (?bool $visible = null) => function () use ($visible) {
            $query = static::getResource()::getEloquentQuery();
            if ($visible !== null) {
                $query->where('is_visible', $visible);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'visible' => Tab::make(__('Vizibile'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_visible', true))
                ->badge($count(true)),
            'hidden' => Tab::make(__('Ascunse'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_visible', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Articol nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
