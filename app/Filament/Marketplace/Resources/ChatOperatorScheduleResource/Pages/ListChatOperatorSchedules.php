<?php

namespace App\Filament\Marketplace\Resources\ChatOperatorScheduleResource\Pages;

use App\Filament\Marketplace\Resources\ChatOperatorScheduleResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListChatOperatorSchedules extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = ChatOperatorScheduleResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Program operatori'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Program nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
