<?php

namespace App\Filament\Marketplace\Resources\ExperienceConfigResource\Pages;

use App\Filament\Marketplace\Resources\ExperienceConfigResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditExperienceConfig extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ExperienceConfigResource::class;

    protected function recordChromeTitle(): string
    {
        return __('Configurare experiență (XP)');
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            filled($r?->level_formula) ? ucfirst((string) $r->level_formula) : null,
            $r && filled($r->max_level) ? __('Nivel maxim') . ' ' . $r->max_level : null,
            $r?->updated_at ? __('Actualizat') . ' ' . $r->updated_at->format('d.m.Y H:i') : null,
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
