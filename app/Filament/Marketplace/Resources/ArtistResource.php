<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\ArtistResource\Pages;
use App\Models\Artist;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Set as SSet;
use Filament\Schemas\Components\Utilities\Get as SGet;
use App\Support\Locations;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ArtistResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = Artist::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationLabel = 'Artiști';
    protected static ?string $modelLabel = 'Artist';
    protected static ?string $pluralModelLabel = 'Artiști';
    protected static \UnitEnum|string|null $navigationGroup = null;
    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) return null;

        return (string) static::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        $artistCountries = self::expandCountryVariants($marketplace?->settings['artist_countries'] ?? []);
        return parent::getEloquentQuery()
            ->whereHas('marketplaceClients', fn (Builder $q) => $q->where('marketplace_artist_partners.marketplace_client_id', $marketplace?->id))
            ->when(!empty($artistCountries), fn ($q) => $q->whereIn('country', $artistCountries));
    }

    /** Public page of the artist on the marketplace site; null when it cannot be derived. */
    public static function publicUrl(?Artist $record): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (! $marketplace || blank($record?->slug)) {
            return null;
        }
        $domain = $marketplace->domain ?? $marketplace->primary_domain ?? null;
        if (! $domain) {
            return null;
        }
        $domain = preg_replace('#^https?://#', '', rtrim($domain, '/'));
        $protocol = str_contains($domain, 'localhost') ? 'http' : 'https';

        return "{$protocol}://{$domain}/artist/{$record->slug}";
    }

    /** Section heading with a muted summary after the title (shown while the card is collapsed). */
    protected static function summaryHeading(string $label, \Closure $summary): \Closure
    {
        return function (?Artist $record, string $operation) use ($label, $summary) {
            $text = ($record?->exists && $operation === 'edit') ? $summary($record) : null;

            return new \Illuminate\Support\HtmlString(
                e($label) . (filled($text) ? ' <span class="ep-art-sum">· ' . e($text) . '</span>' : '')
            );
        };
    }

    protected static function filledCount(Artist $r, array $fields): int
    {
        return collect($fields)->filter(fn ($f) => filled($r->{$f}))->count();
    }

    /**
     * Sections for the side navigation: id, label and whether the card has content.
     *
     * @return array<int, array{id: string, label: string, done: bool}>
     */
    public static function sectionStatus(?Artist $record, array $data = []): array
    {
        if (! $record?->exists) {
            return [];
        }
        $bio = collect((array) $record->bio_html)->contains(fn ($v) => filled(trim(strip_tags((string) $v))));
        $links = static::filledCount($record, ['website', 'facebook_url', 'instagram_url', 'tiktok_url', 'youtube_url', 'spotify_url', 'spotify_id', 'youtube_id']);
        $contact = static::filledCount($record, ['email', 'phone', 'manager_first_name', 'manager_last_name', 'manager_email', 'manager_phone']);
        $agent = static::filledCount($record, ['agent_first_name', 'agent_last_name', 'agent_email', 'agent_phone']);
        $agency = collect(Arr::except((array) $record->booking_agency, ['services']))->filter(fn ($v) => filled($v))->isNotEmpty()
            || filled(data_get($record->booking_agency, 'services'));
        $notes = $data['partner_notes'] ?? null;

        return [
            ['id' => 's-id', 'label' => __('Identitate'), 'done' => filled($record->name) && filled($record->slug)],
            ['id' => 's-media', 'label' => __('Media'), 'done' => filled($record->main_image_url)],
            ['id' => 's-bio', 'label' => __('Biografie'), 'done' => $bio],
            ['id' => 's-ach', 'label' => __('Realizări'), 'done' => count((array) $record->achievements) > 0],
            ['id' => 's-disc', 'label' => __('Discografie'), 'done' => count((array) $record->discography) > 0],
            ['id' => 's-loc', 'label' => __('Locație și categorii'), 'done' => filled($record->country) && filled($record->city) && ($record->artistTypes->isNotEmpty() || $record->artistGenres->isNotEmpty())],
            ['id' => 's-soc', 'label' => __('Social și link-uri'), 'done' => $links > 0],
            ['id' => 's-vid', 'label' => __('Videoclipuri'), 'done' => count((array) $record->youtube_videos) > 0],
            ['id' => 's-contact', 'label' => __('Contact și manager'), 'done' => $contact > 0],
            ['id' => 's-booking', 'label' => __('Booking'), 'done' => $agent > 0 || $agency],
            ['id' => 's-notes', 'label' => __('Note interne'), 'done' => filled($notes)],
        ];
    }

    /** Rows for the "Statistici sociale" card. */
    protected static function socialRows(Artist $r): array
    {
        $n = fn ($v) => static::formatNumber($v === null ? null : (int) $v);
        $spotify = $n($r->spotify_monthly_listeners);
        if ($r->spotify_popularity) {
            $spotify .= ' · ' . __('pop.') . ' ' . $r->spotify_popularity;
        }
        $youtube = $n($r->followers_youtube);
        if ($r->youtube_total_views) {
            $youtube .= ' · ' . $n($r->youtube_total_views) . ' ' . __('vizualizări');
        }

        return [
            [__('Spotify'), $spotify],
            [__('YouTube'), $youtube],
            [__('Instagram'), $n($r->instagram_followers)],
            [__('Facebook'), $n($r->facebook_followers)],
            [__('TikTok'), $n($r->tiktok_followers)],
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema->schema([
            SC\View::make('filament.marketplace.artists.styles')->columnSpanFull(),

            SC\Grid::make(['default' => 1, 'xl' => 12, '2xl' => 12])
                ->extraAttributes(['class' => 'ep-artist-form'])
                ->schema([
                    // Section navigation (edit only), sticky on wide screens
                    SC\View::make('filament.marketplace.venues.section-nav')
                        ->visible(fn (string $operation) => $operation === 'edit')
                        ->columnSpan(['default' => 'full', 'xl' => 'full', '2xl' => 2])
                        ->viewData(fn (?Artist $record, $livewire) => ['sections' => static::sectionStatus($record, (array) ($livewire->data ?? []))]),

                    SC\Group::make()
                        ->columnSpan(fn (string $operation) => $operation === 'edit'
                            ? ['default' => 'full', 'xl' => 8, '2xl' => 7]
                            : ['default' => 'full', 'xl' => 8, '2xl' => 9])
                        ->schema([
                            // IDENTITY
                            SC\Section::make(__('Identitate'))
                                ->id('s-id')
                                ->icon('heroicon-o-identification')
                                ->columns(2)
                                ->schema([
                                    Forms\Components\TextInput::make('name')
                                        ->label(__('Nume artist'))
                                        ->required()
                                        ->maxLength(255)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(function ($state, SSet $set, $context) {
                                            if ($state && $context === 'create') $set('slug', Str::slug($state));
                                        }),
                                    Forms\Components\TextInput::make('slug')
                                        ->label(__('Slug'))
                                        ->required()
                                        ->maxLength(190)
                                        ->unique(ignoreRecord: true)
                                        ->rule('alpha_dash')
                                        ->placeholder('auto-generated-from-name'),

                                    // Real-time search for existing artists in core DB (only on create)
                                    Forms\Components\Placeholder::make('existing_artists_search')
                                        ->label('')
                                        ->columnSpanFull()
                                        ->content(function ($get) use ($marketplace) {
                                            $name = $get('name');
                                            if (empty($name) || mb_strlen($name) < 2) {
                                                return '';
                                            }

                                            $artists = Artist::whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($name) . '%'])
                                                ->with('marketplaceClients')
                                                ->limit(5)
                                                ->get();

                                            if ($artists->isEmpty()) {
                                                return new \Illuminate\Support\HtmlString(
                                                    '<div class="text-xs text-gray-400 italic py-1">Niciun artist existent găsit pentru „' . e($name) . '"</div>'
                                                );
                                            }

                                            $html = '<div class="space-y-1 py-1">'
                                                . '<div class="text-xs font-medium text-amber-600 mb-1">⚠ Artiști existenți cu nume similar:</div>';

                                            foreach ($artists as $artist) {
                                                $isPartner = $artist->marketplaceClients->contains('id', $marketplace?->id);
                                                $city = $artist->city ? ' — ' . e($artist->city) : '';

                                                if ($isPartner) {
                                                    // Already a partner - link to edit
                                                    $editUrl = ArtistResource::getUrl('edit', ['record' => $artist]);
                                                    $html .= '<div class="flex items-center justify-between gap-2 px-2 py-1 rounded bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800">'
                                                        . '<span class="text-xs"><strong>' . e($artist->name) . '</strong>' . $city . '</span>'
                                                        . '<a href="' . $editUrl . '" class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium text-green-700 bg-green-100 rounded hover:bg-green-200">'
                                                        . '✓ Partener — Editează</a>'
                                                        . '</div>';
                                                } else {
                                                    // Available to add as partner — button triggers wire:click
                                                    $html .= '<div class="flex items-center justify-between gap-2 px-2 py-1 rounded bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800">'
                                                        . '<span class="text-xs"><strong>' . e($artist->name) . '</strong>' . $city . '</span>'
                                                        . '<button type="button" wire:click="addArtistAsPartner(' . $artist->id . ')" class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium text-amber-700 bg-amber-100 rounded hover:bg-amber-200 dark:text-amber-300 dark:bg-amber-800 dark:hover:bg-amber-700">'
                                                        . '+ Adaugă partener</button>'
                                                        . '</div>';
                                                }
                                            }

                                            $html .= '</div>';
                                            return new \Illuminate\Support\HtmlString($html);
                                        })
                                        ->visible(fn ($context) => $context === 'create'),

                                    // Band / artist details
                                    Forms\Components\TextInput::make('founded_year')
                                        ->label(__('Anul înființării'))
                                        ->numeric()
                                        ->minValue(1800)
                                        ->maxValue((int) date('Y'))
                                        ->placeholder(__('ex: 1997')),
                                    Forms\Components\TextInput::make('members_count')
                                        ->label(__('Număr membri'))
                                        ->numeric()
                                        ->minValue(1)
                                        ->maxValue(500)
                                        ->placeholder(__('ex: 4')),
                                    Forms\Components\TextInput::make('record_label')
                                        ->label(__('Casă de discuri'))
                                        ->maxLength(255)
                                        ->columnSpanFull()
                                        ->placeholder(__('ex: Universal Music')),
                                ]),

                            // IMAGES
                            SC\Section::make(__('Media'))
                                ->id('s-media')
                                ->icon('heroicon-o-photo')
                                ->columns(['default' => 1, 'md' => 4])
                                ->schema([
                                    Forms\Components\FileUpload::make('main_image_url')
                                        ->label(__('Imagine principală'))
                                        ->columnSpan(['default' => 1, 'md' => 2])
                                        ->image()
                                        ->disk('public')
                                        ->directory('artists')
                                        ->visibility('public')
                                        ->maxSize(10240)
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                                        ->afterStateUpdated(fn ($livewire) => $livewire->skipRender()),
                                    Forms\Components\FileUpload::make('logo_url')
                                        ->label(__('Logo'))
                                        ->image()
                                        ->disk('public')
                                        ->directory('artists/logos')
                                        ->visibility('public')
                                        ->maxSize(10240)
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                                        ->afterStateUpdated(fn ($livewire) => $livewire->skipRender()),
                                    Forms\Components\FileUpload::make('portrait_url')
                                        ->label(__('Portret'))
                                        ->image()
                                        ->disk('public')
                                        ->directory('artists/portraits')
                                        ->visibility('public')
                                        ->maxSize(10240)
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                                        ->afterStateUpdated(fn ($livewire) => $livewire->skipRender()),
                                ]),

                            // BIOGRAPHY - EN/RO
                            SC\Section::make(__('Biografie'))
                                ->id('s-bio')
                                ->icon('heroicon-o-document-text')
                                ->schema([
                                    SC\Tabs::make('Bio Translations')
                                        ->tabs([
                                            SC\Tabs\Tab::make('Română')
                                                ->schema([
                                                    Forms\Components\RichEditor::make('bio_html.ro')
                                                        ->label(__('Biografie (RO)'))
                                                        ->columnSpanFull(),
                                                ]),
                                            SC\Tabs\Tab::make('English')
                                                ->schema([
                                                    Forms\Components\RichEditor::make('bio_html.en')
                                                        ->label(__('Biography (EN)'))
                                                        ->columnSpanFull(),
                                                ]),
                                        ])->columnSpanFull(),
                                ]),

                            // ACHIEVEMENTS
                            SC\Section::make(static::summaryHeading(__('Realizări'), fn (Artist $r) => ($n = count((array) $r->achievements)) ? __(':n realizări', ['n' => $n]) : null))
                                ->id('s-ach')
                                ->icon('heroicon-o-trophy')
                                ->description(__('Realizări cheie ale artistului (ex: premii, număr piese, recorduri). Apar pe pagina publică a artistului.'))
                                ->collapsible()->collapsed()->persistCollapsed()
                                ->schema([
                                    Forms\Components\Repeater::make('achievements')
                                        ->hiddenLabel()
                                        ->schema([
                                            Forms\Components\TextInput::make('title')
                                                ->label(__('Titlu'))
                                                ->required()
                                                ->maxLength(14)
                                                ->placeholder(__('ex: 5× Platinum')),
                                            Forms\Components\TextInput::make('subtitle')
                                                ->label(__('Subtitlu'))
                                                ->required()
                                                ->maxLength(24)
                                                ->placeholder(__('ex: Discuri vândute în RO')),
                                        ])
                                        ->columns(2)
                                        ->reorderable()
                                        ->defaultItems(0)
                                        ->addActionLabel(__('Adaugă achievement'))
                                        ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                        ->collapsible()
                                        ->columnSpanFull(),
                                ]),

                            // DISCOGRAPHY
                            SC\Section::make(static::summaryHeading(__('Discografie'), fn (Artist $r) => ($n = count((array) $r->discography)) ? __(':n lansări', ['n' => $n]) : null))
                                ->id('s-disc')
                                ->icon('heroicon-o-musical-note')
                                ->description(__('Lansări ale artistului. Apar pe pagina publică a artistului.'))
                                ->collapsible()->collapsed()->persistCollapsed()
                                ->schema([
                                    Forms\Components\Repeater::make('discography')
                                        ->hiddenLabel()
                                        ->schema([
                                            Forms\Components\FileUpload::make('image')
                                                ->label(__('Imagine album'))
                                                ->image()
                                                ->disk('public')
                                                ->directory('artists/discography')
                                                ->visibility('public')
                                                ->maxSize(5120)
                                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                                ->afterStateUpdated(fn ($livewire) => $livewire->skipRender()),
                                            Forms\Components\TextInput::make('name')
                                                ->label(__('Nume album'))
                                                ->required()
                                                ->maxLength(255)
                                                ->placeholder(__('ex: Nopți fără somn')),
                                            Forms\Components\Select::make('type')
                                                ->label(__('Tip'))
                                                ->options([
                                                    'album' => __('Album'),
                                                    'ep' => __('EP'),
                                                    'single' => __('Single'),
                                                    'live' => __('Live album'),
                                                    'live_dvd' => __('Live DVD / Blu-ray'),
                                                    'compilation' => __('Compilație'),
                                                    'soundtrack' => __('Coloană sonoră'),
                                                    'remix' => __('Album remix'),
                                                ])
                                                ->native(false)
                                                ->required(),
                                            Forms\Components\TextInput::make('year')
                                                ->label(__('An apariție'))
                                                ->numeric()
                                                ->minValue(1900)
                                                ->maxValue((int) date('Y') + 1)
                                                ->required()
                                                ->placeholder(__('ex: 2024')),
                                        ])
                                        ->columns(4)
                                        ->reorderable()
                                        ->defaultItems(0)
                                        ->addActionLabel(__('Adaugă lansare'))
                                        ->itemLabel(function (array $state): ?string {
                                            $name = $state['name'] ?? null;
                                            $year = $state['year'] ?? null;
                                            if (!$name) return null;
                                            return $year ? ($name . ' · ' . $year) : $name;
                                        })
                                        ->collapsible()
                                        ->columnSpanFull(),
                                ]),

                            // LOCATION + CATEGORIES
                            SC\Section::make(__('Locație și categorii'))
                                ->id('s-loc')
                                ->icon('heroicon-o-map-pin')
                                ->columns(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\Select::make('country')
                                        ->label(__('Țară'))
                                        ->options(Locations::countries())
                                        ->searchable()
                                        ->live()
                                        ->preload(false)
                                        ->afterStateUpdated(function (SSet $set) {
                                            $set('state', null);
                                            $set('city', null);
                                        }),
                                    Forms\Components\Select::make('state')
                                        ->label(__('Județ / Regiune'))
                                        ->options(fn (SGet $get) => $get('country') ? Locations::states($get('country')) : [])
                                        ->searchable()
                                        ->live()
                                        ->preload(false)
                                        ->afterStateUpdated(fn (SSet $set) => $set('city', null)),
                                    Forms\Components\Select::make('city')
                                        ->label(__('Oraș'))
                                        ->options(fn (SGet $get) => ($get('country') && $get('state')) ? Locations::cityOptions($get('country'), $get('state')) : [])
                                        ->searchable()
                                        ->preload(false),

                                    Forms\Components\Select::make('artistGenres')
                                        ->label(__('Genuri muzicale'))
                                        ->columnSpan(['default' => 1, 'md' => 2])
                                        ->relationship('artistGenres', 'slug')
                                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->getTranslation('name', 'ro') ?: $record->getTranslation('name', 'en'))
                                        ->createOptionForm([
                                            Forms\Components\TextInput::make('name.ro')
                                                ->label(__('Nume (RO)'))
                                                ->required(),
                                            Forms\Components\TextInput::make('name.en')
                                                ->label(__('Nume (EN)')),
                                            Forms\Components\TextInput::make('slug')
                                                ->label(__('Slug'))
                                                ->helperText(__('Se generează automat dacă e gol')),
                                        ])
                                        ->createOptionUsing(function (array $data): int {
                                            $slug = $data['slug'] ?? Str::slug($data['name']['ro'] ?? $data['name']['en'] ?? 'genre');
                                            return \App\Models\ArtistGenre::create([
                                                'name' => array_filter([
                                                    'ro' => $data['name']['ro'] ?? null,
                                                    'en' => $data['name']['en'] ?? null,
                                                ]),
                                                'slug' => $slug,
                                            ])->id;
                                        })
                                        ->multiple()
                                        ->preload()
                                        ->searchable(),
                                    Forms\Components\Select::make('artistTypes')
                                        ->label(__('Tip artist'))
                                        ->relationship('artistTypes', 'slug')
                                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->getTranslation('name', 'ro') ?: $record->getTranslation('name', 'en'))
                                        ->multiple()
                                        ->preload()
                                        ->searchable(),
                                ]),

                            // SOCIAL & LINKS
                            SC\Section::make(static::summaryHeading(__('Social și link-uri'), fn (Artist $r) => ($n = static::filledCount($r, ['website', 'facebook_url', 'instagram_url', 'tiktok_url', 'youtube_url', 'spotify_url', 'spotify_id', 'youtube_id'])) ? __(':n din 8', ['n' => $n]) : null))
                                ->id('s-soc')
                                ->icon('heroicon-o-link')
                                ->collapsible()
                                ->collapsed()
                                ->persistCollapsed()
                                ->schema([
                                    Forms\Components\TextInput::make('website')
                                        ->label(__('Website'))
                                        ->url()
                                        ->placeholder('https://...')
                                        ->prefixIcon('heroicon-o-globe-alt'),
                                    Forms\Components\TextInput::make('facebook_url')
                                        ->label(__('Facebook'))
                                        ->url()
                                        ->placeholder('https://facebook.com/...')
                                        ->prefixIcon('heroicon-o-link'),
                                    Forms\Components\TextInput::make('instagram_url')
                                        ->label(__('Instagram'))
                                        ->url()
                                        ->placeholder('https://instagram.com/...')
                                        ->prefixIcon('heroicon-o-link'),
                                    Forms\Components\TextInput::make('tiktok_url')
                                        ->label(__('TikTok'))
                                        ->url()
                                        ->placeholder('https://tiktok.com/@...')
                                        ->prefixIcon('heroicon-o-link'),
                                    Forms\Components\TextInput::make('youtube_url')
                                        ->label(__('YouTube'))
                                        ->url()
                                        ->placeholder('https://youtube.com/...')
                                        ->prefixIcon('heroicon-o-play'),
                                    Forms\Components\TextInput::make('spotify_url')
                                        ->label(__('Spotify'))
                                        ->url()
                                        ->placeholder('https://open.spotify.com/artist/...')
                                        ->prefixIcon('heroicon-o-musical-note'),
                                    Forms\Components\TextInput::make('spotify_id')
                                        ->label(__('Spotify Artist ID'))
                                        ->placeholder(__('e.g. 4gzpq5DPGxSnKTe4SA8HAU'))
                                        ->helperText(__('Se găsește în URL-ul Spotify după /artist/'))
                                        ->prefixIcon('heroicon-o-musical-note'),
                                    Forms\Components\TextInput::make('youtube_id')
                                        ->label(__('YouTube Channel ID'))
                                        ->placeholder(__('e.g. UCq-Fj5jknLsUf-MWSy4_brA'))
                                        ->helperText(__('ID-ul canalului YouTube (nu numele)'))
                                        ->prefixIcon('heroicon-o-play'),
                                ])->columns(2),

                            // YOUTUBE VIDEOS - compact layout
                            SC\Section::make(static::summaryHeading(__('Videoclipuri YouTube'), fn (Artist $r) => ($n = count((array) $r->youtube_videos)) ? __(':n videoclipuri', ['n' => $n]) : null))
                                ->id('s-vid')
                                ->description(__('Maxim 5 videoclipuri'))
                                ->icon('heroicon-o-play')
                                ->collapsible()
                                ->collapsed()
                                ->persistCollapsed()
                                ->schema([
                                    Forms\Components\Repeater::make('youtube_videos')
                                        ->hiddenLabel()
                                        ->schema([
                                            Forms\Components\TextInput::make('url')
                                                ->hiddenLabel()
                                                ->placeholder('https://www.youtube.com/watch?v=...')
                                                ->url()
                                                ->required()
                                                ->prefixIcon('heroicon-o-play')
                                                ->columnSpanFull(),
                                        ])
                                        ->maxItems(5)
                                        ->defaultItems(0)
                                        ->addActionLabel(__('Adaugă videoclip'))
                                        ->reorderable()
                                        ->reorderableWithDragAndDrop()
                                        ->collapsed()
                                        ->itemLabel(fn (array $state) => $state['url'] ?? 'Video')
                                        ->columnSpanFull(),
                                ]),

                            // CONTACT + MANAGER
                            SC\Section::make(static::summaryHeading(__('Contact și manager'), function (Artist $r) {
                                $parts = array_filter([
                                    static::filledCount($r, ['email', 'phone']) ? __('contact') : null,
                                    static::filledCount($r, ['manager_first_name', 'manager_last_name', 'manager_email', 'manager_phone']) ? __('manager') : null,
                                ]);

                                return $parts ? implode(' · ', $parts) : null;
                            }))
                                ->id('s-contact')
                                ->icon('heroicon-o-envelope')
                                ->collapsible()->collapsed()->persistCollapsed()
                                ->columns(2)
                                ->schema([
                                    Forms\Components\TextInput::make('email')
                                        ->label(__('Email'))
                                        ->email()
                                        ->placeholder(__('contact@artist.com'))
                                        ->prefixIcon('heroicon-o-envelope'),
                                    Forms\Components\TextInput::make('phone')
                                        ->label(__('Telefon'))
                                        ->maxLength(64)
                                        ->placeholder('+40 ...')
                                        ->prefixIcon('heroicon-o-phone'),
                                    // MANAGER
                                    SC\Fieldset::make(__('Manager'))
                                        ->columnSpanFull()
                                        ->columns(2)
                                        ->schema([
                                            Forms\Components\TextInput::make('manager_first_name')
                                                ->label(__('Prenume')),
                                            Forms\Components\TextInput::make('manager_last_name')
                                                ->label(__('Nume')),
                                            Forms\Components\TextInput::make('manager_email')
                                                ->label(__('Email'))
                                                ->email(),
                                            Forms\Components\TextInput::make('manager_phone')
                                                ->label(__('Telefon')),
                                        ]),
                                ]),

                            // BOOKING (agent + agency)
                            SC\Section::make(static::summaryHeading(__('Booking'), function (Artist $r) {
                                $parts = array_filter([
                                    static::filledCount($r, ['agent_first_name', 'agent_last_name', 'agent_email', 'agent_phone']) ? __('agent') : null,
                                    collect((array) $r->booking_agency)->filter(fn ($v) => filled($v))->isNotEmpty() ? __('agenție') : null,
                                ]);

                                return $parts ? implode(' · ', $parts) : null;
                            }))
                                ->id('s-booking')
                                ->icon('heroicon-o-briefcase')
                                ->collapsible()->collapsed()->persistCollapsed()
                                ->schema([
                                    SC\Fieldset::make(__('Agent Booking'))
                                        ->columns(2)
                                        ->schema([
                                            Forms\Components\TextInput::make('agent_first_name')
                                                ->label(__('Prenume')),
                                            Forms\Components\TextInput::make('agent_last_name')
                                                ->label(__('Nume')),
                                            Forms\Components\TextInput::make('agent_email')
                                                ->label(__('Email'))
                                                ->email(),
                                            Forms\Components\TextInput::make('agent_phone')
                                                ->label(__('Telefon')),
                                        ]),
                                    // BOOKING AGENCY
                                    SC\Fieldset::make(__('Agenție de Booking'))
                                        ->columns(2)
                                        ->schema([
                                            Forms\Components\TextInput::make('booking_agency.name')
                                                ->label(__('Nume Agenție'))
                                                ->placeholder(__('e.g. Universal Music Romania')),
                                            Forms\Components\TextInput::make('booking_agency.email')
                                                ->label(__('Email'))
                                                ->email()
                                                ->placeholder(__('booking@agency.com')),
                                            Forms\Components\TextInput::make('booking_agency.phone')
                                                ->label(__('Telefon'))
                                                ->placeholder('+40 ...'),
                                            Forms\Components\TextInput::make('booking_agency.website')
                                                ->label(__('Website'))
                                                ->url()
                                                ->placeholder('https://...'),
                                            Forms\Components\CheckboxList::make('booking_agency.services')
                                                ->label(__('Servicii oferite de agenție'))
                                                ->options([
                                                    'booking' => __('Booking'),
                                                    'management' => __('Management'),
                                                    'pr' => __('PR'),
                                                ])
                                                ->columns(3)
                                                ->columnSpanFull(),
                                        ]),
                                ]),

                            // PARTNER NOTES (internal)
                            SC\Section::make(__('Note interne'))
                                ->id('s-notes')
                                ->description(__('Note interne despre acest artist (nu sunt vizibile public)'))
                                ->icon('heroicon-o-lock-closed')
                                ->collapsible()->collapsed()->persistCollapsed()
                                ->schema([
                                    Forms\Components\Textarea::make('partner_notes')
                                        ->label(__('Note'))
                                        ->placeholder(__('Note despre parteneriat, contracte, etc.'))
                                        ->rows(4)
                                        ->columnSpanFull(),
                                ]),
                        ]),

                    // Sidebar
                    SC\Group::make()
                        ->columnSpan(['default' => 'full', 'xl' => 4, '2xl' => 3])
                        ->schema([
                            // Status toggles
                            SC\Section::make(__('Stare'))
                                ->icon('heroicon-o-eye')
                                ->compact()
                                ->schema([
                                    Forms\Components\Toggle::make('is_active')
                                        ->label(__('Activ'))
                                        ->helperText(__('Artistul apare pe site'))
                                        ->default(true)
                                        ->onColor('success')
                                        ->offColor('gray'),
                                    Forms\Components\Toggle::make('is_featured')
                                        ->label(__('Promovat'))
                                        ->helperText(__('Apare în secțiunea de artiști promovați'))
                                        ->default(false)
                                        ->onColor('warning')
                                        ->offColor('gray'),
                                ]),

                            // SOCIAL STATS
                            SC\Section::make(__('Statistici sociale'))
                                ->icon('heroicon-o-chart-bar')
                                ->compact()
                                ->visible(fn (?Artist $record) => $record?->exists)
                                ->schema([
                                    SC\View::make('filament.marketplace.artists.rows')
                                        ->viewData(fn (?Artist $record) => ['rows' => $record?->exists ? static::socialRows($record) : []]),
                                ]),

                            // Meta info + events count
                            SC\Section::make(__('Informații'))
                                ->icon('heroicon-o-information-circle')
                                ->compact()
                                ->visible(fn (?Artist $record) => $record?->exists)
                                ->schema([
                                    SC\View::make('filament.marketplace.artists.rows')
                                        ->viewData(function (?Artist $record) {
                                            if (! $record?->exists) {
                                                return ['rows' => []];
                                            }

                                            $total = $record->events()->count();
                                            $upcoming = $record->events()->where('event_date', '>=', now())->count();
                                            $past = $record->events()->where('event_date', '<', now())->count();

                                            return ['rows' => [
                                                [__('Evenimente'), $total . ' · ' . __(':n viitoare', ['n' => $upcoming]) . ' · ' . __(':n încheiate', ['n' => $past])],
                                                [__('Creat'), \App\Support\MarketplaceTz::fmt($record->created_at, 'd M Y', fallback: '')],
                                                [__('Modificat'), $record->updated_at?->diffForHumans()],
                                                [__('ID'), (string) $record->id, 'mono'],
                                            ]];
                                        }),
                                ]),
                        ]),
                ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('main_image_url')
                    ->label(__('Imagine'))
                    ->circular()
                    ->defaultImageUrl(fn () => 'https://ui-avatars.com/api/?name=A&color=7F9CF5&background=EBF4FF')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Nume'))
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('city')
                    ->label(__('Oraș'))
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('artistTypes')
                    ->label(__('Tip'))
                    ->badge()
                    ->getStateUsing(fn ($record) => $record->artistTypes->map(fn($t) => $t->getTranslation('name', 'ro') ?: $t->getTranslation('name', 'en'))->filter()->toArray())
                    ->toggleable(),
                Tables\Columns\TextColumn::make('artistGenres')
                    ->label(__('Genuri'))
                    ->badge()
                    ->color('info')
                    ->getStateUsing(fn ($record) => $record->artistGenres->map(fn($g) => $g->getTranslation('name', 'ro') ?: $g->getTranslation('name', 'en'))->filter()->toArray())
                    ->toggleable(),
                Tables\Columns\IconColumn::make('is_featured')
                    ->label(__('Promovat'))
                    ->boolean()
                    ->toggleable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('Activ'))
                    ->boolean()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_featured')
                    ->label(__('Doar promovați')),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Doar activi')),
                Tables\Filters\SelectFilter::make('artistTypes')
                    ->label(__('Tip artist'))
                    ->relationship('artistTypes', 'name')
                    ->preload()
                    ->multiple(),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListArtists::route('/'),
            'create' => Pages\CreateArtist::route('/create'),
            'edit' => Pages\EditArtist::route('/{record}/edit'),
        ];
    }

    /**
     * Format large numbers with K/M/B suffixes
     */
    public static function formatNumber(?int $number): string
    {
        if ($number === null || $number === 0) {
            return '-';
        }

        if ($number >= 1000000000) {
            return round($number / 1000000000, 1) . 'B';
        }

        if ($number >= 1000000) {
            return round($number / 1000000, 1) . 'M';
        }

        if ($number >= 1000) {
            return round($number / 1000, 1) . 'K';
        }

        return number_format($number);
    }
}
