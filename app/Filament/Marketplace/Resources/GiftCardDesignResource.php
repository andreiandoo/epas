<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\GiftCardDesignResource\Pages;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceGiftCard;
use App\Models\MarketplaceGiftCardDesign;
use BackedEnum;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;

class GiftCardDesignResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceGiftCardDesign::class;
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-paint-brush';
    protected static \UnitEnum|string|null $navigationGroup = 'Tools';
    protected static ?int $navigationSort = 15;
    protected static ?string $navigationLabel = 'Gift Card Designs';
    protected static ?string $modelLabel = 'Gift Card Design';
    protected static ?string $pluralModelLabel = 'Gift Card Designs';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id)
            ->ordered();
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->components([
                SC\Section::make(__('Basic Information'))
                    ->schema([
                        Forms\Components\Hidden::make('marketplace_client_id')
                            ->default($marketplace?->id),

                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255)
                            ->alphaDash(),

                        Forms\Components\Textarea::make('description')
                            ->rows(2),

                        Forms\Components\Select::make('occasion')
                            ->options(MarketplaceGiftCard::OCCASIONS),
                    ])->columns(2),

                SC\Section::make(__('Design Assets'))
                    ->schema([
                        Forms\Components\FileUpload::make('preview_image')
                            ->label(__('Preview Image'))
                            ->image()
                            ->directory('gift-card-designs')
                            ->visibility('public'),

                        Forms\Components\TextInput::make('email_template_path')
                            ->label(__('Email Template Path'))
                            ->helperText(__('Path to custom email blade template')),

                        Forms\Components\TextInput::make('pdf_template_path')
                            ->label(__('PDF Template Path'))
                            ->helperText(__('Path to custom PDF blade template')),
                    ])->columns(2),

                SC\Section::make(__('Colors'))
                    ->schema([
                        Forms\Components\ColorPicker::make('colors.primary')
                            ->label(__('Primary Color'))
                            ->default('#4f46e5'),

                        Forms\Components\ColorPicker::make('colors.secondary')
                            ->label(__('Secondary Color'))
                            ->default('#818cf8'),

                        Forms\Components\ColorPicker::make('colors.accent')
                            ->label(__('Accent Color'))
                            ->default('#c7d2fe'),

                        Forms\Components\ColorPicker::make('colors.text')
                            ->label(__('Text Color'))
                            ->default('#1f2937'),
                    ])->columns(4),

                SC\Section::make(__('Status'))
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),

                        Forms\Components\Toggle::make('is_default')
                            ->label(__('Default Design')),

                        Forms\Components\TextInput::make('sort_order')
                            ->numeric()
                            ->default(0),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('preview_image')
                    ->label(__('Preview'))
                    ->circular(false)
                    ->height(50),

                Tables\Columns\TextColumn::make('name')
                    ->weight('medium')
                    ->description(fn ($record) => filled($record->slug) ? (string) $record->slug : null)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('slug')
                    ->searchable()
                    ->fontFamily('mono')
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('occasion')
                    ->formatStateUsing(fn ($state) => MarketplaceGiftCard::OCCASIONS[$state] ?? $state)
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Activă') : __('Inactivă'))
                    ->color(fn ($state) => $state ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('is_default')
                    ->label(__('Default'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Implicit') : '')
                    ->color('warning'),

                Tables\Columns\TextColumn::make('giftCards_count')
                    ->label(__('Used'))
                    ->counts('giftCards')
                    ->alignEnd()
                    ->sortable(),

                Tables\Columns\TextColumn::make('sort_order')
                    ->label(__('Order'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active'),
                Tables\Filters\SelectFilter::make('occasion')
                    ->options(MarketplaceGiftCard::OCCASIONS),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                Action::make('set_default')
                    ->label(__('Set as Default'))
                    ->icon('heroicon-o-star')
                    ->color('warning')
                    ->iconButton()
                    ->tooltip(__('Set as Default'))
                    ->visible(fn ($record) => !$record->is_default)
                    ->action(function ($record) {
                        $record->setAsDefault();

                        Notification::make()
                            ->title(__('Design set as default'))
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGiftCardDesigns::route('/'),
            'create' => Pages\CreateGiftCardDesign::route('/create'),
            'edit' => Pages\EditGiftCardDesign::route('/{record}/edit'),
        ];
    }
}
