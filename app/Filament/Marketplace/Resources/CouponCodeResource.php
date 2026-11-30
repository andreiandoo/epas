<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\CouponCodeResource\Pages;
use App\Models\Coupon\CouponCode;
use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\TicketType;
use BackedEnum;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkAction;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Illuminate\Database\Eloquent\Collection;

class CouponCodeResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = CouponCode::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Coupon Codes';

    protected static ?string $navigationParentItem = 'Coupon Campaigns';

    // Super Administrator keeps Coupon Codes nested under Coupon Campaigns.
    // For Administrator / Moderator (who no longer see Microservices), surface
    // Coupon Codes at the top level — in place of the hidden Microservices item.
    public static function getNavigationParentItem(): ?string
    {
        return auth('marketplace_admin')->user()?->isSuperAdmin() ? 'Coupon Campaigns' : null;
    }

    protected static \UnitEnum|string|null $navigationGroup = 'Tools';

    protected static ?int $navigationSort = 15;

    protected static ?string $modelLabel = 'Coupon Code';

    protected static ?string $pluralModelLabel = 'Coupon Codes';

    protected static ?string $slug = 'coupon-codes-list';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplaceClientId);
    }

        public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('coupon-codes');
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Section::make(__('Code Information'))
                    ->schema([
                        Forms\Components\TextInput::make('code')
                            ->label(__('Code'))
                            ->required()
                            ->maxLength(50)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: function (\Illuminate\Validation\Rules\Unique $rule) {
                                    $client = static::getMarketplaceClient();
                                    return $rule
                                        ->where('marketplace_client_id', $client?->id)
                                        ->withoutTrashed();
                                },
                            )
                            ->formatStateUsing(fn ($state) => strtoupper((string) $state))
                            ->dehydrateStateUsing(fn ($state) => strtoupper((string) $state)),

                        Forms\Components\Select::make('campaign_id')
                            ->label(__('Campaign'))
                            ->relationship(
                                'campaign',
                                'name',
                                modifyQueryUsing: fn ($query) => $query->where('marketplace_client_id', $marketplace?->id)
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->getTranslation('name', app()->getLocale()) ?? ($record->name[app()->getLocale()] ?? ($record->name['en'] ?? array_values((array) $record->name)[0] ?? 'Untitled')))
                            ->searchable()
                            ->preload(),

                        Forms\Components\Select::make('status')
                            ->options([
                                'active' => __('Active'),
                                'disabled' => __('Inactive'),
                                'exhausted' => __('Exhausted'),
                                'expired' => __('Expired'),
                            ])
                            ->default('active')
                            ->required(),
                    ])->columns(3),

                SC\Section::make(__('Event & Ticket Targeting'))
                    ->extraAttributes(['style' => 'overflow: visible;'])
                    ->schema([
                        Forms\Components\Select::make('marketplace_organizer_id')
                            ->label(__('Organizer'))
                            ->options(function () use ($marketplace) {
                                return MarketplaceOrganizer::where('marketplace_client_id', $marketplace?->id)
                                    ->orderBy('name')
                                    ->pluck('name', 'id');
                            })
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Set $set) {
                                $set('applicable_events', []);
                                $set('applicable_ticket_types', []);
                            }),

                        Forms\Components\Select::make('applicable_events')
                            ->label(__('Events'))
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->options(function (Get $get) use ($marketplace) {
                                $query = Event::where('marketplace_client_id', $marketplace?->id);

                                $organizerId = $get('marketplace_organizer_id');
                                if ($organizerId) {
                                    $query->where('marketplace_organizer_id', $organizerId);
                                }

                                return $query->orderBy('event_date', 'desc')
                                    ->get()
                                    ->mapWithKeys(fn ($event) => [
                                        $event->id => $event->getTranslation('title', app()->getLocale()) ?? $event->title,
                                    ]);
                            })
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $set('applicable_ticket_types', []);

                                if (!empty($state)) {
                                    $organizerIds = Event::whereIn('id', $state)
                                        ->distinct()
                                        ->pluck('marketplace_organizer_id')
                                        ->filter()
                                        ->unique();

                                    if ($organizerIds->count() === 1) {
                                        $set('marketplace_organizer_id', $organizerIds->first());
                                    }
                                }
                            })
                            ->helperText(__('Select events this code applies to. Leave empty for all events.')),

                        Forms\Components\Select::make('applicable_ticket_types')
                            ->label(__('Ticket Types'))
                            ->multiple()
                            ->searchable()
                            ->options(function (Get $get) {
                                $eventIds = $get('applicable_events');
                                if (empty($eventIds)) {
                                    return [];
                                }

                                return TicketType::whereIn('event_id', $eventIds)
                                    ->with('event')
                                    ->get()
                                    ->mapWithKeys(fn ($tt) => [
                                        $tt->id => ($tt->event?->getTranslation('title', app()->getLocale()) ?? '') . ' — ' . $tt->name,
                                    ]);
                            })
                            ->visible(fn (Get $get) => !empty($get('applicable_events')))
                            ->helperText(__('Leave empty to apply to all ticket types of selected events.')),
                    ])->columns(3),

                SC\Section::make(__('Discount'))
                    ->schema([
                        Forms\Components\Select::make('discount_type')
                            ->options([
                                'percentage' => __('Percentage'),
                                'fixed_amount' => __('Fixed Amount'),
                                'free_shipping' => __('Free Shipping'),
                            ])
                            ->default('percentage')
                            ->required(),

                        Forms\Components\TextInput::make('discount_value')
                            ->label(__('Discount Value'))
                            ->numeric()
                            ->required()
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Percentage (10 = 10%) or fixed amount'),

                        Forms\Components\TextInput::make('max_discount_amount')
                            ->label(__('Max Discount'))
                            ->numeric()
                            ->prefix('€')
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Cap for percentage discounts'),

                        Forms\Components\TextInput::make('min_purchase_amount')
                            ->label(__('Min. Purchase'))
                            ->numeric()
                            ->prefix('€'),
                    ])->columns(4),

                SC\Section::make(__('Usage Limits'))
                    ->schema([
                        Forms\Components\TextInput::make('max_uses_total')
                            ->label(__('Max Uses (Total)'))
                            ->numeric()
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Leave empty for unlimited'),

                        Forms\Components\TextInput::make('max_uses_per_user')
                            ->label(__('Max Uses (Per User)'))
                            ->numeric()
                            ->default(1),

                        Forms\Components\TextInput::make('current_uses')
                            ->label(__('Current Uses'))
                            ->numeric()
                            ->default(0)
                            ->disabled(),
                    ])->columns(3),

                SC\Section::make(__('Schedule'))
                    ->schema([
                        Forms\Components\DateTimePicker::make('starts_at')
                            ->label(__('Valid From')),

                        Forms\Components\DateTimePicker::make('expires_at')
                            ->label(__('Expires At')),
                    ])->columns(2),

                SC\Section::make(__('Options'))
                    ->schema([
                        Forms\Components\Toggle::make('is_public')
                            ->label(__('Public Code'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Show in public listings'),

                        Forms\Components\Toggle::make('first_purchase_only')
                            ->label(__('First Purchase Only')),

                        Forms\Components\Toggle::make('combinable')
                            ->label(__('Combinable'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Can be combined with other codes'),
                    ])->columns(3),

                // Audit log — afișat doar pe edit/view (record există); arată
                // cine a creat codul + istoricul de editări cu IP + device.
                SC\Section::make(__('Audit log'))
                    ->description(__('Cine, când și de pe ce dispozitiv a creat / modificat acest cod'))
                    ->collapsible()
                    ->collapsed(false)
                    ->schema([
                        Forms\Components\Placeholder::make('audit_log_html')
                            ->label('')
                            ->content(fn ($record) => $record
                                ? new \Illuminate\Support\HtmlString(
                                    view('filament.marketplace.coupon-audit-log', ['record' => $record])->render()
                                )
                                : ''),
                    ])
                    ->visible(fn ($record) => $record !== null),
            ]);
    }

    /** @var array<int, string> titlurile evenimentelor, încărcate o dată pe request */
    protected static array $eventTitleCache = [];

    protected static function eventNamesFor(array $eventIds, $livewire = null): string
    {
        $wanted = array_map('intval', $eventIds);
        $missing = array_diff($wanted, array_keys(self::$eventTitleCache));

        if ($missing) {
            // încărcăm dintr-o dată evenimentele tuturor rândurilor paginii
            try {
                if ($livewire && method_exists($livewire, 'getTableRecords')) {
                    foreach ($livewire->getTableRecords() as $r) {
                        foreach (($r->applicable_events ?? []) as $id) {
                            $missing[] = (int) $id;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // rămân doar id-urile rândului curent
            }
            $missing = array_values(array_unique(array_diff($missing, array_keys(self::$eventTitleCache))));

            $found = Event::whereIn('id', $missing)->get()->keyBy('id');
            foreach ($missing as $id) {
                $e = $found->get($id);
                self::$eventTitleCache[$id] = $e
                    ? (string) (is_array($e->title)
                        ? ($e->title['ro'] ?? $e->title['en'] ?? reset($e->title) ?: '')
                        : ($e->title ?? ''))
                    : '';
            }
        }

        // ordinea din get() era cea din baza de date (după id)
        $ids = array_values(array_unique($wanted));
        sort($ids);
        return collect($ids)->map(fn ($id) => self::$eventTitleCache[$id] ?? '')->filter()->implode(', ');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->fontFamily('mono')
                    ->description(fn ($record) => $record->source === 'organizer' ? __('Organizator') : null)
                    ->copyable(),

                Tables\Columns\TextColumn::make('event_name')
                    ->label(__('Eveniment'))
                    ->getStateUsing(function ($record, $livewire) {
                        $eventIds = $record->applicable_events ?? [];
                        if (empty($eventIds)) {
                            return 'Toate';
                        }
                        return static::eventNamesFor($eventIds, $livewire);
                    })
                    ->limit(30)
                    ->tooltip(function ($record, $livewire) {
                        $eventIds = $record->applicable_events ?? [];
                        if (empty($eventIds)) return null;
                        return static::eventNamesFor($eventIds, $livewire);
                    })
                    ->placeholder(__('Toate evenimentele')),

                Tables\Columns\TextColumn::make('organizer_name')
                    ->label(__('Organizator'))
                    ->getStateUsing(function ($record) {
                        // Try direct column first
                        if ($record->marketplace_organizer_id) {
                            return MarketplaceOrganizer::where('id', $record->marketplace_organizer_id)->value('name');
                        }
                        // Fallback: derive from events
                        $eventIds = $record->applicable_events ?? [];
                        if (empty($eventIds)) {
                            return null;
                        }
                        $organizerIds = Event::whereIn('id', array_map('intval', $eventIds))
                            ->pluck('marketplace_organizer_id')
                            ->filter()
                            ->unique();
                        return MarketplaceOrganizer::whereIn('id', $organizerIds)
                            ->pluck('name')
                            ->implode(', ');
                    })
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('discount_display')
                    ->label(__('Discount'))
                    ->getStateUsing(function ($record) {
                        if ($record->discount_type === 'percentage') {
                            return $record->discount_value . '%';
                        }
                        if ($record->discount_type === 'fixed_amount') {
                            return number_format($record->discount_value, 2) . ' RON';
                        }
                        return 'Free Shipping';
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->sortable()
                    ->html()
                    ->formatStateUsing(function ($state) {
                        $map = [
                            'active' => ['ok', __('Activ')],
                            'disabled' => ['mute', __('Inactiv')],
                            'exhausted' => ['warn', __('Epuizat')],
                            'expired' => ['bad', __('Expirat')],
                        ];
                        [$tone, $label] = $map[$state] ?? ['mute', (string) $state];

                        return '<span class="ep-pill ep-pill--' . $tone . '">' . e($label) . '</span>';
                    }),

                Tables\Columns\TextColumn::make('usage')
                    ->label(__('Usage'))
                    ->getStateUsing(function ($record) {
                        $max = $record->max_uses_total ?? '∞';
                        return "{$record->current_uses}/{$max}";
                    }),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->date('d.m.Y')
                    ->sortable()
                    ->placeholder(__('Never')),

                Tables\Columns\TextColumn::make('source')
                    ->label(__('Sursa'))
                    ->badge()
                    ->getStateUsing(fn ($record) => $record->source === 'organizer' ? 'Organizator' : 'Admin')
                    ->color(fn ($state) => $state === 'Organizator' ? 'info' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('is_public')
                    ->label(__('Public'))
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => __('Active'),
                        'disabled' => __('Inactive'),
                        'exhausted' => __('Exhausted'),
                        'expired' => __('Expired'),
                    ]),
                Tables\Filters\SelectFilter::make('discount_type')
                    ->options([
                        'percentage' => __('Percentage'),
                        'fixed_amount' => __('Fixed Amount'),
                    ]),
                Tables\Filters\TernaryFilter::make('is_public')
                    ->label(__('Public')),
                Tables\Filters\SelectFilter::make('batch_id')
                    ->label(__('Lot'))
                    ->options(fn () => \App\Models\Coupon\CouponCodeBatch::enabled()
                        ? \App\Models\Coupon\CouponCodeBatch::where('marketplace_client_id', static::getMarketplaceClientId())
                            ->orderByDesc('id')->limit(200)->pluck('id')
                            ->mapWithKeys(fn ($id) => [$id => 'LOT-' . $id])
                        : [])
                    ->visible(fn () => \App\Models\Coupon\CouponCodeBatch::enabled()),
                Tables\Filters\SelectFilter::make('source')
                    ->label(__('Sursa'))
                    ->options([
                        'organizer' => __('Organizator'),
                        'admin' => __('Admin'),
                    ]),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->color('gray')->tooltip(__('Vezi')),
                EditAction::make()->iconButton()->color('gray')->tooltip(__('Editează')),
                Actions\Action::make('toggle_status')
                    ->iconButton()
                    ->tooltip(fn ($record) => $record->status === 'active' ? __('Dezactivează') : __('Activează'))
                    ->label(fn ($record) => $record->status === 'active' ? 'Deactivate' : 'Activate')
                    ->icon(fn ($record) => $record->status === 'active' ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                    ->color(fn ($record) => $record->status === 'active' ? 'danger' : 'success')
                    ->action(function ($record) {
                        $record->update([
                            'status' => $record->status === 'active' ? 'disabled' : 'active',
                        ]);
                    })
                    ->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('activate')
                        ->label(__('Activate Selected'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'active']))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label(__('Deactivate Selected'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'disabled']))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCouponCodes::route('/'),
            'create' => Pages\CreateCouponCode::route('/create'),
            // Înainte de '/{record}', altfel „bulk" ar fi luat drept id de cod.
            'bulk' => Pages\BulkCouponCodes::route('/bulk'),
            'view' => Pages\ViewCouponCode::route('/{record}'),
            'edit' => Pages\EditCouponCode::route('/{record}/edit'),
        ];
    }
}
