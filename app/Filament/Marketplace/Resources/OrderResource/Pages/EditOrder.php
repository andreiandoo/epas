<?php

namespace App\Filament\Marketplace\Resources\OrderResource\Pages;

use App\Filament\Marketplace\Resources\OrderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = OrderResource::class;

    protected function recordChromeTitle(): string
    {
        $order = $this->record;

        return trim((string) ($order?->order_number ?: ($order ? '#' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT) : ''))) ?: parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        return [match ($this->record->status) {
            'pending' => [__('În așteptare'), 'warn'],
            'paid' => [__('Plătită'), 'ok'],
            'confirmed' => [__('Confirmată'), 'ok'],
            'completed' => [__('Finalizată'), 'ok'],
            'cancelled' => [__('Anulată'), 'bad'],
            'refunded' => [__('Rambursată'), 'mute'],
            'partially_refunded' => [__('Rambursată parțial'), 'warn'],
            'failed' => [__('Eșuată'), 'bad'],
            'expired' => [__('Expirată'), 'mute'],
            default => [ucfirst((string) $this->record->status), 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->customer_name ?: null,
            $r->customer_email ?: null,
            number_format((float) ($r->total ?? 0), 2, ',', '.') . ' ' . ($r->currency ?? 'RON'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
        ];
    }
}
