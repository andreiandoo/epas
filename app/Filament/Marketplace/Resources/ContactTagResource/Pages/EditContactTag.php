<?php

namespace App\Filament\Marketplace\Resources\ContactTagResource\Pages;

use App\Filament\Marketplace\Resources\ContactTagResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditContactTag extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ContactTagResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: parent::getTitle());
    }

    protected function recordChromeMeta(): array
    {
        return [
            $this->record->customers()->count() . ' ' . __('contacte'),
            $this->recordChromeCode($this->record->color),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([Actions\DeleteAction::make()])
                ->label(__('Mai multe'))->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }
}
