<?php

namespace App\Filament\Marketplace\Resources\ChatCannedResponseResource\Pages;

use App\Filament\Marketplace\Resources\ChatCannedResponseResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListChatCannedResponses extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = ChatCannedResponseResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Răspunsuri rapide'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Răspuns rapid nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
