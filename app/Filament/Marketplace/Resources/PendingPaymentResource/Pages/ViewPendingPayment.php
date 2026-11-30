<?php

namespace App\Filament\Marketplace\Resources\PendingPaymentResource\Pages;

use App\Filament\Marketplace\Resources\PayoutResource;
use App\Filament\Marketplace\Resources\PendingPaymentResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPendingPayment extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = PendingPaymentResource::class;

    protected function recordChromeTitle(): string
    {
        return __('Plată decont') . ' ' . ($this->record->reference ?? '#' . $this->record->id);
    }

    protected function recordChromePills(): array
    {
        return [match ($this->record->status) {
            'pending', 'approved', 'processing' => [__('În așteptare'), 'warn'],
            'completed' => [__('Achitat'), 'ok'],
            'rejected' => [__('Respins'), 'bad'],
            default => [(string) $this->record->status, 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $organizer = $r->organizer?->company_name ?: $r->organizer?->name;
        $t = $r->event?->title;
        $event = is_array($t) ? ($t['ro'] ?? $t['en'] ?? (reset($t) ?: null)) : $t;

        return [
            $organizer,
            $event ? \Illuminate\Support\Str::limit((string) $event, 60) : null,
            $r->decont_series,
            $r->created_at ? \App\Support\MarketplaceTz::fmt($r->created_at, 'd.m.Y', fallback: '') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        // Acțiunile Achitat / Respins trăiesc în infolist sidebar — vezi
        // PendingPaymentResource::infolist(). Header lăsat doar cu link
        // înapoi spre decontul standard pentru fluxul complet (recalc
        // snapshot, edit bilete, etc).
        return [
            Actions\Action::make('view_full_decont')
                ->label(__('Vezi decontul complet'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => PayoutResource::getUrl('view', ['record' => $this->record->id]))
                ->openUrlInNewTab(),
        ];
    }
}
