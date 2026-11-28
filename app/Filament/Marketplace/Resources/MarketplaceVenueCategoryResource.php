<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\MarketplaceVenueCategoryResource\Pages;
use App\Models\MarketplaceVenueCategory;
use App\Models\Venue;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Illuminate\Support\Str;

class MarketplaceVenueCategoryResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceVenueCategory::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-tag';
    protected static ?string $navigationLabel = 'Categorii Locații';
    protected static ?string $modelLabel = 'Categorie Locație';
    protected static ?string $pluralModelLabel = 'Categorii Locații';
    protected static ?string $navigationParentItem = 'Locații';
    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema->schema([
            Forms\Components\Hidden::make('marketplace_client_id')
                ->default($marketplace?->id),

            // Main Info
            SC\Section::make(__('Informații categorie'))
                ->schema([
                    SC\Tabs::make('Name Translations')
                        ->tabs([
                            SC\Tabs\Tab::make('Română')
                                ->schema([
                                    Forms\Components\TextInput::make('name.ro')
                                        ->label(__('Nume categorie (RO)'))
                                        ->required()
                                        ->maxLength(255)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set) {
                                            if ($state) $set('slug', Str::slug($state));
                                        }),
                                    Forms\Components\Textarea::make('description.ro')
                                        ->label(__('Descriere (RO)'))
                                        ->rows(3),
                                ]),
                            SC\Tabs\Tab::make('English')
                                ->schema([
                                    Forms\Components\TextInput::make('name.en')
                                        ->label(__('Category name (EN)'))
                                        ->maxLength(255),
                                    Forms\Components\Textarea::make('description.en')
                                        ->label(__('Description (EN)'))
                                        ->rows(3),
                                ]),
                        ])->columnSpanFull(),

                    Forms\Components\TextInput::make('slug')
                        ->label(__('Slug'))
                        ->required()
                        ->maxLength(190)
                        ->unique(ignoreRecord: true)
                        ->rule('alpha_dash')
                        ->placeholder('auto-generated'),
                ])->columns(1),

            // Appearance
            SC\Section::make(__('Aspect'))
                ->schema([
                    Forms\Components\TextInput::make('icon')
                        ->label(__('Icon (emoji)'))
                        ->placeholder('🎭')
                        ->maxLength(10),
                    Forms\Components\ColorPicker::make('color')
                        ->label(__('Culoare')),
                    Forms\Components\FileUpload::make('image_url')
                        ->label(__('Imagine'))
                        ->image()
                        ->disk('public')
                        ->directory('venue-categories')
                        ->columnSpanFull(),
                ])->columns(2),

            // Settings
            SC\Section::make(__('Setări'))
                ->schema([
                    Forms\Components\TextInput::make('sort_order')
                        ->label(__('Ordine afișare'))
                        ->numeric()
                        ->default(0)
                        ->minValue(0),
                    Forms\Components\Toggle::make('is_active')
                        ->label(__('Activă'))
                        ->default(true),
                    Forms\Components\Toggle::make('is_featured')
                        ->label(__('Promovată'))
                        ->default(false),
                ])->columns(3),

            // Venues in this category
            SC\Section::make(__('Locații în această categorie'))
                ->description(__('Selectează locațiile care aparțin acestei categorii'))
                ->schema([
                    Forms\Components\Select::make('venues')
                        ->label(__('Locații'))
                        ->relationship(
                            'venues',
                            'name',
                            fn (Builder $query) => $query->where('marketplace_client_id', static::getMarketplaceClient()?->id)
                        )
                        ->getOptionLabelFromRecordUsing(fn ($record) => ($record->getTranslation('name', 'ro') ?? $record->getTranslation('name', 'en')) . ' - ' . $record->city)
                        ->multiple()
                        ->preload()
                        ->searchable()
                        ->columnSpanFull(),
                ])
                ->visible(fn ($record) => $record !== null), // Only show when editing
        ]);
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('icon')
                    ->label('')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make("name.{$lang}")
                    ->label(__('Nume'))
                    ->description(fn ($record) => filled($record->slug) ? '/' . $record->slug : null)
                    ->searchable()
                    ->sortable(),
                Tables\Columns\ColorColumn::make('color')
                    ->label(__('Culoare')),
                Tables\Columns\TextColumn::make('venues_count')
                    ->label(__('Locații'))
                    ->counts('venues')
                    ->badge()
                    ->color('success'),
                Tables\Columns\TextColumn::make('sort_order')
                    ->label(__('Ordine'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Activă'))
                    ->badge()
                    ->state(fn ($record) => $record->is_active ? __('Activ') : __('Inactiv'))
                    ->color(fn ($record) => $record->is_active ? 'success' : 'gray')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_featured')
                    ->label(__('Promovată'))
                    ->boolean(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Active')),
                Tables\Filters\TernaryFilter::make('is_featured')
                    ->label(__('Promovate')),
            ])
            ->actions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([DeleteAction::make()])
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->tooltip(__('Mai multe')),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketplaceVenueCategories::route('/'),
            'create' => Pages\CreateMarketplaceVenueCategory::route('/create'),
            'edit' => Pages\EditMarketplaceVenueCategory::route('/{record}/edit'),
        ];
    }
}
