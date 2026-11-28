<?php

namespace App\Filament\Marketplace\Resources\ChatBlocklistResource\Pages;

use App\Filament\Marketplace\Resources\ChatBlocklistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditChatBlocklist extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ChatBlocklistResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->value ?: '');
    }

    protected function recordChromePills(): array
    {
        $expires = $this->record?->expires_at;
        if (! $expires) {
            return [[__('Permanent'), 'bad']];
        }

        return [$expires->isPast() ? [__('Expirat'), 'mute'] : [__('Temporar'), 'warn']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            filled($r?->type) ? (string) $r->type : null,
            $r?->expires_at ? __('Expiră') . ' ' . $r->expires_at->format('d.m.Y H:i') : null,
            $r?->creator?->name,
        ];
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
