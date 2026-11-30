<?php

namespace App\Filament\Marketplace\Pages;

use App\Models\TrackingIntegration;
use BackedEnum;
use Filament\Forms;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Illuminate\Support\HtmlString;

class TrackingSettings extends Page
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    use HasMarketplaceContext;

    use Forms\Concerns\InteractsWithForms;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationLabel = 'Tracking & Pixels';
    protected static \UnitEnum|string|null $navigationGroup = 'Tools';
    protected static ?int $navigationSort = 5;
    protected string $view = 'filament.marketplace.pages.tracking-settings';

    public ?array $data = [];

    public function getHeading(): string
    {
        return '';
    }

    /**
     * Tracking settings are tenant-specific, not applicable to marketplace panel
     */
        public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('tracking-pixels-manager');
    }

    public function mount(): void
    {
        $marketplace = static::getMarketplaceClient();

        if (!$marketplace) {
            abort(404);
        }

        // Check if microservice is active
        $hasAccess = $marketplace->microservices()
            ->where('microservices.slug', 'tracking-pixels-manager')
            ->wherePivot('is_active', true)
            ->exists();

        if (!$hasAccess) {
            Notification::make()
                ->warning()
                ->title(__('Microservice Not Active'))
                ->body(__('You need to activate the Tracking & Pixels microservice first.'))
                ->send();

            redirect()->route('filament.marketplace.pages.microservices');
            return;
        }

        // Load existing integrations.
        //
        // marketplace_organizer_id must be NULL here: this screen edits the
        // marketplace-level rows, but the same table also holds per-organizer
        // pixel rows (the "Pixeli organizator" section on the organizer edit
        // page). Without the guard, ->where('provider', ...)->first() below
        // could return an organizer's row instead of the marketplace one, so
        // the form filled with that organizer's (usually empty) values and
        // every save looked like it had been discarded on reload.
        //
        // save() already scopes its updateOrCreate this way, and
        // Settings::loadTrackingFill() already reads it this way — only this
        // mount() was left behind.
        $integrations = TrackingIntegration::where('marketplace_client_id', $marketplace->id)
            ->whereNull('marketplace_organizer_id')
            ->get();

        $formData = [];
        foreach (['ga4', 'gtm', 'meta', 'tiktok'] as $provider) {
            $integration = $integrations->where('provider', $provider)->first();
            if ($integration) {
                $settings = $integration->getSettings();
                // Use toggle_enabled from settings if available, otherwise fall back to enabled
                $formData["{$provider}_enabled"] = (bool) ($settings['toggle_enabled'] ?? $integration->enabled);
                $formData["{$provider}_id"] = $integration->getProviderId() ?? '';
                $formData["{$provider}_inject_at"] = $integration->getInjectAt();
                $formData["{$provider}_page_scope"] = $integration->getPageScope();
                if ($provider === 'ga4') {
                    $linker = $settings['linker_domains'] ?? '';
                    $formData['ga4_linker_domains'] = is_array($linker) ? implode(', ', $linker) : (string) $linker;
                }
            } else {
                $formData["{$provider}_enabled"] = false;
                $formData["{$provider}_id"] = '';
                $formData["{$provider}_inject_at"] = 'head';
                $formData["{$provider}_page_scope"] = 'public';
                if ($provider === 'ga4') {
                    $formData['ga4_linker_domains'] = '';
                }
            }
        }

        $this->data = $formData;
        $this->form->fill($this->data);
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                SC\Section::make(__('Google Analytics 4 (GA4)'))
                    ->description(__('Track website analytics with Google Analytics 4'))
                    ->icon('heroicon-o-chart-pie')
                    ->schema([
                        Forms\Components\Toggle::make('ga4_enabled')
                            ->label(__('Enable GA4'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Enable Google Analytics 4 tracking'))
                            ->live(),

                        Forms\Components\TextInput::make('ga4_id')
                            ->label(__('Measurement ID'))
                            ->placeholder(__('G-XXXXXXXXXX'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Your GA4 Measurement ID from Google Analytics'))
                            ->maxLength(20)
                            ->visible(fn ($get) => $get('ga4_enabled')),

                        Forms\Components\TextInput::make('ga4_linker_domains')
                            ->label(__('Cross-Domain Linker (optional)'))
                            ->placeholder(__('ambilet.ro, tics.ro, partner-site.com'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Comma-separated list of OTHER domains where this same GA4 session should follow the visitor. GA4 will append _gl=… to outbound links pointing at these domains so the client ID survives the navigation. Inbound _gl from another domain is consumed automatically — no config needed for that direction.'))
                            ->columnSpanFull()
                            ->maxLength(500)
                            ->visible(fn ($get) => $get('ga4_enabled')),

                        SC\Grid::make(2)->columnSpanFull()->schema([
                            Forms\Components\Select::make('ga4_inject_at')
                                ->label(__('Inject Location'))
                                ->options([
                                    'head' => __('Head (recommended)'),
                                    'body' => __('Body End'),
                                ])
                                ->default('head')
                                ->visible(fn ($get) => $get('ga4_enabled')),

                            Forms\Components\Select::make('ga4_page_scope')
                                ->label(__('Page Scope'))
                                ->options([
                                    'public' => __('Public pages only'),
                                    'all' => __('All pages'),
                                ])
                                ->default('public')
                                ->visible(fn ($get) => $get('ga4_enabled')),
                        ]),
                    ])
                    ->columns(2)
                    ->collapsible(),

                SC\Section::make(__('Google Tag Manager (GTM)'))
                    ->description(__('Manage all your tags with Google Tag Manager'))
                    ->icon('heroicon-o-tag')
                    ->schema([
                        Forms\Components\Toggle::make('gtm_enabled')
                            ->label(__('Enable GTM'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Enable Google Tag Manager'))
                            ->live(),

                        Forms\Components\TextInput::make('gtm_id')
                            ->label(__('Container ID'))
                            ->placeholder(__('GTM-XXXXXX'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Your GTM Container ID'))
                            ->maxLength(15)
                            ->visible(fn ($get) => $get('gtm_enabled')),

                        SC\Grid::make(2)->columnSpanFull()->schema([
                            Forms\Components\Select::make('gtm_inject_at')
                                ->label(__('Inject Location'))
                                ->options([
                                    'head' => __('Head (recommended)'),
                                    'body' => __('Body End'),
                                ])
                                ->default('head')
                                ->visible(fn ($get) => $get('gtm_enabled')),

                            Forms\Components\Select::make('gtm_page_scope')
                                ->label(__('Page Scope'))
                                ->options([
                                    'public' => __('Public pages only'),
                                    'all' => __('All pages'),
                                ])
                                ->default('public')
                                ->visible(fn ($get) => $get('gtm_enabled')),
                        ]),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(),

                SC\Section::make(__('Meta Pixel (Facebook)'))
                    ->description(__('Track conversions for Facebook & Instagram ads'))
                    ->icon('heroicon-o-share')
                    ->schema([
                        Forms\Components\Toggle::make('meta_enabled')
                            ->label(__('Enable Meta Pixel'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Enable Facebook/Meta Pixel tracking'))
                            ->live(),

                        Forms\Components\TextInput::make('meta_id')
                            ->label(__('Pixel ID'))
                            ->placeholder('1234567890123456')
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Your Meta Pixel ID from Facebook Business Manager'))
                            ->maxLength(20)
                            ->visible(fn ($get) => $get('meta_enabled')),

                        SC\Grid::make(2)->columnSpanFull()->schema([
                            Forms\Components\Select::make('meta_inject_at')
                                ->label(__('Inject Location'))
                                ->options([
                                    'head' => __('Head (recommended)'),
                                    'body' => __('Body End'),
                                ])
                                ->default('head')
                                ->visible(fn ($get) => $get('meta_enabled')),

                            Forms\Components\Select::make('meta_page_scope')
                                ->label(__('Page Scope'))
                                ->options([
                                    'public' => __('Public pages only'),
                                    'all' => __('All pages'),
                                ])
                                ->default('public')
                                ->visible(fn ($get) => $get('meta_enabled')),
                        ]),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(),

                SC\Section::make(__('TikTok Pixel'))
                    ->description(__('Track conversions for TikTok ads'))
                    ->icon('heroicon-o-play')
                    ->schema([
                        Forms\Components\Toggle::make('tiktok_enabled')
                            ->label(__('Enable TikTok Pixel'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Enable TikTok Pixel tracking'))
                            ->live(),

                        Forms\Components\TextInput::make('tiktok_id')
                            ->label(__('Pixel ID'))
                            ->placeholder(__('CXXXXXXXXXXXXXXXXX'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Your TikTok Pixel ID from TikTok Ads Manager'))
                            ->maxLength(25)
                            ->visible(fn ($get) => $get('tiktok_enabled')),

                        SC\Grid::make(2)->columnSpanFull()->schema([
                            Forms\Components\Select::make('tiktok_inject_at')
                                ->label(__('Inject Location'))
                                ->options([
                                    'head' => __('Head (recommended)'),
                                    'body' => __('Body End'),
                                ])
                                ->default('head')
                                ->visible(fn ($get) => $get('tiktok_enabled')),

                            Forms\Components\Select::make('tiktok_page_scope')
                                ->label(__('Page Scope'))
                                ->options([
                                    'public' => __('Public pages only'),
                                    'all' => __('All pages'),
                                ])
                                ->default('public')
                                ->visible(fn ($get) => $get('tiktok_enabled')),
                        ]),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(),

                SC\Section::make(__('GDPR Compliance'))
                    ->schema([
                        Forms\Components\Placeholder::make('gdpr_info')
                            ->label('')
                            ->content(new HtmlString('
                                <div class="space-y-2 text-sm">
                                    <p><strong>' . e(__('Important:')) . '</strong> ' . e(__('All tracking pixels are GDPR-compliant with opt-in consent.')) . '</p>
                                    <ul class="text-gray-600 list-disc list-inside dark:text-gray-400">
                                        <li><strong>' . e(__('Analytics')) . '</strong> (GA4, GTM) - ' . e(__('Requires "Analytics" consent')) . '</li>
                                        <li><strong>' . e(__('Marketing')) . '</strong> (Meta, TikTok) - ' . e(__('Requires "Marketing" consent')) . '</li>
                                    </ul>
                                    <p class="text-gray-500">' . e(__('No tracking occurs without explicit user consent via your cookie consent banner.')) . '</p>
                                </div>
                            ')),
                    ])
                    ->collapsible()
                    ->collapsed(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $marketplace = static::getMarketplaceClient();

        if (!$marketplace) {
            // Silent return was masking save failures for super-admins who
            // landed on this page without a marketplace context. Surface the
            // problem so users know the form actually didn't persist.
            Notification::make()
                ->danger()
                ->title(__('No marketplace context'))
                ->body(__('Could not determine which marketplace to save these settings for. Make sure you are logged in as a marketplace admin (not a super-admin) and try again.'))
                ->persistent()
                ->send();
            return;
        }

        // Provider configurations
        $providers = [
            'ga4' => [
                'consent_category' => 'analytics',
                'id_field' => 'measurement_id',
            ],
            'gtm' => [
                'consent_category' => 'analytics',
                'id_field' => 'container_id',
            ],
            'meta' => [
                'consent_category' => 'marketing',
                'id_field' => 'pixel_id',
            ],
            'tiktok' => [
                'consent_category' => 'marketing',
                'id_field' => 'pixel_id',
            ],
        ];

        foreach ($providers as $provider => $config) {
            $toggleEnabled = (bool) ($data["{$provider}_enabled"] ?? false);
            $providerId = trim((string) ($data["{$provider}_id"] ?? ''));

            // Match by client_id + provider + organizer_id=NULL explicitly so
            // we don't accidentally update an organizer-scoped integration
            // when saving the marketplace-level settings. Without this guard,
            // if a single organizer happened to have a GA4 integration row,
            // we would clobber THAT row and the marketplace-level one would
            // never be created — silent breakage.
            $row = TrackingIntegration::firstOrNew([
                'marketplace_client_id' => $marketplace->id,
                'marketplace_organizer_id' => null,
                'provider' => $provider,
            ]);

            // Merge into the stored blob instead of replacing it. The settings
            // JSON also carries keys this form never renders — notably the
            // encrypted server-side credentials (GA4 api_secret, TikTok
            // access_token) written from the Settings page via
            // setCredential(). Rebuilding the array from scratch here wiped
            // them on every save from this screen.
            $settings = $row->getSettings();
            $settings[$config['id_field']] = $providerId;
            $settings['inject_at'] = $data["{$provider}_inject_at"] ?? 'head';
            $settings['page_scope'] = $data["{$provider}_page_scope"] ?? 'public';
            $settings['toggle_enabled'] = $toggleEnabled;

            // GA4-only: cross-domain linker. Store the raw CSV; consumer
            // (ConfigController::generateGA4Script) splits on read. Emptying
            // the field has to remove the key — now that we merge, a
            // conditional write would leave a stale value forever.
            if ($provider === 'ga4') {
                $linker = trim((string) ($data['ga4_linker_domains'] ?? ''));
                if ($linker !== '') {
                    $settings['linker_domains'] = $linker;
                } else {
                    unset($settings['linker_domains']);
                }
            }

            // enabled = true only when toggle is on AND provider ID exists.
            // toggle_enabled in settings stores the raw UI toggle state, so a
            // half-configured provider (toggled on, ID not typed yet) still
            // reloads with the toggle where the admin left it.
            $row->enabled = $toggleEnabled && $providerId !== '';
            $row->consent_category = $config['consent_category'];
            $row->settings = $settings;
            $row->save();
        }

        Notification::make()
            ->success()
            ->title(__('Tracking settings saved'))
            ->body(__('Your tracking pixel configurations have been updated.'))
            ->send();
    }

    public function getTitle(): string
    {
        return 'Tracking & Pixels';
    }
}
