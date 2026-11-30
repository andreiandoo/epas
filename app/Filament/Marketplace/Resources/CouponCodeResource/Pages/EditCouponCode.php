<?php

namespace App\Filament\Marketplace\Resources\CouponCodeResource\Pages;

use App\Filament\Marketplace\Resources\CouponCodeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCouponCode extends EditRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = CouponCodeResource::class;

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
            'exhausted' => [__('Epuizat'), 'warn'],
            'expired' => [__('Expirat'), 'bad'],
            default => [__('Inactiv'), 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $discount = match ($r->discount_type) {
            'percentage' => rtrim(rtrim((string) $r->discount_value, '0'), '.') . '%',
            'fixed_amount' => number_format((float) $r->discount_value, 2) . ' RON',
            default => __('Free Shipping'),
        };

        return [
            $discount,
            __('Utilizări') . ': ' . ((int) $r->current_uses) . '/' . ($r->max_uses_total ?? '∞'),
            $r->expires_at ? __('Expiră') . ' ' . $r->expires_at->format('d.m.Y') : null,
            $r->source === 'organizer' ? __('Organizator') : null,
        ];
    }
}
