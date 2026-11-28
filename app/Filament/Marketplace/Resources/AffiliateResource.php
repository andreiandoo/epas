<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\AffiliateResource\Pages;
use App\Models\Affiliate;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class AffiliateResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = Affiliate::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationLabel = 'Affiliates';
    protected static \UnitEnum|string|null $navigationGroup = 'Tools';
    protected static ?int $navigationSort = 1;

        public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('affiliates');
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();

        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                SC\Section::make(__('Affiliate Information'))
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(190),

                        Forms\Components\TextInput::make('code')
                            ->label(__('Affiliate Code'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Leave empty to auto-generate')
                            ->maxLength(50)
                            ->unique(ignoreRecord: true)
                            ->disabled(fn ($record) => $record !== null),

                        Forms\Components\TextInput::make('contact_email')
                            ->label(__('Contact Email'))
                            ->email()
                            ->required()
                            ->maxLength(190),

                        Forms\Components\Select::make('status')
                            ->label(__('Status'))
                            ->options([
                                'active' => __('Active'),
                                'suspended' => __('Suspended'),
                                'inactive' => __('Inactive'),
                            ])
                            ->default('active')
                            ->required(),
                    ]),

                SC\Section::make(__('Commission Settings'))
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('commission_type')
                            ->label(__('Commission Type'))
                            ->options([
                                'percent' => __('Percentage (%)'),
                                'fixed' => __('Fixed Amount (RON)'),
                            ])
                            ->default('percent')
                            ->required()
                            ->reactive(),

                        Forms\Components\TextInput::make('commission_rate')
                            ->label(fn ($get) => $get('commission_type') === 'fixed' ? 'Fixed Amount (RON)' : 'Commission Rate (%)')
                            ->numeric()
                            ->default(10)
                            ->minValue(0)
                            ->maxValue(fn ($get) => $get('commission_type') === 'percent' ? 100 : 10000)
                            ->required(),
                    ]),

                SC\Section::make(__('Coupon Code'))
                    ->description(__('Assign a coupon code for coupon-based attribution'))
                    ->schema([
                        Forms\Components\TextInput::make('coupon_code')
                            ->label(__('Coupon Code'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'If this coupon is used at checkout, the order will be attributed to this affiliate')
                            ->maxLength(50)
                            ->dehydrated(false)
                            ->afterStateHydrated(function ($state, $set, $record) {
                                if ($record) {
                                    $coupon = $record->coupons()->where('active', true)->first();
                                    $set('coupon_code', $coupon?->coupon_code);
                                }
                            }),
                    ])
                    ->collapsed(),

                SC\Section::make(__('Additional Information'))
                    ->schema([
                        Forms\Components\KeyValue::make('meta')
                            ->label(__('Additional Data'))
                            ->keyLabel('Key')
                            ->valueLabel('Value')
                            ->addActionLabel(__('Add field')),
                    ])
                    ->collapsed(),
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
                    ->copyable()
                    ->fontFamily('mono')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('name')
                    ->label(__('Name'))
                    ->weight('medium')
                    ->description(fn ($record) => $record->contact_email)
                    ->searchable()
                    ->sortable()
                    ->url(fn ($record) => static::getUrl('view', ['record' => $record])),

                Tables\Columns\TextColumn::make('contact_email')
                    ->label(__('Email'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\BadgeColumn::make('status')
                    ->label(__('Status'))
                    ->colors([
                        'success' => 'active',
                        'warning' => 'pending',
                        'danger' => 'suspended',
                        'gray' => 'inactive',
                    ]),

                Tables\Columns\TextColumn::make('commission_display')
                    ->label(__('Commission'))
                    ->getStateUsing(function ($record) {
                        if ($record->commission_type === 'fixed') {
                            return number_format($record->commission_rate, 2) . ' RON';
                        }
                        return $record->commission_rate . '%';
                    }),

                Tables\Columns\TextColumn::make('conversions_count')
                    ->label(__('Conversions'))
                    ->counts('conversions')
                    ->alignEnd()
                    ->sortable(),

                Tables\Columns\TextColumn::make('total_commission')
                    ->label(__('Commission Earned'))
                    ->getStateUsing(function ($record) {
                        $total = $record->conversions()
                            ->where('status', 'approved')
                            ->sum('commission_value');
                        return number_format($total, 2) . ' RON';
                    })
                    ->alignEnd()
                    ->color('success'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => __('Pending Approval'),
                        'active' => __('Active'),
                        'suspended' => __('Suspended'),
                        'inactive' => __('Inactive'),
                    ]),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->tooltip(__('Approve'))
                    ->visible(fn ($record) => $record->status === Affiliate::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->modalHeading(__('Approve Affiliate'))
                    ->modalDescription(__('This will activate the affiliate and allow them to start earning commissions.'))
                    ->action(function ($record) {
                        $record->approve();
                        Notification::make()
                            ->success()
                            ->title(__('Affiliate approved'))
                            ->body("'{$record->name}' has been approved and can now earn commissions.")
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip(__('Reject'))
                    ->visible(fn ($record) => $record->status === Affiliate::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->modalHeading(__('Reject Affiliate Application'))
                    ->modalDescription(__('This will permanently reject the affiliate application.'))
                    ->action(function ($record) {
                        $record->update(['status' => Affiliate::STATUS_INACTIVE]);
                        Notification::make()
                            ->warning()
                            ->title(__('Affiliate rejected'))
                            ->body("'{$record->name}' application has been rejected.")
                            ->send();
                    }),

                \Filament\Actions\EditAction::make()->iconButton()->tooltip(__('Edit affiliate')),

                \Filament\Actions\ActionGroup::make([
                Action::make('suspend')
                    ->label(__('Suspend'))
                    ->icon('heroicon-o-pause-circle')
                    ->color('warning')
                    ->visible(fn ($record) => $record->status === Affiliate::STATUS_ACTIVE)
                    ->requiresConfirmation()
                    ->modalHeading(__('Suspend Affiliate'))
                    ->modalDescription(__('This will temporarily suspend the affiliate from earning commissions.'))
                    ->action(function ($record) {
                        $record->update(['status' => Affiliate::STATUS_SUSPENDED]);
                        Notification::make()
                            ->warning()
                            ->title(__('Affiliate suspended'))
                            ->body("'{$record->name}' has been suspended.")
                            ->send();
                    }),

                Action::make('reactivate')
                    ->label(__('Reactivate'))
                    ->icon('heroicon-o-play-circle')
                    ->color('success')
                    ->visible(fn ($record) => in_array($record->status, [Affiliate::STATUS_SUSPENDED, Affiliate::STATUS_INACTIVE]))
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        $record->update(['status' => Affiliate::STATUS_ACTIVE]);
                        Notification::make()
                            ->success()
                            ->title(__('Affiliate reactivated'))
                            ->body("'{$record->name}' has been reactivated.")
                            ->send();
                    }),
                ])->icon('heroicon-m-ellipsis-horizontal'),
            ])
            ->toolbarActions([
                BulkAction::make('bulk_approve')
                    ->label(__('Approve Selected'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('Approve Selected Affiliates'))
                    ->modalDescription(__('This will approve all selected pending affiliates.'))
                    ->action(function ($records) {
                        $count = 0;
                        foreach ($records as $record) {
                            if ($record->status === Affiliate::STATUS_PENDING) {
                                $record->approve();
                                $count++;
                            }
                        }
                        Notification::make()
                            ->success()
                            ->title("{$count} affiliates approved")
                            ->send();
                    }),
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
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAffiliates::route('/'),
            'create' => Pages\CreateAffiliate::route('/create'),
            'view' => Pages\ViewAffiliate::route('/{record}'),
            'edit' => Pages\EditAffiliate::route('/{record}/edit'),
        ];
    }
}
