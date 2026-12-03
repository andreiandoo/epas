<?php

namespace App\Filament\Marketplace\Pages;

use App\Models\TrackingIntegration;
use App\Support\Marketplace\MarketplaceMenu;
use BackedEnum;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Illuminate\Support\Str;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Collection;

class Settings extends Page
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    use HasMarketplaceContext;

    use Forms\Concerns\InteractsWithForms;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationLabel = 'Setări';
    protected static \UnitEnum|string|null $navigationGroup = 'Settings';

    // Hidden from Administrator / Moderator — Super Administrator only.
    public static function canAccess(): bool
    {
        return (bool) auth('marketplace_admin')->user()?->isSuperAdmin();
    }
    protected static ?int $navigationSort = 1;
    protected string $view = 'filament.marketplace.pages.settings';

    public ?array $data = [];
    public Collection $domains;

    public function mount(): void
    {
        $marketplace = static::getMarketplaceClient();

        // Domains - MarketplaceClient uses single domain field, not a domains relation
        $this->domains = collect();

        if ($marketplace) {
            $settings = $marketplace->settings ?? [];
            $smtp = $marketplace->smtp_settings ?? [];
            $txSmtp = $marketplace->transactional_smtp_settings ?? [];

            $trackingFill = $this->loadTrackingFill($marketplace);

            $this->form->fill(array_merge($trackingFill, [
                // Business Details
                'company_name' => $marketplace->company_name,
                'cui' => $marketplace->cui,
                'reg_com' => $marketplace->reg_com,
                'vat_payer' => (bool) $marketplace->vat_payer,
                'vat_rate' => data_get($settings, 'tax.vat_rate', 21),
                'vat_payer_since' => data_get($settings, 'tax.vat_payer_since'),
                'company_invoicing_enabled' => (bool) data_get($settings, 'company_invoicing.enabled', false),
                'service_order_invoicing_enabled' => (bool) data_get($settings, 'service_order_invoicing.enabled', false),
                'bulk_offers_enabled' => (bool) data_get($settings, 'bulk_offers.enabled', false),
                'checkout_recovery_enabled' => (bool) data_get($settings, 'checkout_recovery.enabled', false),
                'tax_display_mode' => $marketplace->tax_display_mode ?? 'included',
                'fixed_commission' => $marketplace->fixed_commission,
                'address' => $marketplace->address,
                'city' => $marketplace->city,
                'state' => $marketplace->state,
                'country' => $marketplace->country,
                'postal_code' => $marketplace->postal_code ?? '',
                'contact_email' => $marketplace->contact_email,
                'contact_phone' => $marketplace->contact_phone,
                'operating_hours' => $marketplace->operating_hours ?? '',
                'website' => $marketplace->website ?? '',
                'bank_name' => $marketplace->bank_name,
                'bank_account' => $marketplace->bank_account,
                'currency' => $marketplace->currency ?? 'EUR',
                'timezone' => $marketplace->timezone ?? \App\Support\MarketplaceTz::DEFAULT_TIMEZONE,
                'invoice_preparer' => $settings['invoice_preparer'] ?? '',
                'invoice_preparer_cnp' => $settings['invoice_preparer_cnp'] ?? '',
                'general_invoice_client_name' => $settings['general_invoice_client_name'] ?? 'Client general',
                'general_invoice_client_cui' => $settings['general_invoice_client_cui'] ?? '',
                'general_invoice_client_address' => $settings['general_invoice_client_address'] ?? '',
                'admin_notification_orders_email' => $settings['admin_notifications']['orders_email'] ?? '',
                'admin_notification_service_orders_email' => $settings['admin_notifications']['service_orders_email'] ?? '',

                // Personalization
                'site_title' => $settings['site_title'] ?? $marketplace->name ?? $marketplace->name ?? '',
                // Meniu: the entries this marketplace hides from its admin
                'hidden_navigation' => MarketplaceMenu::storedClasses($marketplace),
                'panel_motion_mode' => \App\Support\Marketplace\MarketplaceMotion::mode($marketplace),
                'panel_motion_pilot' => array_map('strval', \App\Support\Marketplace\MarketplaceMotion::pilot($marketplace)),
                // Language is set in Core Admin (Tenant Edit page, not here)
                // 'site_language' => $settings['site_language'] ?? 'en',
                'logo' => $settings['branding']['logo'] ?? null,
                'favicon' => $settings['branding']['favicon'] ?? null,
                'site_description' => $settings['site_description'] ?? '',
                'site_tagline' => $settings['site_tagline'] ?? '',
                'ticket_terms' => $marketplace->ticket_terms ?? '',
                'primary_color' => $settings['theme']['primary_color'] ?? '#3B82F6',
                'secondary_color' => $settings['theme']['secondary_color'] ?? '#1E40AF',
                'site_template' => $settings['site_template'] ?? 'default',

                // Document Series
                'order_prefix' => $settings['order_prefix'] ?? 'CMD',
                'order_next_number' => $settings['order_next_number'] ?? 1,
                'invoice_prefix' => $settings['invoice_prefix'] ?? 'FACT',
                'invoice_next_number' => $settings['invoice_next_number'] ?? 1,
                'invoice_due_days' => $settings['invoice_due_days'] ?? 30,
                'decont_prefix' => $settings['decont_prefix'] ?? 'DEC',
                'decont_next_number' => $settings['decont_next_number'] ?? 1,
                'contract_prefix' => $settings['contract_prefix'] ?? ($marketplace->slug ?? 'CTR'),
                // Counter for contracts is a dedicated column, not settings JSON.
                'contract_next_number' => (int) ($marketplace->next_contract_number ?? 1),

                // Legal Pages
                'terms_title' => $settings['legal']['terms_title'] ?? 'Terms & Conditions',
                'terms_content' => $settings['legal']['terms'] ?? '',
                'privacy_title' => $settings['legal']['privacy_title'] ?? 'Privacy Policy',
                'privacy_content' => $settings['legal']['privacy'] ?? '',

                // Social Links
                'social_facebook' => $settings['social']['facebook'] ?? '',
                'social_instagram' => $settings['social']['instagram'] ?? '',
                'social_twitter' => $settings['social']['twitter'] ?? '',
                'social_youtube' => $settings['social']['youtube'] ?? '',
                'social_tiktok' => $settings['social']['tiktok'] ?? '',
                'social_linkedin' => $settings['social']['linkedin'] ?? '',

                // Mail Settings — read from smtp_settings column (primary) with settings.mail fallback
                'mail_driver' => $smtp['driver'] ?? $settings['mail']['driver'] ?? '',
                'mail_host' => $smtp['host'] ?? $settings['mail']['host'] ?? '',
                'mail_port' => $smtp['port'] ?? $settings['mail']['port'] ?? '',
                'mail_username' => $smtp['username'] ?? $settings['mail']['username'] ?? '',
                'mail_password' => $this->decryptSetting($smtp['password'] ?? $settings['mail']['password'] ?? ''),
                'mail_api_key' => $this->decryptSetting($smtp['api_key'] ?? $settings['mail']['api_key'] ?? ''),
                'mail_api_secret' => $this->decryptSetting($smtp['api_secret'] ?? $settings['mail']['api_secret'] ?? ''),
                'mail_encryption' => $smtp['encryption'] ?? $settings['mail']['encryption'] ?? '',
                'mail_from_address' => $smtp['from_address'] ?? $settings['mail']['from_address'] ?? '',
                'mail_from_name' => $smtp['from_name'] ?? $settings['mail']['from_name'] ?? '',
                'mail_domain' => $smtp['domain'] ?? $settings['mail']['domain'] ?? '',
                'mail_region' => $smtp['region'] ?? $settings['mail']['region'] ?? '',

                // Transactional routing mode ('auto' | 'primary_only' | 'transactional_only')
                'transactional_mode' => $marketplace->transactional_mode ?: 'auto',

                // Transactional Mail Settings — second provider for the 14 transactional templates
                'transactional_mail_driver' => $txSmtp['driver'] ?? '',
                'transactional_mail_host' => $txSmtp['host'] ?? '',
                'transactional_mail_port' => $txSmtp['port'] ?? '',
                'transactional_mail_username' => $txSmtp['username'] ?? '',
                'transactional_mail_password' => $this->decryptSetting($txSmtp['password'] ?? ''),
                'transactional_mail_api_key' => $this->decryptSetting($txSmtp['api_key'] ?? ''),
                'transactional_mail_api_secret' => $this->decryptSetting($txSmtp['api_secret'] ?? ''),
                'transactional_mail_encryption' => $txSmtp['encryption'] ?? '',
                'transactional_mail_from_address' => $txSmtp['from_address'] ?? '',
                'transactional_mail_from_name' => $txSmtp['from_name'] ?? '',
                'transactional_mail_domain' => $txSmtp['domain'] ?? '',
                'transactional_mail_region' => $txSmtp['region'] ?? '',

                // Stock alert settings
                'stock_alert_threshold' => $settings['stock_alert_threshold'] ?? null,
                'stock_alert_email' => $settings['stock_alert_email'] ?? null,

                // Payment processing fees — unpack JSONB column into form fields.
                // The DB stores providers as an associative dict keyed by slug;
                // the Repeater needs a positional array. Convert here, re-pack on save.
                'payment_fees_pass_to_customer' => (bool) ($marketplace->payment_fees['pass_to_customer'] ?? false),
                'payment_fees_providers' => collect($marketplace->payment_fees['providers'] ?? [])
                    ->map(fn ($cfg, $slug) => [
                        'slug'          => is_string($slug) ? $slug : ($cfg['slug'] ?? ''),
                        'label'         => $cfg['label'] ?? '',
                        'percent_rate'  => $cfg['percent_rate'] ?? null,
                        'fixed_lei'     => isset($cfg['fixed_cents']) ? round(((int) $cfg['fixed_cents']) / 100, 2) : null,
                    ])
                    ->values()
                    ->all(),
            ]));
        }
    }

    /**
     * Marketplace-level pixel provider list. Keep in sync with
     * ConfigController::generateTrackingScript() and the "Pixeli organizator"
     * section on OrganizerResource (form key names differ across the two
     * screens but the provider slugs + id_field values must match).
     */
    private function getTrackingProviders(): array
    {
        return [
            'ga4'        => ['consent' => 'analytics',  'id_field' => 'measurement_id'],
            'gtm'        => ['consent' => 'analytics',  'id_field' => 'container_id'],
            'meta'       => ['consent' => 'marketing',  'id_field' => 'pixel_id'],
            'tiktok'     => ['consent' => 'marketing',  'id_field' => 'pixel_id'],
            'google_ads' => ['consent' => 'marketing',  'id_field' => 'conversion_id'],
        ];
    }

    /**
     * Build the mount() fill values for the marketplace-level tracking
     * fields by reading the shared tracking_integrations rows. Rows are
     * scoped to (marketplace_client_id = X, marketplace_organizer_id = NULL)
     * — the same scope Filament\Marketplace\Pages\TrackingSettings writes to,
     * so both screens edit the same data.
     */
    private function loadTrackingFill($marketplace): array
    {
        $rows = TrackingIntegration::where('marketplace_client_id', $marketplace->id)
            ->whereNull('marketplace_organizer_id')
            ->get()
            ->keyBy('provider');

        $fill = [];

        foreach ($this->getTrackingProviders() as $provider => $config) {
            $row = $rows->get($provider);
            $settings = $row?->getSettings() ?? [];

            // toggle_enabled in settings JSON is the persisted UI toggle
            // state. `enabled` on the row is TRUE only when toggle is on
            // AND the provider ID is filled — so we can't rely on it as
            // the source of truth for whether the user WANTED it enabled
            // (they might have toggled on but not typed an ID yet).
            $fill["tracking_{$provider}_enabled"] = (bool) ($settings['toggle_enabled'] ?? $row?->enabled ?? false);
            $fill["tracking_{$provider}_id"] = $row?->getProviderId() ?? '';

            if ($provider === 'ga4') {
                $linker = $settings['linker_domains'] ?? '';
                $fill['tracking_ga4_linker_domains'] = is_array($linker) ? implode(', ', $linker) : (string) $linker;
            }
        }

        return $fill;
    }

    /**
     * Persist the marketplace-level tracking rows. Called from save().
     * Uses the exact same updateOrCreate composite key as
     * TrackingSettings::save() so both screens stay in sync.
     *
     * Server-side credentials (GA4 api_secret, TikTok access_token) are
     * encrypted via TrackingIntegration::setCredential(). We only write
     * them when the admin actually typed a new value — the password
     * inputs use dehydrated(fn ($state) => filled($state)) so an
     * unchanged field never reaches this method.
     */
    private function saveTrackingRows(array $data, $marketplace): void
    {
        foreach ($this->getTrackingProviders() as $provider => $config) {
            $toggleEnabled = (bool) ($data["tracking_{$provider}_enabled"] ?? false);
            $providerId = trim((string) ($data["tracking_{$provider}_id"] ?? ''));

            // Load the existing row FIRST so we can preserve encrypted
            // credentials the admin didn't retype. Rewriting the entire
            // settings blob without this would wipe api_secret /
            // access_token on every save.
            $row = TrackingIntegration::firstOrNew([
                'marketplace_client_id' => $marketplace->id,
                'marketplace_organizer_id' => null,
                'provider' => $provider,
            ]);

            $existingSettings = $row->settings ?? [];

            $settings = array_merge($existingSettings, [
                $config['id_field'] => $providerId,
                'inject_at' => 'head',
                'page_scope' => 'public',
                'toggle_enabled' => $toggleEnabled,
            ]);

            if ($provider === 'ga4' && !empty($data['tracking_ga4_linker_domains'])) {
                $settings['linker_domains'] = trim((string) $data['tracking_ga4_linker_domains']);
            } elseif ($provider === 'ga4') {
                unset($settings['linker_domains']);
            }

            $row->consent_category = $config['consent'];
            $row->enabled = $toggleEnabled && $providerId !== '';
            $row->settings = $settings;
            $row->save();

            // Now write the server-side credential — setCredential does
            // the encryption + persists the settings JSON. Done after
            // the initial save() so the row has an id.
            if ($provider === 'ga4' && isset($data['tracking_ga4_api_secret']) && filled($data['tracking_ga4_api_secret'])) {
                $row->setCredential('api_secret', (string) $data['tracking_ga4_api_secret']);
                $row->save();
            }
            if ($provider === 'tiktok' && isset($data['tracking_tiktok_access_token']) && filled($data['tracking_tiktok_access_token'])) {
                $row->setCredential('access_token', (string) $data['tracking_tiktok_access_token']);
                $row->save();
            }
        }
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                SC\Tabs::make('Settings')
                    ->vertical()
                    ->extraAttributes(['class' => 'ep-settings-tabs'])
                    ->tabs([
                        SC\Tabs\Tab::make('Date firmă')
                            ->icon('heroicon-o-building-office')
                            ->extraAttributes(['data-ep-group' => __('Firmă')])
                            ->schema([
                                SC\Section::make(__('Company Information'))
                                    ->schema([
                                        Forms\Components\TextInput::make('company_name')
                                            ->label(__('Legal Company Name'))
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('cui')
                                            ->label(__('CUI / VAT Number'))
                                            ->maxLength(50),

                                        Forms\Components\TextInput::make('reg_com')
                                            ->label(__('Trade Register'))
                                            ->maxLength(50),

                                        Forms\Components\Toggle::make('vat_payer')
                                            ->label(__('Platitor TVA'))
                                            ->helperText(__('Bifati daca sunteti inregistrat ca platitor de TVA. Aceasta afecteaza calculul taxelor si afisarea TVA-ului in checkout.'))
                                            ->onColor('success')
                                            ->offColor('gray')
                                            ->live(),

                                        Forms\Components\TextInput::make('vat_rate')
                                            ->label(__('Cota TVA (%)'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->step(0.01)
                                            ->default(21)
                                            ->helperText(__('TVA-ul marketplace-ului: pe comisionul adăugat peste preț, pe taxa de retur, pe servicii și pe factura de comision către organizatori.'))
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('vat_payer')),

                                        Forms\Components\DatePicker::make('vat_payer_since')
                                            ->label(__('Plătitor TVA de la data'))
                                            ->native(false)
                                            ->displayFormat('d.m.Y')
                                            ->helperText(__('Vânzările făcute înainte de această dată rămân fără TVA. Gol = toate vânzările.'))
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('vat_payer')),

                                        Forms\Components\Select::make('tax_display_mode')
                                            ->label(__('Modul de afișare taxe'))
                                            ->options([
                                                'included' => __('Incluse în preț (prețul afișat include taxele)'),
                                                'added' => __('Adăugate la preț (taxele se adaugă la checkout)'),
                                            ])
                                            ->default('included')
                                            ->helperText(__('Alegeți cum vor fi afișate taxele pe website: incluse în prețul biletului sau adăugate separat la checkout.'))
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Aceasta setare afecteaza modul in care clientii vad preturile pe website.'),

                                        Forms\Components\Toggle::make('service_order_invoicing_enabled')
                                            ->label(__('Factură automată pentru servicii extra'))
                                            ->helperText(__('După ce plata unui serviciu e marcată „plătit”, factura fiscală se emite automat în contabilitate pe seria din conector, cu datele de facturare ale organizatorului, și pleacă în SPV și pe email organizatorului.'))
                                            ->onColor('success')
                                            ->offColor('gray'),

                                        Forms\Components\Toggle::make('company_invoicing_enabled')
                                            ->label(__('Facturare pe persoană juridică'))
                                            ->helperText(__('Clientul poate cere factură pe firmă (CUI verificat la ANAF) în checkout, în cont sau prin operator. Platforma emite automat în contabilitate factura pentru comision + TVA și servicii; organizatorul primește cererea pentru factura biletelor.'))
                                            ->onColor('success')
                                            ->offColor('gray'),

                                        Forms\Components\Toggle::make('bulk_offers_enabled')
                                            ->label(__('Oferte „Cumperi X primești Y gratis”'))
                                            ->helperText(__('Aplică la checkout regula setată pe tipul de bilet (Bilete → Reduceri la cantitate). Biletele gratuite se emit ca „Invitatie”, cu 0 lei, fără comision și fără coduri promo pe ofertă; rambursarea se face doar pe toată oferta.'))
                                            ->onColor('success')
                                            ->offColor('gray'),

                                        Forms\Components\TextInput::make('fixed_commission')
                                            ->label(__('Comision Fix'))
                                            ->numeric()
                                            ->step(0.01)
                                            ->minValue(0)
                                            ->suffix('LEI')
                                            ->helperText(__('Comision fix per bilet (în LEI). Dacă este setat, poate fi folosit în locul comisionului procentual.'))
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Această sumă fixă poate fi aplicată per bilet în loc de comisionul procentual.'),

                                        Forms\Components\TextInput::make('bank_name')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('bank_account')
                                            ->label(__('IBAN'))
                                            ->maxLength(50),

                                        Forms\Components\Select::make('currency')
                                            ->label(__('Currency'))
                                            ->options([
                                                'RON' => __('RON - Romanian Leu'),
                                                'EUR' => __('EUR - Euro'),
                                                'USD' => __('USD - US Dollar'),
                                                'GBP' => __('GBP - British Pound'),
                                            ])
                                            ->default('EUR')
                                            ->required()
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Default currency for sales and invoices'),

                                        Forms\Components\Select::make('timezone')
                                            ->label(__('Fus orar'))
                                            ->options(fn () => collect(\DateTimeZone::listIdentifiers())
                                                ->mapWithKeys(fn ($tz) => [$tz => $tz])
                                                ->all())
                                            ->default(\App\Support\MarketplaceTz::DEFAULT_TIMEZONE)
                                            ->searchable()
                                            ->required()
                                            ->helperText(__('Toate orele afișate (comenzi, bilete, rapoarte) vor fi convertite în acest fus orar. Datele rămân stocate în UTC.'))
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Default: Europe/Bucharest. Schimbarea afectează doar afișarea — nu modifică datele istorice.'),

                                    ])->columns(3),

                            ]),

                        SC\Tabs\Tab::make('Adresă și contact')
                            ->icon('heroicon-o-map-pin')
                            ->schema([
                                SC\Section::make(__('Address'))
                                    ->schema([
                                        Forms\Components\TextInput::make('address')
                                            ->label(__('Street Address'))
                                            ->maxLength(255)
                                            ->columnSpanFull(),

                                        Forms\Components\TextInput::make('city')
                                            ->maxLength(100),

                                        Forms\Components\TextInput::make('state')
                                            ->label(__('State / County'))
                                            ->maxLength(100),

                                        Forms\Components\TextInput::make('country')
                                            ->maxLength(100)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Full country name (e.g., Romania)'),

                                        Forms\Components\TextInput::make('postal_code')
                                            ->maxLength(20),
                                    ])->columns(2),

                                SC\Section::make(__('Contact'))
                                    ->schema([
                                        Forms\Components\TextInput::make('contact_email')
                                            ->email()
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('contact_phone')
                                            ->tel()
                                            ->maxLength(50),

                                        Forms\Components\TextInput::make('operating_hours')
                                            ->label(__('Program de funcționare'))
                                            ->placeholder(__('Luni - Vineri: 09:00 - 18:00'))
                                            ->maxLength(255)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Programul de lucru afișat pe site și în materialele de contact'),

                                        Forms\Components\TextInput::make('website')
                                            ->url()
                                            ->maxLength(255),
                                    ])->columns(2),
                            ]),

                        SC\Tabs\Tab::make('Client general')
                            ->icon('heroicon-o-identification')
                            ->schema([
                                SC\Section::make(__('Client general (facturi comision peste preț)'))
                                    ->collapsible()
                                    ->collapsed()
                                    ->description(__('Folosit ca destinatar pe facturile de comision când evenimentul are modul "comision peste preț" (comisionul a fost achitat de clienții finali, nu de organizator).'))
                                    ->schema([
                                        Forms\Components\TextInput::make('general_invoice_client_name')
                                            ->label(__('Denumire'))
                                            ->maxLength(255)
                                            ->default('Client general'),
                                        Forms\Components\TextInput::make('general_invoice_client_cui')
                                            ->label(__('CUI / CIF'))
                                            ->maxLength(50),
                                        Forms\Components\TextInput::make('general_invoice_client_address')
                                            ->label(__('Adresă'))
                                            ->maxLength(255)
                                            ->columnSpanFull(),
                                    ])->columns(2),

                            ]),

                        // ============================================================
                        // Taxe procesare card — opt-in per marketplace.
                        // Leave the Providers repeater empty (or this tab untouched)
                        // to keep the marketplace's payment_fees = NULL → kill switch
                        // active. Marketplaces that don't fill anything here are
                        // observationally identical to before this feature shipped.
                        // ============================================================
                        SC\Tabs\Tab::make('Taxe procesare card')
                            ->icon('heroicon-o-credit-card')
                            ->extraAttributes(['data-ep-group' => __('Bani și documente')])
                            ->schema([
                                SC\Section::make(__('Procesare plăți online'))
                                    ->description(__('Configurează ratele de comision percepute de procesatorii de plăți (Stripe, Netopia, RoPay) și cine plătește această taxă: clientul final sau marketplace-ul prin comisionul tău. Lasă providers gol pentru a dezactiva complet — comportamentul este identic cu cel actual.'))
                                    ->schema([
                                        Forms\Components\Toggle::make('payment_fees_pass_to_customer')
                                            ->label(__('Transferă taxa de procesare clientului'))
                                            ->helperText(__('Activ: linie nouă în checkout "Taxă procesare card", clientul plătește subtotal + taxă. Inactiv: marketplace-ul absoarbe taxa din comisionul propriu, clientul nu vede nimic în plus. Poți suprascrie per organizator pe pagina organizatorului.'))
                                            ->onColor('success')
                                            ->offColor('gray')
                                            ->default(false)
                                            ->columnSpanFull(),

                                        Forms\Components\Repeater::make('payment_fees_providers')
                                            ->label(__('Provideri configurați'))
                                            ->helperText(__('Adaugă fiecare procesator de plăți pe care îl folosești. Formula taxei: (procent% × subtotal) + sumă fixă. Subtotal = bilet + comision marketplace + asigurare. Lasă gol = feature dezactivat complet.'))
                                            ->schema([
                                                Forms\Components\TextInput::make('slug')
                                                    ->label(__('Slug provider'))
                                                    ->placeholder(__('stripe / netopia / ropay'))
                                                    ->required()
                                                    ->maxLength(32)
                                                    ->rule('alpha_dash')
                                                    ->columnSpan(1),
                                                Forms\Components\TextInput::make('label')
                                                    ->label(__('Etichetă afișată'))
                                                    ->placeholder(__('Stripe'))
                                                    ->maxLength(64)
                                                    ->columnSpan(1),
                                                Forms\Components\TextInput::make('percent_rate')
                                                    ->label(__('Procent (%)'))
                                                    ->numeric()
                                                    ->step(0.01)
                                                    ->minValue(0)
                                                    ->maxValue(100)
                                                    ->suffix('%')
                                                    ->placeholder('1.50')
                                                    ->columnSpan(1),
                                                Forms\Components\TextInput::make('fixed_lei')
                                                    ->label(__('Fix (lei)'))
                                                    ->numeric()
                                                    ->step(0.01)
                                                    ->minValue(0)
                                                    ->suffix('lei')
                                                    ->placeholder('1.00')
                                                    ->helperText(__('Stocat ca bani (× 100) intern.'))
                                                    ->columnSpan(1),
                                            ])
                                            ->columns(4)
                                            ->reorderable()
                                            ->collapsible()
                                            ->cloneable()
                                            ->itemLabel(function (array $state): ?string {
                                                $slug = $state['slug'] ?? null;
                                                $rate = $state['percent_rate'] ?? '?';
                                                $fix = $state['fixed_lei'] ?? '?';
                                                return $slug ? strtoupper($slug) . " — {$rate}% + {$fix} lei" : null;
                                            })
                                            ->addActionLabel(__('Adaugă provider'))
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(1),
                            ]),

                        SC\Tabs\Tab::make('Serii documente')
                            ->icon('heroicon-o-hashtag')
                            ->schema([
                                SC\Section::make(__('Serii documente'))
                                    ->description(__('Configurează prefixele și numerotarea pentru comenzi, facturi și deconturi'))
                                    ->schema([
                                        Forms\Components\TextInput::make('order_prefix')
                                            ->label(__('Prefix serie comenzi'))
                                            ->default('CMD')
                                            ->maxLength(10)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Ex: CMD → CMD0001, CMD0002...'),

                                        Forms\Components\TextInput::make('order_next_number')
                                            ->label(__('Număr curent comenzi'))
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1),

                                        Forms\Components\TextInput::make('invoice_prefix')
                                            ->label(__('Prefix serie facturi'))
                                            ->default('FACT')
                                            ->maxLength(10)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Ex: FACT → FACT0001, FACT0002...'),

                                        Forms\Components\TextInput::make('invoice_next_number')
                                            ->label(__('Număr curent facturi'))
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1),

                                        Forms\Components\TextInput::make('invoice_due_days')
                                            ->label(__('Zile scadență facturi'))
                                            ->numeric()
                                            ->default(30)
                                            ->minValue(1)
                                            ->maxValue(365)
                                            ->suffix('zile')
                                            ->helperText(__('Numărul de zile între data emiterii și data scadenței. Poate fi suprascris per organizator.')),

                                        Forms\Components\TextInput::make('decont_prefix')
                                            ->label(__('Prefix serie deconturi'))
                                            ->default('DEC')
                                            ->maxLength(10)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Ex: DEC → DEC0001, DEC0002...'),

                                        Forms\Components\TextInput::make('decont_next_number')
                                            ->label(__('Număr curent deconturi'))
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1),

                                        Forms\Components\TextInput::make('contract_prefix')
                                            ->label(__('Prefix serie contracte'))
                                            ->default('CTR')
                                            ->maxLength(10)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Ex: AMB → AMB605, AMB606... (folosit la generarea automată de contract la onboarding organizator)'),

                                        // Counter for contracts lives on the
                                        // marketplace_clients.next_contract_number column
                                        // (has proper concurrency handling at
                                        // MarketplaceClient::getNextContractNumber). We
                                        // expose it here for parity with the other three
                                        // counters even though it's a column, not a
                                        // settings JSON key.
                                        Forms\Components\TextInput::make('contract_next_number')
                                            ->label(__('Număr curent contracte'))
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->helperText(__('Următorul număr atribuit când se generează un contract nou. Formatul final e prefix+număr (ex. AMB605).')),
                                    ])->columns(2),

                            ]),

                        SC\Tabs\Tab::make('Facturare (Oblio)')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                SC\Section::make(__('Emitere facturi (Oblio)'))
                                    ->description(__('Numele + CNP-ul persoanei care apare pe facturile generate prin Oblio. Trimise ca `issuerName` / `issuerCnp` la generare; când sunt goale, Oblio folosește default-ul din contul lor.'))
                                    ->icon('heroicon-o-user-circle')
                                    ->schema([
                                        Forms\Components\TextInput::make('invoice_preparer')
                                            ->label(__('Persoana care completează documentele'))
                                            ->maxLength(255)
                                            ->helperText(__('Numele persoanei care semnează/completează facturile. Trimis la Oblio ca `issuerName` — apare în partea de jos a facturii generate.')),

                                        Forms\Components\TextInput::make('invoice_preparer_cnp')
                                            ->label(__('CNP persoană care completează'))
                                            ->maxLength(13)
                                            ->helperText(__('CNP-ul persoanei de mai sus. Trimis la Oblio ca `issuerCnp` — apare în partea de jos a facturii generate.')),
                                    ])->columns(2),
                            ]),

                        SC\Tabs\Tab::make('Branding și temă')
                            ->icon('heroicon-o-paint-brush')
                            ->extraAttributes(['data-ep-group' => __('Site')])
                            ->schema([
                                SC\Section::make(__('Branding'))
                                    ->schema([
                                        Forms\Components\FileUpload::make('logo')
                                            ->label(__('Logo'))
                                            ->image()
                                            ->directory('tenant-branding')
                                            ->disk('public')
                                            ->visibility('public')
                                            ->maxSize(2048)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Recommended: 200x60px, PNG or SVG'),

                                        Forms\Components\FileUpload::make('favicon')
                                            ->label(__('Favicon'))
                                            ->image()
                                            ->directory('tenant-branding')
                                            ->disk('public')
                                            ->visibility('public')
                                            ->maxSize(512)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Recommended: 32x32px or 64x64px, ICO or PNG'),
                                    ])->columns(2),

                                SC\Section::make(__('Theme & Colors'))
                                    ->schema([
                                        Forms\Components\ColorPicker::make('primary_color')
                                            ->label(__('Primary Color')),

                                        Forms\Components\ColorPicker::make('secondary_color')
                                            ->label(__('Secondary Color')),

                                        Forms\Components\Select::make('site_template')
                                            ->label(__('Site Template'))
                                            ->options([
                                                'default' => __('Default'),
                                                'modern' => __('Modern'),
                                                'sleek' => __('Sleek (Minimalist)'),
                                                'theater' => __('Theater (Dark)'),
                                                'pub' => __('Pub (Warm)'),
                                            ])
                                            ->default('default'),
                                    ])->columns(3),

                                // Marketplace-level tracking pixels. When an organizer
                                // has its own pixel of the same provider configured
                                // (Marketplace → Organizatori → edit → Bilete & Termeni
                                // → Pixeli organizator), the organizer's ID takes
                                // precedence and the marketplace one is skipped for
                                // that provider. For providers the organizer has NOT
                                // configured, these marketplace-level pixels fill in
                                // — so page_view / purchase never stops being tracked
                                // just because a specific organizer forgot to set
                                // their TikTok/GA4 up.
                            ]),

                        SC\Tabs\Tab::make('Informații site')
                            ->icon('heroicon-o-information-circle')
                            ->schema([
                                SC\Section::make(__('Site Information'))
                                    ->schema([
                                        Forms\Components\TextInput::make('site_title')
                                            ->label(__('Site Title'))
                                            ->required()
                                            ->maxLength(255)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'The name of your site displayed in browser tab and header'),

                                        // Language is set in Core Admin (Tenant Edit page)
                                        // Forms\Components\Select::make('site_language')
                                        //     ->label(__('Site Language'))
                                        //     ->options([
                                        //         'en' => __('English'),
                                        //         'ro' => __('Romanian (Română)'),
                                        //     ])
                                        //     ->default('en')
                                        //     ->required()
                                        //     ->hintIcon('heroicon-o-information-circle', tooltip: 'Primary language for your public site'),

                                        Forms\Components\Textarea::make('site_description')
                                            ->label(__('Site Description'))
                                            ->rows(3)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Brief description for SEO and social sharing')
                                            ->maxLength(500),

                                        Forms\Components\TextInput::make('site_tagline')
                                            ->label(__('Site Tagline'))
                                            ->maxLength(255)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Short tagline displayed on the site'),

                                        Forms\Components\RichEditor::make('ticket_terms')
                                            ->label(__('Ticket Terms'))
                                            ->toolbarButtons([
                                                'bold',
                                                'italic',
                                                'underline',
                                                'bulletList',
                                                'orderedList',
                                                'link',
                                            ])
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Terms displayed on tickets'),
                                    ]),

                            ]),

                        SC\Tabs\Tab::make('Pagini legale')
                            ->icon('heroicon-o-scale')
                            ->schema([
                                SC\Section::make(__('Terms & Conditions'))
                                    ->description(__('Content displayed on your Terms & Conditions page'))
                                    ->schema([
                                        Forms\Components\TextInput::make('terms_title')
                                            ->label(__('Page Title'))
                                            ->default('Terms & Conditions')
                                            ->maxLength(255)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'The title displayed on the Terms page'),

                                        Forms\Components\RichEditor::make('terms_content')
                                            ->label(__('Content'))
                                            ->toolbarButtons([
                                                'bold',
                                                'italic',
                                                'underline',
                                                'strike',
                                                'link',
                                                'orderedList',
                                                'bulletList',
                                                'h2',
                                                'h3',
                                                'blockquote',
                                                'redo',
                                                'undo',
                                            ])
                                            ->columnSpanFull(),
                                    ]),

                                SC\Section::make(__('Privacy Policy'))
                                    ->description(__('Content displayed on your Privacy Policy page'))
                                    ->schema([
                                        Forms\Components\TextInput::make('privacy_title')
                                            ->label(__('Page Title'))
                                            ->default('Privacy Policy')
                                            ->maxLength(255)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'The title displayed on the Privacy page'),

                                        Forms\Components\RichEditor::make('privacy_content')
                                            ->label(__('Content'))
                                            ->toolbarButtons([
                                                'bold',
                                                'italic',
                                                'underline',
                                                'strike',
                                                'link',
                                                'orderedList',
                                                'bulletList',
                                                'h2',
                                                'h3',
                                                'blockquote',
                                                'redo',
                                                'undo',
                                            ])
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        SC\Tabs\Tab::make('Rețele sociale')
                            ->icon('heroicon-o-link')
                            ->schema([
                                SC\Section::make(__('Social Media Links'))
                                    ->description(__('Add links to your social media profiles. Icons will appear in the footer.'))
                                    ->schema([
                                        Forms\Components\TextInput::make('social_facebook')
                                            ->label(__('Facebook'))
                                            ->url()
                                            ->placeholder('https://facebook.com/yourpage')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('social_instagram')
                                            ->label(__('Instagram'))
                                            ->url()
                                            ->placeholder('https://instagram.com/yourprofile')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('social_twitter')
                                            ->label(__('Twitter / X'))
                                            ->url()
                                            ->placeholder('https://twitter.com/yourhandle')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('social_youtube')
                                            ->label(__('YouTube'))
                                            ->url()
                                            ->placeholder('https://youtube.com/@yourchannel')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('social_tiktok')
                                            ->label(__('TikTok'))
                                            ->url()
                                            ->placeholder('https://tiktok.com/@yourprofile')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('social_linkedin')
                                            ->label(__('LinkedIn'))
                                            ->url()
                                            ->placeholder('https://linkedin.com/company/yourcompany')
                                            ->maxLength(255),
                                    ])->columns(2),
                            ]),

                        SC\Tabs\Tab::make('Domenii')
                            ->icon('heroicon-o-globe-alt')
                            ->schema([
                                Forms\Components\Placeholder::make('domains_list')
                                    ->label('')
                                    ->content(fn () => new HtmlString(view('filament.marketplace.components.domains-list', ['domains' => $this->domains])->render())),
                            ]),

                        SC\Tabs\Tab::make('Meniu panou')
                            ->icon('heroicon-o-bars-3')
                            ->schema([
                                SC\Section::make(__('Ascunde din meniu'))
                                    ->description(__('Intrările bifate dispar din meniul acestui marketplace, pentru toți administratorii lui, iar paginile lor nu se mai deschid nici din link direct. Celelalte marketplace-uri nu sunt afectate. Panoul principal și pagina Setări rămân mereu vizibile. Ascunderea unei intrări ascunde și intrările de sub ea. Se aplică după ce salvezi.'))
                                    ->schema([
                                        Forms\Components\CheckboxList::make('hidden_navigation')
                                            ->hiddenLabel()
                                            ->options(fn () => MarketplaceMenu::options(static::getMarketplaceClient()))
                                            ->columns(2)
                                            ->searchable()
                                            ->bulkToggleable(),
                                    ]),
                                SC\Section::make(__('Animații în panou'))
                                    ->description(__('Mișcări scurte la meniuri, ferestre, notificări, tab-uri și tabele. Nu schimbă nimic din funcționare. În pilot le văd doar administratorii aleși.'))
                                    ->schema([
                                        Forms\Components\Radio::make('panel_motion_mode')
                                            ->hiddenLabel()
                                            ->options([
                                                'off' => __('Oprite'),
                                                'pilot' => __('Pilot (doar administratorii aleși)'),
                                                'on' => __('Pornite pentru toți administratorii'),
                                            ])
                                            ->default('off')
                                            ->live(),
                                        Forms\Components\Select::make('panel_motion_pilot')
                                            ->label(__('Administratori în pilot'))
                                            ->multiple()
                                            ->options(fn () => \App\Models\MarketplaceAdmin::where('marketplace_client_id', static::getMarketplaceClient()?->id)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all())
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => $get('panel_motion_mode') === 'pilot'),
                                    ]),
                            ]),

                        SC\Tabs\Tab::make('Emailuri și SMTP')
                            ->icon('heroicon-o-envelope')
                            ->extraAttributes(['data-ep-group' => __('Comunicare')])
                            ->badge(fn () => $this->transactionalNeedsAttention() ? __('de verificat') : null)
                            ->badgeColor('warning')
                            ->schema([
                                SC\Section::make(__('Routare mailuri tranzacționale'))
                                    ->description(__('Alege prin ce provider pleacă toate mailurile tranzacționale (bilete, facturi, resetare parolă, alerte stoc, refunds, etc.). Pentru testarea comparativă Brevo vs SMTP propriu.'))
                                    ->icon('heroicon-o-arrows-right-left')
                                    ->schema([
                                        Forms\Components\Radio::make('transactional_mode')
                                            ->label(false)
                                            ->options([
                                                'auto' => __('Automat (recomandat) — încearcă SMTP propriu, cu fallback la providerul primar dacă cel tranzacțional pică'),
                                                'primary_only' => __('Forțează providerul primar (Brevo) — pentru testare A/B'),
                                                'transactional_only' => __('Forțează SMTP propriu — fără fallback (surprinde erorile silențioase ale tranzacționalului)'),
                                            ])
                                            ->default('auto')
                                            ->required()
                                            ->columnSpanFull(),
                                    ])->columns(1),

                                SC\Section::make(__('Email Configuration'))
                                    ->description(__('Configure custom mail settings for sending emails. Leave empty to use platform default.'))
                                    ->schema([
                                        Forms\Components\Select::make('mail_driver')
                                            ->label(__('Mail Provider'))
                                            ->options($this->getMailDriverOptions())
                                            ->placeholder(__('Select mail provider'))
                                            ->live()
                                            ->afterStateUpdated(fn (Forms\Components\Select $component) => $component
                                                ->getContainer()
                                                ->getComponent('mailProviderFields')
                                                ?->getChildComponentContainer()
                                                ->fill())
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Select your email service provider')
                                            ->columnSpanFull(),

                                        // Conditional fields based on mail provider
                                        SC\Group::make()
                                            ->key('mailProviderFields')
                                            ->schema(fn (\Filament\Schemas\Components\Utilities\Get $get): array => match ($get('mail_driver')) {
                                                'smtp' => $this->getSmtpFields(),
                                                'brevo' => $this->getBrevoFields(),
                                                'postmark' => $this->getPostmarkFields(),
                                                'mailgun' => $this->getMailgunFields(),
                                                'sendgrid' => $this->getSendgridFields(),
                                                'ses' => $this->getSesFields(),
                                                'gmail' => $this->getGmailFields(),
                                                'outlook' => $this->getOutlookFields(),
                                                default => [],
                                            })
                                            ->columnSpanFull(),

                                        // Test Connection Button (shown only when provider is selected)
                                        SC\Actions::make([
                                            \Filament\Actions\Action::make('testConnection')
                                                ->label(__('Test Email Connection'))
                                                ->icon('heroicon-o-paper-airplane')
                                                ->color('gray')
                                                ->requiresConfirmation()
                                                ->modalHeading(__('Test Email Connection'))
                                                ->modalDescription(__('A test email will be sent to verify your mail configuration is working correctly.'))
                                                ->modalSubmitActionLabel(__('Send Test Email'))
                                                ->form([
                                                    Forms\Components\TextInput::make('test_email')
                                                        ->label(__('Send test email to'))
                                                        ->email()
                                                        ->required()
                                                        ->default(fn () => auth()->user()?->email)
                                                        ->helperText(__('Enter the email address where you want to receive the test email')),
                                                ])
                                                ->action(function (array $data) {
                                                    // First save current form state to the marketplace
                                                    $this->save();

                                                    // Now send test email
                                                    $marketplace = static::getMarketplaceClient();

                                                    if (!$marketplace) {
                                                        Notification::make()
                                                            ->danger()
                                                            ->title(__('Error'))
                                                            ->body(__('Could not find marketplace configuration.'))
                                                            ->send();
                                                        return;
                                                    }

                                                    $result = $marketplace->sendTestEmail($data['test_email']);

                                                    if ($result['success']) {
                                                        Notification::make()
                                                            ->success()
                                                            ->title(__('Test email sent!'))
                                                            ->body($result['message'])
                                                            ->send();
                                                    } else {
                                                        Notification::make()
                                                            ->danger()
                                                            ->title(__('Failed to send test email'))
                                                            ->body($result['error'] ?? 'Unknown error occurred')
                                                            ->duration(10000)
                                                            ->send();
                                                    }
                                                }),
                                        ])
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => filled($get('mail_driver')))
                                        ->columnSpanFull(),
                                    ])->columns(2),

                                SC\Section::make(__('Provider tranzacțional (SMTP propriu platformă)'))
                                    ->description(__('Provider dedicat pentru emailurile tranzacționale (confirmări comandă, parolă reset, livrare bilete, alerte stoc, etc.). Lasă gol pentru a folosi providerul principal de mai sus.'))
                                    ->icon('heroicon-o-shield-check')
                                    ->schema([
                                        Forms\Components\Select::make('transactional_mail_driver')
                                            ->label(__('Mail Provider'))
                                            ->options($this->getMailDriverOptions())
                                            ->placeholder(__('Select mail provider'))
                                            ->live()
                                            ->afterStateUpdated(fn (Forms\Components\Select $component) => $component
                                                ->getContainer()
                                                ->getComponent('transactionalMailProviderFields')
                                                ?->getChildComponentContainer()
                                                ->fill())
                                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Folosit doar pentru cele 14 tipuri de emailuri tranzacționale.')
                                            ->columnSpanFull(),

                                        SC\Group::make()
                                            ->key('transactionalMailProviderFields')
                                            ->schema(fn (\Filament\Schemas\Components\Utilities\Get $get): array => match ($get('transactional_mail_driver')) {
                                                'smtp' => $this->getSmtpFields('transactional_mail_'),
                                                'brevo' => $this->getBrevoFields('transactional_mail_'),
                                                'postmark' => $this->getPostmarkFields('transactional_mail_'),
                                                'mailgun' => $this->getMailgunFields('transactional_mail_'),
                                                'sendgrid' => $this->getSendgridFields('transactional_mail_'),
                                                'ses' => $this->getSesFields('transactional_mail_'),
                                                'gmail' => $this->getGmailFields('transactional_mail_'),
                                                'outlook' => $this->getOutlookFields('transactional_mail_'),
                                                default => [],
                                            })
                                            ->columnSpanFull(),

                                        SC\Actions::make([
                                            \Filament\Actions\Action::make('testTransactionalConnection')
                                                ->label(__('Test Transactional Email Connection'))
                                                ->icon('heroicon-o-paper-airplane')
                                                ->color('gray')
                                                ->requiresConfirmation()
                                                ->modalHeading(__('Test Transactional Email Connection'))
                                                ->modalDescription(__('A test email will be sent through the transactional provider to verify the configuration.'))
                                                ->modalSubmitActionLabel(__('Send Test Email'))
                                                ->form([
                                                    Forms\Components\TextInput::make('test_email')
                                                        ->label(__('Send test email to'))
                                                        ->email()
                                                        ->required()
                                                        ->default(fn () => auth()->user()?->email),
                                                ])
                                                ->action(function (array $data) {
                                                    $this->save();

                                                    $marketplace = static::getMarketplaceClient();
                                                    if (!$marketplace) {
                                                        Notification::make()
                                                            ->danger()
                                                            ->title(__('Error'))
                                                            ->body(__('Could not find marketplace configuration.'))
                                                            ->send();
                                                        return;
                                                    }

                                                    $result = $marketplace->sendTransactionalTestEmail($data['test_email']);

                                                    if ($result['success']) {
                                                        Notification::make()
                                                            ->success()
                                                            ->title(__('Test email sent!'))
                                                            ->body($result['message'])
                                                            ->send();
                                                    } else {
                                                        Notification::make()
                                                            ->danger()
                                                            ->title(__('Failed to send test email'))
                                                            ->body($result['error'] ?? 'Unknown error occurred')
                                                            ->duration(10000)
                                                            ->send();
                                                    }
                                                }),

                                            \Filament\Actions\Action::make('clearTransactionalConfig')
                                                ->label(__('Șterge configurare'))
                                                ->icon('heroicon-o-trash')
                                                ->color('danger')
                                                ->requiresConfirmation()
                                                ->modalHeading(__('Șterge configurarea providerului tranzacțional'))
                                                ->modalDescription(__('După ștergere, emailurile tranzacționale vor pleca prin providerul principal (de mai sus). Această acțiune nu afectează providerul principal.'))
                                                ->modalSubmitActionLabel(__('Da, șterge'))
                                                ->action(function () {
                                                    $marketplace = static::getMarketplaceClient();
                                                    if (!$marketplace) {
                                                        return;
                                                    }
                                                    $marketplace->update(['transactional_smtp_settings' => []]);
                                                    Notification::make()
                                                        ->success()
                                                        ->title(__('Configurare ștearsă'))
                                                        ->body(__('Providerul tranzacțional a fost resetat. Reîncarcă pagina pentru a vedea valorile actualizate.'))
                                                        ->send();
                                                }),
                                        ])
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => filled($get('transactional_mail_driver')))
                                        ->columnSpanFull(),
                                    ])->columns(2),

                            ]),

                        SC\Tabs\Tab::make('Alerte și notificări')
                            ->icon('heroicon-o-bell')
                            ->schema([
                                SC\Section::make(__('Alerte stoc bilete'))
                                    ->description(__('Primește notificări automate când stocul unui tip de bilet scade sub un anumit prag.'))
                                    ->icon('heroicon-o-bell-alert')
                                    ->schema([
                                        Forms\Components\TextInput::make('stock_alert_threshold')
                                            ->label(__('Prag alertă stoc'))
                                            ->helperText(__('Când un tip de bilet are mai puțin sau egal cu acest număr de bilete disponibile, se trimite o alertă.'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->placeholder(__('ex: 5'))
                                            ->suffix('bilete'),
                                        Forms\Components\TextInput::make('stock_alert_email')
                                            ->label(__('Email notificări stoc'))
                                            ->helperText(__('Adresa pe care se trimit alertele de stoc scăzut.'))
                                            ->email()
                                            ->placeholder(__('alerts@exemplu.ro')),
                                    ])->columns(2),

                                SC\Section::make(__('Notificări admin'))
                                    ->description(__('Adrese de email către care se trimit notificări automate. Lasă gol pentru a dezactiva un anumit tip de notificare.'))
                                    ->schema([
                                        Forms\Components\TextInput::make('admin_notification_orders_email')
                                            ->label(__('Comenzi bilete & cereri de retur'))
                                            ->email()
                                            ->placeholder(__('admin@exemplu.ro'))
                                            ->helperText(__('Primește notificare la fiecare comandă plătită și la fiecare cerere de retur.')),
                                        Forms\Components\TextInput::make('admin_notification_service_orders_email')
                                            ->label(__('Comenzi servicii extra'))
                                            ->email()
                                            ->placeholder(__('admin@exemplu.ro'))
                                            ->helperText(__('Primește notificare la fiecare comandă de servicii noi (featuring, email, tracking, campaign).')),
                                    ])->columns(2),

                                SC\Section::make(__('Comenzi neterminate'))
                                    ->description(__('Un singur email pentru clientul a cărui comandă a expirat la plată sau a fost refuzată de bancă, trimis la 20 de minute – 6 ore după, cu motivul și un link înapoi la eveniment.'))
                                    ->icon('heroicon-o-arrow-uturn-left')
                                    ->schema([
                                        Forms\Components\Toggle::make('checkout_recovery_enabled')
                                            ->label(__('Trimite emailul „Comanda nu s-a finalizat”'))
                                            ->helperText(__('Nu pleacă dacă între timp a cumpărat, dacă evenimentul a trecut, e anulat sau sold out, dacă banca a semnalat fraudă sau dacă a primit deja unul pentru același eveniment în ultimele 7 zile. Comenzile recuperate apar în Analytics la sursa Email (campania checkout_recovery).'))
                                            ->onColor('success')
                                            ->offColor('gray'),
                                    ]),
                            ]),

                        SC\Tabs\Tab::make('Tracking și pixeli')
                            ->icon('heroicon-o-chart-bar')
                            ->extraAttributes(['data-ep-group' => __('Marketing și date')])
                            ->schema([
                                SC\Section::make(__('Tracking & Pixels marketplace (fallback)'))
                                    ->description(__('Aceste pixeluri se declanșează pe toate paginile marketplace-ului. Dacă un organizator are propriul ID setat pentru un provider (GA4, GTM etc.), pixelul organizatorului îl înlocuiește pe cel marketplace pentru paginile lui. Pe paginile fără context de organizator (home, listare, etc.) tot pixelul marketplace se folosește.'))
                                    ->icon('heroicon-o-chart-bar')
                                    ->collapsible()
                                    ->collapsed()
                                    ->schema([
                                        SC\Grid::make(2)->schema([
                                            Forms\Components\Toggle::make('tracking_ga4_enabled')
                                                ->label(__('Google Analytics 4'))
                                                ->helperText(__('Enable GA4 tracking'))
                                                ->live(),
                                            Forms\Components\TextInput::make('tracking_ga4_id')
                                                ->label(__('GA4 Measurement ID'))
                                                ->placeholder(__('G-XXXXXXXXXX'))
                                                ->maxLength(20)
                                                ->helperText(__('Format: G-XXXXXXXXXX')),

                                            Forms\Components\Toggle::make('tracking_gtm_enabled')
                                                ->label(__('Google Tag Manager'))
                                                ->helperText(__('Enable GTM container')),
                                            Forms\Components\TextInput::make('tracking_gtm_id')
                                                ->label(__('GTM Container ID'))
                                                ->placeholder(__('GTM-XXXXXX'))
                                                ->maxLength(15)
                                                ->helperText(__('Format: GTM-XXXXXX')),

                                            Forms\Components\Toggle::make('tracking_meta_enabled')
                                                ->label(__('Meta Pixel (Facebook)'))
                                                ->helperText(__('Enable Meta Pixel')),
                                            Forms\Components\TextInput::make('tracking_meta_id')
                                                ->label(__('Meta Pixel ID'))
                                                ->placeholder('1234567890123456')
                                                ->maxLength(20)
                                                ->helperText(__('Format: 15-16 digit Pixel ID')),

                                            Forms\Components\Toggle::make('tracking_tiktok_enabled')
                                                ->label(__('TikTok Pixel'))
                                                ->helperText(__('Enable TikTok Pixel'))
                                                ->live(),
                                            Forms\Components\TextInput::make('tracking_tiktok_id')
                                                ->label(__('TikTok Pixel ID'))
                                                ->placeholder(__('CXXXXXXXXXXXXXXXXX'))
                                                ->maxLength(25)
                                                ->helperText(__('Format: C followed by 17 characters')),

                                            Forms\Components\Toggle::make('tracking_google_ads_enabled')
                                                ->label(__('Google Ads'))
                                                ->helperText(__('Enable Google Ads conversion tracking')),
                                            Forms\Components\TextInput::make('tracking_google_ads_id')
                                                ->label(__('Google Ads Conversion ID'))
                                                ->placeholder(__('AW-XXXXXXXXX'))
                                                ->maxLength(25)
                                                ->helperText(__('Format: AW-XXXXXXXXX')),
                                        ]),

                                        Forms\Components\TextInput::make('tracking_ga4_linker_domains')
                                            ->label(__('GA4 cross-domain linker (optional)'))
                                            ->placeholder(__('domain-a.com, subdomain.domain-b.ro'))
                                            ->helperText(__('Optional CSV of domains for GA4 cross-domain measurement. Leave empty if you only have one domain.'))
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('tracking_ga4_enabled')),

                                        // Server-side conversion credentials. When these are set,
                                        // the marketplace tracking bridge posts events to GA4
                                        // Measurement Protocol / TikTok Events API in addition
                                        // to the browser pixel — so tracking survives adblockers,
                                        // iOS ATT, and cookie deletion. These credentials are
                                        // encrypted at rest (Laravel Crypt + APP_KEY).
                                        SC\Section::make(__('Server-side conversion APIs (fallback for organizers without their own credentials)'))
                                            ->description(__('Optional. Fill only when you want ambilet/bilete.online to send events server-side under YOUR own GA4 property / TikTok pixel when an organizer has not configured their own. Leave empty to disable server-side dispatch for that provider.'))
                                            ->collapsible()
                                            ->collapsed()
                                            ->schema([
                                                Forms\Components\TextInput::make('tracking_ga4_api_secret')
                                                    ->label(__('GA4 Measurement Protocol API Secret'))
                                                    ->password()
                                                    ->revealable()
                                                    ->autocomplete('new-password')
                                                    ->placeholder('••••••••')
                                                    ->helperText(__('GA4 Admin → Data Streams → your web stream → Measurement Protocol API secrets. Leave empty to keep existing.'))
                                                    ->dehydrated(fn ($state) => filled($state))
                                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('tracking_ga4_enabled')),

                                                Forms\Components\TextInput::make('tracking_tiktok_access_token')
                                                    ->label(__('TikTok Events API Access Token'))
                                                    ->password()
                                                    ->revealable()
                                                    ->autocomplete('new-password')
                                                    ->placeholder('••••••••')
                                                    ->helperText(__('Events Manager → Settings → Events API → Generate access token. Leave empty to keep existing.'))
                                                    ->dehydrated(fn ($state) => filled($state))
                                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('tracking_tiktok_enabled')),
                                            ]),
                                    ]),

                                // Country geo importer — one-click bootstrap for a
                                // marketplace's region/county/city catalogue from the
                                // central per-country curated taxonomies. Idempotent
                                // and safe to re-run; bilete.online's existing data
                                // is the production-tested example.
                            ]),

                        SC\Tabs\Tab::make('Import catalog geo')
                            ->icon('heroicon-o-map')
                            ->schema([
                                SC\Section::make(__('Geo Catalog Importer'))
                                    ->description(__('Import macro-regions, counties and the official city catalogue for one country at a time. Existing rows are preserved — re-running just no-ops on what already exists.'))
                                    ->icon('heroicon-o-globe-europe-africa')
                                    ->collapsed()
                                    ->schema([
                                        Forms\Components\Placeholder::make('current_geo_stats')
                                            ->label(__('Current state of this marketplace'))
                                            ->content(function () {
                                                $client = static::getMarketplaceClient();
                                                if (!$client) {
                                                    return new \Illuminate\Support\HtmlString('<em>No marketplace selected.</em>');
                                                }
                                                $regions  = \App\Models\MarketplaceRegion::where('marketplace_client_id', $client->id)->count();
                                                $counties = \App\Models\MarketplaceCounty::where('marketplace_client_id', $client->id)->count();
                                                $cities   = \App\Models\MarketplaceCity::where('marketplace_client_id', $client->id)->count();
                                                return new \Illuminate\Support\HtmlString(
                                                    "<strong>{$regions}</strong> regions · <strong>{$counties}</strong> counties · <strong>{$cities}</strong> cities"
                                                );
                                            }),

                                        Forms\Components\Select::make('geo_import_country')
                                            ->label(__('Country to import'))
                                            ->options(array_combine(
                                                \App\Services\Geo\CountryGeoImporter::SUPPORTED_COUNTRIES,
                                                array_map(
                                                    fn ($iso) => match ($iso) {
                                                        'RO' => 'România (8 regions · 42 counties · 319 cities)',
                                                        default => $iso,
                                                    },
                                                    \App\Services\Geo\CountryGeoImporter::SUPPORTED_COUNTRIES
                                                )
                                            ))
                                            ->placeholder(__('Pick a country to import'))
                                            ->helperText(__('Importing replaces this marketplace\'s region + county lookup tables but does NOT delete existing city rows — only their region_id + county_id are re-linked. Custom descriptions, GYG ids, lat/lng, etc. on each city are preserved.')),

                                        SC\Actions::make([
                                            \Filament\Actions\Action::make('runGeoImport')
                                                ->label(__('Run geo import'))
                                                ->icon('heroicon-o-arrow-down-tray')
                                                ->color('warning')
                                                ->requiresConfirmation()
                                                ->modalHeading(__('Import country geo data?'))
                                                ->modalDescription(__('This will rebuild the marketplace\'s region + county lookup tables for the chosen country and link existing cities to the new IDs. City rows themselves are not deleted; their custom data is preserved. Safe to re-run.'))
                                                ->modalSubmitActionLabel(__('Yes, import'))
                                                ->action(fn () => $this->runGeoImport()),
                                        ]),
                                    ]),

                            ]),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    /** "Forced own SMTP" with no provider set: transactional mails have nothing to go out through. */
    public function transactionalNeedsAttention(): bool
    {
        $marketplace = static::getMarketplaceClient();
        if (! $marketplace || $marketplace->transactional_mode !== 'transactional_only') {
            return false;
        }

        return blank($marketplace->transactional_smtp_settings['driver'] ?? null);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $marketplace = static::getMarketplaceClient();

        if (!$marketplace) {
            return;
        }

        // Diagnostic: capture the state of every settings-bound field BEFORE
        // we run the save logic, so we can see whether the user-typed value
        // ever reaches \$data (versus being stripped by the form layer) and
        // whether the existing DB value is still there. Will be removed after
        // root cause is confirmed.
        \Log::info('[Settings::save] start', [
            'marketplace_id' => $marketplace->id,
            'data_has_stock_alert_threshold' => array_key_exists('stock_alert_threshold', $data),
            'data_stock_alert_threshold' => $data['stock_alert_threshold'] ?? '(missing)',
            'data_has_stock_alert_email' => array_key_exists('stock_alert_email', $data),
            'data_stock_alert_email' => $data['stock_alert_email'] ?? '(missing)',
            'data_has_admin_orders' => array_key_exists('admin_notification_orders_email', $data),
            'data_admin_orders' => $data['admin_notification_orders_email'] ?? '(missing)',
            'data_has_admin_services' => array_key_exists('admin_notification_service_orders_email', $data),
            'data_admin_services' => $data['admin_notification_service_orders_email'] ?? '(missing)',
            'data_mail_driver' => $data['mail_driver'] ?? '(missing)',
            'data_transactional_mail_driver' => $data['transactional_mail_driver'] ?? '(missing)',
            'data_has_tx_host' => array_key_exists('transactional_mail_host', $data),
            'data_tx_host' => $data['transactional_mail_host'] ?? '(missing)',
            'db_stock_alert_threshold' => $marketplace->settings['stock_alert_threshold'] ?? '(missing)',
            'db_stock_alert_email' => $marketplace->settings['stock_alert_email'] ?? '(missing)',
            'db_admin_orders' => $marketplace->settings['admin_notifications']['orders_email'] ?? '(missing)',
            'db_admin_services' => $marketplace->settings['admin_notifications']['service_orders_email'] ?? '(missing)',
            'db_tx_driver' => $marketplace->transactional_smtp_settings['driver'] ?? '(missing)',
            'db_tx_host' => $marketplace->transactional_smtp_settings['host'] ?? '(missing)',
        ]);

        // Build the full update array first; commit in a SINGLE update at the end
        // so smtp_settings, transactional_smtp_settings and settings all land in
        // the same UPDATE row. Splitting it into multiple update()s previously
        // caused the SMTP columns to occasionally be reset depending on the
        // order in which Eloquent flushed dirty attributes.
        $update = [
            'company_name' => $data['company_name'] ?? $marketplace->company_name,
            'cui' => $data['cui'] ?? $marketplace->cui,
            'reg_com' => $data['reg_com'] ?? $marketplace->reg_com,
            'vat_payer' => (bool) ($data['vat_payer'] ?? false),
            'tax_display_mode' => $data['tax_display_mode'] ?? 'included',
            'fixed_commission' => $data['fixed_commission'] ?? null,
            'address' => $data['address'] ?? $marketplace->address,
            'city' => $data['city'] ?? $marketplace->city,
            'state' => $data['state'] ?? $marketplace->state,
            'country' => $data['country'] ?? $marketplace->country,
            'postal_code' => $data['postal_code'] ?? $marketplace->postal_code,
            'contact_email' => $data['contact_email'] ?? $marketplace->contact_email,
            'contact_phone' => $data['contact_phone'] ?? $marketplace->contact_phone,
            'operating_hours' => $data['operating_hours'] ?? null,
            'website' => $data['website'] ?? $marketplace->website,
            'bank_name' => $data['bank_name'] ?? $marketplace->bank_name,
            'bank_account' => $data['bank_account'] ?? $marketplace->bank_account,
            'currency' => $data['currency'] ?? $marketplace->currency,
            'timezone' => $data['timezone'] ?? $marketplace->timezone ?? \App\Support\MarketplaceTz::DEFAULT_TIMEZONE,
            'ticket_terms' => $data['ticket_terms'] ?? $marketplace->ticket_terms,
        ];

        // ============================================================
        // Payment processing fees — re-pack Repeater rows back into the
        // associative `providers` dictionary keyed by slug. Empty providers
        // list = explicit NULL on payment_fees → kill switch (status quo).
        // ============================================================
        $repeaterRows = $data['payment_fees_providers'] ?? [];
        $providers = [];
        if (is_array($repeaterRows)) {
            foreach ($repeaterRows as $row) {
                $slug = trim((string) ($row['slug'] ?? ''));
                if ($slug === '') continue;
                $providers[$slug] = [
                    'label'        => trim((string) ($row['label'] ?? ucfirst($slug))),
                    'percent_rate' => (float) ($row['percent_rate'] ?? 0),
                    'fixed_cents'  => (int) round(((float) ($row['fixed_lei'] ?? 0)) * 100),
                ];
            }
        }
        if (empty($providers)) {
            // Nothing configured → store NULL so the calculator's kill switch trips.
            $update['payment_fees'] = null;
        } else {
            $update['payment_fees'] = [
                'pass_to_customer' => (bool) ($data['payment_fees_pass_to_customer'] ?? false),
                'providers'        => $providers,
            ];
        }

        // Update settings JSON — start from existing to preserve all keys
        $settings = $marketplace->settings ?? [];
        $settings['site_title'] = $data['site_title'];
        // Language is set in Core Admin (Tenant Edit page)
        // $settings['site_language'] = $data['site_language'];
        $settings['branding'] = [
            'logo' => $data['logo'],
            'favicon' => $data['favicon'],
        ];
        $settings['site_description'] = $data['site_description'];
        $settings['site_tagline'] = $data['site_tagline'];
        $settings['theme'] = [
            'primary_color' => $data['primary_color'],
            'secondary_color' => $data['secondary_color'],
        ];
        $settings['site_template'] = $data['site_template'];
        if (array_key_exists('hidden_navigation', $data)) {
            $settings[MarketplaceMenu::SETTINGS_KEY] = MarketplaceMenu::clean((array) ($data['hidden_navigation'] ?? []));
        }
        if (array_key_exists('panel_motion_mode', $data)) {
            $settings = \App\Support\Marketplace\MarketplaceMotion::store($settings, $data['panel_motion_mode'], (array) ($data['panel_motion_pilot'] ?? data_get($settings, 'panel_motion.pilot', [])));
        }
        $settings['tax'] = array_merge($settings['tax'] ?? [], [
            'vat_rate' => array_key_exists('vat_rate', $data) && $data['vat_rate'] !== null && $data['vat_rate'] !== ''
                ? (float) $data['vat_rate']
                : (float) data_get($settings, 'tax.vat_rate', 21),
            'vat_payer_since' => array_key_exists('vat_payer_since', $data)
                ? ($data['vat_payer_since'] ? \Carbon\Carbon::parse($data['vat_payer_since'])->toDateString() : null)
                : data_get($settings, 'tax.vat_payer_since'),
        ]);
        if (array_key_exists('company_invoicing_enabled', $data)) {
            $settings['company_invoicing'] = array_merge($settings['company_invoicing'] ?? [], [
                'enabled' => (bool) $data['company_invoicing_enabled'],
            ]);
        }
        if (array_key_exists('checkout_recovery_enabled', $data)) {
            $settings['checkout_recovery'] = ['enabled' => (bool) $data['checkout_recovery_enabled']];
        }
        if (array_key_exists('bulk_offers_enabled', $data)) {
            $settings['bulk_offers'] = ['enabled' => (bool) $data['bulk_offers_enabled']];
        }
        if (array_key_exists('service_order_invoicing_enabled', $data)) {
            $settings['service_order_invoicing'] = ['enabled' => (bool) $data['service_order_invoicing_enabled']];
        }
        $settings['invoice_preparer'] = $data['invoice_preparer'] ?? '';
        $settings['invoice_preparer_cnp'] = $data['invoice_preparer_cnp'] ?? '';
        $settings['general_invoice_client_name'] = $data['general_invoice_client_name'] ?? 'Client general';
        $settings['general_invoice_client_cui'] = $data['general_invoice_client_cui'] ?? '';
        $settings['general_invoice_client_address'] = $data['general_invoice_client_address'] ?? '';
        $existingNotif = $settings['admin_notifications'] ?? [];
        $settings['admin_notifications'] = [
            'orders_email' => filled($data['admin_notification_orders_email'] ?? null) ? $data['admin_notification_orders_email'] : ($existingNotif['orders_email'] ?? ''),
            'service_orders_email' => filled($data['admin_notification_service_orders_email'] ?? null) ? $data['admin_notification_service_orders_email'] : ($existingNotif['service_orders_email'] ?? ''),
        ];

        // Document Series
        $settings['order_prefix'] = $data['order_prefix'] ?? 'CMD';
        $settings['order_next_number'] = (int) ($data['order_next_number'] ?? 1);
        $settings['invoice_prefix'] = $data['invoice_prefix'] ?? 'FACT';
        $settings['invoice_next_number'] = (int) ($data['invoice_next_number'] ?? 1);
        $settings['invoice_due_days'] = (int) ($data['invoice_due_days'] ?? 30);
        $settings['decont_prefix'] = $data['decont_prefix'] ?? 'DEC';
        $settings['decont_next_number'] = (int) ($data['decont_next_number'] ?? 1);
        // Contract prefix persists in settings JSON; counter persists on
        // marketplace_clients.next_contract_number column (set below with
        // the rest of the $update array).
        $settings['contract_prefix'] = $data['contract_prefix'] ?? ($marketplace->slug ?? 'CTR');
        if (isset($data['contract_next_number'])) {
            $update['next_contract_number'] = max(1, (int) $data['contract_next_number']);
        }

        $settings['legal'] = [
            'terms_title' => $data['terms_title'] ?? 'Terms & Conditions',
            'terms' => $data['terms_content'],
            'privacy_title' => $data['privacy_title'] ?? 'Privacy Policy',
            'privacy' => $data['privacy_content'],
        ];
        $settings['social'] = [
            'facebook' => $data['social_facebook'] ?? '',
            'instagram' => $data['social_instagram'] ?? '',
            'twitter' => $data['social_twitter'] ?? '',
            'youtube' => $data['social_youtube'] ?? '',
            'tiktok' => $data['social_tiktok'] ?? '',
            'linkedin' => $data['social_linkedin'] ?? '',
        ];

        // Update mail settings — saved in dedicated smtp_settings column (not settings JSON)
        // to prevent loss when settings JSON is rebuilt on save.
        $currentSmtp = $this->mergeSmtpFromFormData(
            existing: $marketplace->smtp_settings ?? [],
            data: $data,
            prefix: 'mail_'
        );

        // Clear settings.mail to avoid stale data (smtp_settings is the source of truth now)
        unset($settings['mail']);

        // Transactional mail settings — secondary provider stored in its own column.
        // IMPORTANT: never wipe just because the driver field arrived empty in $data
        // (the conditional Group in the form can shed values when other tabs save).
        // The only way to clear it is to explicitly pick "Use Platform Default" AND
        // be looking at the Emails tab with the secondary section visible.
        $currentTxSmtp = $this->mergeSmtpFromFormData(
            existing: $marketplace->transactional_smtp_settings ?? [],
            data: $data,
            prefix: 'transactional_mail_'
        );

        // Stock alert settings — preserve existing if form fields are empty
        if (!empty($data['stock_alert_threshold'])) {
            $settings['stock_alert_threshold'] = (int) $data['stock_alert_threshold'];
        }
        if (filled($data['stock_alert_email'] ?? null)) {
            $settings['stock_alert_email'] = $data['stock_alert_email'];
        }

        // Single atomic commit — settings JSON + both SMTP columns in one UPDATE.
        $update['settings'] = $settings;
        $update['smtp_settings'] = $currentSmtp;
        $update['transactional_smtp_settings'] = $currentTxSmtp;

        // Transactional routing mode ('auto' | 'primary_only' | 'transactional_only').
        // Only persist when the form actually submitted a valid value — a save
        // from another tab may not carry the field and we don't want to
        // silently reset the mode back to 'auto' on those.
        if (isset($data['transactional_mode'])
            && in_array($data['transactional_mode'], ['auto', 'primary_only', 'transactional_only'], true)
        ) {
            $update['transactional_mode'] = $data['transactional_mode'];
        }

        $marketplace->update($update);

        $this->saveTrackingRows($data, $marketplace);

        \Log::info('[Settings::save] done', [
            'marketplace_id' => $marketplace->id,
            'saved_stock_alert_threshold' => $settings['stock_alert_threshold'] ?? '(missing)',
            'saved_stock_alert_email' => $settings['stock_alert_email'] ?? '(missing)',
            'saved_admin_orders' => $settings['admin_notifications']['orders_email'] ?? '(missing)',
            'saved_admin_services' => $settings['admin_notifications']['service_orders_email'] ?? '(missing)',
            'saved_smtp_driver' => $currentSmtp['driver'] ?? '(empty)',
            'saved_tx_driver' => $currentTxSmtp['driver'] ?? '(empty)',
            'saved_tx_host' => $currentTxSmtp['host'] ?? '(empty)',
        ]);

        Notification::make()
            ->success()
            ->title(__('Settings saved'))
            ->body(__('Your settings have been updated successfully.'))
            ->send();
    }

    public function getTitle(): string
    {
        return __('Setări');
    }

    public function getSubheading(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (! $marketplace) {
            return null;
        }

        $saved = $marketplace->updated_at
            ? \App\Support\MarketplaceTz::fmt($marketplace->updated_at, 'd.m.Y H:i', fallback: '')
            : null;

        return $marketplace->name . ($saved ? ' · ' . __('ultima salvare :date', ['date' => $saved]) : '');
    }

    /** Save stays reachable from the top; the button under the form is kept too. */
    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('discard')
                ->label(__('Renunță'))
                ->color('gray')
                ->url(fn () => static::getUrl()),
            \Filament\Actions\Action::make('saveTop')
                ->label(__('Salvează'))
                ->action(fn () => $this->save()),
        ];
    }

    /**
     * Merge SMTP fields from the form $data into an existing SMTP config array.
     *
     * Non-destructive: when the driver in $data is empty (which can happen on a
     * save initiated from another tab where the conditional fields haven't fully
     * rehydrated), the existing config is kept as-is. The only way to clear the
     * config is the explicit Clear button (or a manual UPDATE in DB).
     */
    private function mergeSmtpFromFormData(array $existing, array $data, string $prefix): array
    {
        $incomingDriver = $data[$prefix . 'driver'] ?? null;

        // Defensive: never wipe an existing config because the form happened to
        // submit an empty driver. Only patch if a real driver value is present.
        if (!filled($incomingDriver)) {
            return $existing;
        }

        $merged = $existing;
        $merged['driver'] = $incomingDriver;

        // Common across all providers
        if (array_key_exists($prefix . 'from_address', $data) && filled($data[$prefix . 'from_address'])) {
            $merged['from_address'] = $data[$prefix . 'from_address'];
        }
        if (array_key_exists($prefix . 'from_name', $data) && filled($data[$prefix . 'from_name'])) {
            $merged['from_name'] = $data[$prefix . 'from_name'];
        }

        // SMTP-specific
        if (!empty($data[$prefix . 'host'])) $merged['host'] = $data[$prefix . 'host'];
        if (!empty($data[$prefix . 'port'])) $merged['port'] = $data[$prefix . 'port'];
        if (array_key_exists($prefix . 'username', $data) && filled($data[$prefix . 'username'])) {
            $merged['username'] = $data[$prefix . 'username'];
        }
        if (!empty($data[$prefix . 'password'])) $merged['password'] = encrypt($data[$prefix . 'password']);
        if (isset($data[$prefix . 'encryption'])) $merged['encryption'] = $data[$prefix . 'encryption'];

        // API-based providers (Brevo, Postmark, SendGrid, SES, Mailgun)
        if (!empty($data[$prefix . 'api_key'])) $merged['api_key'] = encrypt($data[$prefix . 'api_key']);
        if (!empty($data[$prefix . 'api_secret'])) $merged['api_secret'] = encrypt($data[$prefix . 'api_secret']);

        // Mailgun / SES specific
        if (!empty($data[$prefix . 'domain'])) $merged['domain'] = $data[$prefix . 'domain'];
        if (!empty($data[$prefix . 'region'])) $merged['region'] = $data[$prefix . 'region'];

        return $merged;
    }

    /**
     * Decrypt a setting value safely
     */
    private function decryptSetting(?string $value): string
    {
        if (empty($value)) {
            return '';
        }

        try {
            return decrypt($value);
        } catch (\Exception $e) {
            // If decryption fails, return empty (value might not be encrypted)
            return '';
        }
    }

    /**
     * Shared mail-driver options used by both the primary and transactional providers.
     */
    private function getMailDriverOptions(): array
    {
        return [
            '' => 'Use Platform Default',
            'smtp' => 'SMTP (Generic)',
            'brevo' => 'Brevo (Sendinblue)',
            'postmark' => 'Postmark',
            'mailgun' => 'Mailgun',
            'sendgrid' => 'SendGrid',
            'ses' => 'Amazon SES',
            'gmail' => 'Gmail',
            'outlook' => 'Microsoft 365 / Outlook',
        ];
    }

    /**
     * SMTP provider fields. $prefix lets the same helper render either the
     * primary ('mail_') or the transactional ('transactional_mail_') section.
     */
    private function getSmtpFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'host')
                    ->label(__('SMTP Host'))
                    ->placeholder('smtp.example.com')
                    ->maxLength(255)
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Your mail server hostname'),

                Forms\Components\TextInput::make($prefix . 'port')
                    ->label(__('SMTP Port'))
                    ->numeric()
                    ->default(587)
                    ->placeholder('587')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Usually 587 for TLS, 465 for SSL'),

                Forms\Components\TextInput::make($prefix . 'username')
                    ->label(__('Username'))
                    ->maxLength(255)
                    ->placeholder('your-username')
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'SMTP authentication username'),

                Forms\Components\TextInput::make($prefix . 'password')
                    ->label(__('Password'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('••••••••')
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Leave empty to keep existing')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\Select::make($prefix . 'encryption')
                    ->label(__('Encryption'))
                    ->options([
                        'tls' => __('TLS (Recommended)'),
                        'ssl' => __('SSL'),
                        '' => __('None'),
                    ])
                    ->default('tls')
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Security protocol'),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender email address'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Brevo (Sendinblue) provider fields
     */
    private function getBrevoFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'username')
                    ->label(__('SMTP Login (Account Email)'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('your-brevo-account@email.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Your Brevo account email used for SMTP login'),

                Forms\Components\TextInput::make($prefix . 'api_key')
                    ->label(__('SMTP Key'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('xsmtpsib-...')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'SMTP Key from Brevo Settings > SMTP & API (different from API Key)')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Must be a verified sender in Brevo'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Postmark provider fields
     */
    private function getPostmarkFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'api_key')
                    ->label(__('Server API Token'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Found in Server → API Tokens')
                    ->dehydrated(fn ($state) => filled($state))
                    ->columnSpanFull(),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Must be verified sender signature'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Mailgun provider fields
     */
    private function getMailgunFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'api_key')
                    ->label(__('API Key'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('key-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Private API key from Mailgun')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make($prefix . 'domain')
                    ->label(__('Sending Domain'))
                    ->maxLength(255)
                    ->placeholder('mg.yourdomain.com')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Verified sending domain'),

                Forms\Components\Select::make($prefix . 'region')
                    ->label(__('Region'))
                    ->options([
                        'us' => __('US (api.mailgun.net)'),
                        'eu' => __('EU (api.eu.mailgun.net)'),
                    ])
                    ->default('us')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Mailgun API region'),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@mg.yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Must use verified domain'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * SendGrid provider fields
     */
    private function getSendgridFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'api_key')
                    ->label(__('API Key'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder(__('SG.xxxxxxxxxxxxxxxxxxxx'))
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'SendGrid API key with Mail Send permission')
                    ->dehydrated(fn ($state) => filled($state))
                    ->columnSpanFull(),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Must be verified sender'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Amazon SES provider fields
     */
    private function getSesFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\TextInput::make($prefix . 'api_key')
                    ->label(__('Access Key ID'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder(__('AKIAIOSFODNN7EXAMPLE'))
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'AWS IAM access key')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make($prefix . 'api_secret')
                    ->label(__('Secret Access Key'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('••••••••')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'AWS IAM secret key')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\Select::make($prefix . 'region')
                    ->label(__('AWS Region'))
                    ->options([
                        'us-east-1' => __('US East (N. Virginia)'),
                        'us-east-2' => __('US East (Ohio)'),
                        'us-west-1' => __('US West (N. California)'),
                        'us-west-2' => __('US West (Oregon)'),
                        'eu-west-1' => __('EU (Ireland)'),
                        'eu-west-2' => __('EU (London)'),
                        'eu-west-3' => __('EU (Paris)'),
                        'eu-central-1' => __('EU (Frankfurt)'),
                    ])
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'SES region'),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('noreply@yourdomain.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Verified email or domain'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Gmail provider fields
     */
    private function getGmailFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\Placeholder::make($prefix . 'gmail_info')
                    ->label('')
                    ->content(new HtmlString('
                        <div class="p-3 text-sm text-gray-600 rounded-lg dark:text-gray-400 bg-blue-50 dark:bg-blue-900/20">
                            <strong>Important:</strong> Use an App Password, not your regular Gmail password.
                            <a href="https://myaccount.google.com/apppasswords" target="_blank" class="underline text-primary-600">Generate App Password</a>
                        </div>
                    '))
                    ->columnSpanFull(),

                Forms\Components\TextInput::make($prefix . 'username')
                    ->label(__('Gmail Address'))
                    ->email()
                    ->maxLength(255)
                    ->placeholder(__('your-email@gmail.com'))
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Your Gmail address'),

                Forms\Components\TextInput::make($prefix . 'password')
                    ->label(__('App Password'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder(__('xxxx xxxx xxxx xxxx'))
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: '16-character app password')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->placeholder(__('your-email@gmail.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Usually same as Gmail address'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Microsoft 365 / Outlook provider fields
     */
    private function getOutlookFields(string $prefix = 'mail_'): array
    {
        return [
            SC\Grid::make(2)->schema([
                Forms\Components\Placeholder::make($prefix . 'outlook_info')
                    ->label('')
                    ->content(new HtmlString('
                        <div class="p-3 text-sm text-gray-600 rounded-lg dark:text-gray-400 bg-blue-50 dark:bg-blue-900/20">
                            <strong>Important:</strong> Use an App Password if 2FA is enabled.
                            <a href="https://account.live.com/proofs/AppPassword" target="_blank" class="underline text-primary-600">Generate App Password</a>
                        </div>
                    '))
                    ->columnSpanFull(),

                Forms\Components\TextInput::make($prefix . 'username')
                    ->label(__('Email Address'))
                    ->email()
                    ->maxLength(255)
                    ->placeholder(__('your-email@outlook.com'))
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Your Microsoft 365 / Outlook email'),

                Forms\Components\TextInput::make($prefix . 'password')
                    ->label(__('Password / App Password'))
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->placeholder('••••••••')
                    ->required()
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Account or app password')
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make($prefix . 'from_address')
                    ->label(__('From Email'))
                    ->email()
                    ->maxLength(255)
                    ->placeholder(__('your-email@outlook.com'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Usually same as login email'),

                Forms\Components\TextInput::make($prefix . 'from_name')
                    ->label(__('From Name'))
                    ->maxLength(255)
                    ->required()
                    ->placeholder(__('Your Company'))
                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Sender display name'),
            ]),
        ];
    }

    /**
     * Action handler for the Geo Catalog Importer section in
     * Personalization. Reads the picked country from the form state and
     * delegates to CountryGeoImporter — its DB-transaction wrapper makes
     * a half-broken run impossible.
     */
    public function runGeoImport(): void
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) {
            \Filament\Notifications\Notification::make()
                ->danger()
                ->title(__('No marketplace context'))
                ->body(__('Could not determine which marketplace to import for. Try the marketplace switcher first.'))
                ->send();
            return;
        }

        $country = $this->data['geo_import_country'] ?? null;
        if (!$country) {
            \Filament\Notifications\Notification::make()
                ->warning()
                ->title(__('Pick a country first'))
                ->body(__('Select a country from the dropdown above before running the import.'))
                ->send();
            return;
        }

        try {
            $stats = app(\App\Services\Geo\CountryGeoImporter::class)
                ->importCountry($marketplace->id, $country);

            $delta = $stats['delta'];
            \Filament\Notifications\Notification::make()
                ->success()
                ->title("Geo import for {$stats['country']} complete")
                ->body(sprintf(
                    'Regions: %s → %s · Counties: %s → %s · Cities: %s → %s (Δ %s, %s, %s)',
                    $stats['before']['regions'],
                    $stats['after']['regions'],
                    $stats['before']['counties'],
                    $stats['after']['counties'],
                    $stats['before']['cities'],
                    $stats['after']['cities'],
                    $delta['regions']  >= 0 ? "+{$delta['regions']}"  : $delta['regions'],
                    $delta['counties'] >= 0 ? "+{$delta['counties']}" : $delta['counties'],
                    $delta['cities']   >= 0 ? "+{$delta['cities']}"   : $delta['cities'],
                ))
                ->persistent()
                ->send();

            // Refresh the placeholder so the next render shows the new
            // counts immediately instead of waiting for a manual reload.
            $this->dispatch('$refresh');
        } catch (\Throwable $e) {
            \Log::error('[Settings::runGeoImport] failed', [
                'marketplace_id' => $marketplace->id,
                'country' => $country,
                'error' => $e->getMessage(),
            ]);
            \Filament\Notifications\Notification::make()
                ->danger()
                ->title(__('Geo import failed'))
                ->body($e->getMessage())
                ->persistent()
                ->send();
        }
    }
}
