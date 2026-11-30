<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\GroupBookingResource\Pages;
use App\Models\GroupBooking;
use App\Models\Event;
use App\Models\Customer;
use BackedEnum;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class GroupBookingResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = GroupBooking::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Group Bookings';

    protected static ?string $navigationParentItem = 'Group Booking';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Group Booking';

    protected static ?string $pluralModelLabel = 'Group Bookings';

    protected static ?string $slug = 'group-bookings';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplaceClientId);
    }

        public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('group-booking');
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Section::make(__('Group Information'))
                    ->schema([
                        Forms\Components\TextInput::make('group_name')
                            ->label(__('Group Name'))
                            ->required()
                            ->maxLength(255)
                            ->placeholder(__('e.g., Company Outing, School Trip')),

                        Forms\Components\Select::make('group_type')
                            ->label(__('Group Type'))
                            ->options([
                                'corporate' => __('Corporate / Business'),
                                'school' => __('School / Educational'),
                                'family' => __('Family & Friends'),
                                'club' => __('Club / Organization'),
                                'tour' => __('Tour Group'),
                                'other' => __('Other'),
                            ])
                            ->default('corporate')
                            ->required(),

                        Forms\Components\Select::make('event_id')
                            ->label(__('Event'))
                            ->options(function () use ($marketplace) {
                                $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'en';
                                return Event::where('marketplace_client_id', $marketplace?->id)
                                    ->where('status', 'published')
                                    ->get()
                                    ->mapWithKeys(function ($e) use ($marketplaceLanguage) {
                                        $title = is_array($e->title)
                                            ? ($e->title[$marketplaceLanguage] ?? $e->title['en'] ?? array_values($e->title)[0] ?? 'Untitled')
                                            : ($e->title ?? 'Untitled');
                                        return [$e->id => $title];
                                    });
                            })
                            ->searchable()
                            ->preload()
                            ->required(),

                        Forms\Components\Select::make('organizer_customer_id')
                            ->label(__('Group Organizer'))
                            ->options(function () use ($marketplace) {
                                return Customer::where('marketplace_client_id', $marketplace?->id)
                                    ->get()
                                    ->mapWithKeys(fn ($c) => [$c->id => $c->full_name . ' (' . $c->email . ')']);
                            })
                            ->searchable()
                            ->preload()
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Persoana de contact a grupului')),
                    ])->columns(2),

                SC\Section::make(__('Tickets & Pricing'))
                    ->schema([
                        Forms\Components\TextInput::make('total_tickets')
                            ->label(__('Total Tickets'))
                            ->numeric()
                            ->required()
                            ->minValue(2)
                            ->live()
                            ->hintIcon('heroicon-o-information-circle', tooltip: __('Minimum 2 bilete pentru o rezervare de grup')),

                        Forms\Components\TextInput::make('total_amount')
                            ->label(__('Total Amount'))
                            ->numeric()
                            ->suffix(static::getMarketplaceClient()?->currency ?? 'RON')
                            ->required(),

                        Forms\Components\TextInput::make('discount_percentage')
                            ->label(__('Discount %'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->default(0)
                            ->live()
                            ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set, \Filament\Schemas\Components\Utilities\Get $get) {
                                $total = floatval($get('total_amount') ?? 0);
                                if ($state && $total > 0) {
                                    $discount = $total * (floatval($state) / 100);
                                    $set('discount_amount', round($discount, 2));
                                }
                            }),

                        Forms\Components\TextInput::make('discount_amount')
                            ->label(__('Discount Amount'))
                            ->numeric()
                            ->suffix(static::getMarketplaceClient()?->currency ?? 'RON')
                            ->default(0),
                    ])->columns(4),

                SC\Section::make(__('Status & Payment'))
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => __('Draft'),
                                'pending' => __('Pending Confirmation'),
                                'confirmed' => __('Confirmed'),
                                'paid' => __('Paid'),
                                'cancelled' => __('Cancelled'),
                            ])
                            ->default('draft')
                            ->required(),

                        Forms\Components\Select::make('payment_type')
                            ->label(__('Payment Method'))
                            ->options([
                                'full' => __('Full Payment'),
                                'split' => __('Split Payment (members pay individually)'),
                                'invoice' => __('Invoice (for companies)'),
                            ])
                            ->default('full'),

                        Forms\Components\DateTimePicker::make('deadline_at')
                            ->timezone(\App\Support\MarketplaceTz::tz())
                            ->label(__('Payment Deadline')),

                        Forms\Components\DateTimePicker::make('confirmed_at')
                            ->timezone(\App\Support\MarketplaceTz::tz())
                            ->label(__('Confirmed At'))
                            ->disabled(),
                    ])->columns(4),

                SC\Section::make(__('Notes'))
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->label(__('Internal Notes'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('group_name')
                    ->label(__('Group'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn ($record) => $record->organizer?->full_name),

                Tables\Columns\TextColumn::make('event.title')
                    ->label(__('Event'))
                    ->searchable()
                    ->sortable()
                    ->limit(30),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->html()
                    ->state(function ($record): HtmlString {
                        [$label, $tone] = match ($record->status) {
                            'draft' => [__('Draft'), 'mute'],
                            'pending' => [__('Pending'), 'warn'],
                            'confirmed' => [__('Confirmed'), 'info'],
                            'paid' => [__('Paid'), 'ok'],
                            'cancelled' => [__('Cancelled'), 'bad'],
                            default => [ucfirst((string) $record->status), 'mute'],
                        };

                        return new HtmlString('<span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e($label) . '</span>');
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('group_type')
                    ->label(__('Type'))
                    ->formatStateUsing(fn ($state) => ucfirst((string) $state))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('total_tickets')
                    ->label(__('Tickets'))
                    ->sortable()
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('final_amount')
                    ->label(__('Amount'))
                    ->getStateUsing(fn ($record) => number_format($record->getFinalAmount(), 2) . ' ' . ($record->marketplaceClient?->currency ?? 'RON'))
                    ->sortable(query: fn ($query, $direction) => $query->orderByRaw('(total_amount - discount_amount) ' . $direction)),

                Tables\Columns\TextColumn::make('organizer.full_name')
                    ->label(__('Organizer'))
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('deadline_at')
                    ->label(__('Deadline'))
                    ->dateTime('d.m.Y')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime('d.m.Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => __('Draft'),
                        'pending' => __('Pending'),
                        'confirmed' => __('Confirmed'),
                        'paid' => __('Paid'),
                        'cancelled' => __('Cancelled'),
                    ]),
                Tables\Filters\SelectFilter::make('group_type')
                    ->options([
                        'corporate' => __('Corporate'),
                        'school' => __('School'),
                        'family' => __('Family'),
                        'club' => __('Club'),
                        'tour' => __('Tour'),
                        'other' => __('Other'),
                    ]),
                Tables\Filters\SelectFilter::make('event_id')
                    ->label(__('Event'))
                    ->relationship('event', 'title')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip(__('Vezi')),
                Actions\Action::make('confirm')
                    ->label(__('Confirm'))
                    ->icon('heroicon-o-check-circle')
                    ->iconButton()
                    ->tooltip(__('Confirm'))
                    ->color('success')
                    ->visible(fn ($record) => in_array($record->status, ['draft', 'pending']))
                    ->action(function ($record) {
                        $record->update([
                            'status' => 'confirmed',
                            'confirmed_at' => now(),
                        ]);
                    })
                    ->requiresConfirmation(),
                Actions\Action::make('mark_paid')
                    ->label(__('Mark Paid'))
                    ->icon('heroicon-o-banknotes')
                    ->iconButton()
                    ->tooltip(__('Mark Paid'))
                    ->color('success')
                    ->visible(fn ($record) => $record->status === 'confirmed')
                    ->action(fn ($record) => $record->update(['status' => 'paid']))
                    ->requiresConfirmation(),
                Actions\ActionGroup::make([
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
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
            'index' => Pages\ListGroupBookings::route('/'),
            'create' => Pages\CreateGroupBooking::route('/create'),
            'view' => Pages\ViewGroupBooking::route('/{record}'),
            'edit' => Pages\EditGroupBooking::route('/{record}/edit'),
        ];
    }
}
