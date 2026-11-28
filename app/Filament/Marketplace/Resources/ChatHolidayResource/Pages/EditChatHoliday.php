<?php

namespace App\Filament\Marketplace\Resources\ChatHolidayResource\Pages;

use App\Filament\Marketplace\Resources\ChatHolidayResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditChatHoliday extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ChatHolidayResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->label ?: $this->record?->date?->format('d.m.Y') ?: '');
    }

    protected function recordChromeMeta(): array
    {
        return [$this->record?->date?->format('d.m.Y')];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }
}
