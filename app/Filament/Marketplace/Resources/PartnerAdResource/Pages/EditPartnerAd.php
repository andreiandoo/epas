<?php

namespace App\Filament\Marketplace\Resources\PartnerAdResource\Pages;

use App\Filament\Marketplace\Resources\PartnerAdResource;
use App\Models\PartnerAd;
use App\Services\Partners\PartnerAds;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPartnerAd extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = PartnerAdResource::class;

    protected function recordChromeTitle(): string
    {
        return html_entity_decode((string) ($this->record?->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        $pills = [match ($r?->status) {
            PartnerAd::STATUS_ACTIVE => [__('Activă'), 'ok'],
            PartnerAd::STATUS_PAUSED => [__('Pe pauză'), 'warn'],
            default => [__('Ciornă'), 'mute'],
        }];
        $sync = match ($r?->sync_status) {
            PartnerAd::SYNC_PENDING => [__('Se trimite'), 'warn'],
            PartnerAd::SYNC_PUBLISHED => [__('Publicată'), 'ok'],
            PartnerAd::SYNC_WITHDRAWN => [__('Retrasă'), 'mute'],
            PartnerAd::SYNC_FAILED => [__('Eroare'), 'bad'],
            default => null,
        };
        if ($sync) {
            $pills[] = $sync;
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->partner?->name,
            $r?->format ? (string) $r->format : null,
        ];
    }

    /**
     * The format select holds "zone|format".
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['format'] = ($data['slot'] ?? '') . '|' . ($data['format'] ?? '');

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The partner field is disabled on edit and not submitted.
        $data['marketplace_partner_id'] = $this->record->marketplace_partner_id;

        return PartnerAdResource::prepareForSave($data);
    }

    protected function afterSave(): void
    {
        app(PartnerAds::class)->sync($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pause')
                ->label(__('Pune pe pauză'))
                ->icon('heroicon-o-pause')
                ->color('warning')
                ->visible(fn () => $this->record->status === PartnerAd::STATUS_ACTIVE)
                ->action(function () {
                    PartnerAdResource::changeStatus($this->record, PartnerAd::STATUS_PAUSED);
                    $this->refreshFormData(['status']);
                }),
            Actions\Action::make('activate')
                ->label(__('Activează'))
                ->icon('heroicon-o-play')
                ->color('success')
                ->visible(fn () => $this->record->status !== PartnerAd::STATUS_ACTIVE)
                ->action(function () {
                    PartnerAdResource::changeStatus($this->record, PartnerAd::STATUS_ACTIVE);
                    $this->refreshFormData(['status']);
                }),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make()
                    ->modalDescription(__('Reclama se retrage și de pe site-ul partenerului.'))
                    ->before(fn () => app(PartnerAds::class)->withdrawBeforeDelete($this->record)),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }
}
