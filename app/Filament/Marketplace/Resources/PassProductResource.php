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

    public static function eventOptions(?int $organizerId): array
    {
        if (!$organizerId) {
            return [];
        }

        $today = now()->toDateString();

        return Event::where('marketplace_client_id', static::getMarketplaceClientId())
            ->where('marketplace_organizer_id', $organizerId)
            ->where(fn ($q) => $q
                ->whereDate('event_date', '>=', $today)
                ->orWhereDate('range_end_date', '>=', $today)
                ->orWhere(fn ($w) => $w->whereNull('event_date')->whereNull('range_end_date')))
            ->orderBy('event_date')
            ->get()
            ->mapWithKeys(function (Event $event) {
                $title = (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en'));
                $date = $event->event_date ?? $event->range_start_date;

                return [$event->id => $title . ($date ? ' · ' . $date->format('d.m.Y') : '') . ' (#' . $event->id . ')'];
            })
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            SC\Section::make('Abonament')->schema([
                Forms\Components\Select::make('marketplace_organizer_id')
                    ->label('Organizator (firma care vinde)')
                    ->options(fn () => MarketplaceOrganizer::where('marketplace_client_id', static::getMarketplaceClientId())
                        ->orderBy('name')->get()
                        ->mapWithKeys(fn ($o) => [$o->id => $o->name . ' (#' . $o->id . ')'])->all())
                    ->searchable()
                    ->required()
                    ->live(),

                Forms\Components\Select::make('status')
                    ->label('Stare')
                    ->options(self::STATUSES)
                    ->default('draft')
                    ->required(),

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

                Forms\Components\TextInput::make('slug')
                    ->label('Adresă în pagină')
                    ->helperText('Linkul direct: /abonamente?pachet=adresa')
                    ->required()
                    ->alphaDash()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('marketplace_client_id', static::getMarketplaceClientId())
                    ),

                Forms\Components\Textarea::make('description')->label('Descriere')->rows(3)->columnSpanFull(),
                Forms\Components\Textarea::make('terms')->label('Termeni și condiții (bifă obligatorie la cumpărare)')
                    ->rows(6)->required()->columnSpanFull(),
            ])->columns(2),

            SC\Section::make('Prezentare pe pagina publică')
                ->description('Cum arată abonamentul pe /abonamente. Ce lași gol se ia de la organizator (siglă, copertă) sau nu se afișează.')
                ->schema([
                    Forms\Components\Select::make('kind')
                        ->label('Tip')
                        ->options(MarketplacePassProduct::KINDS)
                        ->helperText('Filtrul de pe pagina publică și eticheta de pe card.'),
                    Forms\Components\ColorPicker::make('accent_color')
                        ->label('Culoarea abonamentului')
                        ->regex('/^#[0-9a-fA-F]{6}$/')
                        ->helperText('Culoarea organizatorului. Gol = roșul AmBilet.'),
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
                        ->label('Ce primești (câte un punct, Enter după fiecare)')
                        ->placeholder('Alegi spectacolele când vrei')
                        ->reorderable()
                        ->columnSpanFull(),
                    Forms\Components\FileUpload::make('cover_image')
                        ->label('Copertă')
                        ->image()
                        ->imageResizeMode('cover')
                        ->imageCropAspectRatio('16:9')
                        ->imageResizeTargetWidth('1280')
                        ->imageResizeTargetHeight('720')
                        ->directory('pass-covers')
                        ->disk('public')
                        ->helperText('16:9, recomandat 1280×720 px. Gol = coperta organizatorului sau culoarea abonamentului.'),
                    Forms\Components\FileUpload::make('logo_image')
                        ->label('Siglă')
                        ->image()
                        ->imageResizeMode('cover')
                        ->imageCropAspectRatio('1:1')
                        ->imageResizeTargetWidth('300')
                        ->imageResizeTargetHeight('300')
                        ->directory('pass-logos')
                        ->disk('public')
                        ->helperText('Pătrată. Gol = sigla organizatorului.'),
                    Forms\Components\TextInput::make('reference_ticket_price')
                        ->label('Preț obișnuit al unui bilet (RON)')
                        ->numeric()
                        ->minValue(0)
                        ->helperText('Pentru „economisești”. Gol = media prețurilor din spectacolele incluse.'),
                    Forms\Components\TextInput::make('sort_order')
                        ->label('Ordine în listă')
                        ->numeric()
                        ->integer()
                        ->default(0)
                        ->helperText('Mai mic = mai sus.'),
                ])
                ->columns(2)
                ->collapsible(),

            SC\Section::make('Intrări și valabilitate')->schema([
                Forms\Components\TextInput::make('entries_paid')->label('Intrări plătite')
                    ->numeric()->integer()->minValue(1)->maxValue(1000)->required(),
                Forms\Components\TextInput::make('entries_bonus')->label('Intrări cadou')
                    ->numeric()->integer()->minValue(0)->maxValue(1000)->default(0)->required(),
                Forms\Components\TextInput::make('max_entries_per_event')->label('Maximum intrări pe eveniment')
                    ->numeric()->integer()->minValue(1)->maxValue(1000)->default(1)->required(),
                Forms\Components\DatePicker::make('valid_until')->label('Valabil până la')->required(),
            ])->columns(4),

            SC\Section::make('Reguli de rezervare')->schema([
                Forms\Components\TextInput::make('cancel_hours')->label('Anulare până la (ore înainte)')
                    ->numeric()->integer()->minValue(0)->default(24)->required(),
                Forms\Components\TextInput::make('max_active_events')->label('Spectacole rezervate în avans')
                    ->numeric()->integer()->minValue(0)->default(3)->required()->helperText('0 = fără limită'),
            ])->columns(2),

            SC\Section::make('Categorii și prețuri')->schema([
                Forms\Components\Repeater::make('variants')
                    ->hiddenLabel()
                    ->relationship('variants')
                    ->orderColumn('sort_order')
                    ->schema([
                        Forms\Components\TextInput::make('category')->label('Categorie')->placeholder('Categoria I')
                            ->required()->maxLength(255),
                        Forms\Components\TextInput::make('price')->label('Preț abonament (RON)')
                            ->numeric()->minValue(1)->required(),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->defaultItems(1)
                    ->addActionLabel('Adaugă categorie'),
            ]),

            SC\Section::make('Vânzare')->schema([
                Forms\Components\DateTimePicker::make('sales_start_at')->label('Vânzare de la')
                    ->timezone(config('app.timezone'))->format('Y-m-d H:i:s')->seconds(false),
                Forms\Components\DateTimePicker::make('sales_end_at')->label('Vânzare până la')
                    ->timezone(config('app.timezone'))->format('Y-m-d H:i:s')->seconds(false),
                Forms\Components\TextInput::make('max_sales')->label('Număr maxim de abonamente')
                    ->numeric()->integer()->minValue(1)->helperText('Gol = fără limită'),
            ])->columns(3),

            SC\Section::make('Spectacole care acceptă abonamentul')->schema([
                Forms\Components\Radio::make('eligibility')
                    ->hiddenLabel()
                    ->options([
                        'all'      => 'Toate evenimentele viitoare ale organizatorului, până la data de valabilitate',
                        'selected' => 'Doar evenimentele alese',
                    ])
                    ->default('all')
                    ->required()
                    ->live(),
                Forms\Components\Select::make('event_ids')
                    ->label('Evenimente')
                    ->multiple()
                    ->searchable()
                    ->options(fn (Get $get) => static::eventOptions((int) $get('marketplace_organizer_id')))
                    ->dehydrated(false)
                    ->visible(fn (Get $get) => $get('eligibility') === 'selected'),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nume')->searchable()
                    ->description(fn (MarketplacePassProduct $r) => $r->organizer?->name),
                Tables\Columns\TextColumn::make('entries')->label('Intrări')
                    ->state(fn (MarketplacePassProduct $r) => $r->entries_paid . ' + ' . $r->entries_bonus),
                Tables\Columns\TextColumn::make('valid_until')->label('Valabil până la')->date('d.m.Y'),
                Tables\Columns\TextColumn::make('sold')->label('Vândute')
                    ->state(fn (MarketplacePassProduct $r) => $r->passes()->where('status', 'active')->whereNull('meta->test')->count()),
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
