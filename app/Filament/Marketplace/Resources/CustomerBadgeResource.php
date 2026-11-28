<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\CustomerBadgeResource\Pages;
use App\Models\Gamification\CustomerBadge;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerBadgeResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = CustomerBadge::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationLabel = 'Customer Badges';

    protected static \UnitEnum|string|null $navigationGroup = 'Gamification';

    protected static ?int $navigationSort = 52;

    protected static ?string $modelLabel = 'Customer Badge';

    protected static ?string $pluralModelLabel = 'Customer Badges';

    protected static ?string $slug = 'gamification-customer-badges';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceClientId)
            ->with(['badge', 'customer']);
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
                Tables\Columns\TextColumn::make('earned_at')
                    ->label(__('Earned At'))
                    ->dateTime('d M Y, H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('customer.email')
                    ->label(__('Customer'))
                    ->weight('medium')
                    ->searchable(),

                Tables\Columns\ImageColumn::make('badge.icon_url')
                    ->label(__('Badge'))
                    ->circular(),

                Tables\Columns\TextColumn::make('badge.name')
                    ->label(__('Badge Name'))
                    ->searchable(),

                Tables\Columns\TextColumn::make('badge.rarity_name')
                    ->label(__('Rarity'))
                    ->badge()
                    ->color(fn ($record) => match ($record->badge?->rarity_level) {
                        1 => 'gray',
                        2 => 'success',
                        3 => 'info',
                        4 => 'warning',
                        5 => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('xp_awarded')
                    ->label(__('XP Awarded'))
                    ->alignEnd()
                    ->sortable(),

                Tables\Columns\TextColumn::make('points_awarded')
                    ->label(__('Points Awarded'))
                    ->alignEnd()
                    ->sortable(),
            ])
            ->defaultSort('earned_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('badge_id')
                    ->label(__('Badge'))
                    ->relationship('badge', 'name->en'),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip(__('Vizualizează')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomerBadges::route('/'),
        ];
    }
}
