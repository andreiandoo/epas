<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\SoldPassResource\Pages;
use App\Models\MarketplacePass;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SoldPassResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;
    use HasMarketplaceContext;

    protected static ?string $model = MarketplacePass::class;
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-queue-list';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';
    protected static ?int $navigationSort = 41;
    protected static ?string $navigationLabel = 'Abonamente vândute';
    protected static ?string $modelLabel = 'Abonament vândut';
    protected static ?string $pluralModelLabel = 'Abonamente vândute';
    protected static ?string $slug = 'abonamente-vandute';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', static::getMarketplaceClientId() ?? 0)
            ->with(['customer', 'order', 'organizer']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Cod')->searchable()->copyable()
                    ->description(fn (MarketplacePass $r) => !empty($r->meta['test']) ? 'PROBĂ (plată simulată)' : null),
                Tables\Columns\TextColumn::make('name')->label('Abonament')->searchable()
                    ->description(fn (MarketplacePass $r) => $r->category . ' · ' . $r->organizer?->name),
                Tables\Columns\TextColumn::make('customer.email')->label('Client')->searchable()
                    ->description(fn (MarketplacePass $r) => $r->order?->customer_name),
                Tables\Columns\TextColumn::make('order.order_number')->label('Comandă')->searchable(),
                Tables\Columns\TextColumn::make('entries')->label('Intrări folosite')
                    ->state(fn (MarketplacePass $r) => $r->entries_used . ' / ' . $r->entries_total),
                Tables\Columns\TextColumn::make('amount_paid')->label('Valoare')
                    ->formatStateUsing(fn ($state, MarketplacePass $r) => number_format((float) $state, 2, ',', '.') . ' ' . $r->currency),
                Tables\Columns\TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => ['pending' => 'Neplătit', 'active' => 'Activ', 'cancelled' => 'Anulat'][$state] ?? $state)
                    ->color(fn (string $state) => ['active' => 'success', 'pending' => 'warning', 'cancelled' => 'danger'][$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('created_at')->label('Cumpărat la')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Stare')
                    ->options(['active' => 'Activ', 'pending' => 'Neplătit', 'cancelled' => 'Anulat'])
                    ->default('active'),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSoldPasses::route('/')];
    }
}
