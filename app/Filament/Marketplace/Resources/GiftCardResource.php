<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\GiftCardResource\Pages;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceGiftCard;
use App\Jobs\SendGiftCardEmailJob;
use BackedEnum;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class GiftCardResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceGiftCard::class;
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-gift';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';
    protected static ?int $navigationSort = 6;
    protected static ?string $navigationLabel = 'Carduri cadou';
    protected static ?string $modelLabel = 'Gift Card';
    protected static ?string $pluralModelLabel = 'Carduri cadou';

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        $count = MarketplaceGiftCard::where('marketplace_client_id', $marketplace?->id)
            ->where('status', MarketplaceGiftCard::STATUS_PENDING)
            ->where('is_delivered', false)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Vederea cardurilor: super-admin sau permisiunea „gift_cards.view” / „gift_cards.manage”. */
    public static function canViewAny(): bool
    {
        $admin = \Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user();

        return !$admin || $admin->hasPermission('gift_cards.view') || $admin->hasPermission('gift_cards.manage');
    }

    /** Emitere manuală, ajustări, anulări: super-admin sau „gift_cards.manage”. */
    public static function canManage(): bool
    {
        $admin = \Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user();

        return !$admin || $admin->hasPermission('gift_cards.manage');
    }

    public static function canCreate(): bool
    {
        return static::canManage();
    }

    public static function canEdit($record): bool
    {
        return static::canManage();
    }

    public static function canDelete($record): bool
    {
        // carduri plătite nu se șterg; se anulează
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id)
            ->with(['purchaser', 'recipient', 'purchaseOrder']);
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->components([
                SC\Section::make(__('Gift Card Details'))
                    ->schema([
                        Forms\Components\Hidden::make('marketplace_client_id')
                            ->default($marketplace?->id),

                        Forms\Components\TextInput::make('code')
                            ->label(__('Gift Card Code'))
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn ($record) => $record !== null),

                        Forms\Components\Select::make('initial_amount')
                            ->label(__('Amount'))
                            ->options(array_combine(
                                MarketplaceGiftCard::PRESET_AMOUNTS,
                                array_map(fn ($v) => number_format($v, 2) . ' RON', MarketplaceGiftCard::PRESET_AMOUNTS)
                            ))
                            ->required()
                            ->live()
                            // la editare suma rămâne cea emisă; soldul se schimbă doar prin ajustări
                            ->disabled(fn ($record) => $record !== null)
                            ->dehydrated(fn ($record) => $record === null)
                            ->afterStateUpdated(fn ($state, \Filament\Schemas\Components\Utilities\Set $set) => $set('balance', $state)),

                        Forms\Components\Hidden::make('balance')
                            ->dehydrated(fn ($record) => $record === null),

                        Forms\Components\Select::make('currency')
                            ->options(['RON' => __('RON'), 'EUR' => __('EUR')])
                            ->default('RON')
                            ->required(),

                        Forms\Components\Select::make('status')
                            ->options([
                                MarketplaceGiftCard::STATUS_PENDING => __('Pending'),
                                MarketplaceGiftCard::STATUS_ACTIVE => __('Active'),
                                MarketplaceGiftCard::STATUS_USED => __('Fully Used'),
                                MarketplaceGiftCard::STATUS_EXPIRED => __('Expired'),
                                MarketplaceGiftCard::STATUS_CANCELLED => __('Cancelled'),
                                MarketplaceGiftCard::STATUS_REVOKED => __('Revoked'),
                            ])
                            ->default(MarketplaceGiftCard::STATUS_PENDING)
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText(__('Se schimbă din acțiunile cardului (activare, anulare).'))
                            ->visible(fn ($record) => $record !== null),
                    ])->columns(4),

                SC\Section::make(__('Purchaser Information'))
                    ->schema([
                        Forms\Components\TextInput::make('purchaser_email')
                            ->label(__('Purchaser Email'))
                            ->email()
                            ->required(),

                        Forms\Components\TextInput::make('purchaser_name')
                            ->label(__('Purchaser Name')),

                        Forms\Components\Select::make('purchaser_id')
                            ->label(__('Link to Customer'))
                            ->relationship('purchaser', 'email', fn (Builder $query) => $query->where('marketplace_client_id', static::getMarketplaceClientId()))
                            ->searchable()
                            ->preload(),
                    ])->columns(3),

                SC\Section::make(__('Recipient Information'))
                    ->schema([
                        Forms\Components\TextInput::make('recipient_email')
                            ->label(__('Recipient Email'))
                            ->email()
                            ->required(),

                        Forms\Components\TextInput::make('recipient_name')
                            ->label(__('Recipient Name')),

                        Forms\Components\Select::make('occasion')
                            ->label(__('Occasion'))
                            ->options(array_map(fn ($label) => __($label), MarketplaceGiftCard::OCCASIONS)),

                        Forms\Components\Textarea::make('personal_message')
                            ->label(__('Personal Message'))
                            ->rows(3)
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])->columns(3),

                SC\Section::make(__('Delivery & Validity'))
                    ->schema([
                        Forms\Components\Select::make('delivery_method')
                            ->options([
                                MarketplaceGiftCard::DELIVERY_EMAIL => 'Email',
                                MarketplaceGiftCard::DELIVERY_PRINT => 'Print at Home',
                            ])
                            ->default(MarketplaceGiftCard::DELIVERY_EMAIL)
                            ->required(),

                        Forms\Components\DateTimePicker::make('scheduled_delivery_at')
                            ->label(__('Schedule Delivery'))
                            ->helperText(__('Leave empty to send immediately'))
                            ->minDate(now()),

                        Forms\Components\Select::make('design_template')
                            ->label(__('Design Template'))
                            ->options(fn () => \App\Models\MarketplaceGiftCardDesign::forMarketplace(static::getMarketplaceClientId())
                                ->active()
                                ->pluck('name', 'slug'))
                            ->default('default'),

                        Forms\Components\DateTimePicker::make('expires_at')
                            ->timezone(\App\Support\MarketplaceTz::tz())
                            ->label(__('Expires At'))
                            ->required()
                            ->default(now()->addYear())
                            // valabilitatea nu se prelungește după emitere
                            ->disabled(fn ($record) => $record !== null)
                            ->dehydrated(fn ($record) => $record === null)
                            ->minDate(now()),
                    ])->columns(4),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                SC\Section::make(__('Gift Card Details'))
                    ->columns(4)
                    ->schema([
                        Forms\Components\Placeholder::make('code')
                            ->label(__('Code'))
                            ->content(fn ($record) => new HtmlString('<span class="font-mono text-lg font-bold">' . e($record->code) . '</span>')),

                        Forms\Components\Placeholder::make('pin')
                            ->label(__('PIN'))
                            ->content(fn ($record) => new HtmlString('<span class="font-mono">' . e($record->pin) . '</span>')),

                        Forms\Components\Placeholder::make('status')
                            ->label(__('Status'))
                            ->content(fn ($record) => new HtmlString('<span style="display:inline-block;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:600;' . match ($record->status) {
                                'pending' => 'background:rgba(245,158,11,.15);color:#D97706',
                                'active' => 'background:rgba(16,185,129,.15);color:#10B981',
                                'used' => 'background:rgba(59,130,246,.15);color:#3B82F6',
                                'cancelled', 'revoked' => 'background:rgba(239,68,68,.15);color:#EF4444',
                                default => 'background:rgba(148,163,184,.18);color:#94A3B8',
                            } . '">' . e(__($record->status_label)) . '</span>')),

                        Forms\Components\Placeholder::make('balance_display')
                            ->label(__('Sold card'))
                            ->content(fn ($record) => new HtmlString(
                                '<span class="text-lg font-bold">' . $record->formatted_balance . '</span>' .
                                ' / ' . number_format($record->initial_amount, 2) . ' ' . $record->currency .
                                ' <span class="text-sm text-gray-500">(' . e(__(':p% folosit', ['p' => $record->usage_percentage])) . ')</span>'
                            )),
                    ]),

                SC\Section::make(__('Purchaser'))
                    ->columns(3)
                    ->schema([
                        Forms\Components\Placeholder::make('purchaser_name')
                            ->content(fn ($record) => $record->purchaser_name ?? '—'),

                        Forms\Components\Placeholder::make('purchaser_email')
                            ->content(fn ($record) => $record->purchaser_email),

                        Forms\Components\Placeholder::make('purchase_order')
                            ->label(__('Order'))
                            ->content(fn ($record) => $record->purchaseOrder
                                ? '#' . ($record->purchaseOrder->order_number ?? $record->purchase_order_id)
                                : __('Creat manual')),
                    ]),

                SC\Section::make(__('Recipient'))
                    ->columns(3)
                    ->schema([
                        Forms\Components\Placeholder::make('recipient_name')
                            ->content(fn ($record) => $record->recipient_name ?? '—'),

                        Forms\Components\Placeholder::make('recipient_email')
                            ->content(fn ($record) => $record->recipient_email),

                        Forms\Components\Placeholder::make('occasion')
                            ->content(fn ($record) => $record->occasion_label ? __($record->occasion_label) : '—'),

                        Forms\Components\Placeholder::make('personal_message')
                            ->label(__('Message'))
                            ->content(fn ($record) => $record->personal_message ?? __('Fără mesaj'))
                            ->columnSpanFull(),
                    ]),

                SC\Section::make(__('Delivery & Validity'))
                    ->columns(4)
                    ->schema([
                        Forms\Components\Placeholder::make('delivery_method')
                            ->content(fn ($record) => ucfirst($record->delivery_method)),

                        Forms\Components\Placeholder::make('is_delivered')
                            ->label(__('Delivered'))
                            ->content(fn ($record) => $record->is_delivered
                                ? __('Da') . ' (' . \App\Support\MarketplaceTz::fmt($record->delivered_at, 'd.m.Y H:i', fallback: '') . ')'
                                : ($record->scheduled_delivery_at ? __('Programat') . ': ' . \App\Support\MarketplaceTz::fmt($record->scheduled_delivery_at, 'd.m.Y H:i', fallback: '') : __('În așteptare'))),

                        Forms\Components\Placeholder::make('expires_at')
                            ->content(fn ($record) => $record->expires_at ? $record->expires_at->format('d.m.Y') . ' (' . __(':n zile', ['n' => $record->days_until_expiry]) . ')' : '—'),

                        Forms\Components\Placeholder::make('claimed')
                            ->content(fn ($record) => $record->claimed_at
                                ? __('Da') . ' (' . \App\Support\MarketplaceTz::fmt($record->claimed_at, 'd.m.Y H:i', fallback: '') . ')'
                                : __('Încă nu')),
                    ]),

                SC\Section::make(__('Transaction History'))
                    ->collapsed()
                    ->schema([
                        Forms\Components\Placeholder::make('transactions')
                            ->label('')
                            ->content(function ($record) {
                                $transactions = $record->transactions()->orderBy('created_at', 'desc')->get();

                                if ($transactions->isEmpty()) {
                                    return __('Nicio tranzacție încă');
                                }

                                $html = '<div class="space-y-2">';
                                foreach ($transactions as $tx) {
                                    $color = $tx->isCredit() ? 'text-success-600' : 'text-danger-600';
                                    $html .= '<div class="flex justify-between items-center p-3 bg-gray-50 dark:bg-white/5 rounded">';
                                    $html .= '<div>';
                                    $html .= '<span class="font-medium">' . e(__($tx->type_label)) . '</span>';
                                    $html .= '<span class="text-gray-500 text-sm ml-2">' . \App\Support\MarketplaceTz::fmt($tx->created_at, 'd.m.Y H:i', fallback: '') . '</span>';
                                    if ($tx->description) {
                                        $html .= '<br><span class="text-sm text-gray-600">' . e($tx->description) . '</span>';
                                    }
                                    $html .= '</div>';
                                    $html .= '<div class="text-right">';
                                    $html .= '<span class="font-medium ' . $color . '">' . $tx->formatted_amount . '</span>';
                                    $html .= '<br><span class="text-sm text-gray-500">' . e(__('Sold card')) . ': ' . number_format($tx->balance_after, 2) . '</span>';
                                    $html .= '</div>';
                                    $html .= '</div>';
                                }
                                $html .= '</div>';

                                return new HtmlString($html);
                            }),
                    ]),
            ]);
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
                    ->copyable()
                    ->fontFamily('mono')
                    ->description(fn ($record) => $record->purchaser_name ?: $record->purchaser_email),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->html()
                    ->state(function ($record): HtmlString {
                        $tone = match ($record->status) {
                            MarketplaceGiftCard::STATUS_PENDING => 'warn',
                            MarketplaceGiftCard::STATUS_ACTIVE => 'ok',
                            MarketplaceGiftCard::STATUS_USED => 'info',
                            MarketplaceGiftCard::STATUS_CANCELLED, MarketplaceGiftCard::STATUS_REVOKED => 'bad',
                            default => 'mute',
                        };

                        return new HtmlString('<span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e(__($record->status_label)) . '</span>');
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('initial_amount')
                    ->label(__('Amount'))
                    ->money('RON')
                    ->sortable(),

                Tables\Columns\TextColumn::make('balance')
                    ->label(__('Balance'))
                    ->money('RON')
                    ->sortable()
                    ->color(fn ($record) => $record->balance > 0 ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('recipient_email')
                    ->label(__('Recipient'))
                    ->searchable()
                    ->limit(30)
                    ->description(fn ($record) => $record->recipient_name),

                Tables\Columns\TextColumn::make('occasion')
                    ->label(__('Occasion'))
                    ->formatStateUsing(fn ($state) => MarketplaceGiftCard::OCCASIONS[$state] ?? $state)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('is_delivered')
                    ->label(__('Delivered'))
                    ->boolean()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->date('d.m.Y')
                    ->sortable()
                    ->color(fn ($record) => $record->isExpiringSoon() ? 'warning' : null),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        MarketplaceGiftCard::STATUS_PENDING => __('Pending'),
                        MarketplaceGiftCard::STATUS_ACTIVE => __('Active'),
                        MarketplaceGiftCard::STATUS_USED => __('Fully Used'),
                        MarketplaceGiftCard::STATUS_EXPIRED => __('Expired'),
                        MarketplaceGiftCard::STATUS_CANCELLED => __('Cancelled'),
                        MarketplaceGiftCard::STATUS_REVOKED => __('Revoked'),
                    ]),
                Tables\Filters\SelectFilter::make('occasion')
                    ->options(array_map(fn ($label) => __($label), MarketplaceGiftCard::OCCASIONS)),
                Tables\Filters\TernaryFilter::make('is_delivered')
                    ->label(__('Delivered')),
                Tables\Filters\Filter::make('expiring_soon')
                    ->label(__('Expiring Soon (30 days)'))
                    ->query(fn (Builder $query) => $query->where('expires_at', '<=', now()->addDays(30))->where('expires_at', '>', now())),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip(__('Vezi')),
                ActionGroup::make([
                    Action::make('send_email')
                        ->label(__('Send/Resend Email'))
                        ->icon('heroicon-o-envelope')
                        ->color('primary')
                        // doar cardurile plătite / active; jobul marchează livrarea după trimitere
                        ->visible(fn ($record) => $record->delivery_method === 'email' && in_array($record->status, [MarketplaceGiftCard::STATUS_ACTIVE, MarketplaceGiftCard::STATUS_USED], true))
                        ->requiresConfirmation()
                        ->action(function ($record) {
                            SendGiftCardEmailJob::dispatch($record);

                            Notification::make()
                                ->title(__('Gift card email sent'))
                                ->success()
                                ->send();
                        }),

                    Action::make('activate')
                        ->label(__('Activate'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        // doar cardurile emise din panou; cele cumpărate se activează din plată
                        ->visible(fn ($record) => $record->isPending() && !$record->purchase_order_id && static::canManage())
                        ->form([
                            Forms\Components\Textarea::make('reason')
                                ->label(__('De ce se emite cardul (ex. compensație)'))
                                ->required(),
                        ])
                        ->requiresConfirmation()
                        ->action(function ($record, array $data) {
                            $record->update(['metadata' => array_merge((array) $record->metadata, [
                                'manual_issue_reason' => $data['reason'],
                                'manual_issue_by'     => auth()->id(),
                            ])]);
                            $record->activate();

                            Notification::make()
                                ->title(__('Gift card activated'))
                                ->success()
                                ->send();
                        }),

                    Action::make('revoke')
                        ->label(__('Revoke'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn ($record) => $record->isActive() && static::canManage())
                        ->form([
                            Forms\Components\Textarea::make('reason')
                                ->label(__('Reason'))
                                ->required(),
                        ])
                        ->requiresConfirmation()
                        ->action(function ($record, array $data) {
                            $record->revoke($data['reason'], auth()->id());

                            Notification::make()
                                ->title(__('Gift card revoked'))
                                ->warning()
                                ->send();
                        }),

                    Action::make('adjust_balance')
                        ->label(__('Adjust Balance'))
                        ->icon('heroicon-o-currency-dollar')
                        ->color('warning')
                        ->visible(fn ($record) => $record->isActive() && static::canManage())
                        ->form([
                            Forms\Components\TextInput::make('amount')
                                ->label(__('Amount to Add/Subtract'))
                                ->numeric()
                                ->required()
                                ->helperText(__('Use negative number to subtract')),
                            Forms\Components\Textarea::make('reason')
                                ->label(__('Reason'))
                                ->required(),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                \App\Services\GiftCards\GiftCardRedemptions::adjust($record, (float) $data['amount'], (string) $data['reason'], auth()->id());
                            } catch (\DomainException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();

                                return;
                            }

                            Notification::make()
                                ->title(__('Balance adjusted'))
                                ->success()
                                ->send();
                        }),

                    Action::make('open_order')
                        ->label(__('Comanda cardului'))
                        ->icon('heroicon-o-shopping-bag')
                        ->visible(fn ($record) => (bool) $record->purchase_order_id)
                        ->url(fn ($record) => \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $record->purchase_order_id])),
                ]),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGiftCards::route('/'),
            'create' => Pages\CreateGiftCard::route('/create'),
            'view' => Pages\ViewGiftCard::route('/{record}'),
            'edit' => Pages\EditGiftCard::route('/{record}/edit'),
        ];
    }
}
