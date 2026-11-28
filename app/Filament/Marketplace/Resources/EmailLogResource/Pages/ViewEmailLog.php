<?php

namespace App\Filament\Marketplace\Resources\EmailLogResource\Pages;

use App\Filament\Marketplace\Resources\EmailLogResource;
use App\Support\MarketplaceTz;
use Filament\Resources\Pages\ViewRecord;

class ViewEmailLog extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = EmailLogResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->subject ?: $this->record?->to_email ?: parent::getTitle());
    }

    protected function recordChromePills(): array
    {
        $status = (string) $this->record->status;

        return [match ($status) {
            'delivered', 'opened', 'clicked' => [__($status === 'delivered' ? 'Delivered' : ($status === 'opened' ? 'Opened' : 'Clicked')), 'ok'],
            'sent' => [__('Sent'), 'info'],
            'bounced' => [__('Bounced'), 'warn'],
            'failed' => [__('Failed'), 'bad'],
            default => [__('Pending'), 'mute'],
        }];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->to_email,
            $r->template_slug ? $this->recordChromeCode($r->template_slug) : null,
            $r->sent_at ? $r->sent_at->copy()->setTimezone(MarketplaceTz::tz())->format('d.m.Y H:i') : null,
        ];
    }
}
