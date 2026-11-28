<?php

namespace App\Filament\Marketplace\Resources\TicketTypeResource\Pages;

use App\Filament\Marketplace\Resources\TicketTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTicketType extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = TicketTypeResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?? '');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;

        if (! $r || ! isset($r->is_active)) {
            return [];
        }

        return [$r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        $event = $r?->event?->getTranslation('title', 'ro') ?: $r?->event?->getTranslation('title', 'en');

        return [
            $event ? html_entity_decode((string) $event, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null,
            $this->recordChromeCode($r?->sku),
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
