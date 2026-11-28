<?php

namespace App\Filament\Marketplace\Resources\AffiliateResource\Pages;

use App\Filament\Marketplace\Resources\AffiliateResource;
use App\Models\AffiliateCoupon;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAffiliate extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = AffiliateResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: '');
    }

    protected function recordChromePills(): array
    {
        return match ($this->record?->status) {
            'active' => [[__('Activ'), 'ok']],
            'pending' => [[__('În așteptare'), 'warn']],
            'suspended' => [[__('Suspendat'), 'bad']],
            default => [[__('Inactiv'), 'mute']],
        };
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $this->recordChromeCode($r?->code),
            $r?->contact_email,
            $r ? ($r->commission_type === 'fixed' ? number_format((float) $r->commission_rate, 2) . ' RON' : $r->commission_rate . '%') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    protected function afterSave(): void
    {
        // Update coupon if provided
        $couponCode = $this->data['coupon_code'] ?? null;
        $existingCoupon = $this->record->coupons()->where('active', true)->first();

        if ($couponCode) {
            if ($existingCoupon) {
                $existingCoupon->update(['coupon_code' => strtoupper($couponCode)]);
            } else {
                AffiliateCoupon::create([
                    'affiliate_id' => $this->record->id,
                    'coupon_code' => strtoupper($couponCode),
                    'active' => true,
                ]);
            }
        } elseif ($existingCoupon) {
            $existingCoupon->update(['active' => false]);
        }
    }
}
