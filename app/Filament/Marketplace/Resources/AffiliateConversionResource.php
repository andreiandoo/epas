<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\AffiliateConversionResource\Pages;
use App\Models\AffiliateConversion;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class AffiliateConversionResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = AffiliateConversion::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-currency-dollar';
    protected static ?string $navigationLabel = 'Conversions';
    protected static ?string $navigationParentItem = 'Affiliates';
    protected static \UnitEnum|string|null $navigationGroup = 'Marketing';
    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();

        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id)
            ->with(['affiliate']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('order_ref')
                    ->label(__('Order Ref'))
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('affiliate.name')
                    ->label(__('Affiliate'))
                    ->weight('medium')
                    ->description(fn ($record) => $record->affiliate?->code)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('affiliate.code')
                    ->label(__('Code'))
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('amount')
                    ->label(__('Order Amount'))
                    ->money('RON')
                    ->alignEnd()
                    ->sortable(),

                Tables\Columns\TextColumn::make('commission_value')
                    ->label(__('Commission'))
                    ->money('RON')
                    ->alignEnd()
                    ->sortable()
                    ->color('success'),

                Tables\Columns\BadgeColumn::make('attributed_by')
                    ->label(__('Attribution'))
                    ->colors([
                        'primary' => 'link',
                        'success' => 'coupon',
                    ])
                    ->formatStateUsing(fn ($state) => ucfirst($state)),

                Tables\Columns\BadgeColumn::make('status')
                    ->label(__('Status'))
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'approved',
                        'danger' => 'reversed',
                    ])
                    ->formatStateUsing(fn ($state) => ucfirst($state)),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => __('Pending'),
                        'approved' => __('Approved'),
                        'reversed' => __('Reversed'),
                    ]),

                Tables\Filters\SelectFilter::make('attributed_by')
                    ->label(__('Attribution Type'))
                    ->options([
                        'link' => __('Link'),
                        'coupon' => __('Coupon'),
                    ]),

                Tables\Filters\SelectFilter::make('affiliate_id')
                    ->label(__('Affiliate'))
                    ->relationship('affiliate', 'name'),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label(__('Approve Selected'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $records->each(function ($record) {
                                if ($record->status === 'pending') {
                                    $record->update(['status' => 'approved']);
                                }
                            });
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAffiliateConversions::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
