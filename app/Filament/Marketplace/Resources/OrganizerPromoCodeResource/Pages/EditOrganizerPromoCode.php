<?php

namespace App\Filament\Marketplace\Resources\OrganizerPromoCodeResource\Pages;

use App\Filament\Marketplace\Resources\OrganizerPromoCodeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOrganizerPromoCode extends EditRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = OrganizerPromoCodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function recordChromeTitle(): string
    {
        return (string) $this->record->code;
    }

    protected function recordChromePills(): array
    {
        return [match ($this->record->status) {
            'active' => [__('Activ'), 'ok'],
            'expired' => [__('Expirat'), 'bad'],
            'exhausted' => [__('Epuizat'), 'bad'],
            'inactive' => [__('Inactiv'), 'warn'],
            default => [__('Ciornă'), 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $discount = $r->type === 'percentage'
            ? rtrim(rtrim((string) $r->value, '0'), '.') . '%'
            : number_format((float) $r->value, 2) . ' RON';

        return [
            $r->name,
            $r->organizer?->name,
            $discount,
            __('Utilizări') . ': ' . ((int) $r->usage_count) . '/' . ($r->usage_limit ?? '∞'),
            $r->expires_at ? __('Expiră') . ' ' . $r->expires_at->format('d.m.Y') : null,
        ];
    }
}
