<?php

namespace App\Filament\Marketplace\Resources\OrganizerResource\Concerns;

use App\Filament\Marketplace\Concerns\HasRecordChrome;
use App\Filament\Marketplace\Resources\ActivityResource;
use App\Filament\Marketplace\Resources\EventResource;
use App\Filament\Marketplace\Resources\OrganizerResource;
use App\Models\OrganizerDocument;
use Filament\Actions;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Shared header of the organizer view + edit pages: avatar, name, status / PF-PJ /
 * contract pills, one meta line, three visible actions and the "Mai multe" menu.
 * Layout only; the actions keep the same urls, rules and side effects as before.
 * CSS: filament.marketplace.organizers.styles (scoped under .ep-org-page).
 */
trait HasOrganizerChrome
{
    use HasRecordChrome;

    public function bootHasOrganizerChrome(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): string => view('filament.marketplace.organizers.styles')->render(),
            scopes: static::class,
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ep-rec', 'ep-org-page'];
    }

    protected function organizerRecord(): \App\Models\MarketplaceOrganizer
    {
        return $this->getRecord();
    }

    /**
     * Marks the organizer's unread contact messages as read. Called from the
     * Mesaje tab the first time it is shown; renderless so the list keeps its
     * "Necitit" markers until the next page load.
     */
    #[\Livewire\Attributes\Renderless]
    public function markOrganizerMessagesRead(): void
    {
        $this->organizerRecord()->contactMessages()->where('status', 'unread')->update(['status' => 'read']);
    }

    /**
     * Tracking pixels, Facebook CAPI and audience subscriptions live outside the
     * organizer row; used by both the edit and the view page to fill the form.
     */
    protected function fillOrganizerIntegrations(array $data): array
    {
        $id = $this->organizerRecord()->id;

        $integrations = \App\Models\TrackingIntegration::where('marketplace_organizer_id', $id)->get();
        $tracking = [];
        foreach (['ga4', 'gtm', 'meta', 'tiktok', 'google_ads'] as $provider) {
            $row = $integrations->firstWhere('provider', $provider);
            // Prefer settings.toggle_enabled (the operator's intent) over
            // the `enabled` column (the runtime gate). They diverge for paid
            // tracking orders where activateTracking() flips toggle_enabled
            // ON but leaves enabled OFF until the organizer fills in their
            // pixel ID. Falls back to the enabled column for legacy rows
            // that pre-date the toggle_enabled key.
            $rowSettings = $row && is_array($row->settings) ? $row->settings : [];
            $toggle = array_key_exists('toggle_enabled', $rowSettings)
                ? (bool) $rowSettings['toggle_enabled']
                : (bool) ($row?->enabled ?? false);
            $tracking["{$provider}_enabled"] = $toggle;
            $tracking["{$provider}_id"] = $row?->getProviderId() ?? '';
        }
        $data['tracking_integrations'] = $tracking;

        $capi = \App\Models\Integrations\FacebookCapi\FacebookCapiConnection::where('marketplace_organizer_id', $id)
            ->orderByDesc('id')
            ->first();
        $data['facebook_capi'] = [
            'enabled' => $capi?->status === 'active',
            'pixel_id' => $capi?->pixel_id ?? '',
            'access_token' => $capi?->access_token ?? '',
            'test_event_code' => $capi?->test_event_code ?? '',
            'ad_account_id' => $capi?->ad_account_id ?? '',
        ];

        $data['audience_subscriptions'] = \App\Models\MarketplaceOrganizerAudienceSubscription::where('marketplace_organizer_id', $id)
            ->where('is_active', true)
            ->pluck('audience_segment_id')
            ->all();

        return $data;
    }

    /** @return array<int, array{0: string, 1: string}> */
    protected function recordChromePills(): array
    {
        $r = $this->organizerRecord();
        $pills = [];

        $verified = $r->verified_at ? ' | ' . __('verificat') : '';
        $pills[] = match ($r->status) {
            'active' => [__('Active') . $verified, 'ok'],
            'pending' => [__('Pending') . $verified, 'warn'],
            'suspended' => [__('Suspended') . $verified, 'bad'],
            default => [(string) $r->status . $verified, 'mute'],
        };

        if (in_array($r->person_type, ['pf', 'pj'], true)) {
            $pills[] = [strtoupper($r->person_type), 'mute'];
        }

        $contract = OrganizerResource::contractPill($r);
        if ($contract) {
            $pills[] = [$contract[0], $contract[1]];
        }

        return $pills;
    }

    /** @return array<int, string|Htmlable|null> */
    protected function recordChromeMeta(): array
    {
        $r = $this->organizerRecord();

        $commission = null;
        $rate = $r->commission_rate ?? $r->getEffectiveCommissionRate();
        if ($rate !== null) {
            $commission = __('Comision') . ' ' . rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.') . '%';
            $mode = match ($r->default_commission_mode) {
                'included' => __('inclus'),
                'added_on_top' => __('adăugat peste preț'),
                default => null,
            };
            if ($mode) {
                $commission .= ' ' . $mode;
            }
        }

        $workMode = match ($r->work_mode) {
            'exclusive' => __('Exclusiv'),
            'non_exclusive' => __('Neexclusiv'),
            default => null,
        };
        $type = match ($r->organizer_type) {
            'agency' => __('Event Agency'),
            'promoter' => __('Independent Promoter'),
            'venue' => __('Venue / Hall'),
            'artist' => __('Artist / Manager'),
            'ngo' => __('NGO / Foundation'),
            'leisure' => __('Leisure'),
            'other' => __('Other'),
            default => null,
        };

        $profile = null;
        if ($r->is_public && ($url = $r->getPublicProfileUrl())) {
            $profile = new HtmlString('<a href="' . e($url) . '" target="_blank" rel="noopener">' . e(__('profil public')) . '</a>');
        }

        return [
            $r->email,
            $r->phone,
            $this->recordChromeCode($r->company_tax_id),
            $commission,
            implode(' · ', array_filter([$workMode, $type])) ?: null,
            $profile,
        ];
    }

    public function getHeading(): string|Htmlable
    {
        $name = $this->recordChromeTitle();
        $initials = collect(preg_split('/\s+/u', trim($name)))
            ->filter(fn ($w) => mb_strlen($w) > 1)
            ->take(2)
            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
            ->implode('');

        $html = '<span class="ep-org-av" aria-hidden="true">' . e($initials !== '' ? $initials : '·') . '</span>' . e($name !== '' ? $name : (string) parent::getHeading());
        foreach ($this->recordChromePills() as [$label, $tone]) {
            $html .= ' <span class="ep-rec-pill ep-rec-pill--' . e($tone) . '"><i></i>' . e($label) . '</span>';
        }

        return new HtmlString($html);
    }

    /**
     * Visible: login as, balance, events. Everything else sits under "Mai multe".
     *
     * @param  Actions\Action  $switch  View <-> Edit action of the current page
     * @param  Actions\Action|null  $delete  Delete action (edit page only)
     */
    protected function organizerHeaderActions(Actions\Action $switch, ?Actions\Action $delete = null): array
    {
        $record = $this->getRecord();

        $more = [
            Actions\Action::make('create_event')
                ->label(__('Create Event'))
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->url(fn () => EventResource::getUrl('create', ['organizer' => $record->id])),

            // Activities module — only shown when the marketplace has the
            // `activities-module` microservice active.
            Actions\Action::make('view_activities')
                ->label(__('View Activities'))
                ->icon('heroicon-o-rocket-launch')
                ->color('gray')
                ->visible(fn () => static::marketplaceHasMicroservice('activities-module'))
                ->url(fn () => ActivityResource::getUrl('index', ['tableFilters[marketplace_organizer_id][value]' => $record->id])),

            Actions\Action::make('create_activity')
                ->label(__('Create Activity'))
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->visible(fn () => static::marketplaceHasMicroservice('activities-module'))
                ->url(fn () => ActivityResource::getUrl('create', ['organizer' => $record->id])),

            Actions\Action::make('view_contract')
                ->label(__('Vezi Contract'))
                ->icon('heroicon-o-document-text')
                ->color('primary')
                ->visible(fn () => OrganizerDocument::where('marketplace_organizer_id', $record->id)
                    ->where('document_type', 'organizer_contract')
                    ->exists())
                ->url(fn () => OrganizerResource::latestContractDocument($record->id)?->download_url, shouldOpenInNewTab: true),

            Actions\Action::make('create_payout')
                ->label(__('Create Payout'))
                ->icon('heroicon-o-banknotes')
                ->color('info')
                ->visible(fn () => $record->available_balance > 0)
                ->url(fn () => url('/marketplace/organizers/' . $record->id . '/balance')),

            Actions\Action::make('view_public_profile')
                ->label(__('Vezi profil public'))
                ->icon('heroicon-o-globe-alt')
                ->color('gray')
                ->visible(fn () => (bool) $record->is_public && $record->getPublicProfileUrl())
                ->url(fn () => $record->getPublicProfileUrl(), shouldOpenInNewTab: true),

            Actions\Action::make('vanity_urls')
                ->label(__('Vanity URLs'))
                ->icon('heroicon-o-link')
                ->color('gray')
                ->url(fn () => '/marketplace/vanity-urls?tableFilters[target_type][value]=organizer', shouldOpenInNewTab: true),

            $switch,

            Actions\Action::make('suspend')
                ->label(__('Suspend Organizer'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => $record->status === 'active')
                ->action(function () use ($record) {
                    $record->update(['status' => 'suspended']);
                    \Filament\Notifications\Notification::make()->title(__('Organizer suspended'))->success()->send();
                }),

            Actions\Action::make('reactivate')
                ->label(__('Reactivate'))
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->visible(fn () => $record->status === 'suspended')
                ->action(function () use ($record) {
                    $record->update(['status' => 'active']);
                    \Filament\Notifications\Notification::make()->title(__('Organizer reactivated'))->success()->send();
                }),
        ];

        if ($delete) {
            $more[] = $delete;
        }

        return [
            Actions\Action::make('login_as')
                ->label(__('Login as Organizer'))
                ->icon('heroicon-o-arrow-right-on-rectangle')
                ->color('warning')
                ->extraAttributes(['class' => 'ep-org-ghost'])
                ->url(fn () => url('/marketplace/organizers/' . $record->id . '/login-as'), shouldOpenInNewTab: true),

            Actions\Action::make('view_balance')
                ->label(__('View Balance'))
                ->icon('heroicon-o-wallet')
                ->color('gray')
                ->url(fn () => url('/marketplace/organizers/' . $record->id . '/balance')),

            Actions\Action::make('view_events')
                ->label(__('View Events'))
                ->icon('heroicon-o-calendar')
                ->color('gray')
                ->url(fn () => EventResource::getUrl('index', ['organizer' => $record->id])),

            Actions\ActionGroup::make($more)
                ->label(__('Mai multe'))
                ->icon('heroicon-m-chevron-down')
                ->iconPosition(IconPosition::After)
                ->color('gray')
                ->button(),
        ];
    }
}
