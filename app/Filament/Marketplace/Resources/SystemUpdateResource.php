<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\SystemUpdateResource\Pages;
use App\Models\SystemUpdate;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Marketplace-scoped changelog / product-announcement resource
 * (Noutăți). Each marketplace admin publishes their own set — public
 * site (ambilet.ro/noutati etc.) shows only entries authored inside
 * that marketplace.
 */
class SystemUpdateResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = SystemUpdate::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-megaphone';
    protected static \UnitEnum|string|null $navigationGroup = 'Content';
    protected static ?int $navigationSort = 20;
    protected static ?string $navigationLabel = 'Noutăți';
    protected static ?string $modelLabel = 'Noutate';
    protected static ?string $pluralModelLabel = 'Noutăți';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceId);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                SC\Grid::make(3)->schema([
                    // ─── LEFT (2/3) — main content ───────────────────
                    SC\Group::make([
                        SC\Section::make(__('Conținut'))
                            ->schema([
                                Forms\Components\TextInput::make('title')
                                    ->label(__('Titlu'))
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, Set $set, Get $get, ?SystemUpdate $record) {
                                        // Auto-slug ONLY when creating (record is null)
                                        // or when the slug is still empty. Never
                                        // rewrite an existing slug — that would
                                        // break already-shared /noutati/{slug}
                                        // links.
                                        if ($record === null && empty($get('slug'))) {
                                            $set('slug', Str::slug((string) $state));
                                        }
                                    }),
                                Forms\Components\TextInput::make('slug')
                                    ->label(__('Slug (URL)'))
                                    ->required()
                                    ->maxLength(255)
                                    ->helperText(__('Se auto-completează din titlu. Poate fi editat înainte de publicare — după publish, nu mai schimba slug-ul ca să nu strici link-urile deja distribuite.'))
                                    ->rule(function (?SystemUpdate $record) {
                                        // Uniqueness scoped per marketplace so
                                        // two marketplaces can each own a
                                        // slug like "release-v3".
                                        return \Illuminate\Validation\Rule::unique('system_updates', 'slug')
                                            ->where('marketplace_client_id', static::getMarketplaceClientId())
                                            ->ignore($record?->id);
                                    }),
                                Forms\Components\Textarea::make('excerpt')
                                    ->label(__('Rezumat (excerpt)'))
                                    ->rows(3)
                                    ->maxLength(300)
                                    ->helperText(__('Max. 300 caractere. Apare pe cardul din pagina de listă /noutati.'))
                                    ->columnSpanFull(),
                                Forms\Components\RichEditor::make('body')
                                    ->label(__('Conținut complet'))
                                    ->helperText(__('Suportă text formatat, linkuri, imagini, embed video YouTube/Vimeo. Sanitizat automat pe salvare.'))
                                    ->columnSpanFull()
                                    ->fileAttachmentsDisk('public')
                                    ->fileAttachmentsDirectory('system-updates')
                                    ->fileAttachmentsVisibility('public'),
                            ])->columns(2),

                        SC\Section::make(__('SEO'))
                            ->description(__('Opțional. Dacă rămân goale, se folosesc titlul și rezumatul.'))
                            ->collapsed()
                            ->schema([
                                Forms\Components\TextInput::make('meta_title')
                                    ->label(__('Meta title'))
                                    ->maxLength(255)
                                    ->helperText(__('Titlul afișat în tab-ul de browser + rezultate Google.')),
                                Forms\Components\Textarea::make('meta_description')
                                    ->label(__('Meta description'))
                                    ->rows(2)
                                    ->maxLength(500)
                                    ->helperText(__('Descriere sub rezultatul Google. 150-160 caractere e ideal.')),
                            ]),
                    ])->columnSpan(2),

                    // ─── RIGHT (1/3) — sidebar ───────────────────────
                    SC\Group::make([
                        SC\Section::make(__('Publicare'))
                            ->schema([
                                Forms\Components\Select::make('status')
                                    ->label(__('Status'))
                                    ->options([
                                        'draft' => __('Draft (invizibil pe site)'),
                                        'published' => __('Publicat'),
                                    ])
                                    ->default('draft')
                                    ->required()
                                    ->live(),
                                Forms\Components\DateTimePicker::make('published_at')
                                    ->timezone(\App\Support\MarketplaceTz::tz())
                                    ->label(__('Data publicării'))
                                    ->native(false)
                                    ->seconds(false)
                                    ->helperText(__('Se completează automat când salvezi cu status "Publicat". Poți edita manual pentru a antedata sau programa.'))
                                    ->visible(fn (Get $get) => $get('status') === 'published'),
                                Forms\Components\Select::make('category')
                                    ->label(__('Categorie'))
                                    ->options([
                                        'interfata' => __('Interfață'),
                                        'organizator' => __('Organizator'),
                                        'client' => __('Client'),
                                        'aplicatie-mobila' => __('Aplicație mobilă'),
                                    ])
                                    ->required()
                                    ->native(false),
                            ]),
                        SC\Section::make(__('Imagine reprezentativă'))
                            ->schema([
                                Forms\Components\FileUpload::make('featured_image')
                                    ->label('')
                                    ->image()
                                    ->disk('public')
                                    ->directory('system-updates/featured')
                                    ->visibility('public')
                                    ->maxSize(5120)
                                    ->imageEditor()
                                    ->imageEditorAspectRatios([null, '16:9', '4:3', '1:1'])
                                    ->helperText(__('Recomandat: 16:9 (ex. 1200×675) — apare ca thumbnail pe /noutati și ca hero pe pagina de detail. Se acceptă orice dimensiune; poți decupa opțional cu creionul (editor).')),
                            ]),
                    ])->columnSpan(1),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('featured_image')
                    ->label('')
                    ->disk('public')
                    ->square()
                    ->size(48)
                    ->defaultImageUrl(fn () => 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#f3f4f6"/><text x="50" y="55" font-family="sans-serif" font-size="10" text-anchor="middle" fill="#9ca3af">no image</text></svg>')),
                Tables\Columns\TextColumn::make('title')
                    ->label(__('Titlu'))
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->weight('medium')
                    ->description(fn (SystemUpdate $r) => filled($r->slug) ? '/' . $r->slug : null),
                Tables\Columns\TextColumn::make('category')
                    ->label(__('Categorie'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'interfata' => 'Interfață',
                        'organizator' => 'Organizator',
                        'client' => 'Client',
                        'aplicatie-mobila' => 'Aplicație mobilă',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'interfata' => 'info',
                        'organizator' => 'warning',
                        'client' => 'success',
                        'aplicatie-mobila' => 'primary',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'published' ? 'Publicat' : 'Draft')
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('published_at')
                    ->label(__('Publicat'))
                    ->dateTime('d M Y, H:i')
                    ->placeholder('—')
                    ->extraAttributes(['class' => 'ep-nowrap'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('Actualizat'))
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => __('Draft'),
                        'published' => __('Publicat'),
                    ]),
                Tables\Filters\SelectFilter::make('category')
                    ->options([
                        'interfata' => __('Interfață'),
                        'organizator' => __('Organizator'),
                        'client' => __('Client'),
                        'aplicatie-mobila' => __('Aplicație mobilă'),
                    ]),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([DeleteAction::make()])
                    ->icon('heroicon-m-ellipsis-horizontal')->color('gray'),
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
            'index'  => Pages\ListSystemUpdates::route('/'),
            'create' => Pages\CreateSystemUpdate::route('/create'),
            'edit'   => Pages\EditSystemUpdate::route('/{record}/edit'),
        ];
    }
}
