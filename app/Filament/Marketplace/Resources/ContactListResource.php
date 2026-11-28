<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\ContactListResource\Pages;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceContactList;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceEventCategory;
use App\Support\MarketplaceTz;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Get as SGet;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Filament\Actions\EditAction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;

class ContactListResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceContactList::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-queue-list';
    protected static \UnitEnum|string|null $navigationGroup = 'Communications';
    protected static ?int $navigationSort = 3;
    protected static ?string $navigationLabel = 'Contact Lists';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        // Get categories for the marketplace
        $categories = MarketplaceEventCategory::where('marketplace_client_id', $marketplace?->id)
            ->where('is_visible', true)
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn ($cat) => [$cat->id => $cat->getLocalizedName()])
            ->toArray();

        // Get unique cities from customers
        $cities = MarketplaceCustomer::where('marketplace_client_id', $marketplace?->id)
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city', 'city')
            ->toArray();

        // Get unique states from customers
        $states = MarketplaceCustomer::where('marketplace_client_id', $marketplace?->id)
            ->whereNotNull('state')
            ->where('state', '!=', '')
            ->distinct()
            ->orderBy('state')
            ->pluck('state', 'state')
            ->toArray();

        // Detected-city dropdown source — marketplace_cities by id, with
        // Translatable name decoded so the operator sees "București" /
        // "Cluj-Napoca" instead of '{"ro":"...","en":"..."}'. The rule
        // lives_in_city stores the city_id and matches against
        // settings.detected_location.determined_city_id on customers.
        $marketplaceCities = \App\Models\MarketplaceCity::query()
            ->where('marketplace_client_id', $marketplace?->id)
            ->get(['id', 'name'])
            ->mapWithKeys(function ($c) {
                $name = is_array($c->name)
                    ? ($c->name['ro'] ?? $c->name['en'] ?? reset($c->name) ?: '?')
                    : (string) $c->name;
                return [$c->id => $name];
            })
            ->sort()
            ->toArray();

        $isCreate = $schema->getLivewire() instanceof Pages\CreateContactList;

        // Lista noua: detaliile intai, pe toata latimea. La editare: reguli / abonati
        // in stanga, detaliile in dreapta.
        $details = SC\Section::make(__('Detalii listă'))
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255),

                Forms\Components\Textarea::make('description')
                    ->label(__('Description'))
                    ->rows(3)
                    ->maxLength(500),

                Forms\Components\ToggleButtons::make('list_type')
                    ->label(__('List Type'))
                    ->options([
                        'manual' => __('Manual'),
                        'dynamic' => __('Dynamic (Rule-based)'),
                    ])
                    ->icons([
                        'manual' => 'heroicon-o-user-plus',
                        'dynamic' => 'heroicon-o-cog-6-tooth',
                    ])
                    ->default('manual')
                    ->inline()
                    ->live(),

                Forms\Components\Toggle::make('is_active')
                    ->label(__('Active'))
                    ->default(true),
            ]);

        $rules = SC\Section::make(__('Reguli'))
            ->description(__('Clienții adăugați automat în listă trebuie să îndeplinească toate condițiile (ȘI).'))
            ->schema([
                Forms\Components\Repeater::make('rules')
                    ->hiddenLabel()
                    ->schema([
                        Forms\Components\Select::make('type')
                            ->label(__('Condition'))
                            ->options(static::ruleTypeOptions())
                            ->required()
                            ->live()
                            ->columnSpan(2),

                        // Operator for purchase count
                        Forms\Components\Select::make('operator')
                            ->label(__('Operator'))
                            ->options([
                                'equals' => __('Equals'),
                                'greater_than' => __('Greater than'),
                                'less_than' => __('Less than'),
                                'greater_or_equal' => __('Greater or equal'),
                                'less_or_equal' => __('Less or equal'),
                            ])
                            ->default('greater_or_equal')
                            ->visible(fn (SGet $get) => in_array($get('type'), ['purchase_count']))
                            ->columnSpan(1),

                        // Numeric value for purchase count and age
                        Forms\Components\TextInput::make('value')
                            ->label(__('Value'))
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->visible(fn (SGet $get) => in_array($get('type'), [
                                'purchase_count',
                                'age_less_than',
                                'age_equals',
                                'age_greater_than',
                            ]))
                            ->columnSpan(1),

                        // Genre is matched against the event tags
                        Forms\Components\TextInput::make('value')
                            ->label(__('Gen (etichetă de eveniment)'))
                            ->live(onBlur: true)
                            ->visible(fn (SGet $get) => $get('type') === 'purchased_genre')
                            ->columnSpan(2),

                        // Category selector
                        Forms\Components\Select::make('value')
                            ->label(__('Category'))
                            ->options($categories)
                            ->searchable()
                            ->live()
                            ->visible(fn (SGet $get) => $get('type') === 'purchased_category')
                            ->columnSpan(2),

                        // City selector
                        Forms\Components\Select::make('value')
                            ->label(__('City'))
                            ->options($cities)
                            ->searchable()
                            ->live()
                            ->visible(fn (SGet $get) => $get('type') === 'city')
                            ->columnSpan(2),

                        // Detected-city selector — id => localized
                        // name pairs from marketplace_cities, so the
                        // rule stores the stable FK and survives a
                        // city rename. Distinct from the "city"
                        // string field above, which targets the
                        // manual address column.
                        Forms\Components\Select::make('value')
                            ->label(__('Auto-detected city'))
                            ->options($marketplaceCities)
                            ->searchable()
                            ->live()
                            ->helperText(__('Folosește orașul determinat din istoricul de comenzi (rulează customers:detect-cities pe marketplace întâi).'))
                            ->visible(fn (SGet $get) => $get('type') === 'lives_in_city')
                            ->columnSpan(2),

                        // State selector
                        Forms\Components\Select::make('value')
                            ->label(__('State/Region'))
                            ->options($states)
                            ->searchable()
                            ->live()
                            ->visible(fn (SGet $get) => $get('type') === 'state')
                            ->columnSpan(2),
                    ])
                    ->columns(4)
                    ->addActionLabel(__('Add Condition'))
                    ->reorderable(false)
                    ->defaultItems(0),

                Forms\Components\Placeholder::make('sync_info')
                    ->hiddenLabel()
                    ->content(new HtmlString('<div class="ep-cl-hint">' . e(__('Regulile se aplică la salvare. Lista se sincronizează și automat, periodic.')) . '</div>')),
            ])
            ->visible(fn (SGet $get) => $get('list_type') === 'dynamic');

        $subscribers = SC\Section::make(__('Subscribers'))
            ->schema([
                Forms\Components\Select::make('add_subscribers')
                    ->label(__('Add Customers to List'))
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search) {
                        $marketplace = static::getMarketplaceClient();

                        return static::searchCustomers(MarketplaceCustomer::where('marketplace_client_id', $marketplace?->id), $search)
                            ->limit(20)
                            ->get()
                            ->pluck('email', 'id');
                    })
                    ->getOptionLabelsUsing(function (array $values) {
                        return MarketplaceCustomer::whereIn('id', $values)
                            ->get()
                            ->mapWithKeys(fn ($c) => [$c->id => "{$c->full_name} <{$c->email}>"]);
                    })
                    ->helperText(__('Search and select customers to add to this list')),
            ])
            ->visible(fn (SGet $get, $record) => $get('list_type') === 'manual' && $record !== null);

        if ($isCreate) {
            return $schema->components([
                SC\Group::make([$details, $rules])->columnSpanFull(),
            ]);
        }

        return $schema->components([
            Forms\Components\Placeholder::make('list_stats')
                ->hiddenLabel()
                ->columnSpanFull()
                ->visible(fn ($record) => $record !== null)
                ->content(fn ($record, SGet $get) => static::listStats($record, (string) $get('list_type'), $get('rules') ?? [])),

            SC\Grid::make(['default' => 1, 'lg' => 3])
                ->columnSpanFull()
                ->schema([
                    SC\Group::make([$rules, $subscribers])->columnSpan(['default' => 1, 'lg' => 2]),
                    SC\Group::make([$details])->columnSpan(['default' => 1, 'lg' => 1]),
                ]),
        ]);
    }

    /** Match email / first name / last name regardless of letter case. */
    public static function searchCustomers(Builder $query, string $search): Builder
    {
        $needle = '%' . mb_strtolower(trim($search)) . '%';

        return $query->where(function (Builder $q) use ($needle) {
            $q->whereRaw('unaccent(LOWER(email)) LIKE unaccent(?)', [$needle])
                ->orWhereRaw('unaccent(LOWER(first_name)) LIKE unaccent(?)', [$needle])
                ->orWhereRaw('unaccent(LOWER(last_name)) LIKE unaccent(?)', [$needle]);
        });
    }

    /** Condition types, grouped. Must cover every type the model knows how to apply. */
    protected static function ruleTypeOptions(): array
    {
        return [
            __('Newsletter') => [
                'newsletter_subscribed' => __('Subscribed to newsletter'),
                'newsletter_unsubscribed' => __('Not subscribed (accepts_marketing=false)'),
                'has_actively_unsubscribed' => __('Actively unsubscribed (clicked unsubscribe link)'),
                'is_stale_no_opens' => __('Stale: received newsletter but never opened (48h cooldown)'),
                'is_stale_no_clicks' => __('Stale: received newsletter but never clicked (96h cooldown)'),
            ],
            __('Purchases') => [
                'has_purchases' => __('Has made at least one purchase'),
                'has_failed_purchase_attempt' => __('Tried to buy but never succeeded (remarketing)'),
                'purchase_count' => __('Number of purchases'),
                'purchased_category' => __('Purchased from category'),
                'purchased_genre' => __('Purchased from genre'),
            ],
            __('Account') => [
                'has_no_account' => __('Has no registered account (guest only)'),
                'has_account' => __('Has a registered account'),
                'no_account_or_unsubscribed' => __('No account OR not subscribed (re-engagement)'),
            ],
            __('Tip contact') => [
                'is_organizer' => __('Este organizator de evenimente'),
                'is_artist' => __('Este artist (are cont de artist)'),
                'is_venue_contact' => __('Este contact de locație'),
            ],
            __('Support') => [
                'has_refund_request' => __('Has requested refund'),
            ],
            __('Location') => [
                'city' => __('Lives in city (manual address field)'),
                'lives_in_city' => __('Lives in city (auto-detected from orders)'),
                'state' => __('Lives in state/region'),
            ],
            __('Demographics') => [
                'age_less_than' => __('Age less than'),
                'age_equals' => __('Age equals'),
                'age_greater_than' => __('Age greater than'),
            ],
        ];
    }

    /** The numbers of a list, in one place at the top of the edit page. */
    protected static function listStats(?MarketplaceContactList $record, string $type, array $rules): ?HtmlString
    {
        if (! $record) {
            return null;
        }

        $fmt = fn (int $n) => number_format($n, 0, ',', '.');
        $tile = fn (string $label, string $value, string $tone = '') => '<div><div class="ep-cl-k">' . e($label) . '</div><div class="ep-cl-v ' . $tone . '">' . e($value) . '</div></div>';

        $tiles = [$tile(__('Abonați activi în listă'), $fmt($record->activeSubscribers()->count()))];
        $note = '';

        if ($type === 'dynamic') {
            // Numarul urmareste conditiile din formular, chiar nesalvate.
            $matching = __('Nicio condiție');
            if (! empty($rules)) {
                $probe = clone $record;
                $probe->rules = $rules;
                $probe->list_type = 'dynamic';
                try {
                    $matching = $fmt($probe->buildMatchingCustomersQuery()->count());
                } catch (\Throwable $e) {
                    $matching = __('Condiții invalide');
                }
            }
            $tiles[] = $tile(__('Corespund regulilor acum'), $matching, 'ep-cl-v--ok');
            $tiles[] = $tile(__('Ultima sincronizare'), $record->last_synced_at ? $record->last_synced_at->diffForHumans() : __('niciodată'));
            $note = '<div class="ep-cl-hint ep-cl-note">' . e(__('Sincronizarea adaugă clienții care corespund; nu îi scoate pe cei care nu mai corespund și nu îi readaugă pe cei dezabonați sau scoși manual. De aici diferența dintre cele două numere.')) . '</div>';
        }

        return new HtmlString('<div class="ep-cl-stats"><div class="ep-cl-tiles" style="grid-template-columns:repeat(' . count($tiles) . ',minmax(0,1fr))">' . implode('', $tiles) . '</div>' . $note . '</div>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Listă'))
                    ->html()
                    ->state(function (MarketplaceContactList $record): string {
                        $dynamic = $record->list_type === 'dynamic';
                        $html = '<div class="ep-cm-title"><span>' . e($record->name) . '</span>'
                            . '<span class="ep-pill ' . ($dynamic ? 'ep-pill--info' : 'ep-pill--mute') . '">' . e($dynamic ? __('Dinamică') : __('Manuală')) . '</span></div>';
                        if (filled($record->description)) {
                            $html .= '<div class="ep-sub ep-cm-clip">' . e($record->description) . '</div>';
                        }

                        return $html;
                    })
                    ->searchable(['name'])
                    ->sortable(['name']),

                Tables\Columns\TextColumn::make('active_subscribers_count')
                    ->counts('activeSubscribers')
                    ->label(__('Subscribers'))
                    ->alignEnd()
                    ->weight('bold')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', '.')),

                Tables\Columns\TextColumn::make('last_synced_at')
                    ->label(__('Last Sync'))
                    ->dateTime('d.m.Y H:i', timezone: MarketplaceTz::tz())
                    ->description(fn (MarketplaceContactList $record) => $record->last_synced_at?->diffForHumans())
                    ->extraAttributes(['class' => 'ep-nowrap'])
                    ->sortable()
                    ->placeholder(__('Never'))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Stare'))
                    ->html()
                    ->state(fn (MarketplaceContactList $record): string => $record->is_active
                        ? '<span class="ep-pill ep-pill--ok"><span class="ep-dot"></span>' . e(__('Activă')) . '</span>'
                        : '<span class="ep-pill ep-pill--mute">' . e(__('Inactivă')) . '</span>'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Creată la'))
                    ->dateTime('d.m.Y H:i', timezone: MarketplaceTz::tz())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Active')),

                Tables\Filters\SelectFilter::make('list_type')
                    ->label(__('Type'))
                    ->options([
                        'manual' => __('Manual'),
                        'dynamic' => __('Dynamic'),
                    ]),
            ])
            ->recordActions([
                Action::make('manage_subscribers')
                    ->label(__('Abonați'))
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->button()
                    ->outlined()
                    ->url(fn ($record) => static::getUrl('subscribers', ['record' => $record])),

                Action::make('sync')
                    ->label(__('Sync subscribers'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip(__('Sync subscribers'))
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->isDynamic())
                    ->action(function ($record) {
                        $added = $record->syncSubscribers();
                        \Filament\Notifications\Notification::make()
                            ->title(__('Sync Complete'))
                            ->body(__(':count abonați noi adăugați.', ['count' => $added]))
                            ->success()
                            ->send();
                    }),

                EditAction::make()->iconButton()->color('gray')->tooltip(__('Editează')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContactLists::route('/'),
            'create' => Pages\CreateContactList::route('/create'),
            'edit' => Pages\EditContactList::route('/{record}/edit'),
            'subscribers' => Pages\ManageSubscribers::route('/{record}/subscribers'),
        ];
    }
}
