<?php

namespace App\Filament\Marketplace\Resources\HeroBannerResource\Pages;

use App\Filament\Marketplace\Resources\HeroBannerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListHeroBanners extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = HeroBannerResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Bannere homepage'));
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Banner nou'))->icon('heroicon-m-plus')];
    }
}
