<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Pages;
use App\Models\MarketplaceCustomer;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Support\MarketplaceTz;

class MarketplaceCustomerResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceCustomer::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-user-group';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'Clienți';
    protected static ?string $modelLabel = 'User';
    protected static ?string $pluralModelLabel = 'Clienți';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            SC\Grid::make(['default' => 1, 'xl' => 4])->schema([
                SC\Group::make()->columnSpan(['xl' => 3])->schema([
                    SC\Section::make(__('Cont'))
                        ->schema([
                            Forms\Components\TextInput::make('email')
                                ->email()
                                ->required()
                                ->maxLength(255)
                                ->unique(
                                    table: 'marketplace_customers',
                                    column: 'email',
                                    ignoreRecord: true,
                                    modifyRuleUsing: fn ($rule) => $rule->where('marketplace_client_id', static::getMarketplaceClient()?->id),
                                ),

                            Forms\Components\Select::make('status')
                                ->label(__('Stare'))
                                ->options([
                                    'active' => __('Activ'),
                                    'suspended' => __('Suspendat'),
                                ])
                                ->required()
                                ->default('active'),

                            Forms\Components\Toggle::make('email_verified_at')
                                ->label(__('Email verificat'))
                                ->formatStateUsing(fn ($state) => $state !== null)
                                ->dehydrateStateUsing(fn ($state) => $state ? now() : null)
                                ->helperText(__('Bifează dacă emailul a fost verificat manual')),

                            Forms\Components\Toggle::make('accepts_marketing')
                                ->label(__('Acceptă marketing'))
                                ->helperText(__('Clientul și-a dat acordul pentru comunicări de marketing')),
                        ])->columns(2),

                    SC\Section::make(__('Date personale'))
                        ->schema([
                            Forms\Components\TextInput::make('first_name')
                                ->label(__('Prenume'))
                                ->required()
                                ->maxLength(100),

                            Forms\Components\TextInput::make('last_name')
                                ->label(__('Nume'))
                                ->required()
                                ->maxLength(100),

                            Forms\Components\TextInput::make('phone')
                                ->label(__('Telefon'))
                                ->tel()
                                ->maxLength(50),

                            Forms\Components\DatePicker::make('birth_date')
                                ->label(__('Data nașterii')),

                            Forms\Components\Select::make('gender')
                                ->label(__('Gen'))
                                ->options([
                                    'male' => __('Masculin'),
                                    'female' => __('Feminin'),
                                    'other' => __('Altul'),
                                ]),

                            Forms\Components\Select::make('locale')
                                ->label(__('Limbă'))
                                ->options([
                                    'en' => __('Engleză'),
                                    'ro' => __('Română'),
                                    'de' => __('Germană'),
                                    'fr' => __('Franceză'),
                                    'es' => __('Spaniolă'),
                                ]),
                        ])->columns(['default' => 1, 'md' => 3]),

                    // Separate from the personal details and closed by default.
                    SC\Section::make(__('Parolă nouă'))
                        ->description(__('Lasă gol ca să păstrezi parola actuală. Clientul nu primește email la schimbare.'))
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            Forms\Components\TextInput::make('new_password')
                                ->label(__('Parolă nouă'))
                                ->password()
                                ->revealable()
                                ->minLength(8)
                                ->dehydrated(false)
                                ->helperText(__('Lasă gol ca să păstrezi parola actuală. Parola nouă se aplică și contului de organizator / locație cu același email.')),

                            Forms\Components\TextInput::make('new_password_confirmation')
                                ->label(__('Confirmă parola'))
                                ->password()
                                ->revealable()
                                ->dehydrated(false)
                                ->same('new_password'),
                        ])->columns(2),

                    SC\Section::make(__('Adresă'))
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            Forms\Components\TextInput::make('address')
                                ->label(__('Stradă'))
                                ->maxLength(255)
                                ->columnSpanFull(),

                            Forms\Components\TextInput::make('city')
                                ->label(__('Oraș'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('state')
                                ->label(__('Stat / provincie'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('postal_code')
                                ->label(__('Cod poștal'))
                                ->maxLength(20),

                            Forms\Components\TextInput::make('country')
                                ->label(__('Cod țară'))
                                ->maxLength(2)
                                ->helperText(__('Cod ISO din 2 litere (ex. RO, US, DE)')),
                        ])->columns(2),

                    SC\Section::make(__('Preferințe notificări'))
                        ->description(__('Setările de notificare ale clientului'))
                        ->collapsible()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Toggle::make('settings.notification_preferences.reminders')
                                ->label(__('Mementouri eveniment'))
                                ->helperText(__('Primește un memento cu 24h înainte de eveniment'))
                                ->default(true),

                            Forms\Components\Toggle::make('settings.notification_preferences.newsletter')
                                ->label(__('Newsletter și oferte'))
                                ->helperText(__('Primește informații despre evenimente noi și oferte speciale'))
                                ->default(true),

                            Forms\Components\Toggle::make('settings.notification_preferences.favorites')
                                ->label(__('Actualizări favorite'))
                                ->helperText(__('Primește notificări când se apropie evenimentele favorite'))
                                ->default(true),

                            Forms\Components\Toggle::make('settings.notification_preferences.history')
                                ->label(__('Istoric navigare'))
                                ->helperText(__('Salvează evenimentele văzute pentru recomandări personalizate'))
                                ->default(true),

                            Forms\Components\Toggle::make('settings.notification_preferences.marketing')
                                ->label(__('Cookie-uri marketing'))
                                ->helperText(__('Permite afișarea de reclame personalizate'))
                                ->default(fn (?MarketplaceCustomer $record) => (bool) $record?->accepts_marketing),
                        ])->columns(['default' => 1, 'md' => 3]),

                    SC\Section::make(fn (?MarketplaceCustomer $record) => static::favoritesHeading($record))
                        ->description(__('Evenimente, artiști și locații favorite'))
                        ->collapsible()
                        ->collapsed()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Placeholder::make('watchlist_events_list')
                                ->label(__('Evenimente urmărite'))
                                ->content(fn ($record) => static::renderWatchlistEvents($record)),

                            Forms\Components\Placeholder::make('favorite_artists_list')
                                ->label(__('Artiști favoriți'))
                                ->content(fn ($record) => static::renderFavoriteArtists($record)),

                            Forms\Components\Placeholder::make('favorite_venues_list')
                                ->label(__('Locații favorite'))
                                ->content(fn ($record) => static::renderFavoriteVenues($record)),
                        ])
                        ->columns(1),
                ]),
                SC\Group::make()->columnSpan(['xl' => 1])->schema([
                    // Statistics (edit only)
                    SC\Section::make(__('Statistici'))
                        ->compact()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Placeholder::make('stats')
                                ->hiddenLabel()
                                ->content(fn (?MarketplaceCustomer $record) => self::renderStatistics($record)),
                        ]),

                    // Auto-detected city from order history. Separate from the
                    // editable Address section: read-only, driven by customers:detect-cities.
                    SC\Section::make(__('Oraș detectat'))
                        ->description(__('Determinat automat din istoricul de comenzi — ce orașe a frecventat pentru evenimente.'))
                        ->compact()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Placeholder::make('detected_city_summary')
                                ->hiddenLabel()
                                ->content(fn ($record) => static::renderDetectedCity($record))
                                ->columnSpanFull(),
                        ]),

                    // Saved payment methods (edit only)
                    SC\Section::make(__('Metode de plată'))
                        ->compact()
                        ->collapsible()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Placeholder::make('payment_methods_list')
                                ->hiddenLabel()
                                ->content(fn ($record) => self::renderPaymentMethods($record)),
                        ]),

                    // Meta info (edit only, collapsed)
                    SC\Section::make(__('Informații'))
                        ->compact()
                        ->collapsible()
                        ->collapsed()
                        ->visibleOn('edit')
                        ->schema([
                            Forms\Components\Placeholder::make('meta_info')
                                ->hiddenLabel()
                                ->content(fn (?MarketplaceCustomer $record) => self::renderMetaInfo($record)),
                        ]),
                ]),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Last order date, for the "Ultima activitate" column of guests.
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect([
                'last_order_at' => \App\Models\Order::selectRaw('MAX(created_at)')
                    ->whereColumn('orders.marketplace_customer_id', 'marketplace_customers.id'),
            ]))
            ->columns([
                // Name with e-mail and phone as the muted line; the separate columns stay in "Coloane".
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('Name'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                        ->where('first_name', 'ilike', "%{$search}%")
                        ->orWhere('last_name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%")))
                    ->sortable()
                    ->html()
                    ->formatStateUsing(function ($state, MarketplaceCustomer $record) {
                        $name = trim((string) $state) !== '' ? (string) $state : '—';
                        $initials = collect(preg_split('/\s+/u', trim((string) $state)))
                            ->filter(fn ($w) => mb_strlen($w) > 0)
                            ->take(2)
                            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                            ->implode('');
                        $source = $record->settings['imported_from'] ?? null;
                        $import = $source
                            ? ' <span class="ep-pill ep-pill--mute" title="' . e('Import: ' . $source) . '">' . e(__('Import')) . '</span>'
                            : '';
                        $sub = collect([$record->email, $record->phone])->filter()->map(fn ($v) => e($v))->implode(' | ');

                        return '<div class="ep-venue"><span class="ep-av ep-av--round" aria-hidden="true">' . e($initials !== '' ? $initials : '·') . '</span>'
                            . '<div style="min-width:0"><div class="ep-venue-name">' . e($name) . $import . '</div>'
                            . ($sub !== '' ? '<div class="ep-sub">' . $sub . '</div>' : '')
                            . '</div></div>';
                    })
                    ->toggleable(),

                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('phone')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Status + e-mail verification + account type as pills (the three columns they replace stay in "Coloane").
                Tables\Columns\TextColumn::make('account_state')
                    ->label(__('Stare'))
                    ->html()
                    ->state(function (MarketplaceCustomer $record): HtmlString {
                        [$label, $tone] = match ($record->status) {
                            'active' => [__('Activ'), 'ok'],
                            'suspended' => [__('Suspendat'), 'bad'],
                            default => [(string) $record->status, 'mute'],
                        };
                        $html = '<span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e($label) . '</span>';
                        $html .= $record->email_verified_at !== null
                            ? ' <span class="ep-pill ep-pill--ok">' . e(__('Email verificat')) . '</span>'
                            : ' <span class="ep-pill ep-pill--mute">' . e(__('Email neverificat')) . '</span>';
                        $html .= $record->isGuest()
                            ? ' <span class="ep-pill ep-pill--mute" title="' . e('Guest (no password)') . '">' . e(__('Oaspete')) . '</span>'
                            : ' <span class="ep-pill ep-pill--ok" title="Registered">' . e(__('Cu cont')) . '</span>';

                        return new HtmlString('<div class="ep-stare">' . $html . '</div>');
                    })
                    ->toggleable(),

                Tables\Columns\IconColumn::make('email_verified_at')
                    ->label(__('Verified'))
                    ->boolean()
                    ->trueIcon('heroicon-o-check-badge')
                    ->falseIcon('heroicon-o-x-circle')
                    ->getStateUsing(fn ($record) => $record->email_verified_at !== null)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('is_guest')
                    ->label(__('Type'))
                    ->boolean()
                    ->trueIcon('heroicon-o-user')
                    ->falseIcon('heroicon-o-user-circle')
                    ->trueColor('gray')
                    ->falseColor('success')
                    ->getStateUsing(fn ($record) => $record->isGuest())
                    ->tooltip(fn ($record) => $record->isGuest() ? 'Guest (no password)' : 'Registered')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                // Orders with the amount spent under it (Spent stays in "Coloane").
                Tables\Columns\TextColumn::make('total_orders')
                    ->label(__('Orders'))
                    ->numeric(decimalPlaces: 0, thousandsSeparator: '.')
                    ->description(fn (MarketplaceCustomer $record): string => number_format((float) $record->total_spent, 2, ',', '.') . ' RON')
                    ->sortable()
                    ->alignCenter()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('total_spent')
                    ->label(__('Spent'))
                    ->money('RON')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Last login with the registration date under it (Registered stays in "Coloane").
                // Accounts: last login. Guests (and accounts that never logged in): last order.
                Tables\Columns\TextColumn::make('last_login_at')
                    ->label(__('Ultima activitate'))
                    ->state(fn (MarketplaceCustomer $record) => $record->last_login_at ?? $record->last_order_at)
                    ->dateTime(timezone: MarketplaceTz::tz())
                    ->placeholder('—')
                    ->description(function (MarketplaceCustomer $record): ?string {
                        $kind = $record->last_login_at
                            ? __('autentificare')
                            : ($record->last_order_at ? __('ultima comandă') : null);
                        $registered = $record->created_at
                            ? __('Înregistrat') . ' ' . $record->created_at->copy()->setTimezone(MarketplaceTz::tz())->format('d.m.Y')
                            : null;

                        return implode(' · ', array_filter([$kind, $registered])) ?: null;
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        'COALESCE(last_login_at, (SELECT MAX(o.created_at) FROM orders o WHERE o.marketplace_customer_id = marketplace_customers.id)) '
                        . ($direction === 'asc' ? 'ASC' : 'DESC') . ' NULLS LAST'
                    ))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Registered'))
                    ->dateTime(timezone: MarketplaceTz::tz())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(
                fn (MarketplaceCustomer $record): string => static::getUrl('edit', ['record' => $record]),
            )
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => __('Active'),
                        'suspended' => __('Suspended'),
                    ]),

                Tables\Filters\TernaryFilter::make('email_verified')
                    ->label(__('Email Verified'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('email_verified_at'),
                        false: fn (Builder $query) => $query->whereNull('email_verified_at'),
                    ),

                Tables\Filters\TernaryFilter::make('is_guest')
                    ->label(__('Account Type'))
                    ->trueLabel(__('Guest Only'))
                    ->falseLabel(__('Registered Only'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('password'),
                        false: fn (Builder $query) => $query->whereNotNull('password'),
                    ),

                Tables\Filters\TernaryFilter::make('has_orders')
                    ->label(__('Has Orders'))
                    ->queries(
                        true: fn (Builder $query) => $query->where('total_orders', '>', 0),
                        false: fn (Builder $query) => $query->where('total_orders', 0),
                    ),

                Tables\Filters\TernaryFilter::make('accepts_marketing')
                    ->label(__('Marketing Consent')),

                Tables\Filters\TernaryFilter::make('imported')
                    ->label(__('Importat AmBilet'))
                    ->trueLabel(__('Doar importați'))
                    ->falseLabel(__('Doar noi'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereRaw(
                            DB::getDriverName() === 'pgsql'
                                ? "settings->>'imported_from' = ?"
                                : "JSON_EXTRACT(settings, '$.imported_from') = ?",
                            ['ambilet']
                        ),
                        false: fn (Builder $query) => $query->where(function (Builder $q) {
                            $q->whereNull('settings')
                                ->orWhereRaw(
                                    DB::getDriverName() === 'pgsql'
                                        ? "settings->>'imported_from' IS NULL"
                                        : "JSON_EXTRACT(settings, '$.imported_from') IS NULL"
                                );
                        }),
                    ),
            ])
            ->recordActions([
                // The row opens the edit page; everything else sits in one menu.
                \Filament\Actions\ActionGroup::make([
                    Action::make('login_as')
                        ->label(__('Login as'))
                        ->icon('heroicon-o-arrow-right-on-rectangle')
                        ->color('warning')
                        ->url(fn ($record) => url('/marketplace/marketplace-customers/' . $record->id . '/login-as'), shouldOpenInNewTab: true),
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
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) {
            return null;
        }

        return static::getModel()::where('marketplace_client_id', $marketplace->id)->count();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketplaceCustomers::route('/'),
            'create' => Pages\CreateMarketplaceCustomer::route('/create'),
            'view' => Pages\ViewMarketplaceCustomer::route('/{record}'),
            'edit' => Pages\EditMarketplaceCustomer::route('/{record}/edit'),
        ];
    }

    /** "Favorite" section heading with the counts, so the closed section still tells something. */
    protected static function favoritesHeading(?MarketplaceCustomer $record): string
    {
        $heading = __('Favorite');
        if (! $record) {
            return $heading;
        }

        $e = $record->watchlistEvents->count();
        $a = $record->favoriteArtists->count();
        $v = $record->favoriteVenues->count();

        $parts = [
            $e === 1 ? __('1 eveniment') : __(':n evenimente', ['n' => $e]),
            $a === 1 ? __('1 artist') : __(':n artiști', ['n' => $a]),
            $v === 1 ? __('1 locație') : __(':n locații', ['n' => $v]),
        ];

        return $heading . ' (' . implode(' · ', $parts) . ')';
    }

    protected static function renderStatistics(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('');

        $lastLogin = $record->last_login_at?->diffForHumans() ?? __('Niciodată');
        $registered = MarketplaceTz::fmt($record->created_at, 'd M Y', $record->marketplaceClient ?? null, fallback: '-');

        return new HtmlString(
            '<div class="ep-cu-rows">'
            . '<div class="ep-cu-row"><span>' . e(__('Comenzi')) . '</span><span>' . e((string) $record->total_orders) . '</span></div>'
            . '<div class="ep-cu-row"><span>' . e(__('Total cheltuit')) . '</span><span>' . e(number_format((float) $record->total_spent, 2)) . ' RON</span></div>'
            . '<div class="ep-cu-row"><span>' . e(__('Ultimul login')) . '</span><span>' . e($lastLogin) . '</span></div>'
            . '<div class="ep-cu-row"><span>' . e(__('Înregistrat')) . '</span><span>' . e($registered) . '</span></div>'
            . '</div>'
        );
    }

    protected static function renderDetectedCity(?MarketplaceCustomer $record): HtmlString
    {
        $loc = data_get($record?->settings, 'detected_location');
        if (!is_array($loc) || empty($loc['distribution'])) {
            return new HtmlString(
                '<div class="ep-cu-hint">' . e(__('Niciun oraș detectat încă. Rulează')) . ' <code class="ep-cu-code">php artisan customers:detect-cities --marketplace=' . e((string) ($record?->marketplace_client_id ?? '1')) . '</code> ' . e(__('sau folosește „Re-detectează oraș” din meniul „Mai multe”.')) . '</div>'
            );
        }

        $determined = $loc['determined_city'] ?? null;
        $determinedAt = $loc['determined_at'] ?? null;

        // Defensive translate in case an older payload still has the raw
        // Translatable JSON {"ro":"...","en":"..."}.
        $translate = function ($raw): string {
            $raw = (string) $raw;
            if ($raw !== '' && $raw[0] === '{') {
                $d = json_decode($raw, true);
                if (is_array($d) && !empty($d)) {
                    return (string) ($d['ro'] ?? $d['en'] ?? reset($d));
                }
            }
            return $raw ?: '?';
        };
        $determined = $determined ? $translate($determined) : null;

        $head = $determined
            ? '<div class="ep-cu-city">' . e($determined) . '</div>'
            : '<div class="ep-cu-hint">' . e(__('Niciun oraș peste pragul de 85% — vezi distribuția.')) . '</div>';

        $bar = '<div class="ep-cu-bar">';
        $legend = [];
        $i = 0;
        foreach ($loc['distribution'] as $entry) {
            $name = $translate($entry['city_name'] ?? '?');
            $orders = (int) ($entry['orders'] ?? 0);
            $pct = (float) ($entry['pct'] ?? 0);
            $width = max(1, min(100, $pct));
            $bar .= '<span class="ep-cu-seg ep-cu-seg--' . ($i % 4) . '" style="width:' . $width . '%" title="' . e($name) . '"></span>';
            $legend[] = e($name) . ' ' . number_format($pct, 0) . '% (' . $orders . ')';
            $i++;
        }
        $bar .= '</div>';

        $footer = $determinedAt
            ? '<div class="ep-cu-hint">' . e(__('Ultima detectare')) . ': ' . e(\Carbon\Carbon::parse($determinedAt)->format('d.m.Y H:i')) . '</div>'
            : '';

        return new HtmlString($head . $bar . '<div class="ep-cu-hint">' . implode(' · ', $legend) . '</div>' . $footer);
    }

    protected static function renderPaymentMethods(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('<div class="ep-cu-hint">' . e(__('Salvează mai întâi înregistrarea.')) . '</div>');

        $paymentMethods = $record->activePaymentMethods;

        if ($paymentMethods->isEmpty()) {
            return new HtmlString('<div class="ep-cu-hint">' . e(__('Nicio metodă de plată salvată.')) . '</div>');
        }

        $html = '<div class="ep-cu-rows">';
        foreach ($paymentMethods as $pm) {
            $brand = ucfirst($pm->card_brand ?? 'Card');
            $pills = '';
            if ($pm->is_default) {
                $pills .= ' <span class="ep-cu-pill ep-cu-pill--info">' . e(__('Implicit')) . '</span>';
            }
            if ($pm->isExpired()) {
                $pills .= ' <span class="ep-cu-pill ep-cu-pill--bad">' . e(__('Expirat')) . '</span>';
            }

            $html .= '<div class="ep-cu-row"><span class="ep-cu-pm"><strong>' . e($brand) . ' •••• ' . e((string) $pm->card_last_four) . '</strong>'
                . '<small>' . e(__('Expiră')) . ' ' . e($pm->expiry_date ?? 'N/A') . '</small></span><span>' . $pills . '</span></div>';
        }

        return new HtmlString($html . '</div>');
    }

    /** Name of a related record that may be stored as a translatable array. */
    protected static function favoriteLabel($value): string
    {
        return (string) (is_array($value) ? ($value['ro'] ?? $value['en'] ?? reset($value)) : $value);
    }

    protected static function renderWatchlistEvents(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('-');

        $events = $record->watchlistEvents;

        if ($events->isEmpty()) {
            return new HtmlString('<div class="ep-cu-hint">' . e(__('Niciun eveniment urmărit.')) . '</div>');
        }

        $html = '<div class="ep-cu-rows">';
        foreach ($events->take(10) as $event) {
            $title = is_array($event->title) ? ($event->title['en'] ?? $event->title['ro'] ?? reset($event->title)) : $event->title;
            $date = $event->event_date ? \Carbon\Carbon::parse($event->event_date)->format('d M Y') : '';
            $html .= '<div class="ep-cu-row"><span class="ep-cu-strong">' . e($title) . '</span><span>' . e($date) . '</span></div>';
        }
        $html .= '</div>';

        if ($events->count() > 10) {
            $html .= '<div class="ep-cu-hint">+ ' . ($events->count() - 10) . ' ' . e(__('în plus')) . '</div>';
        }

        return new HtmlString($html);
    }

    protected static function renderFavoriteArtists(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('-');

        $artists = $record->favoriteArtists;

        if ($artists->isEmpty()) {
            return new HtmlString('<div class="ep-cu-hint">' . e(__('Niciun artist favorit.')) . '</div>');
        }

        $html = '<div class="ep-cu-chips">';
        foreach ($artists->take(20) as $artist) {
            $html .= '<span class="ep-cu-chip">' . e(static::favoriteLabel($artist->name)) . '</span>';
        }
        if ($artists->count() > 20) {
            $html .= '<span class="ep-cu-hint">+ ' . ($artists->count() - 20) . ' ' . e(__('în plus')) . '</span>';
        }

        return new HtmlString($html . '</div>');
    }

    protected static function renderFavoriteVenues(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('-');

        $venues = $record->favoriteVenues;

        if ($venues->isEmpty()) {
            return new HtmlString('<div class="ep-cu-hint">' . e(__('Nicio locație favorită.')) . '</div>');
        }

        $html = '<div class="ep-cu-chips">';
        foreach ($venues->take(20) as $venue) {
            $name = static::favoriteLabel($venue->name);
            $city = $venue->city ?? '';
            $html .= '<span class="ep-cu-chip">' . e($city ? "{$name} ({$city})" : $name) . '</span>';
        }
        if ($venues->count() > 20) {
            $html .= '<span class="ep-cu-hint">+ ' . ($venues->count() - 20) . ' ' . e(__('în plus')) . '</span>';
        }

        return new HtmlString($html . '</div>');
    }

    protected static function renderMetaInfo(?MarketplaceCustomer $record): HtmlString
    {
        if (!$record) return new HtmlString('');

        $createdAt = MarketplaceTz::fmt($record->created_at, 'd M Y H:i', $record->marketplaceClient ?? null, fallback: '-');
        $updatedAt = $record->updated_at?->diffForHumans() ?? '-';
        $lastLogin = $record->last_login_at?->diffForHumans() ?? __('Niciodată');

        return new HtmlString(
            '<div class="ep-cu-rows">'
            . '<div class="ep-cu-row"><span>' . e(__('Creat')) . '</span><span>' . e($createdAt) . '</span></div>'
            . '<div class="ep-cu-row"><span>' . e(__('Actualizat')) . '</span><span>' . e($updatedAt) . '</span></div>'
            . '<div class="ep-cu-row"><span>' . e(__('Ultimul login')) . '</span><span>' . e($lastLogin) . '</span></div>'
            . '<div class="ep-cu-row"><span>ID</span><span class="ep-cu-mono">' . e((string) $record->id) . '</span></div>'
            . '</div>'
        );
    }
}
