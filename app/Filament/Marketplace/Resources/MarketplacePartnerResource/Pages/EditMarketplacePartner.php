<?php

namespace App\Filament\Marketplace\Resources\MarketplacePartnerResource\Pages;

use App\Filament\Marketplace\Resources\MarketplacePartnerResource;
use App\Models\MarketplacePartnerDelivery;
use App\Services\Partners\PartnerWebhooks;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditMarketplacePartner extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MarketplacePartnerResource::class;

    protected function recordChromeTitle(): string
    {
        return html_entity_decode((string) ($this->record?->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->status === 'active' ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $last = $r?->last_used_at
            ? __('Ultima folosire') . ': ' . $r->last_used_at->timezone('Europe/Bucharest')->format('d.m.Y H:i')
            : __('Niciodată folosită');

        return [
            $this->recordChromeCode($r?->slug),
            $r?->api_key_prefix ? $this->recordChromeCode($r->api_key_prefix . '…') : null,
            $last,
        ];
    }

    /**
     * outbound_secret is a hidden attribute, so the default fill leaves it out and
     * saving would erase it.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['outbound_secret'] = $this->record->outbound_secret;

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pingWebhook')
                ->label(__('Trimite test'))
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->visible(fn () => !empty($this->record->webhook_url) && !empty($this->record->outbound_secret))
                ->action(function () {
                    $delivery = app(PartnerWebhooks::class)->ping($this->record);

                    $sent = $delivery->status === MarketplacePartnerDelivery::STATUS_SENT;
                    Notification::make()
                        ->title($sent ? __('Partenerul a răspuns') . ' ' . $delivery->http_status : __('Testul a eșuat'))
                        ->body($sent ? null : ($delivery->error ?? __('Fără răspuns')))
                        ->status($sent ? 'success' : 'danger')
                        ->send();
                }),
            Actions\ActionGroup::make([
                Actions\Action::make('regenerateApiKey')
                    ->label(__('Generează cheie nouă'))
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(__('Cheia actuală nu va mai funcționa. Partenerul trebuie să primească noua cheie.'))
                    ->action(function () {
                        MarketplacePartnerResource::notifyNewKey($this->record, $this->record->regenerateApiKey());
                    }),
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }
}
