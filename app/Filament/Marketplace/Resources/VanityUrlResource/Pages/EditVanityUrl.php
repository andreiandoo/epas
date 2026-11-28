<?php

namespace App\Filament\Marketplace\Resources\VanityUrlResource\Pages;

use App\Filament\Marketplace\Resources\VanityUrlResource;
use App\Models\MarketplaceVanityUrl;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditVanityUrl extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = VanityUrlResource::class;

    protected function recordChromeTitle(): string
    {
        return $this->record?->slug ? '/' . $this->record->slug : '';
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        return [
            $r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute'],
            [(string) (MarketplaceVanityUrl::typeLabels()[$r->target_type] ?? $r->target_type), 'info'],
        ];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        return [
            '→ ' . \Illuminate\Support\Str::limit((string) ($r->getTargetLabel() ?? '—'), 80),
            number_format((int) $r->clicks_count, 0, ',', '.') . ' ' . __('click-uri'),
            $r->last_accessed_at ? __('Ultim accesat') . ' ' . $r->last_accessed_at->format('d.m.Y H:i') : null,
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
