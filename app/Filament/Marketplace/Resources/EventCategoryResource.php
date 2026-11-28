<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\EventCategoryResource\Pages;
use App\Models\MarketplaceEventCategory;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\EventType;
use Illuminate\Support\Str;

class EventCategoryResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceEventCategory::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Categorii evenimente';

    protected static ?string $navigationParentItem = 'Evenimente';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Event Category';

    protected static ?string $pluralModelLabel = 'Categorii evenimente';

    protected static ?string $slug = 'event-categories';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplaceClientId);
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();
        $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Section::make(__('Category Details'))
                    ->schema([
                        SC\Tabs::make('Name Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\TextInput::make('name.ro')
                                            ->label(__('Nume categorie (RO)'))
                                            ->required()
                                            ->maxLength(190)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set, \Filament\Schemas\Components\Utilities\Get $get) {
                                                if ($state && !$get('slug')) {
                                                    $set('slug', Str::slug($state));
                                                }
                                            }),
                                    ]),
                                SC\Tabs\Tab::make('English')
                                    ->schema([
                                        Forms\Components\TextInput::make('name.en')
                                            ->label(__('Category name (EN)'))
                                            ->maxLength(190),
                                    ]),
                            ])->columnSpanFull(),

                        SC\Tabs::make('Description Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\Textarea::make('description.ro')
                                            ->label(__('Descriere (RO)'))
                                            ->rows(3),
                                    ]),
                                SC\Tabs\Tab::make('English')
                                    ->schema([
                                        Forms\Components\Textarea::make('description.en')
                                            ->label(__('Description (EN)'))
                                            ->rows(3),
                                    ]),
                            ])->columnSpanFull(),

                        Forms\Components\TextInput::make('slug')
                            ->label(__('Slug'))
                            ->required()
                            ->maxLength(190)
                            ->rule('alpha_dash'),

                        Forms\Components\Select::make('parent_id')
                            ->label(__('Parent Category'))
                            ->options(function () {
                                $marketplace = static::getMarketplaceClient();
                                $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';
                                return MarketplaceEventCategory::where('marketplace_client_id', $marketplace?->id)
                                    ->whereNull('parent_id')
                                    ->orderBy('sort_order')
                                    ->get()
                                    ->mapWithKeys(fn ($c) => [$c->id => $c->name[$lang] ?? $c->name['en'] ?? 'Unnamed']);
                            })
                            ->searchable()
                            ->placeholder(__('None (Top-level category)')),

                        Forms\Components\TextInput::make('sort_order')
                            ->label(__('Sort Order'))
                            ->numeric()
                            ->default(0),

                        Forms\Components\TextInput::make('icon_emoji')
                            ->label(__('Emoji Icon'))
                            ->placeholder('🎵')
                            ->maxLength(10),

                        Forms\Components\TextInput::make('icon')
                            ->label(__('Heroicon'))
                            ->placeholder('heroicon-o-musical-note')
                            ->maxLength(100),

                        Forms\Components\ColorPicker::make('color')
                            ->label(__('Color')),

                        Forms\Components\FileUpload::make('image_url')
                            ->label(__('Category Image'))
                            ->image()
                            ->disk('public')
                            ->directory('event-categories')
                            ->visibility('public')
                            ->helperText(__('După ce încarci imaginea, apasă Save. Imaginea se salvează corect chiar dacă previzualizarea dispare momentan (glitch cosmetic).')),

                        Forms\Components\Toggle::make('is_visible')
                            ->label(__('Visible'))
                            ->default(true),

                        Forms\Components\Toggle::make('is_featured')
                            ->label(__('Featured')),

                        Forms\Components\Select::make('event_type_ids')
                            ->label(__('Linked Event Types'))
                            ->helperText(__('When this category is selected on an event, these event types will be auto-filled'))
                            ->multiple()
                            ->options(function () {
                                return EventType::query()
                                    ->whereNotNull('parent_id')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn ($type) => [
                                        $type->id => ($type->parent ? $type->parent->getTranslation('name', 'ro') . ' > ' : '')
                                            . $type->getTranslation('name', 'ro')
                                    ]);
                            })
                            ->searchable()
                            ->preload()
                            ->columnSpanFull(),

                        SC\Tabs::make('SEO Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\TextInput::make('meta_title.ro')
                                            ->label(__('Meta Title (RO)'))
                                            ->maxLength(70),
                                        Forms\Components\Textarea::make('meta_description.ro')
                                            ->label(__('Meta Description (RO)'))
                                            ->rows(2)
                                            ->maxLength(160),
                                    ]),
                                SC\Tabs\Tab::make('English')
                                    ->schema([
                                        Forms\Components\TextInput::make('meta_title.en')
                                            ->label(__('Meta Title (EN)'))
                                            ->maxLength(70),
                                        Forms\Components\Textarea::make('meta_description.en')
                                            ->label(__('Meta Description (EN)'))
                                            ->rows(2)
                                            ->maxLength(160),
                                    ]),
                            ])->columnSpanFull(),
                    ])->columns(3),

                SC\Section::make(__('SEO Body — "Tot ce trebuie să știi"'))
                    ->description(__('Titlu + corp rich-text afișat sub listingul de activități pe pagina categoriei.'))
                    ->collapsed()
                    ->schema([
                        SC\Tabs::make('SEO Body Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\TextInput::make('seo_body_title.ro')
                                            ->label(__('Titlu (RO)'))
                                            ->placeholder(__('Tot ce trebuie să știi despre escape rooms'))
                                            ->maxLength(190),
                                        Forms\Components\RichEditor::make('seo_body.ro')
                                            ->label(__('Corp text (RO)'))
                                            ->placeholder(__('Scrie aici despre categorie — explicații, sfaturi, recomandări. Poți folosi titluri, liste, link-uri, bold etc.'))
                                            ->toolbarButtons(['bold', 'italic', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'undo', 'redo'])
                                            ->columnSpanFull(),
                                    ]),
                                SC\Tabs\Tab::make('English')
                                    ->schema([
                                        Forms\Components\TextInput::make('seo_body_title.en')
                                            ->label(__('Title (EN)'))
                                            ->maxLength(190),
                                        Forms\Components\RichEditor::make('seo_body.en')
                                            ->label(__('Body (EN)'))
                                            ->toolbarButtons(['bold', 'italic', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'undo', 'redo'])
                                            ->columnSpanFull(),
                                    ]),
                            ])->columnSpanFull(),
                    ])->columns(1),

                SC\Section::make(__('Întrebări frecvente (FAQs)'))
                    ->description(__('Lista de întrebări + răspunsuri afișată sub corpul SEO și inclusă ca FAQPage JSON-LD pentru rich SERP. Doar limba primară (RO).'))
                    ->collapsed()
                    ->schema([
                        Forms\Components\Repeater::make('faqs')
                            ->label(false)
                            ->schema([
                                Forms\Components\TextInput::make('q')
                                    ->label(__('Întrebare'))
                                    ->required()
                                    ->maxLength(200),
                                Forms\Components\Textarea::make('a')
                                    ->label(__('Răspuns'))
                                    ->required()
                                    ->rows(3),
                            ])
                            ->columns(1)
                            ->reorderable()
                            ->collapsible()
                            ->cloneable()
                            ->itemLabel(fn (array $state): ?string => $state['q'] ?? null)
                            ->addActionLabel(__('Adaugă întrebare'))
                            ->columnSpanFull(),
                    ])->columns(1),
            ]) ->columns(1);
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('icon_emoji')
                    ->label('')
                    ->alignCenter()
                    ->width(50),

                Tables\Columns\TextColumn::make("name.{$marketplaceLanguage}")
                    ->label(__('Name'))
                    ->description(fn ($record) => filled($record->slug) ? '/' . $record->slug : null)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('parent.name')
                    ->label(__('Parent'))
                    ->formatStateUsing(function ($state) use ($marketplaceLanguage) {
                        if (is_array($state)) {
                            return $state[$marketplaceLanguage] ?? $state['en'] ?? '-';
                        }
                        return $state ?? '-';
                    }),

                Tables\Columns\TextColumn::make('event_count')
                    ->label(__('Events'))
                    ->sortable(),

                Tables\Columns\ColorColumn::make('color')
                    ->label(__('Color')),

                Tables\Columns\IconColumn::make('image_url')
                    ->label(__('Image'))
                    ->alignCenter()
                    ->boolean()
                    ->state(fn ($record) => filled($record->image_url)),

                Tables\Columns\TextColumn::make('is_visible')
                    ->label(__('Visible'))
                    ->badge()
                    ->state(fn ($record) => $record->is_visible ? __('Vizibil') : __('Ascuns'))
                    ->color(fn ($record) => $record->is_visible ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_featured')
                    ->label(__('Featured'))
                    ->boolean(),

                Tables\Columns\TextColumn::make('sort_order')
                    ->label(__('Order'))
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('parent_id')
                    ->label(__('Parent Category'))
                    ->options(function () {
                        $marketplace = static::getMarketplaceClient();
                        $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';
                        return MarketplaceEventCategory::where('marketplace_client_id', $marketplace?->id)
                            ->whereNull('parent_id')
                            ->orderBy('sort_order')
                            ->get()
                            ->mapWithKeys(fn ($c) => [$c->id => $c->name[$lang] ?? $c->name['en'] ?? 'Unnamed']);
                    }),
                Tables\Filters\TernaryFilter::make('is_visible')
                    ->label(__('Visible')),
                Tables\Filters\TernaryFilter::make('is_featured')
                    ->label(__('Featured')),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([DeleteAction::make()])
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->tooltip(__('Mai multe')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            // Hierarchical display: each parent followed by its own children.
            // Groups are ordered by the parent's sort_order (resolved via the
            // row's own id for parents, parent_id for children); within a group
            // the parent row comes first, then children by their sort_order.
            ->defaultSort(function (Builder $query, string $direction): Builder {
                $t = $query->getModel()->getTable();

                return $query
                    ->orderByRaw("(select p.sort_order from {$t} as p where p.id = coalesce({$t}.parent_id, {$t}.id)) asc")
                    ->orderByRaw("coalesce({$t}.parent_id, {$t}.id) asc")
                    ->orderByRaw("({$t}.parent_id is null) desc")
                    ->orderBy("{$t}.sort_order")
                    ->orderBy("{$t}.id");
            });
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
            'index' => Pages\ListEventCategories::route('/'),
            'create' => Pages\CreateEventCategory::route('/create'),
            'edit' => Pages\EditEventCategory::route('/{record}/edit'),
        ];
    }
}
