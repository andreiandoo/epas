<?php

namespace App\Filament\Marketplace\Resources\OrganizerResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\OrganizerResource;
use App\Filament\Marketplace\Resources\OrganizerResource\Concerns\HasOrganizerChrome;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOrganizer extends EditRecord
{
    use HasOrganizerChrome;
    use HasMarketplaceContext;
    use \App\Filament\Marketplace\Concerns\DisablesBrowserAutofill;

    protected static string $resource = OrganizerResource::class;

    protected function getHeaderActions(): array
    {
        return $this->organizerHeaderActions(Actions\ViewAction::make(), Actions\DeleteAction::make());
    }

    /**
     * Tracking integration providers wired to the form (TrackingIntegration table).
     * Form keys: tracking_integrations.{provider}_enabled, tracking_integrations.{provider}_id.
     */
    private const TRACKING_PROVIDERS = [
        'ga4'        => ['consent_category' => 'analytics',  'id_field' => 'measurement_id'],
        'gtm'        => ['consent_category' => 'analytics',  'id_field' => 'container_id'],
        'meta'       => ['consent_category' => 'marketing',  'id_field' => 'pixel_id'],
        'tiktok'     => ['consent_category' => 'marketing',  'id_field' => 'pixel_id'],
        'google_ads' => ['consent_category' => 'marketing',  'id_field' => 'conversion_id'],
    ];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillOrganizerIntegrations($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Pull tracking_integrations out of $data — they live in their own table, not the organizer row.
        $this->trackingFormState = $data['tracking_integrations'] ?? [];
        unset($data['tracking_integrations']);

        $this->capiFormState = $data['facebook_capi'] ?? null;
        unset($data['facebook_capi']);

        $this->audienceSubscriptionsFormState = isset($data['audience_subscriptions'])
            ? array_map('intval', (array) $data['audience_subscriptions'])
            : null;
        unset($data['audience_subscriptions']);

        $this->passwordForLinkedAccounts = filled($data['password'] ?? null) ? $data['password'] : null;

        return $data;
    }

    protected ?array $trackingFormState = null;
    protected ?array $capiFormState = null;
    protected ?array $audienceSubscriptionsFormState = null;
    protected ?string $passwordForLinkedAccounts = null;

    protected function afterSave(): void
    {
        if ($this->passwordForLinkedAccounts) {
            $password = $this->passwordForLinkedAccounts;
            $this->passwordForLinkedAccounts = null;
            $updated = rescue(fn () => app(\App\Services\Marketplace\AccountPasswordSync::class)
                ->applyToAll($this->record->marketplace_client_id, $this->record->email, $password, $this->record), []);
            if ($updated) {
                \Filament\Notifications\Notification::make()
                    ->title(__('Parola a fost aplicată și celorlalte conturi'))
                    ->body(\App\Services\Marketplace\AccountPasswordSync::appliedNotice($updated))
                    ->success()
                    ->send();
            }
        }

        try {
            $this->syncTrackingIntegrations();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('OrganizerResource: tracking sync failed', [
                'organizer_id' => $this->record->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            \Filament\Notifications\Notification::make()
                ->title(__('Tracking pixels nu au fost salvate'))
                ->body($e->getMessage())
                ->danger()->send();
        }

        try {
            $this->syncFacebookCapiConnection();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('OrganizerResource: facebook capi sync failed', [
                'organizer_id' => $this->record->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            \Filament\Notifications\Notification::make()
                ->title(__('Facebook CAPI nu a fost salvat'))
                ->body($e->getMessage())
                ->danger()->send();
        }

        try {
            $this->syncAudienceSubscriptions();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('OrganizerResource: audience subscriptions sync failed', [
                'organizer_id' => $this->record->id,
                'error' => $e->getMessage(),
            ]);
            \Filament\Notifications\Notification::make()
                ->title(__('Audience subscriptions nu au fost salvate'))
                ->body($e->getMessage())
                ->danger()->send();
        }
    }

    protected function syncTrackingIntegrations(): void
    {
        if ($this->trackingFormState === null) {
            return;
        }

        $marketplaceClientId = $this->record->marketplace_client_id;

        foreach (self::TRACKING_PROVIDERS as $provider => $cfg) {
            $enabled = (bool) ($this->trackingFormState["{$provider}_enabled"] ?? false);
            $providerId = trim((string) ($this->trackingFormState["{$provider}_id"] ?? ''));

            // firstOrNew (not updateOrCreate) so existing encrypted
            // credentials (api_secret / access_token) survive the save.
            // Rewriting settings from scratch on every save would wipe
            // them silently.
            $row = \App\Models\TrackingIntegration::firstOrNew([
                'marketplace_organizer_id' => $this->record->id,
                'provider' => $provider,
            ]);

            $existingSettings = $row->settings ?? [];

            $row->marketplace_client_id = $marketplaceClientId;
            $row->consent_category = $cfg['consent_category'];
            $row->enabled = $enabled && $providerId !== '';
            $row->settings = array_merge($existingSettings, [
                $cfg['id_field'] => $providerId,
                'inject_at' => 'head',
                'page_scope' => 'public',
                'toggle_enabled' => $enabled,
            ]);
            $row->save();

            // Server-side credentials — only touched when the admin
            // typed a new value (dehydrated fields drop empty state).
            if ($provider === 'ga4' && filled($this->trackingFormState['ga4_api_secret'] ?? null)) {
                $row->setCredential('api_secret', (string) $this->trackingFormState['ga4_api_secret']);
                $row->save();
            }
            if ($provider === 'tiktok' && filled($this->trackingFormState['tiktok_access_token'] ?? null)) {
                $row->setCredential('access_token', (string) $this->trackingFormState['tiktok_access_token']);
                $row->save();
            }
        }
    }

    protected function syncFacebookCapiConnection(): void
    {
        if ($this->capiFormState === null) {
            return;
        }

        $organizerId = $this->record->id;
        $marketplaceClientId = $this->record->marketplace_client_id;

        $enabled = (bool) ($this->capiFormState['enabled'] ?? false);
        $pixelId = trim((string) ($this->capiFormState['pixel_id'] ?? ''));
        $accessToken = trim((string) ($this->capiFormState['access_token'] ?? ''));
        $testEventCode = trim((string) ($this->capiFormState['test_event_code'] ?? ''));
        $adAccountId = trim((string) ($this->capiFormState['ad_account_id'] ?? ''));

        $existing = \App\Models\Integrations\FacebookCapi\FacebookCapiConnection::where('marketplace_organizer_id', $organizerId)
            ->orderByDesc('id')
            ->first();

        if (!$enabled || $pixelId === '' || $accessToken === '') {
            if ($existing && $existing->status === 'active') {
                $existing->update(['status' => 'inactive']);
                \Illuminate\Support\Facades\Cache::forget("fb_capi_active:org:{$organizerId}");
            }
            return;
        }

        $payload = [
            'pixel_id' => $pixelId,
            'access_token' => $accessToken,
            'test_event_code' => $testEventCode !== '' ? $testEventCode : null,
            'test_mode' => $testEventCode !== '',
            'ad_account_id' => $adAccountId !== '' ? $adAccountId : null,
            'status' => 'active',
            'marketplace_client_id' => $marketplaceClientId,
        ];

        if ($existing) {
            $existing->update($payload);
        } else {
            \App\Models\Integrations\FacebookCapi\FacebookCapiConnection::create(array_merge($payload, [
                'marketplace_organizer_id' => $organizerId,
                'enabled_events' => ['Purchase', 'AddToCart', 'ViewCart', 'InitiateCheckout', 'AddPaymentInfo', 'ViewContent', 'PageView', 'Lead', 'CompleteRegistration'],
            ]));
        }

        \Illuminate\Support\Facades\Cache::forget("fb_capi_active:org:{$organizerId}");
    }

    /**
     * Persist the organizer's audience-segment subscriptions (E4).
     * Bifing a checkbox creates/reactivates a row; unbifing it marks
     * the row inactive (we keep history rather than deleting so the
     * Meta audience id stays linked if the user re-subscribes later).
     */
    protected function syncAudienceSubscriptions(): void
    {
        if ($this->audienceSubscriptionsFormState === null) {
            return;
        }

        $organizerId = $this->record->id;
        $selectedSegmentIds = $this->audienceSubscriptionsFormState;

        // Mark all subscriptions for this organizer inactive first…
        \App\Models\MarketplaceOrganizerAudienceSubscription::where('marketplace_organizer_id', $organizerId)
            ->update(['is_active' => false]);

        // …then upsert the selected ones as active.
        foreach ($selectedSegmentIds as $segmentId) {
            \App\Models\MarketplaceOrganizerAudienceSubscription::updateOrCreate(
                [
                    'marketplace_organizer_id' => $organizerId,
                    'audience_segment_id' => (int) $segmentId,
                ],
                [
                    'is_active' => true,
                ]
            );
        }
    }
}
