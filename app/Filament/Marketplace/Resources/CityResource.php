<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\CityResource\Pages;
use App\Models\MarketplaceCity;
use App\Models\MarketplaceCounty;
use App\Models\MarketplaceRegion;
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
use Illuminate\Support\Str;

class CityResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceCity::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationLabel = 'Orașe';

    protected static ?string $navigationParentItem = 'Locații';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'City';

    protected static ?string $pluralModelLabel = 'Orașe';

    protected static ?string $slug = 'cities';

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

                SC\Grid::make(3)->schema([

                // ============ LEFT COLUMN (2/3) ============
                SC\Grid::make(1)->columnSpan(2)->schema([

                SC\Section::make(__('City Details'))
                    ->schema([
                        SC\Tabs::make('Name Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\TextInput::make('name.ro')
                                            ->label(__('Nume oras (RO)'))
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
                                            ->label(__('City name (EN)'))
                                            ->maxLength(190),
                                    ]),
                            ])->columnSpanFull(),

                        Forms\Components\TextInput::make('slug')
                            ->label(__('Slug'))
                            ->required()
                            ->maxLength(190)
                            ->rule('alpha_dash'),

                        Forms\Components\Select::make('county_id')
                            ->label(__('County (Județ)'))
                            ->options(function () {
                                $marketplace = static::getMarketplaceClient();
                                $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';
                                return MarketplaceCounty::where('marketplace_client_id', $marketplace?->id)
                                    ->with('region')
                                    ->orderBy('code')
                                    ->get()
                                    ->mapWithKeys(fn ($c) => [
                                        $c->id => $c->code . ' - ' . ($c->name[$lang] ?? $c->name['ro'] ?? 'Unnamed')
                                            . ($c->region ? ' (' . ($c->region->name[$lang] ?? $c->region->name['ro'] ?? '') . ')' : '')
                                    ]);
                            })
                            ->searchable()
                            ->required()
                            ->placeholder(__('Select a county'))
                            ->live()
                            ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set) {
                                if ($state) {
                                    $county = MarketplaceCounty::find($state);
                                    if ($county) {
                                        $set('region_id', $county->region_id);
                                    }
                                }
                            }),

                        Forms\Components\Select::make('region_id')
                            ->label(__('Region'))
                            ->options(function () {
                                $marketplace = static::getMarketplaceClient();
                                $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';
                                return MarketplaceRegion::where('marketplace_client_id', $marketplace?->id)
                                    ->orderBy('sort_order')
                                    ->get()
                                    ->mapWithKeys(fn ($r) => [$r->id => $r->name[$lang] ?? $r->name['en'] ?? 'Unnamed']);
                            })
                            ->searchable()
                            ->disabled()
                            ->dehydrated()
                            ->helperText(__('Auto-selected based on county')),

                        Forms\Components\Select::make('country')
                            ->label(__('Country'))
                            ->options([
                                'RO' => __('Romania'),
                                'MD' => __('Moldova'),
                                'HU' => __('Hungary'),
                                'BG' => __('Bulgaria'),
                            ])
                            ->default('RO')
                            ->required(),

                        Forms\Components\TextInput::make('sort_order')
                            ->label(__('Sort Order'))
                            ->numeric()
                            ->default(0),
                    ])->columns(2),

                SC\Section::make(__('Description'))
                    ->schema([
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
                    ]),

                SC\Section::make(__('SEO Body — "Tot ce trebuie să știi"'))
                    ->description(__('Titlu + corp rich-text afișat în ghidul local al orașului.'))
                    ->schema([
                        SC\Tabs::make('SEO Body Translations')
                            ->tabs([
                                SC\Tabs\Tab::make('Română')
                                    ->schema([
                                        Forms\Components\TextInput::make('seo_body_title.ro')
                                            ->label(__('Titlu (RO)'))
                                            ->placeholder(__('Ce să faci în București: idei pentru weekend, familie sau o zi liberă'))
                                            ->maxLength(190),
                                        Forms\Components\RichEditor::make('seo_body.ro')
                                            ->label(__('Corp text (RO)'))
                                            ->placeholder(__('Despre oraș — recomandări, ce să faci, ghid local. Poți folosi titluri, liste, link-uri, bold.'))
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
                    ->description(__('Lista de FAQs afișată pe pagina orașului + inclusă ca FAQPage JSON-LD pentru rich SERP. Doar limba primară (RO).'))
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

                ]), // end LEFT column

                // ============ RIGHT COLUMN (1/3) ============
                SC\Grid::make(1)->columnSpan(1)->schema([

                    SC\Section::make(__('Locație & coordonate'))
                        ->schema([
                            Forms\Components\TextInput::make('latitude')
                                ->label(__('Latitude'))
                                ->numeric()
                                ->step('0.0000001')
                                ->placeholder('44.4268'),

                            Forms\Components\TextInput::make('longitude')
                                ->label(__('Longitude'))
                                ->numeric()
                                ->step('0.0000001')
                                ->placeholder('26.1025'),

                            Forms\Components\TextInput::make('timezone')
                                ->label(__('Timezone'))
                                ->placeholder(__('Europe/Bucharest'))
                                ->maxLength(100),

                            Forms\Components\TextInput::make('population')
                                ->label(__('Population'))
                                ->numeric()
                                ->minValue(0),
                        ])->columns(2),

                    SC\Section::make(__('Aspect & vizibilitate'))
                        ->schema([
                            Forms\Components\FileUpload::make('image_url')
                                ->label(__('City Image'))
                                ->image()
                                ->disk('public')
                                ->directory('cities')
                                ->visibility('public'),

                            Forms\Components\FileUpload::make('cover_image_url')
                                ->label(__('Cover Image'))
                                ->image()
                                ->disk('public')
                                ->directory('cities/covers')
                                ->visibility('public'),

                            Forms\Components\TextInput::make('icon')
                                ->label(__('Icon'))
                                ->placeholder('heroicon-o-building-library')
                                ->maxLength(100),

                            Forms\Components\Toggle::make('is_visible')
                                ->label(__('Visible'))
                                ->default(true),

                            Forms\Components\Toggle::make('is_featured')
                                ->label(__('Featured')),

                            Forms\Components\Toggle::make('is_capital')
                                ->label(__('Capital of Region')),
                        ])->columns(1),

                    SC\Section::make(__('Widget GetYourGuide'))
                        ->description(__('ID-ul numeric al orașului pe GetYourGuide, pentru widget-ul de activități de pe pagina publică.'))
                        ->schema([
                            Forms\Components\TextInput::make('getyourguide_city_id')
                                ->label(__('GetYourGuide City ID'))
                                ->placeholder(__('ex. 124688'))
                                ->maxLength(40)
                                ->helperText(new \Illuminate\Support\HtmlString(
                                    'Caută orașul pe GetYourGuide → ID-ul e numărul după <code>-l</code> în URL (ex. <code>...-l<strong>124688</strong>/</code>).'
                                ))
                                ->hintAction(
                                    \Filament\Actions\Action::make('searchOnGyg')
                                        ->label(__('Caută pe GetYourGuide ↗'))
                                        ->icon('heroicon-o-magnifying-glass')
                                        ->url(function (\Filament\Schemas\Components\Utilities\Get $get, $record = null) {
                                            $name = $get('name');
                                            if (empty($name) && $record) {
                                                $name = $record->name;
                                            }
                                            if (is_array($name)) {
                                                $name = $name['ro'] ?? $name['en'] ?? reset($name) ?? '';
                                            }
                                            $q = urlencode((string) ($name ?: ''));
                                            return $q !== ''
                                                ? "https://www.getyourguide.com/s/?q={$q}"
                                                : 'https://www.getyourguide.com/s/';
                                        }, shouldOpenInNewTab: true)
                                ),
                        ])->columns(1),

                ]), // end RIGHT column

                ]), // end Grid(3)
            ]) ->columns(1);
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make("name.{$marketplaceLanguage}")
                    ->label(__('Name'))
                    ->description(fn ($record) => filled($record->slug) ? '/' . $record->slug : null)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('county.code')
                    ->label(__('County'))
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('region.name')
                    ->label(__('Region'))
                    ->getStateUsing(function ($record) use ($marketplaceLanguage) {
                        $name = $record->region?->name;
                        if (is_array($name)) {
                            return $name[$marketplaceLanguage] ?? $name['ro'] ?? '-';
                        }
                        return $name ?? '-';
                    }),

                Tables\Columns\TextColumn::make('country')
                    ->label(__('Country'))
                    ->badge(),

                // Events / Activities — same column physically, but the
                // label and the source of the count depend on which
                // microservice the marketplace runs. Activities-module
                // marketplaces (bilete.online et al.) compute live from
                // the Activity table because `event_count` is only
                // populated by the events pipeline. Events marketplaces
                // keep using the persisted counter.
                Tables\Columns\TextColumn::make('event_count')
                    ->label(fn () => static::marketplaceHasMicroservice('activities-module')
                        ? 'Activități' : 'Events')
                    ->getStateUsing(function ($record) {
                        if (static::marketplaceHasMicroservice('activities-module')) {
                            return \App\Models\Activity::query()
                                ->where('marketplace_city_id', $record->id)
                                ->count();
                        }
                        return $record->event_count;
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('is_visible')
                    ->label(__('Visible'))
                    ->badge()
                    ->state(fn ($record) => $record->is_visible ? __('Vizibil') : __('Ascuns'))
                    ->color(fn ($record) => $record->is_visible ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_featured')
                    ->label(__('Featured'))
                    ->boolean(),

                Tables\Columns\IconColumn::make('is_capital')
                    ->label(__('Capital'))
                    ->boolean(),

                Tables\Columns\TextColumn::make('sort_order')
                    ->label(__('Order'))
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('region_id')
                    ->label(__('Region'))
                    ->options(function () {
                        $marketplace = static::getMarketplaceClient();
                        $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';
                        return MarketplaceRegion::where('marketplace_client_id', $marketplace?->id)
                            ->orderBy('sort_order')
                            ->get()
                            ->mapWithKeys(fn ($r) => [$r->id => $r->name[$lang] ?? $r->name['en'] ?? 'Unnamed']);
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
            ->defaultSort('sort_order');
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
            'index' => Pages\ListCities::route('/'),
            'create' => Pages\CreateCity::route('/create'),
            'edit' => Pages\EditCity::route('/{record}/edit'),
        ];
    }
}
