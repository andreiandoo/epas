<?php

namespace App\Filament\Marketplace\Resources\CityIntentResource\Pages;

use App\Filament\Marketplace\Resources\CityIntentResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCityIntent extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = CityIntentResource::class;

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

        return [$r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $this->recordChromeCode($r?->slug, '/'),
            $r && $r->min_results_for_index !== null ? __('Min. rezultate') . ': ' . (int) $r->min_results_for_index : null,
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
