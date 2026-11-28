<?php

namespace App\Filament\Marketplace\Resources\KbCategoryResource\Pages;

use App\Filament\Marketplace\Resources\KbCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListKbCategories extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = KbCategoryResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Categorii bază de cunoștințe'));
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
