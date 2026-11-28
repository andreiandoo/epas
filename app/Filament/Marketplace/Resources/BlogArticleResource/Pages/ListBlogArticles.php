<?php

namespace App\Filament\Marketplace\Resources\BlogArticleResource\Pages;

use App\Filament\Marketplace\Resources\BlogArticleResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListBlogArticles extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = BlogArticleResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Articole blog'));
    }

    /** Vederi pe stare, cu numarul de articole din fiecare. */
    public function getTabs(): array
    {
        $count = fn (?string $status = null) => function () use ($status) {
            $query = static::getResource()::getEloquentQuery();
            if ($status !== null) {
                $query->where('status', $status);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'published' => Tab::make(__('Publicate'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'published'))
                ->badge($count('published')),
            'draft' => Tab::make(__('Ciorne'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'draft'))
                ->badge($count('draft')),
            'scheduled' => Tab::make(__('Programate'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'scheduled'))
                ->badge($count('scheduled')),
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
