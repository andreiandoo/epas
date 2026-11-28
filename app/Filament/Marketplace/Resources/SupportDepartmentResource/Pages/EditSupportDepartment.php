<?php

namespace App\Filament\Marketplace\Resources\SupportDepartmentResource\Pages;

use App\Filament\Marketplace\Resources\SupportDepartmentResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSupportDepartment extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = SupportDepartmentResource::class;

    protected function recordChromeTitle(): string
    {
        $r = $this->record;
        $name = $r?->getTranslation('name', 'ro') ?: $r?->getTranslation('name', 'en') ?: $r?->slug;

        return html_entity_decode((string) ($name ?: ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        return $this->record ? [$this->record->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']] : [];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $this->recordChromeCode($r?->slug),
            $r ? $r->problemTypes()->count() . ' ' . __('tipuri probleme') : null,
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
