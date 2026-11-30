<?php

namespace App\Filament\Marketplace\Resources\MarketplaceTodoResource\Pages;

use App\Filament\Marketplace\Resources\MarketplaceTodoResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMarketplaceTodo extends EditRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MarketplaceTodoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function recordChromeTitle(): string
    {
        return (string) $this->record->title;
    }

    protected function recordChromeMeta(): array
    {
        return [$this->recordChromeCode($this->record->todo_number ?: ('#' . $this->record->id))];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
