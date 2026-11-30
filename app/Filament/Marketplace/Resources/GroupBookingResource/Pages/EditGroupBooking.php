<?php

namespace App\Filament\Marketplace\Resources\GroupBookingResource\Pages;

use App\Filament\Marketplace\Resources\GroupBookingResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditGroupBooking extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = GroupBookingResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->group_name ?: parent::getTitle());
    }

    protected function recordChromePills(): array
    {
        return [match ($this->record->status) {
            'draft' => [__('Draft'), 'mute'],
            'pending' => [__('Pending'), 'warn'],
            'confirmed' => [__('Confirmed'), 'info'],
            'paid' => [__('Paid'), 'ok'],
            'cancelled' => [__('Cancelled'), 'bad'],
            default => [ucfirst((string) $this->record->status), 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $eventTitle = $r->event?->title;
        if (is_array($eventTitle)) {
            $eventTitle = $eventTitle[app()->getLocale()] ?? (reset($eventTitle) ?: null);
        }

        return [
            $eventTitle,
            $r->total_tickets ? $r->total_tickets . ' ' . __('bilete') : null,
            number_format($r->getFinalAmount(), 2) . ' ' . ($r->marketplaceClient?->currency ?? 'RON'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }
}
