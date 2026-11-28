<?php

namespace App\Filament\Marketplace\Resources\AttractionTypeResource\Pages;

use App\Filament\Marketplace\Resources\AttractionTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListAttractionTypes extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = AttractionTypeResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Tipuri de atracții'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Tip nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
