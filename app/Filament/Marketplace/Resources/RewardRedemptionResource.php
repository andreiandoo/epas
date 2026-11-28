<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\RewardRedemptionResource\Pages;
use App\Models\Gamification\RewardRedemption;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RewardRedemptionResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = RewardRedemption::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationLabel = 'Redemption History';

    protected static \UnitEnum|string|null $navigationGroup = 'Gamification';

    protected static ?int $navigationSort = 51;

    protected static ?string $modelLabel = 'Redemption';

    protected static ?string $pluralModelLabel = 'Redemption History';

    protected static ?string $slug = 'gamification-redemptions';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceClientId)
            ->with(['reward', 'customer']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('gamification');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime('d M Y, H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('customer.email')
                    ->label(__('Customer'))
                    ->weight('medium')
                    ->description(fn ($record) => $record->reward?->name)
                    ->searchable(),

                Tables\Columns\TextColumn::make('reward.name')
                    ->label(__('Reward'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),

                Tables\Columns\TextColumn::make('points_spent')
                    ->label(__('Points Spent'))
                    ->alignEnd()
                    ->sortable(),

                Tables\Columns\TextColumn::make('voucher_code')
                    ->label(__('Voucher Code'))
                    ->copyable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'active' => 'success',
                        'used' => 'info',
                        'expired' => 'gray',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('discount_applied')
                    ->label(__('Discount Applied'))
                    ->money('RON')
                    ->alignEnd()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('voucher_used_at')
                    ->label(__('Used At'))
                    ->dateTime('d M Y, H:i')
                    ->placeholder('-'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => __('Pending'),
                        'active' => __('Active'),
                        'used' => __('Used'),
                        'expired' => __('Expired'),
                        'cancelled' => __('Cancelled'),
                    ]),
                Tables\Filters\SelectFilter::make('reward_id')
                    ->label(__('Reward'))
                    ->relationship('reward', 'name->en'),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->label(__('Cancel'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip(__('Cancel'))
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'active')
                    ->action(fn ($record) => $record->cancel(auth()->id())),
                ViewAction::make()->iconButton()->tooltip(__('Vizualizează')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRewardRedemptions::route('/'),
        ];
    }
}
