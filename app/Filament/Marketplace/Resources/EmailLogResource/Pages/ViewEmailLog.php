<?php

namespace App\Filament\Marketplace\Resources\EmailLogResource\Pages;

use App\Filament\Marketplace\Resources\EmailLogResource;
use App\Filament\Marketplace\Resources\EventResource;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Resources\OrderResource;
use App\Filament\Marketplace\Resources\OrganizerResource;
use App\Support\MarketplaceTz;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewEmailLog extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = EmailLogResource::class;

    protected string $view = 'filament.marketplace.comms.view-email-log';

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
            $r->sent_at ? $this->formatDate($r->sent_at) : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        // Aceeasi actiune ca in lista.
        return [
            Action::make('resend')
                ->label(__('Retrimite'))
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->visible(fn () => in_array($this->record->status, ['failed', 'bounced']))
                ->action(fn () => EmailLogResource::resend($this->record)),
        ];
    }

    protected function formatDate($date): string
    {
        return $date->copy()->setTimezone(MarketplaceTz::tz())->format('d.m.Y H:i');
    }

    /**
     * Delivery steps in order; the bounce row only when it happened.
     *
     * @return array<int, array{label: string, at: ?string, tone: string}>
     */
    public function timeline(): array
    {
        $steps = [
            ['Trimis', 'sent_at', 'ok'],
            ['Livrat', 'delivered_at', 'ok'],
            ['Deschis', 'opened_at', 'ok'],
            ['Click', 'clicked_at', 'ok'],
        ];
        if ($this->record->bounced_at) {
            $steps[] = ['Respins (bounce)', 'bounced_at', 'bad'];
        }

        return array_map(fn (array $s) => [
            'label' => __($s[0]),
            'at' => $this->record->{$s[1]} ? $this->formatDate($this->record->{$s[1]}) : null,
            'tone' => $s[2],
        ], $steps);
    }

    /**
     * Records the email belongs to, limited to this marketplace.
     *
     * @return array<int, array{label: string, text: string, url: string}>
     */
    public function relatedLinks(): array
    {
        $log = $this->record;
        $marketplaceId = $log->marketplace_client_id;
        $own = fn ($model) => $model && (int) $model->marketplace_client_id === (int) $marketplaceId;
        $links = [];

        $order = $log->order;
        if ($own($order)) {
            $links[] = ['label' => __('Comandă'), 'text' => (string) ($order->order_number ?: '#' . $order->id), 'url' => OrderResource::getUrl('view', ['record' => $order])];
        }

        $customer = $log->customer ?: ($own($order) ? $order->marketplaceCustomer : null);
        if ($own($customer)) {
            $links[] = ['label' => __('Client'), 'text' => (string) (trim((string) $customer->full_name) ?: $customer->email), 'url' => MarketplaceCustomerResource::getUrl('view', ['record' => $customer])];
        }

        $organizer = $log->organizer ?: ($own($order) ? $order->marketplaceOrganizer : null);
        if ($own($organizer)) {
            $links[] = ['label' => __('Organizator'), 'text' => (string) ($organizer->name ?: $organizer->company_name), 'url' => OrganizerResource::getUrl('view', ['record' => $organizer])];
        }

        $eventId = data_get($log->metadata, 'event_id');
        $event = $own($order) ? $order->event : null;
        $event = $event ?: ($eventId ? \App\Models\Event::find($eventId) : null);
        if ($own($event)) {
            $title = $event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en') ?: '#' . $event->id;
            $links[] = ['label' => __('Eveniment'), 'text' => (string) $title, 'url' => EventResource::getUrl('edit', ['record' => $event])];
        }

        return $links;
    }
}
