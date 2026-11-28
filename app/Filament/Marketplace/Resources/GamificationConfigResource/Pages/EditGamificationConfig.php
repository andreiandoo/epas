<?php

namespace App\Filament\Marketplace\Resources\GamificationConfigResource\Pages;

use App\Filament\Marketplace\Resources\GamificationConfigResource;
use Filament\Resources\Pages\EditRecord;

class EditGamificationConfig extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = GamificationConfigResource::class;

    protected function recordChromeTitle(): string
    {
        return __('Configurare puncte fidelitate');
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r && filled($r->earn_percentage) ? __('Acumulare') . ' ' . $r->earn_percentage . '%' : null,
            $r?->updated_at ? __('Actualizat') . ' ' . $r->updated_at->format('d.m.Y H:i') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Don't allow delete - config should always exist
        ];
    }
}
