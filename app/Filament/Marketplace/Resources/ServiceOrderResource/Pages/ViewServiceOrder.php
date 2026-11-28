<?php

namespace App\Filament\Marketplace\Resources\ServiceOrderResource\Pages;

use App\Filament\Marketplace\Resources\ServiceOrderResource;
use App\Models\ServiceOrder;
use App\Models\TrackingIntegration;
use App\Services\OrganizerNotificationService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class ViewServiceOrder extends ViewRecord
{
    // Not together with TranslatesPageLabels: both define getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ServiceOrderResource::class;

    // Read-only layout in the card style; the form schema stays on the resource.
    protected string $view = 'filament.marketplace.service-orders.view-service-order';

    /** Title = the service type. */
    protected function recordChromeTitle(): string
    {
        $r = $this->record;

        return match ($r?->service_type) {
            'featuring' => __('Promovare eveniment'),
            'location_featuring' => __('Promovare locație'),
            'email' => __('Email marketing'),
            'tracking' => __('Tracking reclame'),
            'campaign' => __('Campanie'),
            'extended_artist' => __('Artist extins'),
            default => ucfirst((string) $r?->service_type) ?: __('Comandă servicii'),
        };
    }

    /** One pill: order state | payment state. */
    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        [$label, $tone] = match ($r->status) {
            'draft' => [__('Ciornă'), 'mute'],
            'pending_payment' => [__('Așteaptă plata'), 'warn'],
            'processing' => [__('În procesare'), 'warn'],
            'active' => [__('Activă'), 'ok'],
            'completed' => [__('Finalizată'), 'ok'],
            'cancelled' => [__('Anulată'), 'bad'],
            'refunded' => [__('Rambursată'), 'bad'],
            default => [ucfirst((string) $r->status), 'mute'],
        };

        $redundant = ($r->payment_status === 'pending' && in_array($r->status, ['draft', 'pending_payment'], true))
            || ($r->payment_status === 'refunded' && $r->status === 'refunded');
        if (! $redundant) {
            [$pLabel, $pTone] = $this->paymentPill();
            $label .= ' | ' . mb_strtolower($pLabel);
            if ($pTone === 'bad') {
                $tone = 'bad';
            }
        }

        return [[$label, $tone]];
    }

    /** @return array{0: string, 1: string} */
    public function paymentPill(): array
    {
        return match ($this->record?->payment_status) {
            'paid' => [__('Plătită'), 'ok'],
            'pending' => [__('Plată în așteptare'), 'warn'],
            'failed' => [__('Plată eșuată'), 'bad'],
            'refunded' => [__('Plată rambursată'), 'mute'],
            default => [ucfirst((string) $this->record?->payment_status), 'mute'],
        };
    }

    public function getHeading(): string|Htmlable
    {
        $html = e($this->recordChromeTitle())
            . ' <span class="ep-so-no">' . e((string) $this->record?->order_number) . '</span>';
        foreach ($this->recordChromePills() as [$label, $tone]) {
            $html .= ' <span class="ep-rec-pill ep-rec-pill--' . e($tone) . '"><i></i>' . e($label) . '</span>';
        }

        return new HtmlString($html);
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $organizer = $r->organizer
            ? new HtmlString('<a href="' . e(\App\Filament\Marketplace\Resources\OrganizerResource::getUrl('view', ['record' => $r->marketplace_organizer_id])) . '">' . e((string) $r->organizer->name) . '</a>')
            : null;
        $event = $r->event
            ? new HtmlString('<a href="' . e(\App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $r->marketplace_event_id])) . '">' . e((string) $r->event->name) . '</a>')
            : null;

        return [
            $organizer,
            $event,
            $this->periodLabel(),
            number_format((float) $r->total, 2, ',', '.') . ' ' . $r->currency . ' ' . __('cu TVA'),
        ];
    }

    protected function periodLabel(): ?string
    {
        $r = $this->record;
        if ($r->service_type === 'email' && $r->scheduled_at) {
            return $r->scheduled_at->copy()->setTimezone('Europe/Bucharest')->format('d.m.Y H:i');
        }
        $start = $r->service_start_date?->format('d.m.Y');
        $end = $r->service_end_date?->format('d.m.Y');
        if ($start && $end) {
            return $start . ' – ' . $end;
        }

        return $start ?: $end;
    }

    public function getBreadcrumbs(): array
    {
        return [
            ServiceOrderResource::getUrl('index') => __('Comenzi servicii'),
            (string) $this->record?->order_number,
        ];
    }

    /**
     * "Ce s-a comandat": rows depend on the service type (same data as the old
     * "Plasamente / Detalii" field, split into labelled rows).
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function orderedRows(): array
    {
        $r = $this->record;
        $config = $r->config ?? [];

        $eventCategory = null;
        $eventCity = null;
        if ($r->event) {
            $cat = $r->event->marketplaceEventCategory;
            if ($cat) {
                $name = is_array($cat->name) ? ($cat->name['ro'] ?? $cat->name['en'] ?? reset($cat->name)) : $cat->name;
                $eventCategory = trim(($name ?: '') . ($cat->slug ? " ({$cat->slug})" : ''));
            }
            $eventCity = $r->event->venue?->city;
        }
        $locationLabels = [
            'home_hero' => __('Prima pagină - Hero'),
            'home_recommendations' => __('Prima pagină - Recomandări'),
            'category' => __('Pagina categorie') . ($eventCategory ? ": {$eventCategory}" : ' (' . __('categoria evenimentului') . ')'),
            'city' => __('Pagina oraș') . ($eventCity ? ": {$eventCity}" : ' (' . __('orașul evenimentului') . ')'),
        ];

        return match ($r->service_type) {
            'featuring', 'location_featuring' => [[
                __('Plasamente'),
                implode(', ', array_map(fn ($loc) => $locationLabels[$loc] ?? $loc, $config['locations'] ?? [])) ?: '-',
            ]],
            'email' => [
                [__('Audiență'), ($config['audience_type'] ?? '') === 'own' ? __('Clienții tăi') : __('Baza marketplace')],
                [__('Destinatari'), number_format((int) ($config['recipient_count'] ?? 0))],
            ],
            'tracking' => [
                [__('Platforme'), implode(', ', $config['platforms'] ?? []) ?: '-'],
                [__('Durată'), ($config['duration_months'] ?? 1) . ' ' . __('luni')],
            ],
            'campaign' => [
                [__('Tip campanie'), (string) ($config['campaign_type'] ?? 'custom')],
                [__('Buget'), number_format((float) ($config['budget'] ?? 0)) . ' RON'],
            ],
            default => [[__('Detalii'), '-']],
        };
    }

    /**
     * Tracking pixel rows, one per purchased platform.
     *
     * @return array<int, array{platform: string, provider: string, pixel: string, state: string, tone: string}>
     */
    public function trackingRows(): array
    {
        $r = $this->record;
        $platforms = $r->config['platforms'] ?? [];
        if (empty($platforms)) {
            return [];
        }
        $integrations = TrackingIntegration::where('marketplace_organizer_id', $r->marketplace_organizer_id)
            ->get()->keyBy('provider');
        $platformLabels = ['facebook' => 'Facebook Pixel', 'google' => 'Google Ads', 'tiktok' => 'TikTok Pixel'];

        $rows = [];
        foreach ($platforms as $platform) {
            $provider = ServiceOrder::TRACKING_PLATFORM_PROVIDER_MAP[$platform] ?? null;
            $row = $provider ? $integrations->get($provider) : null;
            $pixelId = (string) ($row?->getProviderId() ?? '');
            $toggle = (bool) ($row?->settings['toggle_enabled'] ?? false);
            if ($pixelId !== '') {
                [$state, $tone] = [__('Activ'), 'ok'];
            } elseif ($toggle) {
                [$state, $tone] = [__('Necesită Pixel ID'), 'warn'];
            } else {
                [$state, $tone] = [__('Comutator oprit'), 'mute'];
            }
            $rows[] = [
                'platform' => $platformLabels[$platform] ?? ucfirst((string) $platform),
                'provider' => $provider ?? '?',
                'pixel' => $pixelId,
                'state' => $state,
                'tone' => $tone,
            ];
        }

        return $rows;
    }

    /** Newsletter figures for email orders, or null when none is linked yet. */
    public function emailStats(): ?array
    {
        $nl = $this->record->getLinkedNewsletter();
        if (! $nl) {
            return null;
        }

        return [
            'total' => (int) $nl->total_recipients,
            'sent' => (int) $nl->sent_count,
            'opened' => (int) $nl->opened_count,
            'clicked' => (int) $nl->clicked_count,
            'failed' => (int) $nl->failed_count,
            'unsub' => (int) $nl->unsubscribed_count,
            'open_rate' => $nl->sent_count > 0 ? round(($nl->opened_count / $nl->sent_count) * 100, 1) . '%' : '0%',
            'click_rate' => $nl->opened_count > 0 ? round(($nl->clicked_count / $nl->opened_count) * 100, 1) . '%' : '0%',
            'status' => match ($nl->status) {
                'sent' => [__('Trimis'), 'ok'],
                'sending' => [__('Se trimite'), 'info'],
                'scheduled' => [__('Programat'), 'warn'],
                'failed' => [__('Eșuat'), 'bad'],
                'cancelled' => [__('Anulat'), 'mute'],
                default => [ucfirst((string) $nl->status), 'mute'],
            },
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Reminder notification when tracking has at least one platform
            // still missing a pixel ID. Only visible while there's actually
            // something for the organizer to do.
            Action::make('request_pixel_ids')
                ->label(__('Cere pixel ID de la organizator'))
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->visible(function (ServiceOrder $record): bool {
                    if ($record->service_type !== ServiceOrder::TYPE_TRACKING) return false;
                    $platforms = $record->config['platforms'] ?? [];
                    if (empty($platforms)) return false;
                    $integrations = TrackingIntegration::where('marketplace_organizer_id', $record->marketplace_organizer_id)->get()->keyBy('provider');
                    foreach ($platforms as $platform) {
                        $provider = ServiceOrder::TRACKING_PLATFORM_PROVIDER_MAP[$platform] ?? null;
                        $row = $provider ? $integrations->get($provider) : null;
                        if (empty($row?->getProviderId() ?? '')) {
                            return true; // at least one platform missing its pixel id
                        }
                    }
                    return false;
                })
                ->requiresConfirmation()
                ->modalHeading(__('Trimite reminder organizator'))
                ->modalDescription(__('Organizatorul va primi o notificare cu link către pagina comenzii unde poate completa pixel ID-urile lipsă.'))
                ->action(function (ServiceOrder $record): void {
                    try {
                        OrganizerNotificationService::notifyServiceOrderStatus($record, 'started');
                        Notification::make()
                            ->success()
                            ->title(__('Reminder trimis'))
                            ->body(__('Notificarea a fost adăugată în contul organizatorului.'))
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->danger()
                            ->title(__('Eroare la trimitere'))
                            ->body($e->getMessage())
                            ->send();
                    }
                }),

            ActionGroup::make([
                // Always available for paid tracking orders: legacy orders paid before
                // activateTracking() existed, or recovery after an organizer-side desync.
                // Idempotent on the model side.
                Action::make('reactivate_tracking')
                    ->label(__('Rulează din nou activarea'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (ServiceOrder $record): bool =>
                        $record->service_type === ServiceOrder::TYPE_TRACKING
                        && $record->payment_status === ServiceOrder::PAYMENT_PAID)
                    ->requiresConfirmation()
                    ->modalHeading(__('Rulezi din nou activarea serviciului?'))
                    ->modalDescription(__('Rulează din nou activarea serviciului: activează urmărirea pentru organizator și pregătește pixelii pentru fiecare platformă cumpărată. Nu modifică ID-urile de pixel deja completate.'))
                    ->action(function (ServiceOrder $record): void {
                        $record->activate();
                        Notification::make()
                            ->success()
                            ->title(__('Activarea a fost rulată'))
                            ->body(__('Verifică cardul Pixeli de mai jos.'))
                            ->send();
                    }),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-chevron-down')
                ->iconPosition(\Filament\Support\Enums\IconPosition::After)
                ->color('gray')
                ->button(),
        ];
    }
}
