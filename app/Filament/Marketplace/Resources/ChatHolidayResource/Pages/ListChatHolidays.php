<?php

namespace App\Filament\Marketplace\Resources\ChatHolidayResource\Pages;

use App\Filament\Marketplace\Resources\ChatHolidayResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListChatHolidays extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = ChatHolidayResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Zile libere'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Zi liberă nouă'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
