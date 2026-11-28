<?php

namespace App\Filament\Marketplace\Resources\CountyResource\Pages;

use App\Filament\Marketplace\Resources\CountyResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCounty extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = CountyResource::class;

    protected function recordChromeTitle(): string
    {
        $r = $this->record;
        $name = $r?->getTranslation('name', 'ro') ?: $r?->getTranslation('name', 'en');

        return html_entity_decode((string) ($name ?: ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;

        if (! $r) {
            return [];
        }

        $pills = [$r->is_visible ? [__('Vizibil'), 'ok'] : [__('Ascuns'), 'mute']];
        if ($r->is_featured) {
            $pills[] = [__('Promovat'), 'warn'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        $region = $r?->region?->getTranslation('name', 'ro') ?: $r?->region?->getTranslation('name', 'en');

        return [
            $this->recordChromeCode($r?->slug, '/'),
            $r?->code,
            $region ? html_entity_decode((string) $region, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null,
            $r?->country,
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
