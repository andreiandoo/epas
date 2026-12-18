<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\PassProductResource\Pages;
use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePassProduct;
use BackedEnum;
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
use Illuminate\Validation\Rules\Unique;

class PassProductResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;
    use HasMarketplaceContext;

    protected static ?string $model = MarketplacePassProduct::class;
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-identification';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';
    protected static ?int $navigationSort = 40;
    protected static ?string $navigationLabel = 'Abonamente';
    protected static ?string $modelLabel = 'Abonament';
    protected static ?string $pluralModelLabel = 'Abonamente';
    protected static ?string $slug = 'abonamente';

    public const STATUSES = [
        'draft'  => 'Ciornă (nu se vinde)',
        'hidden' => 'Ascuns (se vinde doar prin link direct)',
        'active' => 'În vânzare',
    ];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', static::getMarketplaceClientId() ?? 0);
    }

    public static function organizerOptions(): array
    {
        return MarketplaceOrganizer::where('marketplace_client_id', static::getMarketplaceClientId())
            ->orderBy('name')->get()
            ->mapWithKeys(fn ($o) => [$o->id => $o->name . ' (#' . $o->id . ')'])->all();
    }

    /** Evenimentele viitoare ale organizatorilor (principal + celelalte societăți). */
    public static function eventOptions(int|array|null $organizerIds): array
    {
        $organizerIds = array_values(array_filter(array_map('intval', (array) $organizerIds)));
        if (!$organizerIds) {
            return [];
        }

        $today = now()->toDateString();
        $many = count($organizerIds) > 1;

        return Event::where('marketplace_client_id', static::getMarketplaceClientId())
            ->whereIn('marketplace_organizer_id', $organizerIds)
            ->where(fn ($q) => $q
                ->whereDate('event_date', '>=', $today)
                ->orWhereDate('range_end_date', '>=', $today)
                ->orWhere(fn ($w) => $w->whereNull('event_date')->whereNull('range_end_date')))
            ->with($many ? ['marketplaceOrganizer:id,name'] : [])
            ->orderBy('event_date')
            ->get()
            ->mapWithKeys(function (Event $event) use ($many) {
                $title = (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en'));
                $date = $event->event_date ?? $event->range_start_date;
                $org = $many && $event->marketplaceOrganizer ? ' · ' . $event->marketplaceOrganizer->name : '';

                return [$event->id => $title . ($date ? ' · ' . $date->format('d.m.Y') : '') . $org . ' (#' . $event->id . ')'];
            })
            ->all();
    }

    /** Tipurile de bilet fără loc pe hartă ale evenimentului cadou. */
    public static function giftTicketTypeOptions(int $eventId): array
    {
        if (!$eventId) {
            return [];
        }

        return \App\Models\TicketType::where('event_id', $eventId)
            ->whereHas('event', fn ($q) => $q->where('marketplace_client_id', static::getMarketplaceClientId()))
            ->with(['seatingRows', 'seatingSections'])
            ->orderBy('sort_order')
            ->get()
            ->reject(fn ($t) => \App\Services\Passes\PassReservations::isSeated($t))
            ->mapWithKeys(fn ($t) => [$t->id => $t->name . ' (#' . $t->id . ')'])
            ->all();
    }

    /** Primul organizator ales e principalul; restul sunt societățile suplimentare. */
    public static function saveOrganizers(MarketplacePassProduct $record, array $ids): void
    {
        if (!MarketplacePassProduct::hasExtraOrganizersTable()) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $allowed = array_keys(static::organizerOptions());
        $extra = array_values(array_intersect(array_slice($ids, 1), $allowed));
        $record->extraOrganizers()->sync(array_values(array_diff($extra, [(int) $record->marketplace_organizer_id])));
    }

    public static function form(Schema $schema): Schema
    {
        $tip = 'heroicon-o-information-circle';

        return $schema->components([
            SC\Tabs::make('pass')
                ->persistTabInQueryString()
                ->columnSpanFull()
                ->tabs([
                    SC\Tabs\Tab::make('General')
                        ->icon('heroicon-o-identification')
                        ->schema([
                            SC\Section::make('Abonament')->schema([
                                Forms\Components\Select::make('organizer_ids')
                                    ->label('Organizatori')
                                    ->multiple()
                                    ->options(fn () => static::organizerOptions())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->hintIcon($tip, tooltip: 'Poți alege mai multe societăți ale aceluiași organizator. Abonamentul merge la evenimentele oricăreia. Prima aleasă e firma care vinde abonamentul (comisionul și numele de pe pagină).')
                                    ->columnSpanFull(),

                                Forms\Components\TextInput::make('name')
                                    ->label('Nume')
                                    ->placeholder('Pachet 10 + 3')
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                        if (!$get('slug')) {
                                            $set('slug', Str::slug((string) $state));
                                        }
                                    }),

                                Forms\Components\Select::make('status')
                                    ->label('Stare')
                                    ->options(self::STATUSES)
                                    ->default('draft')
                                    ->required(),

                                Forms\Components\TextInput::make('slug')
                                    ->label('Adresă în pagină')
                                    ->prefix('/abonamente?pachet=')
                                    ->hintIcon($tip, tooltip: 'Linkul direct către abonament.')
                                    ->required()
                                    ->alphaDash()
                                    ->maxLength(255)
                                    ->unique(
                                        ignoreRecord: true,
                                        modifyRuleUsing: fn (Unique $rule) => $rule->where('marketplace_client_id', static::getMarketplaceClientId())
                                    )
                                    ->columnSpanFull(),
                            ])->columns(2),

                            SC\Section::make('Descriere și termeni')->schema([
                                Forms\Components\RichEditor::make('description')->label('Descriere')
                                    ->toolbarButtons(['bold', 'italic', 'underline', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
                                Forms\Components\RichEditor::make('terms')->label('Termeni și condiții')
                                    ->hintIcon($tip, tooltip: 'Cumpărătorul bifează că îi acceptă.')
                                    ->toolbarButtons(['bold', 'italic', 'underline', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo'])
                                    ->required(),
                            ]),
                        ]),

                    SC\Tabs\Tab::make('Intrări și prețuri')
                        ->icon('heroicon-o-ticket')
                        ->schema([
                            SC\Section::make('Intrări și valabilitate')->schema([
                                Forms\Components\TextInput::make('entries_paid')->label('Intrări plătite')
                                    ->numeric()->integer()->minValue(1)->maxValue(1000)->required(),
                                Forms\Components\TextInput::make('entries_bonus')->label('Intrări cadou')
                                    ->numeric()->integer()->minValue(0)->maxValue(1000)->default(0)->required(),
                                Forms\Components\TextInput::make('max_entries_per_event')->label('Maximum intrări pe eveniment')
                                    ->numeric()->integer()->minValue(1)->maxValue(1000)->default(1)->required(),
                                Forms\Components\DatePicker::make('valid_until')->label('Valabil până la')->required()
                                    ->hintIcon($tip, tooltip: 'Ultima zi în care se poate folosi. Cu valabilitate în luni, e limita maximă.'),
                                Forms\Components\TextInput::make('validity_months')->label('Valabilitate în luni')
                                    ->numeric()->integer()->minValue(1)->maxValue(60)
                                    ->hintIcon($tip, tooltip: 'Ex. 6: valabil 6 luni de la cumpărare sau de la „Valabil de la”, dacă e mai târziu, dar nu după data de mai sus. Gol = toate expiră la data de mai sus.'),
                                Forms\Components\DatePicker::make('validity_starts_on')->label('Valabil de la')
                                    ->hintIcon($tip, tooltip: 'Spectacolele dinainte nu intră în abonament, iar lunile de valabilitate curg de la această dată pentru cine cumpără mai devreme. Rezervările se pot deschide oricând. Gol = de la cumpărare.'),
                            ])->columns(3),

                            SC\Section::make('Categorii și prețuri')
                                ->description('Un preț pentru fiecare categorie de locuri.')
                                ->schema([
                                    Forms\Components\Repeater::make('variants')
                                        ->hiddenLabel()
                                        ->relationship('variants')
                                        ->orderColumn('sort_order')
                                        ->schema([
                                            Forms\Components\TextInput::make('category')->label('Categorie')->placeholder('Categoria I')
                                                ->required()->maxLength(255),
                                            Forms\Components\TextInput::make('price')->label('Preț abonament')
                                                ->suffix('RON')->numeric()->minValue(1)->required(),
                                        ])
                                        ->columns(2)
                                        ->minItems(1)
                                        ->defaultItems(1)
                                        ->addActionLabel('Adaugă categorie'),
                                ]),

                            SC\Section::make('Bilete cadou')
                                ->description('Bilete reale la un eveniment, emise automat la fiecare abonament cumpărat. Nu scad intrări din abonament.')
                                ->schema([
                                    Forms\Components\Select::make('gift_event_id')
                                        ->label('Eveniment')
                                        ->options(fn (Get $get) => static::eventOptions((array) $get('organizer_ids')))
                                        ->searchable()
                                        ->live()
                                        ->afterStateUpdated(fn (Set $set) => $set('gift_ticket_type_id', null))
                                        ->hintIcon($tip, tooltip: 'Ex. petrecerea de Crăciun. Evenimentele viitoare ale organizatorilor aleși, publicate sau nu.')
                                        ->columnSpan(2),
                                    Forms\Components\Select::make('gift_ticket_type_id')
                                        ->label('Tip de bilet')
                                        ->options(fn (Get $get) => static::giftTicketTypeOptions((int) $get('gift_event_id')))
                                        ->required(fn (Get $get) => (bool) $get('gift_event_id'))
                                        ->hintIcon($tip, tooltip: 'Doar tipuri fără loc pe hartă: biletele se emit fără ca clientul să aleagă locul.'),
                                    Forms\Components\TextInput::make('gift_tickets')->label('Bilete pe abonament')
                                        ->numeric()->integer()->minValue(0)->maxValue(20)->default(0)
                                        ->required(fn (Get $get) => (bool) $get('gift_event_id')),
                                ])
                                ->columns(4)
                                ->collapsible(),
                        ]),

                    SC\Tabs\Tab::make('Spectacole')
                        ->icon('heroicon-o-calendar-days')
                        ->schema([
                            SC\Section::make('Spectacole care acceptă abonamentul')->schema([
                                Forms\Components\Radio::make('eligibility')
                                    ->hiddenLabel()
                                    ->options([
                                        'all'      => 'Toate evenimentele viitoare ale organizatorilor, până la data de valabilitate',
                                        'except'   => 'Toate, mai puțin evenimentele alese',
                                        'selected' => 'Doar evenimentele alese',
                                    ])
                                    ->default('all')
                                    ->required()
                                    ->live(),
                                Forms\Components\Select::make('event_ids')
                                    ->label(fn (Get $get) => $get('eligibility') === 'except' ? 'Evenimente excluse' : 'Evenimente')
                                    ->multiple()
                                    ->searchable()
                                    ->options(fn (Get $get) => static::eventOptions((array) $get('organizer_ids')))
                                    ->hintIcon($tip, tooltip: 'Evenimentele viitoare ale tuturor organizatorilor aleși în General.')
                                    ->dehydrated(false)
                                    ->visible(fn (Get $get) => in_array($get('eligibility'), ['selected', 'except'], true)),
                                Forms\Components\TagsInput::make('excluded_titles')
                                    ->label('Serii excluse după titlu')
                                    ->placeholder('ex. Lumea Mea')
                                    ->helperText('Spectacolele al căror titlu conține unul dintre aceste cuvinte nu intră în abonament, inclusiv cele programate mai târziu. Literele mari sau mici și diacriticele nu contează.')
                                    ->visible(fn (Get $get) => $get('eligibility') !== 'selected'),
                            ]),
                        ]),

                    SC\Tabs\Tab::make('Vânzare și rezervări')
                        ->icon('heroicon-o-shopping-cart')
                        ->schema([
                            SC\Section::make('Vânzare')->schema([
                                Forms\Components\DateTimePicker::make('sales_start_at')->label('Vânzare de la')
                                    ->timezone(config('app.timezone'))->format('Y-m-d H:i:s')->seconds(false),
                                Forms\Components\DateTimePicker::make('sales_end_at')->label('Vânzare până la')
                                    ->timezone(config('app.timezone'))->format('Y-m-d H:i:s')->seconds(false),
                                Forms\Components\TextInput::make('max_sales')->label('Număr maxim de abonamente')
                                    ->numeric()->integer()->minValue(1)
                                    ->hintIcon($tip, tooltip: 'Gol = fără limită. Cu limită comună, e totalul pe tot grupul.'),
                                Forms\Components\TextInput::make('sales_group')->label('Limită comună')
                                    ->placeholder('ex. pachet-5-plus-1')
                                    ->maxLength(64)
                                    ->hintIcon($tip, tooltip: 'Abonamentele cu același cuvânt aici împart numărul maxim de mai sus. Pune același număr maxim la toate. Gol = limită proprie.'),
                            ])->columns(4),

                            SC\Section::make('Reguli de rezervare')->schema([
                                Forms\Components\DateTimePicker::make('reservations_open_at')->label('Rezervările se deschid pe')
                                    ->timezone(config('app.timezone'))->format('Y-m-d H:i:s')->seconds(false)
                                    ->hintIcon($tip, tooltip: 'Până atunci abonamentul se poate cumpăra, dar nu se pot rezerva spectacole. Gol = imediat după cumpărare.'),
                                Forms\Components\TextInput::make('booking_window_days')->label('Rezervare cu cel mult')
                                    ->suffix('zile înainte de spectacol')
                                    ->numeric()->integer()->minValue(1)->maxValue(730)
                                    ->hintIcon($tip, tooltip: 'Ex. 30: la un spectacol din 15 martie se poate rezerva de pe 13 februarie. Gol = oricând.'),
                                Forms\Components\TextInput::make('cancel_hours')->label('Anulare până la')
                                    ->suffix('ore înainte')
                                    ->numeric()->integer()->minValue(0)->default(24)->required(),
                                Forms\Components\TextInput::make('max_active_events')->label('Spectacole rezervate în avans')
                                    ->numeric()->integer()->minValue(0)->default(3)->required()
                                    ->hintIcon($tip, tooltip: '0 = fără limită.'),
                            ])->columns(2),
                        ]),

                    SC\Tabs\Tab::make('Prezentare')
                        ->icon('heroicon-o-photo')
                        ->schema([
                            SC\Section::make('Pe pagina publică')
                                ->description('Cum arată abonamentul pe /abonamente. Ce lași gol se ia de la organizator (siglă, copertă) sau nu se afișează.')
                                ->schema([
                                    Forms\Components\Select::make('kind')
                                        ->label('Tip')
                                        ->options(MarketplacePassProduct::KINDS)
                                        ->hintIcon($tip, tooltip: 'Filtrul de pe pagina publică și eticheta de pe card.'),
                                    Forms\Components\ColorPicker::make('accent_color')
                                        ->label('Culoarea abonamentului')
                                        ->regex('/^#[0-9a-fA-F]{6}$/')
                                        ->hintIcon($tip, tooltip: 'Culoarea organizatorului. Gol = roșul AmBilet.'),
                                    Forms\Components\TextInput::make('tagline')
                                        ->label('Descriere scurtă')
                                        ->placeholder('Un an de spectacole pentru copii, cu 3 intrări cadou.')
                                        ->maxLength(160)
                                        ->columnSpanFull(),
                                    Forms\Components\TextInput::make('audience')
                                        ->label('Pentru cine e')
                                        ->placeholder('Familii cu copii între 3 și 10 ani')
                                        ->maxLength(120),
                                    Forms\Components\TextInput::make('gift_text')
                                        ->label('Cadou inclus')
                                        ->placeholder('Invitație la petrecerea de Crăciun, pentru toată familia')
                                        ->maxLength(200),
                                    Forms\Components\TagsInput::make('highlights')
                                        ->label('Ce primești')
                                        ->placeholder('Alegi spectacolele când vrei')
                                        ->hintIcon($tip, tooltip: 'Câte un punct; Enter după fiecare.')
                                        ->reorderable()
                                        ->columnSpanFull(),
                                    Forms\Components\TextInput::make('reference_ticket_price')
                                        ->label('Preț obișnuit al unui bilet')
                                        ->suffix('RON')
                                        ->numeric()
                                        ->minValue(0)
                                        ->hintIcon($tip, tooltip: 'Pentru „economisești”. Gol = media prețurilor din spectacolele incluse.'),
                                    Forms\Components\TextInput::make('sort_order')
                                        ->label('Ordine în listă')
                                        ->numeric()
                                        ->integer()
                                        ->default(0)
                                        ->hintIcon($tip, tooltip: 'Mai mic = mai sus.'),
                                ])
                                ->columns(2),

                            SC\Section::make('Imagini')->schema([
                                Forms\Components\FileUpload::make('cover_image')
                                    ->label('Copertă')
                                    ->image()
                                    ->imageResizeMode('cover')
                                    ->imageCropAspectRatio('16:9')
                                    ->imageResizeTargetWidth('1280')
                                    ->imageResizeTargetHeight('720')
                                    ->directory('pass-covers')
                                    ->disk('public')
                                    ->hintIcon($tip, tooltip: '16:9, recomandat 1280×720 px. Gol = coperta organizatorului sau culoarea abonamentului.'),
                                Forms\Components\FileUpload::make('logo_image')
                                    ->label('Siglă')
                                    ->image()
                                    ->imageResizeMode('cover')
                                    ->imageCropAspectRatio('1:1')
                                    ->imageResizeTargetWidth('300')
                                    ->imageResizeTargetHeight('300')
                                    ->directory('pass-logos')
                                    ->disk('public')
                                    ->hintIcon($tip, tooltip: 'Pătrată. Gol = sigla organizatorului.'),
                            ])->columns(2),
                        ]),
                ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nume')->searchable()
                    ->description(fn (MarketplacePassProduct $r) => collect([$r->organizer?->name])
                        ->merge(MarketplacePassProduct::hasExtraOrganizersTable() ? $r->extraOrganizers->pluck('name') : [])
                        ->filter()->implode(', ')),
                Tables\Columns\TextColumn::make('entries')->label('Intrări')
                    ->state(fn (MarketplacePassProduct $r) => $r->entries_paid . ' + ' . $r->entries_bonus),
                Tables\Columns\TextColumn::make('valid_until')->label('Valabil până la')->date('d.m.Y')
                    ->description(fn (MarketplacePassProduct $r) => $r->validity_months ? $r->validity_months . ' luni de la cumpărare' : null),
                Tables\Columns\TextColumn::make('sold')->label('Vândute')
                    ->state(fn (MarketplacePassProduct $r) => $r->passes()->where('status', 'active')->whereNull('meta->test')->count())
                    ->description(fn (MarketplacePassProduct $r) => $r->sales_group && $r->max_sales
                        ? 'grup ' . $r->sales_group . ': ' . $r->passesTaken()['active'] . ' din ' . $r->max_sales
                        : null),
                Tables\Columns\TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => ['draft' => 'Ciornă', 'hidden' => 'Ascuns', 'active' => 'În vânzare'][$state] ?? $state)
                    ->color(fn (string $state) => ['active' => 'success', 'hidden' => 'warning'][$state] ?? 'gray'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListPassProducts::route('/'),
            'create' => Pages\CreatePassProduct::route('/create'),
            'edit'   => Pages\EditPassProduct::route('/{record}/edit'),
        ];
    }
}
