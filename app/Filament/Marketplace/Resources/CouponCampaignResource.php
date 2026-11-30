<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\CouponCampaignResource\Pages;
use App\Models\Coupon\CouponCampaign;
use BackedEnum;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class CouponCampaignResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = CouponCampaign::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Coupon Campaigns';

    protected static \UnitEnum|string|null $navigationGroup = 'Tools';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Coupon Campaign';

    protected static ?string $pluralModelLabel = 'Coupon Campaigns';

    protected static ?string $slug = 'coupon-codes';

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
        $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'en';

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Section::make(__('Campaign Details'))
                    ->schema([
                        Forms\Components\TextInput::make("name.{$marketplaceLanguage}")
                            ->label(__('Campaign Name'))
                            ->required()
                            ->maxLength(190),

                        Forms\Components\Textarea::make("description.{$marketplaceLanguage}")
                            ->label(__('Description'))
                            ->rows(3),

                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => __('Draft'),
                                'active' => __('Active'),
                                'paused' => __('Paused'),
                                'expired' => __('Expired'),
                                'archived' => __('Archived'),
                            ])
                            ->default('draft')
                            ->required(),
                    ])->columns(1),

                SC\Section::make(__('Perioadă și limite'))
                    ->schema([
                        Forms\Components\DateTimePicker::make('starts_at')
                            ->timezone(\App\Support\MarketplaceTz::tz())
                            ->label(__('Start Date')),

                        Forms\Components\DateTimePicker::make('ends_at')
                            ->timezone(\App\Support\MarketplaceTz::tz())
                            ->label(__('End Date')),

                        Forms\Components\TextInput::make('budget_limit')
                            ->label(__('Budget Limit'))
                            ->numeric()
                            ->prefix('€')
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Maximum total discount amount (leave empty for unlimited)'),

                        Forms\Components\TextInput::make('redemption_limit')
                            ->label(__('Redemption Limit'))
                            ->numeric()
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Maximum number of redemptions (leave empty for unlimited)'),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'en';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make("name.{$marketplaceLanguage}")
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->sortable()
                    ->html()
                    ->formatStateUsing(function ($state) {
                        $map = [
                            'draft' => ['mute', __('Ciornă')],
                            'active' => ['ok', __('Activă')],
                            'paused' => ['warn', __('În pauză')],
                            'expired' => ['bad', __('Expirată')],
                            'archived' => ['mute', __('Arhivată')],
                        ];
                        [$tone, $label] = $map[$state] ?? ['mute', (string) $state];

                        return '<span class="ep-pill ep-pill--' . $tone . '">' . e($label) . '</span>';
                    }),

                Tables\Columns\TextColumn::make('codes_count')
                    ->label(__('Codes'))
                    ->counts('codes'),

                Tables\Columns\TextColumn::make('redemption_count')
                    ->label(__('Redemptions')),

                Tables\Columns\TextColumn::make('starts_at')
                    ->label(__('Starts'))
                    ->date('d.m.Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('ends_at')
                    ->label(__('Ends'))
                    ->date('d.m.Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => __('Draft'),
                        'active' => __('Active'),
                        'paused' => __('Paused'),
                        'expired' => __('Expired'),
                        'archived' => __('Archived'),
                    ]),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->color('gray')->tooltip(__('Editează')),
                Actions\Action::make('generate_codes')
                    ->iconButton()
                    ->tooltip(__('Generate Codes'))
                    ->label(__('Generate Codes'))
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->form([
                        Forms\Components\TextInput::make('quantity')
                            ->label(__('Number of codes to generate'))
                            ->numeric()
                            ->default(10)
                            ->minValue(1)
                            ->maxValue(1000)
                            ->required(),
                        Forms\Components\Select::make('discount_type')
                            ->label(__('Discount Type'))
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
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Percentage (e.g., 10 for 10%) or fixed amount in EUR'),
                    ])
                    ->action(function (CouponCampaign $record, array $data): void {
                        $marketplace = static::getMarketplaceClient();
                        for ($i = 0; $i < $data['quantity']; $i++) {
                            \App\Models\Coupon\CouponCode::create([
                                'campaign_id' => $record->id,
                                'marketplace_client_id' => $marketplace->id,
                                'code' => strtoupper(substr(md5(uniqid()), 0, 8)),
                                'discount_type' => $data['discount_type'],
                                'discount_value' => $data['discount_value'],
                                'status' => 'active',
                            ]);
                        }
                        \Filament\Notifications\Notification::make()
                            ->success()
                            ->title(__('Codes Generated'))
                            ->body("{$data['quantity']} coupon codes have been created.")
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
            'index' => Pages\ListCouponCampaigns::route('/'),
            'create' => Pages\CreateCouponCampaign::route('/create'),
            'edit' => Pages\EditCouponCampaign::route('/{record}/edit'),
        ];
    }
}
