<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\TaxRegistryResource\Pages;
use App\Models\MarketplaceTaxRegistry;
use App\Services\LocationService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get as SGet;
use Filament\Schemas\Components\Utilities\Set as SSet;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;

class TaxRegistryResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceTaxRegistry::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-library';

    protected static \UnitEnum|string|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Tax Registry';

    protected static ?string $modelLabel = 'Tax Registry Entry';

    protected static ?string $pluralModelLabel = 'Tax Registry';

    protected static ?string $slug = 'tax-registry';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        $locationService = app(LocationService::class);
        $countries = $locationService->getCountries();

        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Tax Registry'))
                    ->icon('heroicon-o-building-library')
                    ->schema([
                        Forms\Components\Select::make('country')
                            ->label(__('Country'))
                            ->options($countries)
                            ->default('Romania')
                            ->required()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (SSet $set) {
                                $set('county', null);
                                $set('city', null);
                            }),

                        // County / City as text inputs with autocomplete
                        // suggestions instead of strict Selects. The dataset
                        // ships English county names ("Bucharest" not
                        // "București") and only a curated city list per
                        // county — both fail the implicit Select::in
                        // validator when the user types the Romanian /
                        // diacritic-stripped form or a town the dataset
                        // misses. Free text accepts everything; the
                        // datalist still suggests what's available.
                        Forms\Components\TextInput::make('county')
                            ->label(__('County / Județ'))
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->datalist(function (SGet $get) use ($locationService) {
                                $country = $get('country');
                                if (!$country) return [];
                                $code = $locationService->getCountryCode($country);
                                if (!$code) return [];
                                return array_values($locationService->getStates($code));
                            })
                            ->helperText(__('Sugestii din dataset (datalist). Poți tasta orice — București, Bucuresti, Ilfov etc.')),

                        Forms\Components\TextInput::make('city')
                            ->label(__('City / Oraș'))
                            ->maxLength(255)
                            ->datalist(function (SGet $get) use ($locationService) {
                                $country = $get('country');
                                $county = $get('county');
                                if (!$country || !$county) return [];
                                $code = $locationService->getCountryCode($country);
                                if (!$code) return [];
                                return array_values($locationService->getCities($code, $county));
                            })
                            ->helperText(__('Pentru sectoarele Bucureștiului: County = "Bucharest" → datalist va sugera Sector 1-6.')),

                        Forms\Components\TextInput::make('commune')
                            ->label(__('Comună / Sector'))
                            ->maxLength(255)
                            ->placeholder(__('ex: Comuna Berceni, sau Sector 1 dacă City nu acoperă cazul'))
                            ->helperText(__('Câmp liber pentru subdiviziuni (comune, sectoare etc.) care nu apar în lista City.')),

                        Forms\Components\TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255)
                            ->placeholder(__('Company or Person Name')),

                        Forms\Components\TextInput::make('subname')
                            ->label(__('Subname / Department'))
                            ->maxLength(255)
                            ->placeholder(__('Optional subdivision')),

                        Forms\Components\Textarea::make('address')
                            ->label(__('Address'))
                            ->rows(2)
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('directions')
                            ->label(__('Indicații'))
                            ->rows(3)
                            ->columnSpanFull()
                            ->placeholder(__('Indicații de acces, puncte de reper, etc.')),

                        Forms\Components\TextInput::make('phone')
                            ->label(__('Phone'))
                            ->maxLength(255)
                            ->placeholder(__('ex: 021 318 03 40 / 0312 256 411 (poate conține mai multe numere, fax, etc.)')),

                        Forms\Components\TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('email2')
                            ->label(__('Email 2'))
                            ->email()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('website_url')
                            ->label(__('Website URL'))
                            // ->url() removed 2026-08-17 — some tax
                            // registries publish plain hostnames ("dgitl-s1.ro")
                            // instead of proper URLs, and the validator
                            // rejected them. Field is now free text.
                            ->maxLength(255)
                            ->placeholder('https://...'),

                        Forms\Components\TextInput::make('cif')
                            ->label(__('CIF / Tax ID'))
                            ->maxLength(50)
                            ->placeholder(__('e.g., RO12345678')),

                        Forms\Components\TextInput::make('iban')
                            ->label(__('IBAN'))
                            ->maxLength(50)
                            ->placeholder(__('e.g., RO49AAAA1B31007593840000')),

                        Forms\Components\TextInput::make('siruta_code')
                            ->label(__('Cod SIRUTA'))
                            ->maxLength(50),

                        Forms\Components\TextInput::make('tax_rate')
                            ->label(__('Cotă'))
                            ->helperText(__('Procent de impozitare (ex: 2 sau 5)'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.01)
                            ->suffix('%'),

                        Forms\Components\FileUpload::make('coat_of_arms')
                            ->label(__('Stema'))
                            ->helperText(__('Imagine PNG/JPG cu stema unității administrativ-teritoriale.'))
                            ->disk('public')
                            ->directory('tax-registry-coat-of-arms')
                            ->image()
                            ->imageEditor()
                            ->acceptedFileTypes(['image/png', 'image/jpeg'])
                            ->maxSize(2048)
                            ->downloadable()
                            ->openable()
                            ->columnSpanFull(),

                        Forms\Components\Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make(__('Depunerea documentelor'))
                    ->icon('heroicon-o-paper-airplane')
                    ->description(__('Cum ajung la această primărie cererea de vizare, impozitul și PV-ul de distrugere.'))
                    ->schema([
                        Forms\Components\Select::make('submission_method')
                            ->label(__('Cum se depun actele'))
                            ->options([
                                MarketplaceTaxRegistry::SUBMISSION_EMAIL => 'Pe email',
                                MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY => 'Prin soluție terță',
                            ])
                            ->placeholder(__('Nesetat'))
                            ->native(false)
                            ->live(),

                        Forms\Components\TextInput::make('submission_email')
                            ->label(__('Email pentru documente'))
                            ->email()
                            ->maxLength(255)
                            ->helperText(__('Lasă gol ca să folosim adresa de Email de mai sus.'))
                            ->visible(fn (SGet $get) => $get('submission_method') === MarketplaceTaxRegistry::SUBMISSION_EMAIL),

                        Forms\Components\TextInput::make('third_party_name')
                            ->label(__('Numele soluției terțe'))
                            ->maxLength(255)
                            ->required(fn (SGet $get) => $get('submission_method') === MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY)
                            ->visible(fn (SGet $get) => $get('submission_method') === MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY),

                        Forms\Components\TextInput::make('third_party_url')
                            ->label(__('Link către soluția terță'))
                            ->maxLength(500)
                            ->placeholder('https://...')
                            ->visible(fn (SGet $get) => $get('submission_method') === MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY),

                        Forms\Components\Textarea::make('third_party_procedure')
                            ->label(__('Procedura de depunere'))
                            ->rows(6)
                            ->columnSpanFull()
                            ->placeholder(__('Pașii de urmat: unde te autentifici, ce formular alegi, ce atașezi...'))
                            ->visible(fn (SGet $get) => $get('submission_method') === MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn ($record) => (string) $record->subname),

                Tables\Columns\TextColumn::make('cif')
                    ->label(__('CIF'))
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono')
                    ->size('xs'),

                Tables\Columns\TextColumn::make('county')
                    ->label(__('County'))
                    ->sortable()
                    ->description(fn ($record) => (string) $record->city)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('city')
                    ->label(__('City'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('submission_method')
                    ->label(__('Depunere'))
                    ->state(fn ($record) => $record->submissionLabel() ?? __('Nesetat'))
                    ->badge()
                    ->color(fn ($record) => $record->submission_method ? 'success' : 'warning')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Activ') : __('Inactiv'))
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('Last Modified'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Active')),

                Tables\Filters\SelectFilter::make('submission_method')
                    ->label(__('Depunere'))
                    ->options([
                        MarketplaceTaxRegistry::SUBMISSION_EMAIL => 'Pe email',
                        MarketplaceTaxRegistry::SUBMISSION_THIRD_PARTY => 'Prin soluție terță',
                    ]),

                Tables\Filters\SelectFilter::make('county')
                    ->label(__('County'))
                    ->options(function () {
                        $locationService = app(LocationService::class);
                        return $locationService->getStates('ro');
                    }),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([
                    DeleteAction::make(),
                ])->icon('heroicon-m-ellipsis-horizontal')->color('gray')->tooltip(__('Mai multe')),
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
            'index' => Pages\ListTaxRegistries::route('/'),
            'create' => Pages\CreateTaxRegistry::route('/create'),
            'edit' => Pages\EditTaxRegistry::route('/{record}/edit'),
        ];
    }
}
