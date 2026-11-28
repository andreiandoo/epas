<?php

namespace App\Filament\Marketplace\Resources\CustomerBadgeResource\Pages;

use App\Filament\Marketplace\Resources\CustomerBadgeResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListCustomerBadges extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = CustomerBadgeResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Insigne clienți'));
    }
}
