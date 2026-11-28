<?php

namespace App\Filament\Marketplace\Resources\ChatCannedResponseResource\Pages;

use App\Filament\Marketplace\Resources\ChatCannedResponseResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditChatCannedResponse extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ChatCannedResponseResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->title ?: $this->record?->shortcut ?: '');
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        return [$this->recordChromeCode($this->record?->shortcut)];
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
