<?php

namespace App\Filament\Marketplace\Resources\EventCategoryResource\Pages;

use App\Filament\Marketplace\Resources\EventCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEventCategory extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = EventCategoryResource::class;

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

        $parent = $r?->parent?->getTranslation('name', 'ro') ?: $r?->parent?->getTranslation('name', 'en');

        return [
            $this->recordChromeCode($r?->slug, '/'),
            $parent ? __('Părinte') . ': ' . html_entity_decode((string) $parent, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null,
            $r && $r->event_count !== null ? number_format((int) $r->event_count, 0, ',', '.') . ' ' . __('evenimente') : null,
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
