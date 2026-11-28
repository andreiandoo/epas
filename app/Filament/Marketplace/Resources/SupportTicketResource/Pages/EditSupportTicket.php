<?php

namespace App\Filament\Marketplace\Resources\SupportTicketResource\Pages;

use App\Filament\Marketplace\Resources\SupportTicketResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSupportTicket extends EditRecord
{
    // Not together with TranslatesPageLabels: both define getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = SupportTicketResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->subject ?: __('Tichet'));
    }

    protected function recordChromePills(): array
    {
        if (! $this->record) {
            return [];
        }
        [$status, $statusTone] = SupportTicketResource::statusPill((string) $this->record->status);

        return [[$status, $statusTone]];
    }

    protected function recordChromeMeta(): array
    {
        $t = $this->record;

        return [
            $this->recordChromeCode($t?->ticket_number),
            $t?->department?->getTranslation('name', 'ro'),
            $t?->opened_at ? __('deschis') . ' ' . \App\Support\MarketplaceTz::fmt($t->opened_at, 'd.m.Y H:i', fallback: '') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
        ];
    }
}
