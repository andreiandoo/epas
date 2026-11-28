<?php

namespace App\Filament\Marketplace\Resources\EventCategoryResource\Pages;

use App\Filament\Marketplace\Resources\EventCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListEventCategories extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = EventCategoryResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Categorii de evenimente'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Categorie nouă'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
