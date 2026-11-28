<?php

namespace App\Filament\Marketplace\Resources\ExperienceActionResource\Pages;

use App\Filament\Marketplace\Resources\ExperienceActionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditExperienceAction extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ExperienceActionResource::class;

    protected function recordChromeTitle(): string
    {
        $name = $this->record?->getTranslation('name', 'ro') ?: $this->record?->getTranslation('name', 'en');

        return html_entity_decode((string) ($name ?: $this->record?->action_type_label), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->action_type_label,
            $r?->xp_type_label,
            $r ? (int) $r->xp_amount . ' XP' : null,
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
