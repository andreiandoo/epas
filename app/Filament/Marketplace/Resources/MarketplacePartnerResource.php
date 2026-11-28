<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\MarketplacePartnerResource\Pages;
use App\Models\MarketplacePartner;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

/**
 * Media partners (microservice media-partners) and their keys to /api/partner/v1.
 */
class MarketplacePartnerResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplacePartner::class;
    protected static ?string $slug = 'media-partners';
    protected static ?string $navigationLabel = 'Parteneri media';
    protected static ?string $modelLabel = 'partener media';
    protected static ?string $pluralModelLabel = 'parteneri media';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-newspaper';
    protected static \UnitEnum|string|null $navigationGroup = 'Tools';

    public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice(MarketplacePartner::MICROSERVICE);
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', static::getMarketplaceClientId());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Partener'))->schema([
                Forms\Components\TextInput::make('name')
                    ->label(__('Nume'))
                    ->required()
                    ->maxLength(191),

                Forms\Components\TextInput::make('slug')
                    ->label(__('Identificator'))
                    ->required()
                    ->maxLength(64)
                    ->regex('/^[a-z0-9_-]+$/')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule
                        ->where('marketplace_client_id', static::getMarketplaceClientId()))
                    ->helperText(__('Litere mici, fără spații (ex. maximumrock). Implicit devine utm_source.')),

                Forms\Components\Select::make('status')
                    ->label(__('Stare'))
                    ->options(['active' => __('Activ'), 'inactive' => __('Inactiv')])
                    ->default('active')
                    ->required()
                    ->native(false),
            ])->columns(3),

            Section::make(__('Acces API'))->schema([
                Forms\Components\CheckboxList::make('scopes')
                    ->label(__('Drepturi'))
                    ->options(MarketplacePartner::SCOPES)
                    ->default(array_keys(MarketplacePartner::SCOPES))
                    ->columns(2)
                    ->columnSpanFull(),

                Forms\Components\TagsInput::make('allowed_ips')
                    ->label(__('IP-uri permise'))
                    ->placeholder(__('IP sau interval CIDR'))
                    ->helperText(__('Gol = orice IP.')),

                Forms\Components\TextInput::make('rate_limit_per_minute')
                    ->label(__('Cereri pe minut'))
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(10000)
                    ->default(120)
                    ->required(),

                Forms\Components\Placeholder::make('api_key_info')
                    ->label(__('Cheie API'))
                    ->content(fn (?MarketplacePartner $record) => $record?->api_key_prefix
                        ? $record->api_key_prefix . '…'
                        : __('Se generează la salvare și se afișează o singură dată.')),

                Forms\Components\Placeholder::make('last_used_info')
                    ->label(__('Ultima folosire'))
                    ->content(fn (?MarketplacePartner $record) => $record?->last_used_at
                        ? $record->last_used_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') . ' · ' . $record->last_used_ip
                        : __('Niciodată'))
                    ->visibleOn('edit'),

                Forms\Components\Placeholder::make('base_url_info')
                    ->label(__('Adresa API'))
                    ->content(url('/api/partner/v1')),
            ])->columns(2),

            Section::make(__('Notificări (webhook)'))
                ->description(__('La fiecare eveniment nou, modificat, anulat sau șters, partenerul primește un POST semnat și citește apoi evenimentul prin API.'))
                ->schema([
                    Forms\Components\TextInput::make('webhook_url')
                        ->label(__('URL webhook'))
                        ->url()
                        ->rule('starts_with:https://')
                        ->maxLength(2048)
                        ->placeholder('https://…')
                        ->helperText(__('Gol = fără notificări; partenerul se sincronizează singur.')),

                    Forms\Components\TextInput::make('outbound_secret')
                        ->label(__('Secret de semnare'))
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        ->helperText(__('Secret comun (HMAC-SHA256) pentru cererile trimise partenerului. Trimite-l pe un canal sigur.'))
                        ->suffixAction(
                            \Filament\Actions\Action::make('generateOutboundSecret')
                                ->icon('heroicon-m-arrow-path')
                                ->label(__('Generează'))
                                ->action(fn (Set $set) => $set('outbound_secret', Str::random(48)))
                        ),
                ])->columns(2),

            Section::make(__('Reclame'))
                ->description(__('Reclamele create în „Reclame parteneri” sunt publicate pe site-ul partenerului prin API-ul lui, semnate cu secretul de mai sus.'))
                ->schema([
                    Forms\Components\TextInput::make('ads_api_url')
                        ->label(__('Adresa API pentru reclame'))
                        ->url()
                        ->rule('starts_with:https://')
                        ->maxLength(2048)
                        ->placeholder('https://www.maximumrock.ro/wp-json/maximumrock/v1')
                        ->helperText(__('Fără /ads la final. Gol = partenerul nu primește reclame.')),

                    Forms\Components\TextInput::make('settings.ads.header_prefix')
                        ->label(__('Prefix antete semnătură'))
                        ->placeholder(__('X-Ambilet'))
                        ->regex('/^X-[A-Za-z0-9-]{1,30}$/')
                        ->maxLength(32)
                        ->helperText(__('Cum își numește partenerul antetele, ex. X-MR → X-MR-Timestamp și X-MR-Signature.')),
                ])->columns(2),

            Section::make(__('Articole'))
                ->description(__('Articolele trimise de partener apar pe pagina artistului, cu link către site-ul partenerului.'))
                ->schema([
                    Forms\Components\TextInput::make('settings.articles.domain')
                        ->label(__('Domeniul site-ului partenerului'))
                        ->placeholder('maximumrock.ro')
                        ->maxLength(191)
                        ->helperText(__('Sunt acceptate doar articole cu link pe acest domeniu (și subdomeniile lui). Gol = niciun articol acceptat.')),
                ]),

            Section::make(__('Linkuri de bilete'))
                ->description(__('Parametrii UTM adăugați linkurilor către evenimente pe care le primește partenerul.'))
                ->schema([
                    Forms\Components\TextInput::make('settings.utm.source')
                        ->label('utm_source')
                        ->placeholder(__('implicit: identificatorul'))
                        ->maxLength(100),

                    Forms\Components\TextInput::make('settings.utm.medium')
                        ->label('utm_medium')
                        ->placeholder(__('implicit: referral'))
                        ->maxLength(100),

                    Forms\Components\TextInput::make('settings.utm.campaign')
                        ->label('utm_campaign')
                        ->maxLength(100),
                ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Nume'))
                    ->searchable()
                    ->weight('medium')
                    ->description(fn ($record) => filled($record->slug) ? (string) $record->slug : null),
                Tables\Columns\TextColumn::make('slug')
                    ->label(__('Identificator'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Stare'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'active' ? 'Activ' : 'Inactiv')
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('scopes')->label(__('Drepturi'))->badge(),
                Tables\Columns\TextColumn::make('api_key_prefix')
                    ->label(__('Cheie'))
                    ->formatStateUsing(fn (?string $state) => $state ? $state . '…' : '—'),
                Tables\Columns\TextColumn::make('last_used_at')->label(__('Ultima folosire'))->since()->placeholder(__('Niciodată')),
            ])
            ->defaultSort('name')
            ->recordActions([
                \Filament\Actions\EditAction::make()->iconButton()->tooltip(__('Editează')),
            ]);
    }

    /**
     * Show a freshly generated key once, as a notification that stays until closed.
     */
    public static function notifyNewKey(MarketplacePartner $partner, string $plainKey): void
    {
        Notification::make()
            ->title(__('Cheia API pentru') . ' ' . $partner->name)
            ->body(new HtmlString(
                e(__('Copiaz-o acum: nu mai poate fi afișată.')) . '<br>'
                . '<code style="user-select:all;word-break:break-all">' . e($plainKey) . '</code>'
            ))
            ->warning()
            ->persistent()
            ->send();
    }

    public static function getRelations(): array
    {
        return [
            MarketplacePartnerResource\RelationManagers\DeliveriesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketplacePartners::route('/'),
            'create' => Pages\CreateMarketplacePartner::route('/create'),
            'edit' => Pages\EditMarketplacePartner::route('/{record}/edit'),
        ];
    }
}
