<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\OrganizerPromoCodeResource\Pages;
use App\Models\MarketplaceOrganizerPromoCode;
use App\Models\MarketplaceOrganizer;
use App\Models\Event;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\BulkAction;

class OrganizerPromoCodeResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceOrganizerPromoCode::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Organizer Promo Codes';

    protected static ?string $navigationParentItem = 'Organizers';

    protected static \UnitEnum|string|null $navigationGroup = 'Organizers';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Promo Code';

    protected static ?string $pluralModelLabel = 'Organizer Promo Codes';

    protected static ?string $slug = 'organizer-promo-codes';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();

        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceClientId)
            ->with(['organizer', 'event']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('coupon-codes');
    }

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) {
            return null;
        }

        $count = MarketplaceOrganizerPromoCode::where('marketplace_client_id', $marketplace->id)
            ->where('status', 'active')
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Grid::make(3)
                    ->schema([
                        // Left column (2/3)
                        SC\Grid::make(1)
                            ->columnSpan(2)
                            ->schema([
                                SC\Section::make(__('Promo Code Details'))
                                    ->schema([
                                        Forms\Components\Select::make('marketplace_organizer_id')
                                            ->label(__('Organizer'))
                                            ->options(function () use ($marketplace) {
                                                return MarketplaceOrganizer::where('marketplace_client_id', $marketplace?->id)
                                                    ->where('status', 'active')
                                                    ->pluck('name', 'id');
                                            })
                                            ->required()
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(fn ($set) => $set('marketplace_event_id', null)),

                                        Forms\Components\TextInput::make('code')
                                            ->label(__('Promo Code'))
                                            ->placeholder(__('Leave empty for auto-generated code'))
                                            ->maxLength(50)
                                            ->helperText(__('Will be converted to uppercase')),

                                        Forms\Components\TextInput::make('name')
                                            ->label(__('Internal Name'))
                                            ->required()
                                            ->maxLength(255),

                                        Forms\Components\Textarea::make('description')
                                            ->label(__('Description'))
                                            ->rows(2)
                                            ->maxLength(500),
                                    ])->columns(2),

                                SC\Section::make(__('Discount Configuration'))
                                    ->schema([
                                        Forms\Components\Select::make('type')
                                            ->label(__('Discount Type'))
                                            ->options([
                                                'percentage' => __('Percentage (%)'),
                                                'fixed' => __('Fixed Amount'),
                                            ])
                                            ->default('percentage')
                                            ->required()
                                            ->live(),

                                        Forms\Components\TextInput::make('value')
                                            ->label(__('Discount Value'))
                                            ->numeric()
                                            ->required()
                                            ->minValue(0)
                                            ->suffix(fn ($get) => $get('type') === 'percentage' ? '%' : 'RON'),

                                        Forms\Components\TextInput::make('max_discount_amount')
                                            ->label(__('Maximum Discount'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->suffix('RON')
                                            ->helperText(__('Cap for percentage discounts')),

                                        Forms\Components\TextInput::make('min_purchase_amount')
                                            ->label(__('Minimum Purchase'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->suffix('RON'),

                                        Forms\Components\TextInput::make('min_tickets')
                                            ->label(__('Minimum Tickets'))
                                            ->numeric()
                                            ->minValue(1)
                                            ->integer(),
                                    ])->columns(3),

                                SC\Section::make(__('Applicability'))
                                    ->description(__('Define what this promo code applies to'))
                                    ->schema([
                                        Forms\Components\Select::make('applies_to')
                                            ->label(__('Applies To'))
                                            ->options([
                                                'all_events' => __('All Organizer Events'),
                                                'specific_event' => __('Specific Event'),
                                                'ticket_type' => __('Specific Ticket Type'),
                                            ])
                                            ->default('all_events')
                                            ->required()
                                            ->live(),

                                        Forms\Components\Select::make('marketplace_event_id')
                                            ->label(__('Event'))
                                            ->options(function ($get) use ($marketplace) {
                                                $organizerId = $get('marketplace_organizer_id');
                                                if (!$organizerId) {
                                                    return [];
                                                }
                                                return Event::where('marketplace_client_id', $marketplace?->id)
                                                    ->where('marketplace_organizer_id', $organizerId)
                                                    ->get()
                                                    ->mapWithKeys(function ($e) {
                                                        $title = $e->title;
                                                        if (is_array($title)) {
                                                            $title = $title['ro'] ?? $title['en'] ?? (reset($title) ?: '');
                                                        }
                                                        return [$e->id => (string) ($title ?? '')];
                                                    })
                                                    ->toArray();
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->visible(fn ($get) => in_array($get('applies_to'), ['specific_event', 'ticket_type']))
                                            ->requiredIf('applies_to', 'specific_event'),

                                        Forms\Components\Select::make('ticket_type_id')
                                            ->label(__('Ticket Type'))
                                            ->options(function ($get) {
                                                $eventId = $get('marketplace_event_id');
                                                if (!$eventId) {
                                                    return [];
                                                }
                                                $event = Event::find($eventId);
                                                if (!$event) {
                                                    return [];
                                                }
                                                return $event->ticketTypes()->pluck('name', 'id');
                                            })
                                            ->searchable()
                                            ->visible(fn ($get) => $get('applies_to') === 'ticket_type')
                                            ->requiredIf('applies_to', 'ticket_type'),
                                    ])->columns(3),
                            ]),

                        // Right column (1/3)
                        SC\Grid::make(1)
                            ->columnSpan(1)
                            ->schema([
                                SC\Section::make(__('Status & Validity'))
                                    ->schema([
                                        Forms\Components\Select::make('status')
                                            ->options([
                                                'draft' => __('Draft'),
                                                'active' => __('Active'),
                                                'inactive' => __('Inactive'),
                                                'expired' => __('Expired'),
                                                'exhausted' => __('Exhausted'),
                                            ])
                                            ->default('draft')
                                            ->required(),

                                        Forms\Components\Toggle::make('is_public')
                                            ->label(__('Public Code'))
                                            ->helperText(__('Visible on event pages')),

                                        Forms\Components\DateTimePicker::make('starts_at')
                                            ->label(__('Starts At')),

                                        Forms\Components\DateTimePicker::make('expires_at')
                                            ->label(__('Expires At')),
                                    ]),

                                SC\Section::make(__('Usage Limits'))
                                    ->schema([
                                        Forms\Components\TextInput::make('usage_limit')
                                            ->label(__('Total Usage Limit'))
                                            ->numeric()
                                            ->minValue(1)
                                            ->integer()
                                            ->helperText(__('Leave empty for unlimited')),

                                        Forms\Components\TextInput::make('usage_limit_per_customer')
                                            ->label(__('Per Customer Limit'))
                                            ->numeric()
                                            ->minValue(1)
                                            ->integer()
                                            ->default(1),

                                        Forms\Components\Placeholder::make('usage_count_display')
                                            ->label(__('Times Used'))
                                            ->content(fn ($record) => $record?->usage_count ?? 0)
                                            ->visible(fn ($record) => $record !== null),
                                    ]),
                            ]),
                    ]),
            ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->description(fn ($record) => $record->name)
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('organizer.name')
                    ->label(__('Organizer'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->limit(30)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => $state === 'percentage' ? 'Percent' : 'Fixed'),

                Tables\Columns\TextColumn::make('value')
                    ->label(__('Discount'))
                    ->formatStateUsing(fn ($state, $record) =>
                        $record->type === 'percentage' ? "{$state}%" : number_format($state, 2) . ' RON'
                    ),

                Tables\Columns\TextColumn::make('applies_to')
                    ->label(__('Applies To'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->color(fn ($state) => match ($state) {
                        'all_events' => 'success',
                        'specific_event' => 'warning',
                        'ticket_type' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'all_events' => 'All Events',
                        'specific_event' => 'Specific Event',
                        'ticket_type' => 'Ticket Type',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('usage_count')
                    ->label(__('Used'))
                    ->formatStateUsing(fn ($state, $record) =>
                        $record->usage_limit ? "{$state}/{$record->usage_limit}" : $state
                    ),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->sortable()
                    ->html()
                    ->formatStateUsing(function ($state) {
                        $map = [
                            'draft' => ['mute', __('Ciornă')],
                            'active' => ['ok', __('Activ')],
                            'inactive' => ['warn', __('Inactiv')],
                            'expired' => ['bad', __('Expirat')],
                            'exhausted' => ['bad', __('Epuizat')],
                        ];
                        [$tone, $label] = $map[$state] ?? ['mute', (string) $state];

                        return '<span class="ep-pill ep-pill--' . $tone . '">' . e($label) . '</span>';
                    }),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->date('d.m.Y')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => __('Draft'),
                        'active' => __('Active'),
                        'inactive' => __('Inactive'),
                        'expired' => __('Expired'),
                        'exhausted' => __('Exhausted'),
                    ]),

                Tables\Filters\SelectFilter::make('marketplace_organizer_id')
                    ->label(__('Organizer'))
                    ->relationship('organizer', 'name')
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('applies_to')
                    ->options([
                        'all_events' => __('All Events'),
                        'specific_event' => __('Specific Event'),
                        'ticket_type' => __('Ticket Type'),
                    ]),

                Tables\Filters\TernaryFilter::make('is_public')
                    ->label(__('Public')),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->color('gray')->tooltip(__('Vezi')),
                EditAction::make()->iconButton()->color('gray')->tooltip(__('Editează')),

                Actions\Action::make('activate')
                    ->iconButton()
                    ->tooltip(__('Activate'))
                    ->label(__('Activate'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn ($record) => $record->status !== 'active')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        $record->activate();
                        Notification::make()
                            ->success()
                            ->title(__('Promo code activated'))
                            ->send();
                    }),

                Actions\Action::make('deactivate')
                    ->iconButton()
                    ->tooltip(__('Deactivate'))
                    ->label(__('Deactivate'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn ($record) => $record->status === 'active')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        $record->deactivate();
                        Notification::make()
                            ->warning()
                            ->title(__('Promo code deactivated'))
                            ->send();
                    }),

                Actions\Action::make('copy_code')
                    ->label(__('Copy'))
                    ->icon('heroicon-o-clipboard')
                    ->action(function ($record, $livewire) {
                        $livewire->js("navigator.clipboard.writeText('{$record->code}')");
                        Notification::make()
                            ->success()
                            ->title(__('Code copied to clipboard'))
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),

                    BulkAction::make('bulk_activate')
                        ->label(__('Activate Selected'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->activate()),

                    BulkAction::make('bulk_deactivate')
                        ->label(__('Deactivate Selected'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->deactivate()),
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
            'index' => Pages\ListOrganizerPromoCodes::route('/'),
            'create' => Pages\CreateOrganizerPromoCode::route('/create'),
            'view' => Pages\ViewOrganizerPromoCode::route('/{record}'),
            'edit' => Pages\EditOrganizerPromoCode::route('/{record}/edit'),
        ];
    }
}
