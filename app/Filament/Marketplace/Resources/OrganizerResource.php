<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\ActivityResource;
use App\Filament\Marketplace\Resources\OrganizerResource\Pages;
use App\Filament\Marketplace\Resources\EventResource;
use App\Models\Activity;
use App\Models\MarketplaceOrganizer;
use App\Services\OrganizerContractService;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\Order;

class OrganizerResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceOrganizer::class;
    protected static ?string $navigationLabel = 'Organizatori';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-user-group';

    protected static \UnitEnum|string|null $navigationGroup = 'Organizers';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationBadge(): ?string
    {
        $marketplaceAdmin = Auth::guard('marketplace_admin')->user();
        if (!$marketplaceAdmin) return null;

        return (string) static::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplaceAdmin = Auth::guard('marketplace_admin')->user();

        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceAdmin?->marketplace_client_id);
    }

    public static function isFacebookCapiMicroserviceActive(?int $marketplaceClientId): bool
    {
        if (!$marketplaceClientId) {
            return false;
        }

        return DB::table('marketplace_client_microservices as mcm')
            ->join('microservices as m', 'm.id', '=', 'mcm.microservice_id')
            ->where('mcm.marketplace_client_id', $marketplaceClientId)
            ->where('m.slug', 'facebook-capi-integration')
            ->where('mcm.status', 'active')
            ->where(function ($q) {
                $q->whereNull('mcm.expires_at')->orWhere('mcm.expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Organizer data is typed by hand only. Every text field built inside the tab
     * gets autocomplete="off" (the password sets its own "new-password"), and the
     * tab is marked so no-autofill.blade.php keeps the fields read-only until the
     * operator clicks into them: the browser never fills a read-only field, so
     * picking a suggestion can no longer write into email, phone or password.
     */
    private static function withoutAutofill(\Closure $build): SC\Tabs\Tab
    {
        $off = fn ($component) => $component->autocomplete('off');

        return Forms\Components\TextInput::configureUsing($off, during: fn () =>
            Forms\Components\Textarea::configureUsing($off, during: fn () =>
                $build()->extraAttributes(['data-ep-no-autofill' => '1'], merge: true)
            )
        );
    }

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            // Financial + events figures, always visible above the tabs (edit + view)
            Forms\Components\Placeholder::make('organizer_kpi')
                ->hiddenLabel()
                ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null)
                ->extraAttributes(['class' => 'ep-org-kpi-ph'])
                ->content(fn (?MarketplaceOrganizer $record) => self::renderKpiStrip($record)),

            SC\Grid::make(4)->schema([
                SC\Group::make()->columnSpan(3)->schema([
                    SC\Tabs::make('OrganizerTabs')
                        ->persistTabInQueryString()
                        // The view page opens on "Statistici" (5th tab) unless ?tab is in the URL
                        ->activeTab(fn ($livewire): int => $livewire instanceof Pages\ViewOrganizer ? 5 : 1)
                        ->tabs([

                            // ── TAB 1: Cont ──
                            self::withoutAutofill(fn () => SC\Tabs\Tab::make(__('Cont'))
                                ->key('cont')
                                ->icon('heroicon-o-user')
                                ->schema([

                    Section::make(__('Informații organizator'))
                        ->icon('heroicon-o-user')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->required()
                                ->maxLength(255),

                            Forms\Components\TextInput::make('email')
                                ->email()
                                ->required()
                                ->maxLength(255)
                                ->unique(
                                    table: 'marketplace_organizers',
                                    column: 'email',
                                    ignoreRecord: true,
                                    modifyRuleUsing: fn (Unique $rule) => $rule->where(
                                        'marketplace_client_id',
                                        Auth::guard('marketplace_admin')->user()?->marketplace_client_id
                                    ),
                                )
                                ->validationMessages([
                                    'unique' => 'Acest email este deja înregistrat la un alt organizator.',
                                ])
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set, ?MarketplaceOrganizer $record) {
                                    if (empty($state)) return;
                                    $marketplaceClientId = Auth::guard('marketplace_admin')->user()?->marketplace_client_id;
                                    $exists = MarketplaceOrganizer::where('email', $state)
                                        ->where('marketplace_client_id', $marketplaceClientId)
                                        ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                        ->exists();
                                    if ($exists) {
                                        \Filament\Notifications\Notification::make()
                                            ->title(__('Email duplicat!'))
                                            ->body("Adresa \"{$state}\" este deja folosită de un alt organizator.")
                                            ->warning()
                                            ->persistent()
                                            ->send();
                                    }
                                }),

                            Forms\Components\TextInput::make('contact_name')
                                ->maxLength(255),

                            Forms\Components\TextInput::make('phone')
                                ->tel()
                                ->maxLength(50),

                            Forms\Components\TextInput::make('website')
                                ->url()
                                ->maxLength(255),

                            Forms\Components\TextInput::make('password')
                                ->label(__('Parolă'))
                                ->password()
                                ->autocomplete('new-password')
                                ->required(fn (string $context): bool => $context === 'create')
                                ->dehydrated(fn ($state) => filled($state))
                                ->helperText(fn (string $context): string =>
                                    $context === 'create'
                                        ? 'Parola pentru contul organizatorului. Se aplică și contului de client / locație cu același email.'
                                        : 'Lasă gol pentru a păstra parola existentă. O parolă nouă se aplică și contului de client / locație cu același email.')
                                ->revealable(),

                            Forms\Components\Textarea::make('description')
                                ->rows(3)
                                ->columnSpanFull(),

                            SC\Grid::make(2)->schema([
                                Forms\Components\Toggle::make('is_public')
                                    ->label(__('Fă profil public'))
                                    ->helperText(__('Activează profilul public al organizatorului pe site-ul marketplace.'))
                                    ->live(),

                                Forms\Components\Placeholder::make('public_profile_link')
                                    ->label(__('Link profil public'))
                                    ->visible(fn ($get, $record) => $get('is_public') && $record)
                                    ->content(function ($record) {
                                        if (!$record) return '—';
                                        $url = $record->getPublicProfileUrl();
                                        if (!$url) return new \Illuminate\Support\HtmlString('<span style="color:#ef4444;">Organizatorul nu are slug sau marketplace-ul nu are domeniu setat.</span>');
                                        return new \Illuminate\Support\HtmlString(
                                            '<a href="' . e($url) . '" target="_blank" rel="noopener" style="color:#2563eb;text-decoration:underline;font-weight:600;">' . e($url) . '</a>'
                                        );
                                    }),
                            ])->columnSpanFull(),
                        ])
                        ->columns(2),

                    Section::make(__('Media'))
                        ->icon('heroicon-o-photo')
                        ->schema([
                            Forms\Components\FileUpload::make('logo')
                                ->label(__('Logo organizator'))
                                ->image()
                                ->imageResizeMode('cover')
                                ->imageCropAspectRatio('1:1')
                                ->imageResizeTargetWidth('400')
                                ->imageResizeTargetHeight('400')
                                ->directory('organizer-logos')
                                ->disk('public')
                                ->helperText(__('Imagine pătrată, recomandat 400×400 px.')),

                            Forms\Components\FileUpload::make('cover_image')
                                ->label(__('Imagine cover'))
                                ->image()
                                ->imageResizeMode('cover')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('600')
                                ->directory('organizer-covers')
                                ->disk('public')
                                ->helperText(__('Imagine landscape, recomandat 1920×600 px.')),
                        ])
                        ->columns(2),

                    Section::make(__('Tip organizator'))
                        ->icon('heroicon-o-tag')
                        ->schema([
                            Forms\Components\Select::make('person_type')
                                ->label(__('Person Type'))
                                ->options([
                                    'pj' => __('Persoana Juridica (Legal Entity)'),
                                    'pf' => __('Persoana Fizica (Individual)'),
                                ])
                                ->live()
                                ->native(false),

                            Forms\Components\Select::make('work_mode')
                                ->label(__('Work Mode'))
                                ->options([
                                    'exclusive' => __('Exclusive (sells only through this platform)'),
                                    'non_exclusive' => __('Non-Exclusive (sells through multiple channels)'),
                                ])
                                ->native(false),

                            Forms\Components\Select::make('organizer_type')
                                ->label(__('Organizer Type'))
                                ->options([
                                    'agency' => __('Event Agency'),
                                    'promoter' => __('Independent Promoter'),
                                    'venue' => __('Venue / Hall'),
                                    'artist' => __('Artist / Manager'),
                                    'ngo' => __('NGO / Foundation'),
                                    'leisure' => __('🏞️ Leisure Venue (rezervație, aquapark, castel, parc aventură, camping)'),
                                    'other' => __('Other'),
                                ])
                                ->live()
                                ->helperText(__('Pentru "Leisure Venue" se aplică un panou self-service custom (dashboard live, POS, schimburi echipă, raportare detaliată).'))
                                ->native(false),
                            Forms\Components\Select::make('leisure_template_variant')
                                ->label(__('Template pagină publică (variant)'))
                                ->options([
                                    'reserve'   => __('🌲 Rezervație naturală / parc (Sf. Ana style)'),
                                    'aquapark'  => __('💦 Aquapark / Ștrand'),
                                    'castle'    => __('🏰 Castel / Muzeu'),
                                    'adventure' => __('🧗 Parc aventură / Karting'),
                                    'camping'   => __('🏕️ Camping standalone'),
                                ])
                                ->placeholder(__('Lasă gol pentru template default (rezervație)'))
                                ->helperText(__('Determină ce variantă de layout/temă vizuală se folosește pe pagina publică. Va fi extins în viitor (vezi LEISURE_TEMPLATES_PLAN.md).'))
                                ->native(false)
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('organizer_type') === 'leisure')
                                ->columnSpan(3),
                        ])
                        ->columns(3),

                    Section::make(fn (\Filament\Schemas\Components\Utilities\Get $get): string => __('Widget și încorporare') . ' · ' . ($get('settings.widget_enabled') ? __('pornit') : __('oprit')))
                        ->id('org-widget')
                        ->icon('heroicon-o-code-bracket')
                        ->description(__('Configurare domenii permise pentru widget-uri embed. Organizatorul va putea genera coduri de embed din dashboardul propriu doar dacă are cel puțin un domeniu configurat.'))
                        ->collapsed()
                        ->schema([
                            Forms\Components\Toggle::make('settings.widget_enabled')
                                ->label(__('Activează widget-uri embed'))
                                ->helperText(__('Permite organizatorului să genereze coduri de widget pentru site-ul propriu'))
                                ->default(false)
                                ->live(),
                            Forms\Components\TagsInput::make('settings.embed_domains')
                                ->label(__('Domenii permise pentru embed'))
                                ->placeholder(__('ex: https://site-organizator.ro'))
                                ->helperText(__('Domeniile unde organizatorul poate folosi widget-urile. iframe-ul va fi blocat pe alte domenii. Format: https://domeniu.ro sau *.domeniu.ro pentru toate subdomeniile'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) ($get('settings.widget_enabled') ?? false)),
                            // Where we ping the organizer's own site when one of its events changes
                            Forms\Components\TextInput::make('settings.site_sync_url')
                                ->label(__('URL notificări site organizator'))
                                ->url()
                                ->rule('starts_with:https://')
                                ->placeholder(__('ex: https://qfeel.ro/wp-json/qfeel-manager/v1/ambilet/notify'))
                                ->helperText(__('Opțional. La fiecare modificare a unui eveniment al organizatorului, trimitem aici un semnal semnat cu cheia whitelabel, iar site-ul își citește singur datele. Doar https.'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) ($get('settings.widget_enabled') ?? false)),
                            // Abonamentele au adresa lor: pluginurile de evenimente iau orice id drept eveniment
                            Forms\Components\TextInput::make('settings.site_sync_passes_url')
                                ->label(__('URL notificări abonamente'))
                                ->url()
                                ->rule('starts_with:https://')
                                ->placeholder(__('ex: https://qfeel.ro/wp-json/qfeel-manager/v1/ambilet/passes'))
                                ->helperText(__('Opțional. Când se schimbă un abonament al organizatorului (catalog, stoc) sau un abonament vândut, trimitem aici un semnal semnat cu cheia whitelabel. Separat de adresa evenimentelor. Doar https.'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) ($get('settings.widget_enabled') ?? false)),
                            // Aceeași afacere pe mai multe firme: site-ul whitelabel vinde și evenimentele lor
                            Forms\Components\Select::make('settings.linked_organizer_ids')
                                ->label(__('Organizatori asociați pe site-ul whitelabel'))
                                ->multiple()
                                ->searchable()
                                ->options(function (?MarketplaceOrganizer $record) {
                                    $clientId = $record?->marketplace_client_id
                                        ?? Auth::guard('marketplace_admin')->user()?->marketplace_client_id;

                                    return MarketplaceOrganizer::where('marketplace_client_id', $clientId)
                                        ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                        ->orderBy('name')
                                        ->get(['id', 'name', 'company_name'])
                                        ->mapWithKeys(fn ($o) => [$o->id => '#' . $o->id . ' ' . $o->name . ($o->company_name && $o->company_name !== $o->name ? ' (' . $o->company_name . ')' : '')])
                                        ->all();
                                })
                                ->dehydrateStateUsing(fn ($state) => array_values(array_unique(array_filter(array_map('intval', (array) $state)))))
                                ->helperText(__('Opțional. Site-ul whitelabel al acestui organizator (cheia wlk_ și sincronizarea cu site-ul lui) va arăta și vinde și evenimentele organizatorilor aleși aici. Comenzile, decontul și facturile rămân pe organizatorul fiecărui eveniment. Site-ul le preia la următoarea sincronizare completă.'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) ($get('settings.widget_enabled') ?? false)),
                        ]),

                                ])), // end Tab 1 (Cont)

                            // ── TAB 2: Date legale ──
                            self::withoutAutofill(fn () => SC\Tabs\Tab::make(__('Date legale'))
                                ->key('date-legale')
                                ->icon('heroicon-o-building-office')
                                ->schema([

                    // Shown only for Persoana Fizica. Feeds document-generation
                    // variables (Impozit spectacole, Decont, PV, etc.) instead of
                    // the Company Information fields when person_type === 'pf'.
                    Section::make(__('Persoană fizică'))
                        ->icon('heroicon-o-user')
                        ->description(__('Date persoană fizică — folosite la generarea documentelor când tipul este Persoană Fizică.'))
                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('person_type') === 'pf')
                        ->schema([
                            Forms\Components\TextInput::make('individual_full_name')
                                ->label(__('Nume complet'))
                                ->maxLength(255)
                                ->columnSpanFull(),

                            Forms\Components\TextInput::make('individual_cnp')
                                ->label(__('CNP'))
                                ->maxLength(13)
                                ->helperText(__('13 cifre')),

                            Forms\Components\TextInput::make('individual_id_series_number')
                                ->label(__('Serie & nr buletin'))
                                ->maxLength(40)
                                ->placeholder(__('ex: AB 123456'))
                                ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                            Forms\Components\Textarea::make('individual_address')
                                ->label(__('Adresă'))
                                ->rows(2)
                                ->columnSpanFull(),

                            SC\Grid::make(3)
                                ->schema([
                                    Forms\Components\TextInput::make('individual_city')
                                        ->label(__('Oraș'))
                                        ->maxLength(100),

                                    Forms\Components\TextInput::make('individual_county')
                                        ->label(__('Județ'))
                                        ->maxLength(100),

                                    Forms\Components\TextInput::make('individual_country')
                                        ->label(__('Țară'))
                                        ->maxLength(100)
                                        ->default('România'),
                                ])
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Section::make(fn (\Filament\Schemas\Components\Utilities\Get $get): string => __('Firmă') . ($get('vat_payer') ? ' · ' . __('Plătitor TVA') : ''))
                        ->id('org-company')
                        ->icon('heroicon-o-building-office')
                        ->description(__('Legal entity details (for Persoana Juridica)'))
                        ->schema([
                            Forms\Components\TextInput::make('company_name')
                                ->maxLength(255),

                            Forms\Components\TextInput::make('company_tax_id')
                                ->label(__('CUI / Tax ID'))
                                ->maxLength(50),

                            Forms\Components\TextInput::make('company_registration')
                                ->label(__('Reg. Com. Number'))
                                ->maxLength(100),

                            Forms\Components\Toggle::make('vat_payer')
                                ->label(__('VAT Payer'))
                                ->live()
                                ->helperText(__('Is the company a VAT payer?')),

                            Forms\Components\Textarea::make('company_address')
                                ->label(__('Company Address'))
                                ->rows(2)
                                ->columnSpanFull(),

                            Forms\Components\TextInput::make('company_city')
                                ->label(__('City'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('company_county')
                                ->label(__('County'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('company_zip')
                                ->label(__('Postal Code'))
                                ->maxLength(20),

                            Forms\Components\TextInput::make('representative_first_name')
                                ->label(__('Representative First Name'))
                                ->maxLength(100)
                                ->helperText(__('Legal representative')),

                            Forms\Components\TextInput::make('representative_last_name')
                                ->label(__('Representative Last Name'))
                                ->maxLength(100),
                        ])
                        ->columns(2),

                    // Closed once every guarantor field is filled; open when something is missing
                    Section::make(__('Garant'))
                        ->icon('heroicon-o-identification')
                        ->description(__('Nume, CNP, domiciliu, act de identitate (tip, serie, număr, emis de, data).'))
                        ->collapsed(function (?MarketplaceOrganizer $record): bool {
                            if (! $record) {
                                return false;
                            }
                            foreach ([
                                'guarantor_first_name', 'guarantor_last_name', 'guarantor_cnp', 'guarantor_address',
                                'guarantor_city', 'guarantor_id_type', 'guarantor_id_series', 'guarantor_id_number',
                                'guarantor_id_issued_by', 'guarantor_id_issued_date',
                            ] as $field) {
                                if (blank($record->{$field})) {
                                    return false;
                                }
                            }

                            return true;
                        })
                        ->schema([
                            Forms\Components\TextInput::make('guarantor_first_name')
                                ->label(__('First Name'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('guarantor_last_name')
                                ->label(__('Last Name'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('guarantor_cnp')
                                ->label(__('CNP (Personal ID Number)'))
                                ->maxLength(13)
                                ->helperText(__('13 digit Romanian CNP')),

                            Forms\Components\TextInput::make('guarantor_address')
                                ->label(__('Home Address'))
                                ->maxLength(255),

                            Forms\Components\TextInput::make('guarantor_city')
                                ->label(__('City'))
                                ->maxLength(100),

                            Forms\Components\Select::make('guarantor_id_type')
                                ->label(__('ID Document Type'))
                                ->options([
                                    'ci' => __('Carte de Identitate (CI)'),
                                    'bi' => __('Buletin de Identitate (BI)'),
                                ])
                                ->native(false),

                            Forms\Components\TextInput::make('guarantor_id_series')
                                ->label(__('ID Series'))
                                ->maxLength(2)
                                ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                            Forms\Components\TextInput::make('guarantor_id_number')
                                ->label(__('ID Number'))
                                ->maxLength(7),

                            Forms\Components\TextInput::make('guarantor_id_issued_by')
                                ->label(__('Issued By'))
                                ->maxLength(100)
                                ->helperText(__('e.g., SPCLEP Sector 1')),

                            Forms\Components\DatePicker::make('guarantor_id_issued_date')
                                ->label(__('Issue Date'))
                                ->native(false),
                        ])
                        ->columns(2),

                    Section::make(__('Documente'))
                        ->icon('heroicon-o-document-arrow-up')
                        ->description(__('Identity and company documents for verification'))
                        ->schema([
                            Forms\Components\FileUpload::make('id_card_document')
                                ->label(__('CI / ID Card Copy'))
                                ->disk('public')
                                ->directory('organizer-documents')
                                ->acceptedFileTypes(['image/*', 'application/pdf'])
                                ->maxSize(5120)
                                ->helperText(__('Personal ID card for the guarantor/representative'))
                                ->downloadable()
                                ->openable(),

                            Forms\Components\FileUpload::make('cui_document')
                                ->label(__('CUI / Company Registration Copy'))
                                ->disk('public')
                                ->directory('organizer-documents')
                                ->acceptedFileTypes(['image/*', 'application/pdf'])
                                ->maxSize(5120)
                                ->helperText(__('Company registration certificate (CUI)'))
                                ->downloadable()
                                ->openable(),
                        ])
                        ->columns(2),

                    Section::make(function () {
                            $marketplaceAdmin = Auth::guard('marketplace_admin')->user();
                            $marketplaceName = $marketplaceAdmin?->marketplaceClient?->public_name
                                ?? $marketplaceAdmin?->marketplaceClient?->name
                                ?? 'Marketplace';
                            return 'Împuternicire ' . $marketplaceName;
                        })
                        ->icon('heroicon-o-shield-check')
                        ->description(__('Organizatorul împuternicește marketplace-ul prin intermediul unui reprezentant.'))
                        ->schema([
                            Forms\Components\Toggle::make('has_proxy_authorization')
                                ->label(__('Există împuternicire'))
                                ->default(false)
                                ->live()
                                ->columnSpanFull(),

                            Forms\Components\FileUpload::make('proxy_authorization_file')
                                ->label(__('Document de împuternicire'))
                                ->disk('public')
                                ->directory('organizer-documents/proxy-authorizations')
                                ->acceptedFileTypes(['image/*', 'application/pdf'])
                                ->maxSize(10240)
                                ->downloadable()
                                ->openable()
                                ->helperText(__('Drag & drop documentul de împuternicire (PDF sau imagine)'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('has_proxy_authorization'))
                                ->columnSpanFull(),

                            Forms\Components\Select::make('proxy_admin_id')
                                ->label(__('Împuternicit din partea marketplace'))
                                ->options(function () {
                                    $marketplaceAdmin = Auth::guard('marketplace_admin')->user();
                                    return \App\Models\MarketplaceAdmin::query()
                                        ->where('marketplace_client_id', $marketplaceAdmin?->marketplace_client_id)
                                        ->whereNotNull('proxy_full_name')
                                        ->where('proxy_full_name', '!=', '')
                                        ->orderBy('proxy_full_name')
                                        ->pluck('proxy_full_name', 'id')
                                        ->toArray();
                                })
                                ->searchable()
                                ->placeholder(__('Selectează împuternicitul'))
                                ->helperText(__('Doar admin-ii cu datele de împuternicit completate apar în listă'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('has_proxy_authorization'))
                                ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('has_proxy_authorization'))
                                ->columnSpanFull(),

                            Forms\Components\Toggle::make('marketplace_manages_documents')
                                ->label(function () {
                                    $marketplaceAdmin = Auth::guard('marketplace_admin')->user();
                                    $marketplaceName = $marketplaceAdmin?->marketplaceClient?->public_name
                                        ?? $marketplaceAdmin?->marketplaceClient?->name
                                        ?? 'Marketplace';
                                    return $marketplaceName . ' gestionează documente';
                                })
                                ->helperText(__('Activ: cererea de vizare, impozitul și PV-ul de distrugere le pregătim și le depunem noi. Inactiv: rămân în grija organizatorului.'))
                                ->default(false)
                                ->live()
                                ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Get $get, \Filament\Schemas\Components\Utilities\Set $set) {
                                    // La prima activare pornește cu excepțiile implicite.
                                    // Select-ul multiplu pornește cu [] (nu null), deci verific golul.
                                    if ($state && empty($get('document_filing_exceptions'))) {
                                        $set('document_filing_exceptions', self::defaultFilingExceptions());
                                    }
                                })
                                ->columnSpanFull(),

                            Forms\Components\Select::make('document_filing_exceptions')
                                ->label(__('Excepții de depunere'))
                                ->multiple()
                                ->searchable()
                                ->preload()
                                ->options(function () {
                                    $clientId = Auth::guard('marketplace_admin')->user()?->marketplace_client_id;

                                    return \App\Models\MarketplaceTaxRegistry::where('marketplace_client_id', $clientId)
                                        ->orderBy('name')
                                        ->get(['id', 'name', 'subname'])
                                        ->mapWithKeys(fn ($r) => [$r->id => trim($r->name . ($r->subname ? ' · ' . $r->subname : ''))])
                                        ->all();
                                })
                                ->default(fn () => self::defaultFilingExceptions())
                                // Organizator cu bifa activă dar fără excepții salvate vreodată
                                // (null în DB): pornește cu cele implicite.
                                ->afterStateHydrated(function ($component, $state, ?MarketplaceOrganizer $record) {
                                    if ($record && $record->marketplace_manages_documents
                                        && $record->getRawOriginal('document_filing_exceptions') === null
                                        && empty($state)) {
                                        $component->state(self::defaultFilingExceptions());
                                    }
                                })
                                ->helperText(__('Direcțiile fiscale unde nu putem depune în numele organizatorului. Pentru evenimentele de acolo documentele le putem genera, dar depunerea o face organizatorul.'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('marketplace_manages_documents'))
                                ->columnSpanFull(),
                        ]),

                                ])), // end Tab 2 (Date legale)

                            // ── TAB 3: Financiar ──
                            self::withoutAutofill(fn () => SC\Tabs\Tab::make(__('Financiar'))
                                ->key('financiar')
                                ->icon('heroicon-o-banknotes')
                                ->schema([

                    // One list: collapsed items show bank + masked IBAN + "Principal"; opening an item edits it
                    Section::make(__('Conturi bancare'))
                        ->icon('heroicon-o-credit-card')
                        ->description(__('Manage organizer bank accounts for payouts. The primary account will be used for payments.'))
                        ->schema([
                            Forms\Components\Repeater::make('bankAccounts')
                                ->relationship('bankAccounts')
                                ->schema([
                                    Forms\Components\TextInput::make('bank_name')
                                        ->label(__('Bank Name'))
                                        ->required()
                                        ->maxLength(100)
                                        ->placeholder(__('e.g., ING Bank, BRD, BCR')),
                                    Forms\Components\TextInput::make('iban')
                                        ->label(__('IBAN'))
                                        ->required()
                                        ->maxLength(34)
                                        ->placeholder(__('RO49AAAA1B31007593840000'))
                                        ->dehydrateStateUsing(fn ($state) => strtoupper(preg_replace('/\s+/', '', $state ?? '')))
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, \Filament\Schemas\Components\Utilities\Set $set, $component) => $set($component->getStatePath(false), strtoupper(preg_replace('/\s+/', '', $state ?? ''))))
                                        ->regex('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/')
                                        ->validationMessages([
                                            'regex' => 'Invalid IBAN format. Must start with 2 letters, 2 digits, then alphanumeric characters.',
                                        ]),
                                    Forms\Components\TextInput::make('account_holder')
                                        ->label(__('Account Holder'))
                                        ->required()
                                        ->maxLength(255)
                                        ->placeholder(__('Account holder name')),
                                    Forms\Components\Toggle::make('is_primary')
                                        ->label(__('Primary Account'))
                                        ->helperText(__('This account will be used for payouts')),
                                ])
                                ->columns(4)
                                ->addActionLabel(__('Adaugă cont'))
                                ->reorderable(false)
                                ->defaultItems(0)
                                ->minItems(0)
                                ->maxItems(5)
                                ->collapsible()
                                ->collapsed()
                                ->itemLabel(fn (array $state): HtmlString => self::bankAccountItemLabel($state))
                                ->extraAttributes(['class' => 'bank-accounts-repeater']),
                        ]),

                    Section::make(function (?MarketplaceOrganizer $record): string {
                            $pill = $record ? self::contractPill($record) : null;

                            return __('Contract') . ($pill ? ' · ' . $pill[2] : '');
                        })
                        ->id('org-contract')
                        ->icon('heroicon-o-document-check')
                        ->description(__('Contract number/series and date. Auto-filled when a contract is generated, but can be overridden by admin.'))
                        ->schema([
                            Forms\Components\TextInput::make('contract_number_series')
                                ->label(__('Contract Number & Series'))
                                ->maxLength(50)
                                ->placeholder(__('e.g., AMB/1322'))
                                ->helperText(__('Auto-filled on contract generation. Format: PREFIX/NUMBER')),

                            Forms\Components\DatePicker::make('contract_date')
                                ->label(__('Contract Date'))
                                ->native(false)
                                ->minDate('2000-01-01')
                                ->helperText(__('Auto-filled on contract generation date')),

                            Forms\Components\TextInput::make('invoice_due_days')
                                ->label(__('Zile scadență facturi'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(365)
                                ->suffix('zile')
                                ->placeholder(__('Default din setări'))
                                ->helperText(__('Suprascrie setarea globală de zile scadență. Lasă gol pentru a folosi valoarea din Setări.')),

                            // Download for the system-generated contract (organizer_documents).
                            Forms\Components\Placeholder::make('generated_contract_download')
                                ->label(__('Contract generat de sistem'))
                                ->columnSpanFull()
                                ->visible(fn ($record) => $record && \App\Models\OrganizerDocument::where('marketplace_organizer_id', $record->id)
                                    ->where('document_type', 'organizer_contract')
                                    ->exists())
                                ->content(function ($record) {
                                    $doc = self::latestContractDocument($record->id);
                                    if (! $doc) {
                                        return null;
                                    }
                                    $url = $doc->download_url;
                                    $signed = ! empty($doc->document_data['signed'] ?? null);
                                    $signedLabel = ! empty($doc->document_data['signed_offline'] ?? null) ? 'semnat offline' : 'semnat electronic';
                                    $badge = $signed
                                        ? '<span class="ep-org-note ep-org-note--ok">' . $signedLabel . '</span>'
                                        : '<span class="ep-org-note ep-org-note--warn">nesemnat</span>';

                                    return new \Illuminate\Support\HtmlString(
                                        '<a href="' . e($url) . '" target="_blank" class="ep-org-btn">'
                                        . '<svg style="width:16px;height:16px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>'
                                        . 'Descarcă contract</a>' . $badge
                                    );
                                }),

                            SC\Actions::make([
                                self::markContractSignedOfflineAction(),
                            ])->columnSpanFull(),

                            // Manual upload for organizers the system never generated a
                            // contract for. Filament's FileUpload gives native download +
                            // delete on the uploaded file.
                            Forms\Components\FileUpload::make('contract_document')
                                ->label(__('Încarcă contract (manual)'))
                                ->helperText(__('Pentru organizatorii cărora sistemul nu le-a generat un contract. După încărcare poate fi descărcat sau șters.'))
                                ->columnSpanFull()
                                ->disk('public')
                                ->directory('organizer-contracts')
                                ->acceptedFileTypes(['application/pdf'])
                                ->maxSize(10240)
                                ->downloadable()
                                ->openable()
                                ->deletable()
                                ->visible(fn ($record) => ! $record || ! \App\Models\OrganizerDocument::where('marketplace_organizer_id', $record->id)
                                    ->where('document_type', 'organizer_contract')
                                    ->exists()),
                        ])
                        ->columns(3),

                    // ── A doua societate emitentă (cazul Lacul Sf. Ana) ──
                    Section::make(fn (\Filament\Schemas\Components\Utilities\Get $get): string => __('A doua societate emitentă') . ' · ' . ($get('has_secondary_issuer') ? __('pornit') : __('oprit')))
                        ->id('org-secondary-issuer')
                        ->icon('heroicon-o-building-office-2')
                        ->description(__('Activează dacă organizatorul are 2 societăți distincte care emit facturi (ex: bilete acces pe SC1, servicii conexe pe SC2). În formularul tipurilor de bilete poți alege pentru fiecare bilet ce societate emite factura.'))
                        ->schema([
                            Forms\Components\Toggle::make('has_secondary_issuer')
                                ->label(__('Activează a doua societate'))
                                ->helperText(__('Lasă dezactivat dacă organizatorul are o singură societate.'))
                                ->live()
                                ->columnSpanFull(),

                            SC\Group::make([
                                Forms\Components\TextInput::make('secondary_company_name')
                                    ->label(__('Denumire societate'))
                                    ->maxLength(255)
                                    ->placeholder(__('ex: SC Servicii Sf. Ana SRL'))
                                    ->columnSpan(2),
                                Forms\Components\TextInput::make('secondary_company_tax_id')
                                    ->label(__('CUI / CIF'))
                                    ->maxLength(32)
                                    ->placeholder(__('RO12345678')),
                                Forms\Components\TextInput::make('secondary_company_registration')
                                    ->label(__('Nr. Reg. Comerț'))
                                    ->maxLength(32)
                                    ->placeholder(__('J40/1234/2020')),
                                Forms\Components\Textarea::make('secondary_company_address')
                                    ->label(__('Adresă sediu'))
                                    ->rows(2)
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('secondary_company_city')
                                    ->label(__('Oraș'))
                                    ->maxLength(100),
                                Forms\Components\TextInput::make('secondary_company_county')
                                    ->label(__('Județ'))
                                    ->maxLength(100),
                                Forms\Components\TextInput::make('secondary_company_zip')
                                    ->label(__('Cod poștal'))
                                    ->maxLength(20),
                                Forms\Components\TextInput::make('secondary_bank_name')
                                    ->label(__('Bancă'))
                                    ->maxLength(255)
                                    ->columnSpan(1),
                                Forms\Components\TextInput::make('secondary_iban')
                                    ->label(__('IBAN'))
                                    ->maxLength(34)
                                    ->placeholder(__('RO49...'))
                                    ->dehydrateStateUsing(fn ($state) => $state ? strtoupper(preg_replace('/\s+/', '', $state)) : null)
                                    ->columnSpan(2),
                            ])
                                ->columns(3)
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('has_secondary_issuer'))
                                ->columnSpanFull(),

                            // Numerotare facturi separată
                            SC\Group::make([
                                Forms\Components\TextInput::make('primary_invoice_series')
                                    ->label(__('Serie facturi — societate principală'))
                                    ->maxLength(16)
                                    ->placeholder(__('ex: LSA-A')),
                                Forms\Components\TextInput::make('primary_last_invoice_number')
                                    ->label(__('Ultim nr. factură principală'))
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->helperText(__('Atenție: modifică doar la migrarea unei numerotări existente.')),
                                Forms\Components\TextInput::make('secondary_invoice_series')
                                    ->label(__('Serie facturi — societate secundară'))
                                    ->maxLength(16)
                                    ->placeholder(__('ex: LSA-S')),
                                Forms\Components\TextInput::make('secondary_last_invoice_number')
                                    ->label(__('Ultim nr. factură secundară'))
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0),
                                Forms\Components\Toggle::make('secondary_vat_payer')
                                    ->label(__('Plătitoare de TVA — societate secundară'))
                                    ->helperText(__('Bifează dacă a doua societate emitentă este plătitoare de TVA (decontul/factura ei va include TVA).'))
                                    ->live()
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('secondary_vat_rate')
                                    ->label(__('Cotă TVA secundară (%)'))
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->default(19)
                                    ->suffix('%')
                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('secondary_vat_payer')),
                                Forms\Components\TextInput::make('secondary_contract_number_series')
                                    ->label(__('Nr./serie contract — societate secundară'))
                                    ->maxLength(64)
                                    ->placeholder(__('ex: CSA-123')),
                                Forms\Components\DatePicker::make('secondary_contract_date')
                                    ->label(__('Dată contract — societate secundară'))
                                    ->native(false)
                                    ->displayFormat('d.m.Y'),
                            ])
                                ->columns(2)
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => (bool) $get('has_secondary_issuer'))
                                ->columnSpanFull(),
                        ])
                        ->columns(1),

                                ])), // end Tab 3 (Financiar)

                            // ── TAB 4: Bilete & Termeni ──
                            SC\Tabs\Tab::make(__('Bilete și termeni'))
                                ->key('bilete-termeni')
                                ->icon('heroicon-o-ticket')
                                ->schema([

                    // The editor is the first card of the tab; the other cards are siblings, not nested in it
                    Section::make(__('Termeni și condiții bilete'))
                        ->icon('heroicon-o-document-text')
                        ->description(__('Acești termeni vor fi preluați automat în câmpul "Termeni bilete" când creați un eveniment nou pentru acest organizator'))
                        ->schema([
                            Forms\Components\RichEditor::make('ticket_terms')
                                ->label(__('Termeni și condiții standard'))
                                ->helperText(__('Textul de aici va fi copiat automat în secțiunea Ticket Terms la crearea unui eveniment'))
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

                            Section::make(__('Acces la funcții'))
                                ->icon('heroicon-o-cog-6-tooth')
                                ->schema([
                                    Forms\Components\Toggle::make('gamification_enabled')
                                        ->label(__('Gamification Enabled'))
                                        ->helperText(__('Allow this organizer to use customer points for discounts on their events')),

                                    Forms\Components\Toggle::make('invitations_enabled')
                                        ->label(__('Invitations Enabled'))
                                        ->default(true)
                                        ->helperText(__('Allow this organizer to create and manage event invitations')),

                                    Forms\Components\Toggle::make('allow_live_edits')
                                        ->label(__('Permite modificări live'))
                                        ->default(false)
                                        ->helperText(__('Când e bifat, organizatorul poate modifica evenimentele deja publicate (live) direct din contul lui, iar modificările se publică imediat — fără să mai treacă prin aprobare.')),
                                ])
                                ->columns(3),

                            Section::make(__('Servicii extra'))
                                ->icon('heroicon-o-puzzle-piece')
                                ->description(__('Activare/dezactivare servicii extra și model de pricing per organizator'))
                                ->schema([
                                    Forms\Components\Toggle::make('service_settings.featuring_enabled')
                                        ->label(__('Promovare Eveniment'))
                                        ->default(true)
                                        ->afterStateHydrated(fn ($component, $state) => $component->state($state ?? true))
                                        ->helperText(__('Permite organizatorului să promoveze evenimente pe platformă')),

                                    Forms\Components\Toggle::make('service_settings.email_enabled')
                                        ->label(__('Email Marketing'))
                                        ->default(true)
                                        ->afterStateHydrated(fn ($component, $state) => $component->state($state ?? true))
                                        ->helperText(__('Permite organizatorului să trimită campanii email')),

                                    Forms\Components\Toggle::make('service_settings.tracking_enabled')
                                        ->label(__('Ad Tracking'))
                                        ->default(true)
                                        ->afterStateHydrated(fn ($component, $state) => $component->state($state ?? true))
                                        ->live()
                                        ->helperText(__('Permite organizatorului să folosească tracking pentru campanii')),

                                    Forms\Components\Select::make('service_settings.tracking_pricing_model')
                                        ->label(__('Model pricing Tracking'))
                                        ->options([
                                            'monthly' => __('Lunar'),
                                            'biannual' => __('Bianual (6 luni)'),
                                            'annual' => __('Anual (12 luni)'),
                                            'one_time' => __('One-time (plată unică)'),
                                        ])
                                        ->default('monthly')
                                        ->afterStateHydrated(fn ($component, $state) => $component->state($state ?? 'monthly'))
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('service_settings.tracking_enabled'))
                                        ->helperText(__('Modelul de pricing aplicat acestui organizator pentru serviciul de tracking')),

                                    Forms\Components\Toggle::make('service_settings.campaign_enabled')
                                        ->label(__('Creare Campanii'))
                                        ->default(true)
                                        ->afterStateHydrated(fn ($component, $state) => $component->state($state ?? true))
                                        ->helperText(__('Permite organizatorului să comande servicii de creare campanii')),

                                    Forms\Components\Toggle::make('service_settings.mobile_card_nfc_enabled')
                                        ->label(__('Card prin NFC (mobile POS)'))
                                        ->default(false)
                                        ->afterStateHydrated(fn ($component, $state) => $component->state((bool) $state))
                                        ->helperText(__('Adaugă în aplicația mobilă un buton "Card prin NFC" (plată Stripe Tap). Lasă oprit dacă organizatorul nu are NFC configurat — flow-ul normal Card POS (cu confirmare manuală) rămâne disponibil oricum.')),
                                ])
                                ->columns(3),

                            Section::make(__('Pixeli organizator'))
                                ->icon('heroicon-o-chart-bar')
                                ->description(__('Coduri de tracking proprii ale organizatorului. Sunt injectate suplimentar față de pixelii marketplace pe paginile evenimentelor sale, cart, checkout și thank-you.'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('service_settings.tracking_enabled'))
                                ->schema([
                                    SC\Grid::make(2)->schema([
                                        Forms\Components\Toggle::make('tracking_integrations.ga4_enabled')
                                            ->label(__('Google Analytics 4'))
                                            ->live(),
                                        Forms\Components\TextInput::make('tracking_integrations.ga4_id')
                                            ->label(__('GA4 Measurement ID'))
                                            ->placeholder(__('G-XXXXXXXXXX'))
                                            ->maxLength(20)
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.ga4_enabled')),
                                    ]),
                                    SC\Grid::make(2)->schema([
                                        Forms\Components\Toggle::make('tracking_integrations.gtm_enabled')
                                            ->label(__('Google Tag Manager'))
                                            ->live(),
                                        Forms\Components\TextInput::make('tracking_integrations.gtm_id')
                                            ->label(__('GTM Container ID'))
                                            ->placeholder(__('GTM-XXXXXX'))
                                            ->maxLength(15)
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.gtm_enabled')),
                                    ]),
                                    SC\Grid::make(2)->schema([
                                        Forms\Components\Toggle::make('tracking_integrations.meta_enabled')
                                            ->label(__('Meta (Facebook) Pixel'))
                                            ->live(),
                                        Forms\Components\TextInput::make('tracking_integrations.meta_id')
                                            ->label(__('Meta Pixel ID'))
                                            ->placeholder('1234567890123456')
                                            ->maxLength(20)
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.meta_enabled')),
                                    ]),
                                    SC\Grid::make(2)->schema([
                                        Forms\Components\Toggle::make('tracking_integrations.tiktok_enabled')
                                            ->label(__('TikTok Pixel'))
                                            ->live(),
                                        Forms\Components\TextInput::make('tracking_integrations.tiktok_id')
                                            ->label(__('TikTok Pixel ID'))
                                            ->placeholder(__('CXXXXXXXXXXXXXXXXX'))
                                            ->maxLength(25)
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.tiktok_enabled')),
                                    ]),
                                    SC\Grid::make(2)->schema([
                                        Forms\Components\Toggle::make('tracking_integrations.google_ads_enabled')
                                            ->label(__('Google Ads'))
                                            ->live(),
                                        Forms\Components\TextInput::make('tracking_integrations.google_ads_id')
                                            ->label(__('Google Ads Conversion ID'))
                                            ->placeholder(__('AW-XXXXXXXXX'))
                                            ->maxLength(25)
                                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.google_ads_enabled')),
                                    ]),
                                ]),

                            // Server-side Conversion APIs (GA4 MP + TikTok EAPI) —
                            // optional per-organizer credentials. When set, the
                            // marketplace tracking bridge forwards events to
                            // Google Analytics and TikTok directly from Laravel,
                            // bypassing adblockers / iOS ATT / cookie deletion.
                            // Meta CAPI has its own dedicated section below with
                            // its own connection table (facebook_capi_connections).
                            Section::make(__('Conversions API GA4 + TikTok (Server-Side, opțional)'))
                                ->icon('heroicon-o-bolt')
                                ->description(__('Trimite evenimente către GA4 Measurement Protocol și TikTok Events API server-side, pe lângă pixelul din browser. Recomandat pentru capturarea evenimentelor blocate de adblockers. Credentialele se salvează criptate în DB. Când sunt goale aici, fallback-ul folosește credentialele setate la nivel de marketplace (Setări → Personalization → Tracking & Pixels).'))
                                ->collapsible()
                                ->collapsed()
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('service_settings.tracking_enabled'))
                                ->schema([
                                    Forms\Components\TextInput::make('tracking_integrations.ga4_api_secret')
                                        ->label(__('GA4 Measurement Protocol API Secret'))
                                        ->password()
                                        ->revealable()
                                        ->autocomplete('new-password')
                                        ->placeholder('••••••••')
                                        ->helperText(__('GA4 Admin → Data Streams → your web stream → Measurement Protocol API secrets. Lasă gol pentru a păstra valoarea existentă. Necesar doar dacă vrei GA4 server-side pentru acest organizator; altfel se folosește tokenul marketplace-ului (dacă e setat).'))
                                        ->dehydrated(fn ($state) => filled($state))
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.ga4_enabled')),

                                    Forms\Components\TextInput::make('tracking_integrations.tiktok_access_token')
                                        ->label(__('TikTok Events API Access Token'))
                                        ->password()
                                        ->revealable()
                                        ->autocomplete('new-password')
                                        ->placeholder('••••••••')
                                        ->helperText(__('Events Manager → Settings → Events API → Generate access token. Lasă gol pentru a păstra valoarea existentă. Necesar doar dacă vrei TikTok server-side pentru acest organizator; altfel se folosește tokenul marketplace-ului (dacă e setat).'))
                                        ->dehydrated(fn ($state) => filled($state))
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('tracking_integrations.tiktok_enabled')),
                                ]),

                            Section::make(__('Facebook Conversions API (Server-Side)'))
                                ->icon('heroicon-o-bolt')
                                ->description(__('Tracking server-side direct către Meta Graph API. Trece de adblockere și restricțiile iOS 14.5+ ATT pentru capturarea aproape 100% a conversiilor. Funcționează independent de Meta Pixel browser-side. Pentru deduplicare optimă, folosește același Pixel ID ca la Meta Pixel.'))
                                ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null && self::isFacebookCapiMicroserviceActive($record->marketplace_client_id))
                                ->schema([
                                    Forms\Components\Toggle::make('facebook_capi.enabled')
                                        ->label(__('Activează Facebook CAPI'))
                                        ->helperText(__('Trimite evenimentele de conversie server-side la Meta'))
                                        ->live(),

                                    SC\Grid::make(2)
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled'))
                                        ->schema([
                                            Forms\Components\TextInput::make('facebook_capi.pixel_id')
                                                ->label(__('Meta Pixel ID'))
                                                ->placeholder('1234567890123456')
                                                ->maxLength(50)
                                                ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled'))
                                                ->helperText(__('ID-ul Pixel-ului Meta. De obicei același cu cel din Meta Pixel browser de mai sus.')),

                                            Forms\Components\TextInput::make('facebook_capi.test_event_code')
                                                ->label(__('Test Event Code (opțional)'))
                                                ->placeholder(__('TEST12345'))
                                                ->maxLength(50)
                                                ->helperText(__('Pentru testare în Events Manager → Test Events. Lasă gol în producție.')),
                                        ]),

                                    Forms\Components\TextInput::make('facebook_capi.access_token')
                                        ->label(__('System User Access Token'))
                                        ->password()
                                        ->revealable()
                                        ->maxLength(500)
                                        ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled'))
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled'))
                                        ->helperText(new HtmlString('Token-ul se generează din <a href="https://business.facebook.com/settings/system-users" target="_blank" class="text-primary-600 underline">Meta Business Suite → System Users</a> cu permisiunea <code>ads_management</code>. Tokenul e criptat în baza de date.')),

                                    Forms\Components\TextInput::make('facebook_capi.ad_account_id')
                                        ->label(__('Ad Account ID (opțional, doar pentru Custom Audiences)'))
                                        ->placeholder('123456789012345')
                                        ->maxLength(50)
                                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled'))
                                        ->helperText(__('ID-ul contului de Ads (fără prefix `act_`). Necesar doar dacă vrei sincronizare Custom Audiences. Token-ul trebuie să aibă acces la acest cont.')),

                                    \Filament\Schemas\Components\Actions::make([
                                        \Filament\Actions\Action::make('test_facebook_capi_connection')
                                            ->label(__('Test conexiune cu Meta'))
                                            ->icon('heroicon-o-paper-airplane')
                                            ->color('info')
                                            ->action(function (\Filament\Schemas\Components\Utilities\Get $get): void {
                                                $pixelId = trim((string) $get('facebook_capi.pixel_id'));
                                                $accessToken = trim((string) $get('facebook_capi.access_token'));
                                                $testEventCode = trim((string) $get('facebook_capi.test_event_code'));

                                                if ($pixelId === '' || $accessToken === '') {
                                                    Notification::make()
                                                        ->title(__('Date lipsă'))
                                                        ->body(__('Completează Pixel ID și Access Token înainte de test.'))
                                                        ->warning()
                                                        ->send();
                                                    return;
                                                }

                                                $service = app(\App\Services\Integrations\FacebookCapi\FacebookCapiService::class);
                                                $result = $service->testCredentials($pixelId, $accessToken, $testEventCode ?: null);

                                                if ($result['success']) {
                                                    Notification::make()
                                                        ->title(__('Conexiune reușită'))
                                                        ->body($result['message'])
                                                        ->success()
                                                        ->duration(8000)
                                                        ->send();
                                                } else {
                                                    Notification::make()
                                                        ->title(__('Conexiune eșuată'))
                                                        ->body($result['message'])
                                                        ->danger()
                                                        ->duration(10000)
                                                        ->send();
                                                }
                                            }),
                                    ])
                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('facebook_capi.enabled')),
                                ]),

                            Section::make(__('Custom Audiences sync (Meta)'))
                                ->icon('heroicon-o-user-group')
                                ->description(__('Sincronizează automat segmente predefinite de customers în contul de Ads Meta — pentru retargeting, lookalike și suppression. Necesită CAPI activ + Ad Account ID completat. Sync zilnic la 04:15.'))
                                ->visible(fn (?MarketplaceOrganizer $record): bool =>
                                    $record !== null
                                    && self::isFacebookCapiMicroserviceActive($record->marketplace_client_id)
                                )
                                ->schema([
                                    Forms\Components\CheckboxList::make('audience_subscriptions')
                                        ->label(__('Segmente active'))
                                        ->options(fn () => \App\Models\CustomerAudienceSegment::where('is_active', true)
                                            ->orderBy('sort_order')
                                            ->pluck('name', 'id')
                                            ->toArray())
                                        ->descriptions(fn () => \App\Models\CustomerAudienceSegment::where('is_active', true)
                                            ->orderBy('sort_order')
                                            ->pluck('description', 'id')
                                            ->toArray())
                                        ->columns(1),

                                    Forms\Components\Placeholder::make('audience_sync_status')
                                        ->label(__('Stare ultimă sincronizare'))
                                        ->visible(fn (?MarketplaceOrganizer $record) => $record !== null)
                                        ->content(function (?MarketplaceOrganizer $record) {
                                            if (!$record) return '—';
                                            $rows = \App\Models\MarketplaceOrganizerAudienceSubscription::where('marketplace_organizer_id', $record->id)
                                                ->with('segment')
                                                ->orderBy('id')
                                                ->get();
                                            if ($rows->isEmpty()) return new HtmlString('<span class="text-gray-500">Nicio sincronizare încă.</span>');
                                            $items = $rows->map(function ($r) {
                                                $when = $r->last_synced_at?->diffForHumans() ?? 'niciodată';
                                                $status = $r->last_sync_status ?? '—';
                                                $color = match ($status) {
                                                    'ok' => 'text-green-600',
                                                    'empty' => 'text-yellow-600',
                                                    'failed' => 'text-red-600',
                                                    default => 'text-gray-500',
                                                };
                                                $name = e($r->segment->name ?? '?');
                                                $member = (int) $r->member_count;
                                                $error = $r->last_sync_error ? ' — ' . e(mb_substr($r->last_sync_error, 0, 200)) : '';
                                                return "<li><strong>{$name}</strong> · <span class=\"{$color}\">{$status}</span> · {$member} membri · {$when}{$error}</li>";
                                            })->implode('');
                                            return new HtmlString('<ul class="list-disc list-inside text-sm space-y-1">' . $items . '</ul>');
                                        }),

                                    \Filament\Schemas\Components\Actions::make([
                                        \Filament\Actions\Action::make('audience_sync_now')
                                            ->label(__('Sincronizează acum'))
                                            ->icon('heroicon-o-arrow-path')
                                            ->color('info')
                                            ->visible(fn (?MarketplaceOrganizer $record) => $record !== null)
                                            ->action(function (?MarketplaceOrganizer $record): void {
                                                if (!$record) return;
                                                $subs = \App\Models\MarketplaceOrganizerAudienceSubscription::where('marketplace_organizer_id', $record->id)
                                                    ->where('is_active', true)
                                                    ->get();
                                                if ($subs->isEmpty()) {
                                                    Notification::make()
                                                        ->title(__('Niciun segment activ'))
                                                        ->body(__('Bifează cel puțin un segment și salvează înainte de sync.'))
                                                        ->warning()
                                                        ->send();
                                                    return;
                                                }
                                                foreach ($subs as $sub) {
                                                    \App\Jobs\SyncMetaCustomAudienceJob::dispatch($sub->id);
                                                }
                                                Notification::make()
                                                    ->title(__('Sync pornit'))
                                                    ->body('Au fost dispatch-uite ' . $subs->count() . ' job-uri. Status-ul apare aici după ce queue worker-ul le procesează (1-5 min).')
                                                    ->success()
                                                    ->send();
                                            }),
                                    ]),
                                ]),

                                ]), // end Tab 4 (Bilete și termeni)

                            // ── TAB 5: Stats ──
                            SC\Tabs\Tab::make(__('Statistici'))
                                ->key('stats')
                                ->icon('heroicon-o-chart-bar')
                                ->schema([

                                    // The financial tiles live in the KPI strip above the tabs; the event
                                    // counters are the header line of the events card.
                                    Section::make(__('Evenimente'))
                                        ->icon('heroicon-o-list-bullet')
                                        ->description(fn (?MarketplaceOrganizer $record): ?string => $record ? self::eventCountsLine($record) : null)
                                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null)
                                        ->extraAttributes(['class' => 'ep-events-list-section'])
                                        ->schema([
                                            Forms\Components\Placeholder::make('events_list')
                                                ->hiddenLabel()
                                                ->extraAttributes(['class' => 'ep-events-list-placeholder'])
                                                ->content(fn (?MarketplaceOrganizer $record) => self::renderEventsList($record)),
                                        ]),

                                    // Activities Stats — only when the marketplace has the
                                    // activities-module microservice active. Mirror of the
                                    // Events Stats block above but counts from `activities`
                                    // + revenue from `activity_bookings` (paid/confirmed/
                                    // checked_in only).
                                    Section::make(__('Activities Stats'))
                                        ->icon('heroicon-o-rocket-launch')
                                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null && self::marketplaceHasMicroservice('activities-module'))
                                        ->schema([
                                            Forms\Components\Placeholder::make('activities_stats')
                                                ->hiddenLabel()
                                                ->content(fn (?MarketplaceOrganizer $record) => self::renderActivitiesStats($record)),
                                        ]),

                                    Section::make(__('Listă activități'))
                                        ->icon('heroicon-o-list-bullet')
                                        ->description(__('Toate activitățile organizatorului cu rezervări și venituri.'))
                                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null && self::marketplaceHasMicroservice('activities-module'))
                                        ->schema([
                                            Forms\Components\Placeholder::make('activities_list')
                                                ->hiddenLabel()
                                                ->content(fn (?MarketplaceOrganizer $record) => self::renderActivitiesList($record)),
                                        ]),

                                ]), // end Tab 5 (Stats)

                            // ── TAB 6: Mesaje ──
                            SC\Tabs\Tab::make(__('Mesaje'))
                                ->key('mesaje')
                                ->icon('heroicon-o-envelope')
                                ->badge(fn (?MarketplaceOrganizer $record) => $record?->contactMessages()->where('status', 'unread')->count() ?: null)
                                ->badgeColor('danger')
                                ->schema([
                                    Forms\Components\Placeholder::make('contact_messages_list')
                                        ->hiddenLabel()
                                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null)
                                        ->content(fn (?MarketplaceOrganizer $record) => self::renderMessagesList($record)),
                                ]), // end Tab 6 (Mesaje)

                            // ── TAB 7: Echipa ──
                            SC\Tabs\Tab::make(__('Echipa'))
                                ->key('echipa')
                                ->icon('heroicon-o-users')
                                ->badge(fn (?MarketplaceOrganizer $record) => $record?->teamMembers()->count() ?: null)
                                ->badgeColor('gray')
                                ->schema([
                                    Forms\Components\Placeholder::make('team_members_list')
                                        ->hiddenLabel()
                                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null)
                                        ->content(fn (?MarketplaceOrganizer $record) => self::renderTeamList($record)),
                                ]), // end Tab 7 (Echipa)

                        ]), // end Tabs
                ]),
                SC\Group::make()->columnSpan(1)->schema([
                    Section::make(__('Stare și comision'))
                        ->icon('heroicon-o-check-circle')
                        ->compact()
                        ->schema([
                            Forms\Components\Select::make('status')
                                ->options([
                                    'pending' => __('Pending'),
                                    'active' => __('Active'),
                                    'suspended' => __('Suspended'),
                                ])
                                ->required()
                                ->default('pending'),

                            Forms\Components\TextInput::make('commission_rate')
                                ->label(__('Commission Rate (%)'))
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(50)
                                ->step(0.5)
                                ->suffix('%')
                                ->helperText(__('Leave empty to use marketplace default')),

                            Forms\Components\TextInput::make('fixed_commission_default')
                                ->label(__('Fixed Commission (RON)'))
                                ->numeric()
                                ->minValue(0)
                                ->step(0.5)
                                ->suffix('RON')
                                ->helperText(__('Fixed amount per ticket. Leave empty to use only percentage rate.')),

                            // Activities module: the currency the operator sells in. Hidden until the migration
                            // that adds the column has run, so the form never tries to save a missing column.
                            Forms\Components\Select::make('currency')
                                ->label(__('Selling currency'))
                                ->options(\App\Services\Activities\ActivityCurrency::CHOICES)
                                ->placeholder(__('Marketplace currency'))
                                ->native(false)
                                ->visible(fn () => \App\Services\Activities\ActivityCurrency::ready())
                                ->helperText(__('All of this operator\'s prices are in this currency. Changing it does not convert the amounts: the prices must be entered again.')),

                            Forms\Components\Select::make('default_commission_mode')
                                ->label(__('Default Commission Mode'))
                                ->options([
                                    'included' => __('Included in price'),
                                    'added_on_top' => __('Added on top of price'),
                                ])
                                ->placeholder(__('Use marketplace default'))
                                ->helperText(__('Applied automatically when creating events for this organizer')),

                            // Opt-in explicit pentru semantica "floor" a comisionului fix.
                            // Cand bifat: comisionul per bilet = max(rate% * pret, fixed).
                            // Cand debifat (default): comisionul e strict pur procentual
                            // (fixed_commission_default e ignorat in customer/admin/raport,
                            // dar POS on_top pastreaza invariantul istoric max()).
                            Forms\Components\Toggle::make('commission_use_floor')
                                ->label(__('Calculează cu floor (minim per bilet)'))
                                ->hintIcon('heroicon-m-information-circle', tooltip: 'Când e bifat: comisionul per bilet nu poate fi mai mic decât „Fixed Commission" de mai sus. Aplicat în: POS, customer checkout, pagina de vânzări din admin, raport organizator.')
                                ->default(true)
                                ->inline(false),

                            // Opt-in pentru biletul auto-provizionat "Test POS"
                            // (10 lei, meta.is_test) folosit la smoke-test-ul
                            // aplicatiei mobile POS. Default OFF: fara bifa,
                            // evenimentele acestui organizator NU primesc biletul
                            // Test POS (exclus din interfata publica, carduri si
                            // rapoarte prin meta.is_test). Vezi Event::ensureTestTicketType().
                            Forms\Components\Toggle::make('test_pos_enabled')
                                ->label(__('Bilete Test POS'))
                                ->hintIcon('heroicon-m-information-circle', tooltip: 'Când e bifat: fiecare eveniment (non-leisure) al acestui organizator primește automat un bilet „Test POS" de 10 lei pentru testarea aplicației mobile POS (vânzare + print + scanare). Când NU e bifat: biletul nu se mai creează, iar cele deja existente se pot șterge global cu „php artisan test-tickets:prune-disabled".')
                                ->default(true)
                                ->inline(false),

                            // Per-organizer override of marketplace.payment_fees.pass_to_customer.
                            // Visible only when the marketplace has the feature enabled (otherwise
                            // it's a config that goes nowhere). For ambilet/tics this section
                            // doesn't render until they opt in.
                            Forms\Components\Select::make('payment_fee_mode')
                                ->label(__('Taxă procesare card (Stripe / Netopia / RoPay)'))
                                ->options([
                                    'pass_to_customer'       => __('Transferă clientului (linie separată în checkout)'),
                                    'absorbed_by_commission' => __('Inclusă în comision (marketplace absoarbe taxa)'),
                                ])
                                ->placeholder(__('Moștenește din marketplace'))
                                ->helperText(__('Lasă gol pentru a moșteni setarea de la nivel de marketplace. Setează doar dacă vrei un deal special pentru acest organizator.'))
                                ->native(false)
                                ->visible(fn () => is_array(static::getMarketplaceClient()?->payment_fees ?? null)),

                            Forms\Components\DateTimePicker::make('verified_at')
                                ->timezone(\App\Support\MarketplaceTz::tz())
                                ->label(__('Verified At')),
                        ])
                        ->columns(1),

                    // Created / modified / id (doar pe Edit/View)
                    Section::make(__('Informații'))
                        ->icon('heroicon-o-information-circle')
                        ->compact()
                        ->visible(fn (?MarketplaceOrganizer $record): bool => $record !== null)
                        ->schema([
                            Forms\Components\Placeholder::make('meta_info')
                                ->hiddenLabel()
                                ->content(fn (?MarketplaceOrganizer $record) => self::renderMetaInfo($record)),
                        ]),
                ]),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('panelEvents'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Nume'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")))
                    ->sortable()
                    ->html()
                    ->formatStateUsing(function ($state, MarketplaceOrganizer $record) {
                        $initials = collect(preg_split('/\s+/u', trim((string) $record->name)))
                            ->filter(fn ($w) => mb_strlen($w) > 1)
                            ->take(2)
                            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                            ->implode('');
                        $logo = $record->logo_url ?? null;
                        $avatar = $logo
                            ? '<span class="ep-av ep-av--round"><img src="' . e($logo) . '" alt="" loading="lazy"></span>'
                            : '<span class="ep-av ep-av--round" aria-hidden="true">' . e($initials !== '' ? $initials : '·') . '</span>';

                        return '<div class="ep-venue">' . $avatar . '<div style="min-width:0"><div class="ep-venue-name">' . e($record->name) . '</div>'
                            . (filled($record->email) ? '<div class="ep-sub">' . e($record->email) . '</div>' : '')
                            . '</div></div>';
                    })
                    ->toggleable(),

                Tables\Columns\TextColumn::make('person_type')
                    ->label(__('Tip'))
                    ->badge()
                    // Short PF / PJ; the full name is in the tooltip.
                    ->state(fn (MarketplaceOrganizer $r): string => match ($r->person_type) {
                        'pf' => 'PF',
                        'pj' => 'PJ',
                        default => '—',
                    })
                    ->tooltip(fn (MarketplaceOrganizer $r): ?string => match ($r->person_type) {
                        'pf' => __('Persoană fizică'),
                        'pj' => __('Persoană juridică'),
                        default => null,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'PF' => 'info',
                        'PJ' => 'success',
                        default => 'gray',
                    })
                    ->toggleable(),

                // Status in Romanian (+ "verificat") with the contract state as a second pill.
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Stare'))
                    ->html()
                    ->state(function (MarketplaceOrganizer $record, $livewire): HtmlString {
                        [$label, $tone] = match ($record->status) {
                            'active' => [__('Activ'), 'ok'],
                            'pending' => [__('În așteptare'), 'warn'],
                            'suspended' => [__('Suspendat'), 'bad'],
                            default => [(string) $record->status, 'mute'],
                        };
                        if ($record->status === 'active' && $record->verified_at) {
                            $label .= ' | ' . __('verificat');
                        }
                        $html = '<span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e($label) . '</span>';

                        // Same 3 buckets as the Contract column / filter.
                        [$cLabel, $cTone] = ! $record->isContractSignatureRequired()
                            ? [__('Contract exceptat'), 'mute']
                            : (self::isContractSignedForPage($record, $livewire)
                                ? [__('Contract semnat'), 'ok']
                                : [__('Contract nesemnat'), 'bad']);
                        $html .= ' <span class="ep-pill ep-pill--' . $cTone . '">' . e($cLabel) . '</span>';

                        return new HtmlString('<div class="ep-stare">' . $html . '</div>');
                    })
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\IconColumn::make('verified_at')
                    ->label(__('Verified'))
                    ->boolean()
                    ->trueIcon('heroicon-o-check-badge')
                    ->falseIcon('heroicon-o-x-circle')
                    ->toggleable(isToggledHiddenByDefault: true),

                // Contract signing status (3 buckets). Computed on read; now also shown
                // as a pill in the Stare cell, so this column is hidden by default.
                // "Exceptat" = created before CONTRACT_SIGNATURE_REQUIRED_FROM.
                Tables\Columns\TextColumn::make('contract_signed_state')
                    ->label(__('Contract'))
                    ->badge()
                    ->state(fn (MarketplaceOrganizer $r, $livewire): string =>
                        !$r->isContractSignatureRequired() ? 'exceptat'
                        : (self::isContractSignedForPage($r, $livewire) ? 'semnat' : 'nesemnat'))
                    ->color(fn (string $state): string => match ($state) {
                        'semnat' => 'success',
                        'nesemnat' => 'danger',
                        'exceptat' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'semnat' => 'Semnat',
                        'nesemnat' => 'Nesemnat',
                        'exceptat' => 'Exceptat',
                        default => $state,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                // Live count of the organizer's events in the panel. The cached
                // total_events column counted the legacy marketplace_events table (0).
                Tables\Columns\TextColumn::make('total_events')
                    ->label(__('Events'))
                    ->state(fn (MarketplaceOrganizer $record): int => (int) ($record->panel_events_count ?? 0))
                    ->numeric()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('panel_events_count', $direction))
                    ->toggleable(),

                // Gross: sum of completed orders' totals (commission included), see updateStats().
                Tables\Columns\TextColumn::make('total_revenue')
                    ->label(__('Încasări (brut)'))
                    ->money('RON')
                    ->description(fn (MarketplaceOrganizer $record): string => __('Sold') . ': ' . number_format((float) $record->available_balance, 2, ',', '.') . ' RON')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('available_balance')
                    ->label(__('Balance'))
                    ->money('RON')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => __('Pending'),
                        'active' => __('Active'),
                        'suspended' => __('Suspended'),
                    ]),

                Tables\Filters\TernaryFilter::make('verified')
                    ->label(__('Verified'))
                    ->nullable()
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('verified_at'),
                        false: fn (Builder $query) => $query->whereNull('verified_at'),
                    ),

                // Filter mirrors the same 3 buckets as the Contract column.
                // "Exceptat" uses the model's grandfather cutoff constant
                // so the SQL and the column stay in sync automatically.
                Tables\Filters\SelectFilter::make('contract_signed_state')
                    ->label(__('Contract'))
                    ->options([
                        'semnat' => __('Semnat'),
                        'nesemnat' => __('Nesemnat'),
                        'exceptat' => __('Exceptat'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (!$value) return $query;
                        $cutoff = MarketplaceOrganizer::CONTRACT_SIGNATURE_REQUIRED_FROM;
                        return match ($value) {
                            'semnat' => $query->whereIn('id', self::signedContractOrganizerIds()),
                            'nesemnat' => $query->whereNotIn('id', self::signedContractOrganizerIds())
                                ->where('created_at', '>=', $cutoff),
                            'exceptat' => $query->whereNotIn('id', self::signedContractOrganizerIds())
                                ->where('created_at', '<', $cutoff),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->iconButton()
                    ->tooltip(__('Approve'))
                    ->requiresConfirmation()
                    ->visible(fn (MarketplaceOrganizer $record): bool => $record->status === 'pending')
                    ->action(function (MarketplaceOrganizer $record): void {
                        $record->update(['status' => 'active']);
                    }),

                Action::make('verify')
                    ->label(__('Verify'))
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->iconButton()
                    ->tooltip(__('Verify'))
                    ->requiresConfirmation()
                    ->visible(fn (MarketplaceOrganizer $record): bool => $record->verified_at === null && $record->status === 'active')
                    ->action(function (MarketplaceOrganizer $record): void {
                        $record->update(['verified_at' => now()]);
                    }),

                // Manual "resend contract signing email". Uses the same
                // dispatcher OrganizerContractService fires at generation
                // time so wording stays consistent. Only surfaces on
                // organizers that actually owe a signature (required +
                // not yet signed) — grandfathered accounts + already
                // signed ones don't see the action.
                Action::make('resend_signing_reminder')
                    ->label(__('Trimite reminder semnare'))
                    ->icon('heroicon-o-envelope')
                    ->color('primary')
                    ->iconButton()
                    ->tooltip(__('Trimite reminder semnare'))
                    ->requiresConfirmation()
                    ->modalHeading(__('Trimite reminder pentru semnarea contractului'))
                    ->modalDescription(fn (MarketplaceOrganizer $record) =>
                        'Se va trimite un email către ' . ($record->email ?: '(fără email)')
                        . ' cu un CTA "Semnează acum" ce duce la /organizator/semneaza-contract.')
                    ->modalSubmitActionLabel(__('Trimite email'))
                    ->visible(fn (MarketplaceOrganizer $record, $livewire): bool =>
                        $record->isContractSignatureRequired() && filled($record->email) && ! self::hasSignedContractForPage($record, $livewire))
                    ->action(function (MarketplaceOrganizer $record): void {
                        $sent = app(OrganizerContractService::class)->notifyContractReadyForSignature($record);
                        \Filament\Notifications\Notification::make()
                            ->title($sent ? 'Email trimis' : 'Email neexpediat')
                            ->body($sent
                                ? 'Reminder-ul de semnare a fost pus în coadă și va ajunge la organizator în câteva secunde.'
                                : 'Nu a putut fi expediat (verifică email organizator + configurație SMTP marketplace).')
                            ->color($sent ? 'success' : 'warning')
                            ->send();
                    }),

                self::markContractSignedOfflineAction()
                    ->iconButton()
                    ->tooltip(__('Marchează contract semnat offline')),

                // Everything else in one menu; the row itself opens the organizer.
                \Filament\Actions\ActionGroup::make([

                Action::make('suspend')
                    ->label(__('Suspend'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (MarketplaceOrganizer $record): bool => $record->status === 'active')
                    ->action(function (MarketplaceOrganizer $record): void {
                        $record->update(['status' => 'suspended']);
                    }),

                Action::make('reactivate')
                    ->label(__('Reactivate'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (MarketplaceOrganizer $record): bool => $record->status === 'suspended')
                    ->action(function (MarketplaceOrganizer $record): void {
                        $record->update(['status' => 'active']);
                    }),

                Action::make('login_as')
                    ->label(__('Login as'))
                    ->icon('heroicon-o-arrow-right-on-rectangle')
                    ->color('warning')
                    ->url(fn (MarketplaceOrganizer $record) => url('/marketplace/organizers/' . $record->id . '/login-as'), shouldOpenInNewTab: true),

                ViewAction::make(),
                EditAction::make(),
                ])
                    ->label(__('Mai multe'))
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label(__('Approve Selected'))
                        ->icon('heroicon-o-check')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records): void {
                            $records->each(fn ($record) => $record->update(['status' => 'active']));
                        }),

                    BulkAction::make('send_password_reset')
                        ->label(__('Send Password Reset'))
                        ->icon('heroicon-o-key')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading(__('Trimite email de resetare parolă'))
                        ->modalDescription(__('Se va trimite un email de resetare a parolei către toți organizatorii selectați. Sigur vrei să continui?'))
                        ->modalSubmitActionLabel(__('Trimite'))
                        ->action(function ($records): void {
                            $sent = 0;
                            $failed = 0;

                            foreach ($records as $organizer) {
                                try {
                                    $client = $organizer->marketplaceClient;
                                    if (!$client) {
                                        $failed++;
                                        continue;
                                    }

                                    // Delete any existing tokens
                                    DB::table('marketplace_password_resets')
                                        ->where('email', $organizer->email)
                                        ->where('type', 'organizer')
                                        ->where('marketplace_client_id', $client->id)
                                        ->delete();

                                    // Create new token
                                    $token = Str::random(64);
                                    DB::table('marketplace_password_resets')->insert([
                                        'email' => $organizer->email,
                                        'type' => 'organizer',
                                        'marketplace_client_id' => $client->id,
                                        'token' => Hash::make($token),
                                        'created_at' => now(),
                                    ]);

                                    // Build reset email HTML
                                    $domain = $client->domain ? rtrim($client->domain, '/') : config('app.url');
                                    if ($domain && !str_starts_with($domain, 'http')) {
                                        $domain = 'https://' . $domain;
                                    }

                                    $resetUrl = $domain . '/organizer/reset-password?' . http_build_query([
                                        'token' => $token,
                                        'email' => $organizer->email,
                                    ]);
                                    $organizerName = $organizer->name ?: 'Organizator';
                                    $siteName = $client->name ?? 'bilete.online';
                                    $expireMinutes = config('auth.passwords.marketplace.expire', 60);

                                    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;background:#f8fafc">'
                                        . '<div style="max-width:600px;margin:0 auto;padding:40px 20px">'
                                        . '<div style="background:white;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">'
                                        . '<div style="background:linear-gradient(135deg,#A51C30 0%,#8B1728 100%);padding:32px;text-align:center">'
                                        . '<h1 style="color:white;margin:0;font-size:24px">Resetare parolă</h1>'
                                        . '</div>'
                                        . '<div style="padding:32px">'
                                        . '<p style="font-size:16px;color:#1e293b;margin:0 0 16px">Salut ' . htmlspecialchars($organizerName) . ',</p>'
                                        . '<p style="font-size:15px;color:#475569;margin:0 0 16px">Contul tău de organizator a fost migrat pe noua platformă. Te rugăm să îți setezi o parolă nouă folosind butonul de mai jos.</p>'
                                        . '<div style="text-align:center;margin:24px 0">'
                                        . '<a href="' . htmlspecialchars($resetUrl) . '" style="display:inline-block;background:#A51C30;color:white;text-decoration:none;padding:14px 32px;border-radius:8px;font-weight:600;font-size:16px">Setează parola</a>'
                                        . '</div>'
                                        . '<p style="font-size:13px;color:#94a3b8;margin:16px 0 0;text-align:center">Linkul expiră în ' . $expireMinutes . ' de minute.</p>'
                                        . '</div>'
                                        . '<div style="padding:16px 32px;background:#f8fafc;text-align:center;border-top:1px solid #e2e8f0">'
                                        . '<p style="font-size:13px;color:#94a3b8;margin:0">Echipa ' . htmlspecialchars($siteName) . '</p>'
                                        . '</div>'
                                        . '</div></div></body></html>';

                                    BaseController::sendViaMarketplace($client, $organizer->email, $organizerName, 'Setează parola - ' . $siteName, $html, [
                                        'template_slug' => 'organizer_password_reset',
                                    ]);

                                    $sent++;
                                } catch (\Throwable $e) {
                                    $failed++;
                                    \Illuminate\Support\Facades\Log::channel('marketplace')->error('Bulk password reset failed', [
                                        'organizer_id' => $organizer->id,
                                        'error' => $e->getMessage(),
                                    ]);
                                }
                            }

                            if ($sent > 0) {
                                Notification::make()
                                    ->title("Email-uri trimise: {$sent}" . ($failed > 0 ? " ({$failed} eșuate)" : ''))
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title("Niciun email trimis ({$failed} eșuate)")
                                    ->danger()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizers::route('/'),
            'create' => Pages\CreateOrganizer::route('/create'),
            'view' => Pages\ViewOrganizer::route('/{record}'),
            'edit' => Pages\EditOrganizer::route('/{record}/edit'),
        ];
    }

    /**
     * Memoized + cached aggregate of SalesBreakdownService results across
     * every event of an organizer. Used by renderKpiStrip and
     * renderEventsList — previously each helper recomputed independently,
     * so a 50-event organizer ran build() 100 times per page render.
     *
     * Cache layers (most-specific first):
     *  - per-request static cache: same request never recomputes
     *  - Laravel cache 5 min: page reloads inside that window get cached
     *    numbers without hitting the database at all
     *
     * Stored shape per event: just the numbers (total_revenue, total_net,
     * total_commission, tickets count). Full per_type / tt eloquent objects
     * are NOT cached (huge serialization cost, not needed at the org stats
     * level).
     *
     * Stale tolerance: stats can be up to 5 min behind the latest order —
     * acceptable for the admin overview page.
     */
    protected static array $organizerBreakdownsCache = [];

    protected static function getOrganizerBreakdowns(int $organizerId): array
    {
        if (isset(self::$organizerBreakdownsCache[$organizerId])) {
            return self::$organizerBreakdownsCache[$organizerId];
        }

        $cached = \Illuminate\Support\Facades\Cache::remember(
            \App\Support\Marketplace\OrganizerStatsCache::breakdownsKey($organizerId),
            now()->addMinutes(5),
            function () use ($organizerId) {
                $service = app(\App\Services\Marketplace\SalesBreakdownService::class);
                $events = Event::where('marketplace_organizer_id', $organizerId)
                    ->with(['ticketTypes', 'marketplaceOrganizer', 'marketplaceClient', 'tenant'])
                    ->get();

                $perEvent = [];
                $totalGross = 0.0;
                $totalNet = 0.0;
                $totalCommission = 0.0;
                foreach ($events as $event) {
                    $bd = $service->build($event);
                    $perEvent[$event->id] = [
                        'total_revenue' => (float) $bd['total_revenue'],
                        'total_net' => (float) $bd['total_net'],
                        'total_commission' => (float) $bd['total_commission'],
                        'tickets' => (int) collect($bd['per_type'])->sum('qty'),
                    ];
                    $totalGross += (float) $bd['total_revenue'];
                    $totalNet += (float) $bd['total_net'];
                    $totalCommission += (float) $bd['total_commission'];
                }

                return [
                    'per_event' => $perEvent,
                    'totals' => [
                        'gross' => $totalGross,
                        'net' => $totalNet,
                        'commission' => $totalCommission,
                    ],
                ];
            }
        );

        return self::$organizerBreakdownsCache[$organizerId] = $cached;
    }

    protected static array $organizerEventCountsCache = [];

    /**
     * Event counters (total / active / upcoming / completed). Same queries as the
     * old "Events Stats" tiles; memoized per request and cached 5 minutes like the
     * sales breakdowns above.
     *
     * @return array{total: int, active: int, upcoming: int, completed: int}
     */
    protected static function getOrganizerEventCounts(int $organizerId): array
    {
        if (isset(self::$organizerEventCountsCache[$organizerId])) {
            return self::$organizerEventCountsCache[$organizerId];
        }

        $counts = \Illuminate\Support\Facades\Cache::remember(
            \App\Support\Marketplace\OrganizerStatsCache::eventCountsKey($organizerId),
            now()->addMinutes(5),
            function () use ($organizerId) {
                // $record->events() returns MarketplaceEvent (a different model that
                // doesn't carry is_published/is_cancelled/event_date columns). Query
                // the real Event model directly so the filters land on actual data.
                $today = now()->toDateString();
                $eventsBase = Event::where('marketplace_organizer_id', $organizerId);

                return [
                    'total' => (clone $eventsBase)->count(),
                    // Running or upcoming: last day is today or later.
                    'active' => (clone $eventsBase)
                        ->where('is_published', true)
                        ->where(function ($q) {
                            $q->where('is_cancelled', false)->orWhereNull('is_cancelled');
                        })
                        ->where(function ($q) use ($today) {
                            $q->where(function ($qq) use ($today) {
                                $qq->where('duration_mode', 'range')
                                    ->whereRaw('COALESCE(range_end_date, range_start_date) >= ?', [$today]);
                            })->orWhere(function ($qq) use ($today) {
                                $qq->where('duration_mode', 'multi_day')
                                    ->whereRaw(
                                        DB::getDriverName() === 'pgsql'
                                            ? "CASE WHEN jsonb_typeof(multi_slots::jsonb) = 'array' THEN EXISTS (SELECT 1 FROM jsonb_array_elements(multi_slots::jsonb) AS s(v) WHERE s.v->>'date' >= ?) ELSE false END"
                                            : "EXISTS (SELECT 1 FROM json_each(multi_slots) WHERE json_extract(value, '\$.date') >= ?)",
                                        [$today]
                                    );
                            })->orWhere(function ($qq) use ($today) {
                                $qq->where(function ($d) {
                                    $d->whereNull('duration_mode')->orWhereNotIn('duration_mode', ['range', 'multi_day']);
                                })->whereDate('event_date', '>=', $today);
                            });
                        })
                        ->count(),
                    'upcoming' => (clone $eventsBase)
                        ->where('is_published', true)
                        ->where(function ($q) {
                            $q->where('is_cancelled', false)->orWhereNull('is_cancelled');
                        })
                        ->where(function ($q) use ($today) {
                            $q->whereDate('event_date', '>=', $today)
                              ->orWhereDate('range_end_date', '>=', $today);
                        })
                        ->count(),
                    'completed' => (clone $eventsBase)
                        ->where(function ($q) use ($today) {
                            $q->whereDate('event_date', '<', $today)
                              ->orWhere(function ($q2) use ($today) {
                                  $q2->whereNotNull('range_end_date')->whereDate('range_end_date', '<', $today);
                              });
                        })
                        ->count(),
                ];
            }
        );

        return self::$organizerEventCountsCache[$organizerId] = $counts;
    }

    /** "38 total · 6 active · 4 viitoare · 28 încheiate" */
    protected static function eventCountsLine(MarketplaceOrganizer $record): string
    {
        $c = self::getOrganizerEventCounts($record->id);

        return implode(' · ', [
            $c['total'] . ' ' . __('total'),
            $c['active'] . ' ' . __('active'),
            $c['upcoming'] . ' ' . __('viitoare'),
            $c['completed'] . ' ' . __('încheiate'),
        ]);
    }

    /** KPI strip above the tabs: gross / net / commission, balance, events. */
    protected static function renderKpiStrip(?MarketplaceOrganizer $record): HtmlString
    {
        if (!$record) return new HtmlString('');

        $totals = self::getOrganizerBreakdowns($record->id)['totals'];
        $counts = self::getOrganizerEventCounts($record->id);
        $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' RON';

        $cell = fn (string $label, string $value, string $hint = '', string $tone = '') => '<div class="ep-org-kpi-c">'
            . '<div class="ep-org-kpi-k">' . e($label) . '</div>'
            . '<div class="ep-org-kpi-v' . ($tone !== '' ? ' ep-org-tone--' . $tone : '') . '">' . e($value) . '</div>'
            . ($hint !== '' ? '<div class="ep-org-kpi-h">' . e($hint) . '</div>' : '')
            . '</div>';

        return new HtmlString(
            '<div class="ep-org-kpi">'
            . $cell(__('Încasări (brut)'), $money($totals['gross']))
            . $cell(__('Net organizator'), $money($totals['net']), __('plătit deja') . ' ' . $money($record->total_paid_out))
            . $cell(__('Comisioane'), $money($totals['commission']))
            . $cell(__('Sold disponibil'), $money($record->available_balance), __('în așteptare') . ' ' . $money($record->pending_balance), 'ok')
            . $cell(__('Evenimente'), (string) $counts['total'], $counts['active'] . ' ' . __('active') . ', ' . $counts['upcoming'] . ' ' . __('viitoare'))
            . '</div>'
        );
    }

    protected static function renderEventsList(?MarketplaceOrganizer $record): HtmlString
    {
        if (!$record) return new HtmlString('');

        $events = Event::where('marketplace_organizer_id', $record->id)
            ->with('venue:id,name,city')
            ->orderByRaw('COALESCE(event_date, DATE(starts_at), range_start_date) DESC NULLS LAST')
            ->get();

        if ($events->isEmpty()) {
            return new HtmlString(
                '<div class="ep-org-empty"><p>Acest organizator nu are evenimente.</p></div>'
            );
        }

        // Pull per-event breakdowns from the shared memoized/cached helper
        // (same numbers as the per-event Sales tab, computed once per
        // request and reused by the KPI strip).
        $breakdowns = self::getOrganizerBreakdowns($record->id)['per_event'];

        $now = now();
        $rows = '';
        $totalNet = 0;
        $totalCommission = 0;
        $totalTickets = 0;

        foreach ($events as $event) {
            $name = $event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en') ?: '(fără titlu)';
            $venueName = null;
            if ($event->venue) {
                $venueRaw = $event->venue->name;
                $venueName = is_array($venueRaw) ? ($venueRaw['ro'] ?? $venueRaw['en'] ?? array_values($venueRaw)[0] ?? null) : $venueRaw;
            }
            $venueCity = $event->venue?->city;

            // Resolve display date
            $eventDate = $event->event_date ?? $event->range_start_date ?? ($event->starts_at?->toDate());
            $eventDateStr = $eventDate ? \Carbon\Carbon::parse($eventDate)->format('d.m.Y') : '-';

            // Live vs ended
            $endDate = $event->range_end_date ?? $event->event_date ?? ($event->starts_at?->toDate());
            $endCarbon = $endDate ? \Carbon\Carbon::parse($endDate)->endOfDay() : null;
            $isCancelled = (bool) ($event->is_cancelled ?? false);
            if ($isCancelled) {
                $statusBadge = '<span class="ep-rec-pill ep-rec-pill--bad">Anulat</span>';
            } elseif ($endCarbon && $endCarbon->lt($now)) {
                $statusBadge = '<span class="ep-rec-pill ep-rec-pill--mute">Încheiat</span>';
            } else {
                $statusBadge = '<span class="ep-rec-pill ep-rec-pill--ok">Live</span>';
            }

            $bd = $breakdowns[$event->id] ?? null;
            $netToOrganizer = $bd['total_net'] ?? 0.0;
            $commission     = $bd['total_commission'] ?? 0.0;
            $tickets        = $bd['tickets'] ?? 0;

            $totalNet += $netToOrganizer;
            $totalCommission += $commission;
            $totalTickets += $tickets;

            $venueDisplay = trim(implode(' · ', array_filter([$venueName, $venueCity])));
            $sub = e($eventDateStr) . ($venueDisplay !== '' ? ' <span class="ep-rec-sep">|</span> ' . e($venueDisplay) : '');

            $editUrl = \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $event->id]);

            $rows .= '<tr>'
                . '<td><a href="' . e($editUrl) . '" class="ep-org-link">' . e($name) . '</a><div class="ep-org-sub">' . $sub . '</div></td>'
                . '<td>' . $statusBadge . '</td>'
                . '<td class="ep-org-r">' . number_format($tickets, 0, ',', '.') . '</td>'
                . '<td class="ep-org-r ep-org-tone--ok">' . number_format($netToOrganizer, 2, ',', '.') . ' RON</td>'
                . '<td class="ep-org-r ep-org-tone--bad">' . number_format($commission, 2, ',', '.') . ' RON</td>'
                . '</tr>';
        }

        $footer = '<tr class="ep-org-tb-total">'
            . '<td colspan="2">Total ' . count($events) . ' evenimente</td>'
            . '<td class="ep-org-r">' . number_format($totalTickets, 0, ',', '.') . '</td>'
            . '<td class="ep-org-r ep-org-tone--ok">' . number_format($totalNet, 2, ',', '.') . ' RON</td>'
            . '<td class="ep-org-r ep-org-tone--bad">' . number_format($totalCommission, 2, ',', '.') . ' RON</td>'
            . '</tr>';

        return new HtmlString(
            '<div class="ep-org-tbwrap"><table class="ep-org-tb">'
            . '<thead><tr><th>' . e(__('Eveniment')) . '</th><th>' . e(__('Stare')) . '</th>'
            . '<th class="ep-org-r">' . e(__('Bilete vândute')) . '</th><th class="ep-org-r">' . e(__('Încasări nete')) . '</th><th class="ep-org-r">' . e(__('Comisioane')) . '</th></tr></thead>'
            . '<tbody>' . $rows . $footer . '</tbody></table></div>'
        );
    }

    /**
     * Activities tile grid — total / published / draft / inactive variants.
     * Only fires when the activities-module microservice is active for the
     * marketplace (gated at the Section `visible` level too).
     */
    protected static function renderActivitiesStats(?MarketplaceOrganizer $record): HtmlString
    {
        if (! $record) return new HtmlString('');

        $base = Activity::where('marketplace_organizer_id', $record->id);
        $total = (clone $base)->count();
        $published = (clone $base)->where('is_published', true)->count();
        $drafts = $total - $published;

        // Variants count = sum of active variants across all the organizer's activities
        $variantsCount = DB::table('activity_variants')
            ->join('activities', 'activities.id', '=', 'activity_variants.activity_id')
            ->where('activities.marketplace_organizer_id', $record->id)
            ->whereNull('activity_variants.deleted_at')
            ->where('activity_variants.is_active', true)
            ->count();

        // Revenue + booking count from activity_bookings (paid + confirmed + checked_in)
        $bookingStats = DB::table('activity_bookings')
            ->join('activities', 'activities.id', '=', 'activity_bookings.activity_id')
            ->where('activities.marketplace_organizer_id', $record->id)
            ->whereIn('activity_bookings.status', ['paid', 'confirmed', 'checked_in'])
            ->whereNull('activity_bookings.deleted_at')
            ->selectRaw('COUNT(*) AS bookings, SUM(total_cents) AS revenue, SUM(commission_cents) AS commission, SUM(participants_count) AS participants')
            ->first();

        $bookings     = (int) ($bookingStats->bookings ?? 0);
        $revenue      = number_format(((int) ($bookingStats->revenue ?? 0)) / 100, 2, ',', '.');
        $commission   = number_format(((int) ($bookingStats->commission ?? 0)) / 100, 2, ',', '.');
        $participants = (int) ($bookingStats->participants ?? 0);

        $tile = fn ($label, $value, $tone = '') => '<div class="ep-org-tile"><div class="ep-org-tile-k">' . e($label) . '</div>'
            . '<div class="ep-org-tile-v' . ($tone !== '' ? ' ep-org-tone--' . $tone : '') . '">' . e((string) $value) . '</div></div>';

        return new HtmlString(
            '<div class="ep-org-tiles">'
            . $tile('Total activități', $total)
            . $tile('Publicate', $published, 'ok')
            . $tile('În draft', $drafts, 'warn')
            . $tile('Variante active', $variantsCount)
            . $tile('Rezervări confirmate', $bookings, 'info')
            . $tile('Participanți', $participants, 'info')
            . $tile('Venit (lei)', $revenue, 'ok')
            . $tile('Comision (lei)', $commission, 'bad')
            . '</div>'
        );
    }

    /**
     * Per-activity table — count + revenue + commission for each activity the
     * organizer owns. Mirrors renderEventsList shape but aggregates from
     * activity_bookings instead of orders.
     */
    protected static function renderActivitiesList(?MarketplaceOrganizer $record): HtmlString
    {
        if (! $record) return new HtmlString('');

        $activities = Activity::where('marketplace_organizer_id', $record->id)
            ->with(['city:id,name,slug', 'category:id,name,slug'])
            ->orderByDesc('updated_at')
            ->get();

        if ($activities->isEmpty()) {
            return new HtmlString('<p class="ep-org-muted" style="padding:1rem 0;">Niciun rezultat — adaugă activități pentru acest organizator.</p>');
        }

        // Single query to pull per-activity totals so we don't N+1.
        $stats = DB::table('activity_bookings')
            ->select('activity_id')
            ->selectRaw('COUNT(*) AS bookings')
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','checked_in') THEN total_cents ELSE 0 END) AS revenue")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','checked_in') THEN commission_cents ELSE 0 END) AS commission")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','checked_in') THEN participants_count ELSE 0 END) AS participants")
            ->whereIn('activity_id', $activities->pluck('id'))
            ->whereNull('deleted_at')
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');

        $rows = '';
        foreach ($activities as $a) {
            $title = is_array($a->title) ? ($a->title['ro'] ?? $a->title['en'] ?? $a->slug) : ($a->title ?? $a->slug);
            $cityName = $a->city ? (is_array($a->city->name) ? ($a->city->name['ro'] ?? $a->city->name['en'] ?? $a->city->slug) : $a->city->name) : '—';
            $catName = $a->category ? (is_array($a->category->name) ? ($a->category->name['ro'] ?? $a->category->name['en'] ?? $a->category->slug) : $a->category->name) : '—';
            $published = $a->is_published
                ? '<span class="ep-rec-pill ep-rec-pill--ok">LIVE</span>'
                : '<span class="ep-rec-pill ep-rec-pill--warn">DRAFT</span>';
            $s = $stats[$a->id] ?? null;
            $bookings = (int) ($s->bookings ?? 0);
            $revenue = number_format(((int) ($s->revenue ?? 0)) / 100, 2, ',', '.');
            $commission = number_format(((int) ($s->commission ?? 0)) / 100, 2, ',', '.');
            $participants = (int) ($s->participants ?? 0);

            $editUrl = e(ActivityResource::getUrl('edit', ['record' => $a->id]));

            $rows .= '<tr>'
                . "<td><a href='{$editUrl}' class='ep-org-link' target='_blank'>" . e($title) . '</a><div class="ep-org-sub">' . e($cityName) . ' · ' . e($catName) . '</div></td>'
                . '<td>' . $published . '</td>'
                . '<td class="ep-org-r">' . $bookings . '</td>'
                . '<td class="ep-org-r">' . $participants . '</td>'
                . '<td class="ep-org-r ep-org-tone--ok">' . $revenue . ' lei</td>'
                . '<td class="ep-org-r ep-org-tone--bad">' . $commission . ' lei</td>'
                . '</tr>';
        }

        return new HtmlString(
            '<div class="ep-org-tbwrap"><table class="ep-org-tb">'
            . '<thead><tr><th>Activitate</th><th>Status</th><th class="ep-org-r">Rezervări</th><th class="ep-org-r">Participanți</th><th class="ep-org-r">Venit</th><th class="ep-org-r">Comision</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table></div>'
        );
    }

    protected static function renderMetaInfo(?MarketplaceOrganizer $record): HtmlString
    {
        if (!$record) return new HtmlString('');

        $createdAt = \App\Support\MarketplaceTz::fmt($record->created_at, 'd.m.Y', fallback: '');
        $updatedAt = $record->updated_at->diffForHumans();

        return new HtmlString(
            '<div class="ep-org-rows">'
            . '<div class="ep-org-row"><span>' . e(__('Creat')) . '</span><span>' . e($createdAt) . '</span></div>'
            . '<div class="ep-org-row"><span>' . e(__('Modificat')) . '</span><span>' . e($updatedAt) . '</span></div>'
            . '<div class="ep-org-row"><span>ID</span><span class="ep-rec-code">' . e((string) $record->id) . '</span></div>'
            . '</div>'
        );
    }

    /** Excepțiile implicite, doar cele care există în registrul marketplace-ului curent. */
    protected static function defaultFilingExceptions(): array
    {
        $clientId = Auth::guard('marketplace_admin')->user()?->marketplace_client_id;

        return \App\Models\MarketplaceTaxRegistry::where('marketplace_client_id', $clientId)
            ->whereIn('id', MarketplaceOrganizer::DEFAULT_FILING_EXCEPTION_REGISTRY_IDS)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /** Collapsed repeater item: bank + masked IBAN + "Principal" pill. */
    protected static function bankAccountItemLabel(array $state): HtmlString
    {
        $bank = trim((string) ($state['bank_name'] ?? ''));
        $iban = strtoupper((string) preg_replace('/\s+/', '', (string) ($state['iban'] ?? '')));

        if ($bank === '' && $iban === '') {
            return new HtmlString(e(__('Cont nou')));
        }

        $masked = strlen($iban) > 8 ? substr($iban, 0, 4) . ' •••• ' . substr($iban, -4) : $iban;

        $html = '<span class="ep-org-acc"><b>' . e($bank !== '' ? $bank : __('Cont nou')) . '</b>';
        if ($masked !== '') {
            $html .= '<span class="ep-org-acc-iban">' . e($masked) . '</span>';
        }
        if (! empty($state['is_primary'])) {
            $html .= '<span class="ep-rec-pill ep-rec-pill--info">' . e(__('Principal')) . '</span>';
        }

        return new HtmlString($html . '</span>');
    }

    /** Latest generated contract of the organizer (newest issued_at, id as tie-break). */
    public static function latestContractDocument(int $organizerId): ?\App\Models\OrganizerDocument
    {
        return \App\Models\OrganizerDocument::where('marketplace_organizer_id', $organizerId)
            ->where('document_type', 'organizer_contract')
            ->orderByRaw('issued_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->first();
    }

    /** Signed state follows the marker on the latest contract document. */
    public static function isContractSigned(MarketplaceOrganizer $record): bool
    {
        return ! empty(self::latestContractDocument($record->id)?->document_data['signed'] ?? null);
    }

    /**
     * Same result as isContractSigned(), but the latest contract document of every
     * organizer on the current page is loaded with one query (stored on the records).
     */
    protected static function contractSignedMap(): \WeakMap
    {
        static $map = null;

        return $map ??= new \WeakMap();
    }

    protected static function isContractSignedForPage(MarketplaceOrganizer $record, $livewire = null): bool
    {
        return self::contractDocStateForPage($record, $livewire) === true;
    }

    /**
     * Model rule (MarketplaceOrganizer::hasSignedContract): the latest contract document,
     * or the signing date when there is no document. No query per row.
     */
    protected static function hasSignedContractForPage(MarketplaceOrganizer $record, $livewire = null): bool
    {
        return self::contractDocStateForPage($record, $livewire) ?? ($record->contract_signed_at !== null);
    }

    /** true / false = signed marker on the latest contract document, null = no contract document. */
    protected static function contractDocStateForPage(MarketplaceOrganizer $record, $livewire = null): ?bool
    {
        // Stored as 1 / 0 / -1: WeakMap::offsetExists() is false for a null value
        $fromMap = fn (MarketplaceOrganizer $r): ?bool => match (self::contractSignedMap()[$r]) { 1 => true, 0 => false, default => null };
        if (self::contractSignedMap()->offsetExists($record)) {
            return $fromMap($record);
        }

        $records = [];
        try {
            if ($livewire && method_exists($livewire, 'getTableRecords')) {
                $records = $livewire->getTableRecords();
            }
        } catch (\Throwable $e) {
            $records = [];
        }

        $targets = [$record->id => $record];
        foreach ($records as $r) {
            if ($r instanceof MarketplaceOrganizer && ! self::contractSignedMap()->offsetExists($r)) {
                $targets[$r->id] = $r;
            }
        }

        $latest = [];
        $docs = \App\Models\OrganizerDocument::query()
            ->whereIn('marketplace_organizer_id', array_keys($targets))
            ->where('document_type', 'organizer_contract')
            ->orderByRaw('issued_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->get(['id', 'marketplace_organizer_id', 'document_data', 'issued_at']);
        foreach ($docs as $d) {
            $latest[$d->marketplace_organizer_id] ??= $d;
        }

        foreach ($targets as $id => $model) {
            self::contractSignedMap()[$model] = isset($latest[$id]) ? (empty($latest[$id]->document_data['signed'] ?? null) ? 0 : 1) : -1;
        }

        return $fromMap($record);
    }

    /** Subquery with the organizers that have a signed contract document (list filter / tabs). */
    public static function signedContractOrganizerIds(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\OrganizerDocument::query()
            ->where('document_type', 'organizer_contract')
            ->where('document_data->signed', true)
            ->select('marketplace_organizer_id');
    }

    /**
     * Contract state shown in the page header and the Contract card.
     *
     * @return array{0: string, 1: string, 2: string}|null [label, tone, short label]
     */
    public static function contractPill(MarketplaceOrganizer $record): ?array
    {
        if (self::isContractSigned($record)) {
            return [__('Contract semnat'), 'ok', __('Semnat')];
        }
        if ($record->isContractSignatureRequired()) {
            return [__('Contract nesemnat'), 'warn', __('Nesemnat')];
        }

        return null;
    }

    protected static function renderMessagesList(?MarketplaceOrganizer $record): HtmlString|string
    {
        if (! $record) {
            return '';
        }

        $messages = $record->contactMessages()->orderByDesc('created_at')->limit(50)->get();
        if ($messages->isEmpty()) {
            return new HtmlString(
                '<div class="ep-org-empty">'
                . '<p class="ep-org-empty-t">Niciun mesaj</p>'
                . '<p>Mesajele trimise prin formularul de contact de pe profilul public vor apărea aici.</p>'
                . '</div>'
            );
        }

        // Marked read by the page (markOrganizerMessagesRead) once the tab panel is shown.
        $hasUnread = $messages->contains(fn ($m) => $m->status === 'unread');
        $html = '<div class="ep-org-card ep-org-msgs"'
            . ($hasUnread ? ' x-data x-intersect.once="$wire.markOrganizerMessagesRead()"' : '')
            . '>';
        foreach ($messages as $msg) {
            $statusPill = match ($msg->status) {
                'unread' => '<span class="ep-rec-pill ep-rec-pill--bad">Necitit</span>',
                'read' => '<span class="ep-rec-pill ep-rec-pill--warn">Citit</span>',
                'replied' => '<span class="ep-rec-pill ep-rec-pill--ok">Răspuns</span>',
                default => '',
            };

            $senderName = e($msg->first_name . ' ' . $msg->last_name);
            $replySubject = rawurlencode('Re: Mesaj de la ' . $msg->first_name . ' ' . $msg->last_name . ' pe ' . ($record->name ?? 'profil'));
            $replyBody = rawurlencode("\n\n---\nMesaj original de la {$msg->first_name} {$msg->last_name} ({$msg->email}):\n{$msg->message}");
            $mailtoUrl = 'mailto:' . e($msg->email) . '?subject=' . $replySubject . '&body=' . $replyBody;

            $html .= '<div class="ep-org-msg' . ($msg->status === 'unread' ? ' is-unread' : '') . '">'
                . '<div class="ep-org-msg-h">'
                . '<b>' . $senderName . '</b>'
                . '<span class="ep-org-muted">' . e($msg->email) . ($msg->phone ? ' · ' . e($msg->phone) : '') . '</span>'
                . '<span class="ep-org-msg-r">' . $statusPill
                . '<span class="ep-org-muted">' . $msg->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') . '</span></span>'
                . '</div>'
                . '<p class="ep-org-msg-b">' . e($msg->message) . '</p>'
                . '<a href="' . $mailtoUrl . '" target="_blank" rel="noopener" class="ep-org-btn ep-org-btn--sm">Răspunde</a>'
                . '</div>';
        }

        return new HtmlString($html . '</div>');
    }

    protected static function renderTeamList(?MarketplaceOrganizer $record): HtmlString|string
    {
        if (! $record) {
            return '';
        }

        $members = $record->teamMembers()->orderByDesc('created_at')->get();
        if ($members->isEmpty()) {
            return new HtmlString(
                '<div class="ep-org-empty">'
                . '<p class="ep-org-empty-t">Nicio persoană în echipă</p>'
                . '<p>Organizatorul își adaugă membri din contul lui la /organizator/echipa.</p>'
                . '</div>'
            );
        }

        $roleLabels = [
            'admin' => 'Administrator',
            'manager' => 'Manager',
            'staff' => 'Staff',
        ];
        $roleTones = ['admin' => 'info', 'manager' => 'info', 'staff' => 'ok'];
        $leisureLabels = [
            'check_in' => 'Check-in',
            'rental_operator' => 'Op. închirieri',
            'pos_cashier' => 'Casier POS',
            'inventory_manager' => 'Mng. inventar',
            'pos_manager' => 'Mng. POS',
            'admin' => 'Admin leisure',
        ];
        $statusMap = [
            'active' => ['ok', 'Activ'],
            'pending' => ['warn', 'Invitat'],
            'inactive' => ['bad', 'Inactiv'],
        ];
        $tz = 'Europe/Bucharest';
        $dash = '<span class="ep-org-muted">—</span>';

        $rows = '';
        foreach ($members as $tm) {
            $roleLabel = $roleLabels[$tm->role] ?? ucfirst((string) $tm->role);
            [$stTone, $stLabel] = $statusMap[$tm->status] ?? ['mute', ucfirst((string) ($tm->status ?? '?'))];
            $leisureRole = $tm->leisure_role ? e($leisureLabels[$tm->leisure_role] ?? $tm->leisure_role) : null;
            $accepted = $tm->accepted_at ? $tm->accepted_at->timezone($tz)->format('d.m.Y H:i') : null;
            $invited = $tm->invite_sent_at ? $tm->invite_sent_at->timezone($tz)->format('d.m.Y H:i') : null;
            $createdAt = $tm->created_at ? $tm->created_at->timezone($tz)->format('d.m.Y H:i') : '—';
            $editUrl = MarketplaceOrganizerTeamMemberResource::getUrl('edit', ['record' => $tm->id]);

            $statusSub = array_filter([
                $accepted ? __('acceptată') . ' ' . $accepted : null,
                $invited ? __('invitată') . ' ' . $invited : null,
            ]);

            $rows .= '<tr>'
                . '<td><a href="' . e($editUrl) . '" class="ep-org-link">' . e($tm->name ?? '—') . '</a>'
                . '<div class="ep-org-sub">' . e($tm->email ?? '—') . '</div></td>'
                . '<td><span class="ep-rec-pill ep-rec-pill--' . ($roleTones[$tm->role] ?? 'mute') . '">' . e($roleLabel) . '</span>'
                . '<div class="ep-org-sub">' . e(__('Rol leisure')) . ': ' . ($leisureRole ?? '—') . '</div></td>'
                . '<td><span class="ep-rec-pill ep-rec-pill--' . $stTone . '">' . e($stLabel) . '</span>'
                . '<div class="ep-org-sub">' . ($statusSub ? e(implode(' · ', $statusSub)) : $dash) . '</div></td>'
                . '<td class="ep-org-muted">' . e($createdAt) . '</td>'
                . '</tr>';
        }

        return new HtmlString(
            '<div class="ep-org-card ep-org-tbwrap"><table class="ep-org-tb">'
            . '<thead><tr><th>' . e(__('Membru')) . '</th><th>' . e(__('Rol')) . '</th><th>' . e(__('Status')) . '</th><th>' . e(__('Adăugat')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table></div>'
        );
    }

    /**
     * Contract signed outside the platform (email / scan). Shared by the
     * organizers list and the Contract section of the edit page; only shows
     * for organizers that still owe a signature.
     */
    public static function markContractSignedOfflineAction(): Action
    {
        return Action::make('mark_contract_signed_offline')
            ->label(__('Marchează contract semnat offline'))
            ->icon('heroicon-o-document-check')
            ->color('success')
            ->modalHeading(__('Contract semnat în afara platformei'))
            ->modalDescription(__('Folosește doar dacă organizatorul a semnat contractul pe email sau olograf. După salvare poate publica evenimente și cere deconturi.'))
            ->modalSubmitActionLabel(__('Marchează semnat'))
            ->schema([
                Forms\Components\DateTimePicker::make('signed_at')
                    ->timezone(\App\Support\MarketplaceTz::tz())
                    ->label(__('Data semnării'))
                    ->default(now())
                    ->maxDate(now())
                    ->seconds(false)
                    ->required(),
                Forms\Components\FileUpload::make('signed_pdf')
                    ->label(__('Contract semnat (PDF)'))
                    ->helperText(__('Recomandat: contractul primit pe email. Va înlocui contractul nesemnat din contul organizatorului.'))
                    ->disk('public')
                    ->directory(fn (MarketplaceOrganizer $record) => 'organizer-documents/' . $record->id)
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(10240),
                Forms\Components\Textarea::make('note')
                    ->label(__('Notă'))
                    ->placeholder(__('ex: semnat pe email, trimis de ... în data de ...'))
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->visible(fn (?MarketplaceOrganizer $record): bool =>
                $record !== null && $record->isContractSignatureRequired() && !$record->hasSignedContract())
            ->action(function (MarketplaceOrganizer $record, array $data): void {
                $ok = app(OrganizerContractService::class)->markSignedOffline(
                    $record,
                    \Illuminate\Support\Carbon::parse($data['signed_at']),
                    $data['signed_pdf'] ?? null,
                    $data['note'] ?? null,
                    Auth::id(),
                );
                Notification::make()
                    ->title($ok ? 'Contract marcat ca semnat' : 'Nu s-a putut marca contractul')
                    ->body($ok
                        ? 'Organizatorul poate acum trimite evenimente spre aprobare.'
                        : 'Verifică /admin/system-errors pentru detalii.')
                    ->color($ok ? 'success' : 'danger')
                    ->send();
            });
    }
}
