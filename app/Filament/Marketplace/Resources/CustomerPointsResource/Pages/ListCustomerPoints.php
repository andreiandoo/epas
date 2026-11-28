<?php

namespace App\Filament\Marketplace\Resources\CustomerPointsResource\Pages;

use App\Filament\Marketplace\Resources\CustomerPointsResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListCustomerPoints extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = CustomerPointsResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Puncte clienți'));
    }
}
