<?php

namespace App\Filament\Marketplace\Resources\TaxRegistryResource\Pages;

use App\Filament\Marketplace\Resources\TaxRegistryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTaxRegistry extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = TaxRegistryResource::class;

    protected function recordChromeTitle(): string
    {
        return html_entity_decode((string) ($this->record?->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        return [
            $r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute'],
            $r->submission_method ? [(string) $r->submissionLabel(), 'ok'] : [__('Depunere nesetată'), 'warn'],
        ];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $this->recordChromeCode($r?->cif),
            $r?->subname ? (string) $r->subname : null,
            $r ? trim(implode(', ', array_filter([(string) $r->city, (string) $r->county]))) ?: null : null,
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

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
