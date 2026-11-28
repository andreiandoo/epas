<?php

namespace App\Filament\Marketplace\Resources\CustomerExperienceResource\Pages;

use App\Filament\Marketplace\Resources\CustomerExperienceResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListCustomerExperiences extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = CustomerExperienceResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Experiență clienți'));
    }
}
