<?php

namespace App\Filament\Marketplace\Resources\PartnerArticleResource\Pages;

use App\Filament\Marketplace\Resources\PartnerArticleResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListPartnerArticles extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = PartnerArticleResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Articole parteneri'));
    }

    public function getTabs(): array
    {
        $count = fn (?bool $hidden = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($hidden !== null, fn ($q) => $q->where('is_hidden', $hidden))
            ->count();

        return [
            'all' => \Filament\Schemas\Components\Tabs\Tab::make(__('Toate'))
                ->badge($count()),
            'visible' => \Filament\Schemas\Components\Tabs\Tab::make(__('Vizibile'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_hidden', false))
                ->badge($count(false)),
            'hidden' => \Filament\Schemas\Components\Tabs\Tab::make(__('Ascunse'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_hidden', true))
                ->badge($count(true)),
        ];
    }
}
