<?php

namespace App\Filament\Marketplace\Resources\BadgeResource\Pages;

use App\Filament\Marketplace\Resources\BadgeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBadge extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = BadgeResource::class;

    protected function recordChromeTitle(): string
    {
        $name = $this->record?->getTranslation('name', 'ro') ?: $this->record?->getTranslation('name', 'en');

        return html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $pills = [$this->record?->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute']];
        if ($this->record?->is_secret) {
            $pills[] = [__('Secretă'), 'warn'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->category_label,
            $r ? $r->rarity_name : null,
            $r ? (int) $r->xp_reward . ' XP' : null,
            $r ? (int) $r->bonus_points . ' ' . __('puncte') : null,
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
