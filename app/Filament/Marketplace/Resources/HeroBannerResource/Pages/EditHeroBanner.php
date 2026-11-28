<?php

namespace App\Filament\Marketplace\Resources\HeroBannerResource\Pages;

use App\Filament\Marketplace\Resources\HeroBannerResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditHeroBanner extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = HeroBannerResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: parent::getTitle());
    }

    protected function recordChromePills(): array
    {
        return [$this->record->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            __('Poziția') . ' ' . $r->position,
            $r->starts_at ? __('De la') . ' ' . $r->starts_at->format('d.m.Y H:i') : null,
            $r->ends_at ? __('Până la') . ' ' . $r->ends_at->format('d.m.Y H:i') : null,
            $this->recordChromeCode($r->url),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([DeleteAction::make()])
                ->label(__('Mai multe'))->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }
}
