<?php

namespace App\Filament\Marketplace\Resources\TicketTypeResource\Pages;

use App\Filament\Marketplace\Resources\TicketTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListTicketTypes extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = TicketTypeResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Tipuri de bilete'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Tip de bilet nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
