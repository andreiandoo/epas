<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\EventSeatingLayoutResource\Pages;
use App\Models\Seating\EventSeatingLayout;
use App\Models\Seating\SeatingLayout;
use App\Models\MarketplaceEvent;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Set as SSet;
use Filament\Schemas\Components\Utilities\Get as SGet;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Filament\Support\Enums\FontWeight;
use BackedEnum;
use UnitEnum;

class EventSeatingLayoutResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = EventSeatingLayout::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';
    protected static UnitEnum|string|null $navigationGroup = null;
    protected static ?int $navigationSort = 5;
    protected static ?string $navigationLabel = 'Hărți evenimente';
    protected static ?string $navigationParentItem = 'Hărți';
    protected static ?string $modelLabel = 'Hartă eveniment';
    protected static ?string $pluralModelLabel = 'Hărți evenimente';

    /** Event name for a layout: the panel event (event_id), else the old marketplace event. */
    public static function eventLabel(EventSeatingLayout $record): string
    {
        $title = $record->event?->getTranslation('title', app()->getLocale())
            ?: $record->event?->getTranslation('title', 'ro')
            ?: $record->event?->getTranslation('title', 'en');

        // Some titles are stored with HTML entities ("&amp;"); show them as text.
        $label = $title ?: ($record->marketplaceEvent?->name ?? ($record->event_id ? '#' . $record->event_id : '—'));

        return html_entity_decode((string) $label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();

        // Return event seating layouts belonging to this marketplace
        try {
            return parent::getEloquentQuery()
                ->withoutGlobalScopes()
                ->where('marketplace_client_id', $marketplace?->id)
                ->with(['event', 'marketplaceEvent', 'baseLayout']);
        } catch (\Exception $e) {
            // If column doesn't exist yet, return empty query
            return parent::getEloquentQuery()
                ->withoutGlobalScopes()
                ->whereRaw('1 = 0');
        }
    }

    public static function shouldRegisterNavigation(): bool
    {
        // Check if migration has run by checking if column exists
        try {
            return \Illuminate\Support\Facades\Schema::hasColumn('event_seating_layouts', 'marketplace_client_id');
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema->schema([
            // Hidden marketplace_client_id
            Forms\Components\Hidden::make('marketplace_client_id')
                ->default($marketplace?->id),

            SC\Grid::make(4)->schema([
                SC\Group::make()->columnSpan(3)->schema([
                    // ============================================================
                    // SEARCH EXISTING EVENT SEATING LAYOUTS (only on create page)
                    // ============================================================
                    SC\Section::make(__('Caută configurații existente'))
                        ->description(__('Caută în toate configurările de locuri pentru evenimente. Dacă găsești configurația dorită, o poți adăuga ca partener.'))
                        ->icon('heroicon-o-magnifying-glass')
                        ->extraAttributes(['class' => 'bg-gradient-to-r from-emerald-500/10 to-emerald-600/5 border-emerald-500/30'])
                        ->visible(fn ($operation) => $operation === 'create')
                        ->columnSpanFull()
                        ->schema([
                            Forms\Components\Select::make('search_existing')
                                ->label(__('Caută o configurație existentă'))
                                ->placeholder(__('Scrie numele evenimentului...'))
                                ->searchable()
                                ->prefixIcon('heroicon-o-magnifying-glass')
                                ->getSearchResultsUsing(function (string $search) use ($marketplace): array {
                                    if (strlen($search) < 2) {
                                        return [];
                                    }

                                    // Search in all event seating layouts
                                    return EventSeatingLayout::query()
                                        ->withoutGlobalScopes()
                                        ->with(['event', 'marketplaceEvent', 'baseLayout'])
                                        ->where(function (Builder $q) use ($search) {
                                            // Search by event name (Core events)
                                            $q->whereHas('event', function (Builder $q2) use ($search) {
                                                $q2->where('title', 'ilike', "%{$search}%");
                                            })
                                            // Or by marketplace event name
                                            ->orWhereHas('marketplaceEvent', function (Builder $q2) use ($search) {
                                                $q2->where('name', 'ilike', "%{$search}%");
                                            })
                                            // Or by layout name
                                            ->orWhereHas('baseLayout', function (Builder $q2) use ($search) {
                                                $q2->where('name', 'ilike', "%{$search}%");
                                            });
                                        })
                                        ->limit(20)
                                        ->get()
                                        ->mapWithKeys(function (EventSeatingLayout $esl) use ($marketplace) {
                                            // Determine event name
                                            $eventName = $esl->marketplaceEvent?->name
                                                ?? ($esl->event?->getTranslation('title', app()->getLocale()) ?? $esl->event?->getTranslation('title', 'en'))
                                                ?? "Event #{$esl->event_id}";
                                            $layoutName = $esl->baseLayout?->name ?? 'Unknown layout';
                                            $statusLabel = match ($esl->status) {
                                                'draft' => 'Draft',
                                                'published' => 'Publicat',
                                                'archived' => 'Arhivat',
                                                default => $esl->status,
                                            };

                                            // Ownership status
                                            if ($esl->marketplace_client_id === $marketplace?->id) {
                                                $status = ' [Deja în lista ta]';
                                            } elseif ($esl->marketplace_client_id) {
                                                $status = ' [Aparține altui marketplace]';
                                            } else {
                                                $status = '';
                                            }

                                            return [$esl->id => "{$eventName} - {$layoutName} ({$statusLabel}){$status}"];
                                        })
                                        ->toArray();
                                })
                                ->live()
                                ->afterStateUpdated(function ($state, SSet $set) {
                                    $set('selected_esl_id', $state);
                                })
                                ->hintIcon('heroicon-o-information-circle', tooltip: 'Selectează o configurație pentru a vedea detaliile')
                                ->columnSpanFull(),

                            Forms\Components\Hidden::make('selected_esl_id'),

                            // Show selected details
                            Forms\Components\Placeholder::make('esl_preview')
                                ->label('')
                                ->visible(fn (SGet $get) => !empty($get('search_existing')))
                                ->content(function (SGet $get) use ($marketplace) {
                                    $eslId = $get('search_existing');
                                    if (!$eslId) return '';

                                    $esl = EventSeatingLayout::withoutGlobalScopes()
                                        ->with(['event', 'marketplaceEvent', 'baseLayout'])
                                        ->find($eslId);
                                    if (!$esl) return '';

                                    $eventName = $esl->marketplaceEvent?->name
                                        ?? ($esl->event?->getTranslation('title', 'ro') ?? $esl->event?->getTranslation('title', 'en'))
                                        ?? "Event #{$esl->event_id}";
                                    $layoutName = $esl->baseLayout?->name ?? '-';
                                    $statusLabel = match ($esl->status) {
                                        'draft' => 'Draft',
                                        'published' => 'Publicat',
                                        'archived' => 'Arhivat',
                                        default => $esl->status,
                                    };
                                    $counts = $esl->getSeatStatusCounts();

                                    // Ownership status badge
                                    if ($esl->marketplace_client_id === $marketplace?->id) {
                                        $statusBadge = '<span class="inline-flex items-center px-2 py-1 text-xs font-medium text-blue-700 bg-blue-100 rounded-full dark:text-blue-400 dark:bg-blue-900/30">Deja în lista ta</span>';
                                    } elseif ($esl->marketplace_client_id) {
                                        $statusBadge = '<span class="inline-flex items-center px-2 py-1 text-xs font-medium text-yellow-700 bg-yellow-100 rounded-full dark:text-yellow-400 dark:bg-yellow-900/30">Aparține altui marketplace</span>';
                                    } else {
                                        $statusBadge = '<span class="inline-flex items-center px-2 py-1 text-xs font-medium text-green-700 bg-green-100 rounded-full dark:text-green-400 dark:bg-green-900/30">Disponibil pentru parteneriat</span>';
                                    }

                                    return new HtmlString("
                                        <div class='p-4 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700'>
                                            <div class='flex justify-between items-start mb-3'>
                                                <h4 class='text-lg font-semibold text-gray-900 dark:text-white'>" . e($eventName) . "</h4>
                                                {$statusBadge}
                                            </div>
                                            <div class='grid grid-cols-4 gap-4 text-sm'>
                                                <div>
                                                    <span class='text-gray-500 dark:text-gray-400'>Layout:</span>
                                                    <span class='ml-2 text-gray-900 dark:text-white'>" . e($layoutName) . "</span>
                                                </div>
                                                <div>
                                                    <span class='text-gray-500 dark:text-gray-400'>Status:</span>
                                                    <span class='ml-2 text-gray-900 dark:text-white'>{$statusLabel}</span>
                                                </div>
                                                <div>
                                                    <span class='text-gray-500 dark:text-gray-400'>Total locuri:</span>
                                                    <span class='ml-2 text-gray-900 dark:text-white'>{$counts['total']}</span>
                                                </div>
                                                <div>
                                                    <span class='text-gray-500 dark:text-gray-400'>Disponibile:</span>
                                                    <span class='ml-2 text-gray-900 dark:text-white'>{$counts['available']}</span>
                                                </div>
                                            </div>
                                        </div>
                                    ");
                                })
                                ->columnSpanFull(),

                            SC\Actions::make([
                                Action::make('add_as_partner')
                                    ->label(__('Adaugă ca partener'))
                                    ->icon('heroicon-o-plus-circle')
                                    ->color('success')
                                    ->size('lg')
                                    ->visible(function (SGet $get) use ($marketplace) {
                                        $eslId = $get('search_existing');
                                        if (!$eslId) return false;
                                        $esl = EventSeatingLayout::withoutGlobalScopes()->find($eslId);
                                        return $esl && is_null($esl->marketplace_client_id);
                                    })
                                    ->requiresConfirmation()
                                    ->modalHeading(__('Adaugă configurația ca partener'))
                                    ->modalDescription(__('Această configurație de locuri va fi adăugată în lista ta.'))
                                    ->action(function (SGet $get) use ($marketplace) {
                                        $eslId = $get('search_existing');
                                        $esl = EventSeatingLayout::withoutGlobalScopes()->find($eslId);

                                        if (!$esl) {
                                            Notification::make()
                                                ->title(__('Eroare'))
                                                ->body(__('Configurația nu a fost găsită.'))
                                                ->danger()
                                                ->send();
                                            return;
                                        }

                                        if ($esl->marketplace_client_id) {
                                            Notification::make()
                                                ->title(__('Eroare'))
                                                ->body(__('Această configurație aparține deja unui alt marketplace.'))
                                                ->danger()
                                                ->send();
                                            return;
                                        }

                                        $esl->update([
                                            'marketplace_client_id' => $marketplace?->id,
                                            'is_partner' => true,
                                        ]);

                                        Notification::make()
                                            ->title(__('Configurație adăugată'))
                                            ->body(__('Configurația a fost adăugată ca partener.'))
                                            ->success()
                                            ->send();

                                        return redirect(static::getUrl('index'));
                                    }),
                            ])->visible(fn (SGet $get) => !empty($get('search_existing'))),
                        ]),

                    // Separator
                    Forms\Components\Placeholder::make('or_create_new')
                        ->hiddenLabel()
                        ->visible(fn ($operation) => $operation === 'create')
                        ->content(new HtmlString('
                            <div class="flex items-center gap-4 py-4">
                                <div class="flex-1 border-t border-gray-300 dark:border-gray-600"></div>
                                <span class="text-sm text-gray-500 dark:text-gray-400">sau creează o configurație nouă mai jos</span>
                                <div class="flex-1 border-t border-gray-300 dark:border-gray-600"></div>
                            </div>
                        '))
                        ->columnSpanFull(),

                    // ============================================================
                    // CREATE NEW EVENT SEATING FORM
                    // ============================================================
                    SC\Section::make(__('Eveniment & Layout'))
                        ->icon('heroicon-o-calendar')
                        ->schema([
                            // Layouts created from the event page carry event_id: show that event.
                            Forms\Components\Placeholder::make('linked_event')
                                ->label(__('Eveniment'))
                                ->visible(fn (?EventSeatingLayout $record) => filled($record?->event_id))
                                ->content(function (?EventSeatingLayout $record) {
                                    if (! $record?->event) {
                                        return '#' . $record?->event_id;
                                    }
                                    $url = \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $record->event]);
                                    $date = $record->event->displayDateLabel();

                                    return new \Illuminate\Support\HtmlString(
                                        '<a href="' . e($url) . '" class="font-semibold text-primary-600 hover:underline">' . e(static::eventLabel($record)) . '</a>'
                                        . ($date ? ' <span class="text-gray-500">| ' . e($date) . '</span>' : '')
                                    );
                                })
                                ->columnSpan(1),

                            Forms\Components\Select::make('marketplace_event_id')
                                ->hidden(fn (?EventSeatingLayout $record) => filled($record?->event_id))
                                ->required(fn (?EventSeatingLayout $record) => blank($record?->event_id))
                                ->label(__('Eveniment'))
                                ->options(fn () => MarketplaceEvent::query()
                                    ->where('marketplace_client_id', static::getMarketplaceClient()?->id)
                                    ->orderBy('starts_at', 'desc')
                                    ->limit(100)
                                    ->get()
                                    ->mapWithKeys(fn ($event) => [
                                        $event->id => $event->name . ' (' . $event->starts_at?->format('d.m.Y') . ')'
                                    ])
                                    ->all()
                                )
                                ->searchable()
                                ->helperText(__('Selectează evenimentul pentru care configurezi locurile'))
                                ->columnSpan(1),

                            Forms\Components\Select::make('layout_id')
                                ->label(__('Layout de bază'))
                                ->options(fn () => SeatingLayout::query()
                                    ->withoutGlobalScopes()
                                    ->where(function ($q) {
                                        $q->where('marketplace_client_id', static::getMarketplaceClient()?->id)
                                            ->orWhereNull('marketplace_client_id');
                                    })
                                    ->where('status', 'published')
                                    ->pluck('name', 'id')
                                    ->all()
                                )
                                ->required()
                                ->searchable()
                                ->helperText(__('Alege un layout publicat ca șablon'))
                                ->columnSpan(1),

                            Forms\Components\Select::make('status')
                                ->options([
                                    'draft' => __('Draft'),
                                    'published' => __('Publicat'),
                                    'archived' => __('Arhivat'),
                                ])
                                ->default('draft')
                                ->required()
                                ->helperText(__('Doar configurațiile publicate sunt vizibile public'))
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    SC\Section::make(__('Publicare'))
                        ->icon('heroicon-o-clock')
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            Forms\Components\DateTimePicker::make('published_at')
                                ->timezone(\App\Support\MarketplaceTz::tz())
                                ->label(__('Publicat la'))
                                ->native(false)
                                ->helperText(__('Se setează automat când statusul devine "Publicat"'))
                                ->disabled()
                                ->columnSpan(1),

                            Forms\Components\DateTimePicker::make('archived_at')
                                ->timezone(\App\Support\MarketplaceTz::tz())
                                ->label(__('Arhivat la'))
                                ->native(false)
                                ->helperText(__('Se setează automat când statusul devine "Arhivat"'))
                                ->disabled()
                                ->columnSpan(1),
                        ])
                        ->columns(2),

                    // Partner notes
                    SC\Section::make(__('Note interne'))
                        ->description(__('Note interne (nu sunt vizibile public)'))
                        ->icon('heroicon-o-lock-closed')
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            Forms\Components\Textarea::make('partner_notes')
                                ->label(__('Note'))
                                ->placeholder(__('Note despre această configurație...'))
                                ->rows(4)
                                ->columnSpanFull(),
                        ]),
                ]),

                SC\Group::make()->columnSpan(1)->schema([
                    // Seat inventory (only on edit)
                    SC\Section::make(__('Inventar locuri'))
                        ->icon('heroicon-o-chart-bar')
                        ->compact()
                        ->visible(fn ($operation) => $operation === 'edit')
                        ->schema([
                            Forms\Components\Placeholder::make('seat_stats')
                                ->hiddenLabel()
                                ->content(function (?EventSeatingLayout $record) {
                                    if (!$record) return '';

                                    $counts = $record->getSeatStatusCounts();

                                    return new HtmlString("
                                        <div class='space-y-2 text-sm'>
                                            <div class='flex justify-between'>
                                                <span class='text-gray-500 dark:text-gray-400'>Total:</span>
                                                <span class='font-semibold text-gray-900 dark:text-white'>{$counts['total']}</span>
                                            </div>
                                            <div class='flex justify-between'>
                                                <span class='text-gray-500 dark:text-gray-400'>Disponibile:</span>
                                                <span class='font-semibold text-green-600 dark:text-green-400'>{$counts['available']}</span>
                                            </div>
                                            <div class='flex justify-between'>
                                                <span class='text-gray-500 dark:text-gray-400'>Rezervate:</span>
                                                <span class='font-semibold text-yellow-600 dark:text-yellow-400'>{$counts['held']}</span>
                                            </div>
                                            <div class='flex justify-between'>
                                                <span class='text-gray-500 dark:text-gray-400'>Vândute:</span>
                                                <span class='font-semibold text-blue-600 dark:text-blue-400'>{$counts['sold']}</span>
                                            </div>
                                            <div class='flex justify-between'>
                                                <span class='text-gray-500 dark:text-gray-400'>Blocate:</span>
                                                <span class='font-semibold text-red-600 dark:text-red-400'>{$counts['blocked']}</span>
                                            </div>
                                        </div>
                                    ");
                                }),
                        ]),

                    // Metadata (only on edit)
                    SC\Section::make(__('Metadate'))
                        ->icon('heroicon-o-information-circle')
                        ->compact()
                        ->visible(fn ($operation) => $operation === 'edit')
                        ->schema([
                            Forms\Components\Placeholder::make('created_at')
                                ->label(__('Creat la'))
                                ->content(fn ($record) => \App\Support\MarketplaceTz::fmt($record?->created_at, 'd.m.Y H:i', fallback: '-')),

                            Forms\Components\Placeholder::make('updated_at')
                                ->label(__('Actualizat la'))
                                ->content(fn ($record) => \App\Support\MarketplaceTz::fmt($record?->updated_at, 'd.m.Y H:i', fallback: '-')),
                        ]),

                    // Partner status
                    SC\Section::make(__('Status partener'))
                        ->icon('heroicon-o-user-group')
                        ->compact()
                        ->schema([
                            Forms\Components\Toggle::make('is_partner')
                                ->label(__('Configurație partener'))
                                ->helperText(__('Importată din Core'))
                                ->disabled(),
                        ]),
                ]),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Layouts are linked to the panel's events through event_id; the old
                // marketplace_event_id link is empty on them, so the column showed nothing.
                Tables\Columns\TextColumn::make('event_title')
                    ->label(__('Eveniment'))
                    ->getStateUsing(fn (EventSeatingLayout $record) => static::eventLabel($record))
                    ->description(fn (EventSeatingLayout $record) => $record->event?->displayDateLabel())
                    ->searchable(query: function (Builder $query, string $search): void {
                        $term = '%' . mb_strtolower($search) . '%';
                        $query->where(function (Builder $q) use ($term) {
                            $q->whereHas('event', fn (Builder $e) => \DB::getDriverName() === 'pgsql'
                                    ? $e->whereRaw('unaccent(LOWER(CAST(title AS TEXT))) LIKE unaccent(?)', [$term])
                                    : $e->whereRaw('LOWER(CAST(title AS CHAR)) LIKE ?', [$term]))
                                ->orWhereHas('marketplaceEvent', fn (Builder $e) => $e->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', [$term]));
                        });
                    })
                    ->weight(FontWeight::Bold)
                    ->url(fn (EventSeatingLayout $record) => static::getUrl('edit', ['record' => $record])),

                Tables\Columns\TextColumn::make('baseLayout.name')
                    ->label(__('Layout'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'published' => 'success',
                        'archived' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Draft',
                        'published' => 'Publicat',
                        'archived' => 'Arhivat',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('seats.total')
                    ->label(__('Total'))
                    ->formatStateUsing(fn (EventSeatingLayout $record) => $record->getSeatStatusCounts()['total'] ?? 0)
                    ->sortable(),

                Tables\Columns\TextColumn::make('seats.available')
                    ->label(__('Disponibile'))
                    ->formatStateUsing(fn (EventSeatingLayout $record) => $record->getSeatStatusCounts()['available'] ?? 0)
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('seats.sold')
                    ->label(__('Vândute'))
                    ->formatStateUsing(fn (EventSeatingLayout $record) => $record->getSeatStatusCounts()['sold'] ?? 0)
                    ->badge()
                    ->color('info'),

                Tables\Columns\IconColumn::make('is_partner')
                    ->label(__('Partener'))
                    ->boolean()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('Actualizat'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'draft' => __('Draft'),
                        'published' => __('Publicat'),
                        'archived' => __('Arhivat'),
                    ]),

                Tables\Filters\TernaryFilter::make('is_partner')
                    ->label(__('Doar parteneri')),

                Tables\Filters\SelectFilter::make('marketplace_event')
                    ->label(__('Eveniment'))
                    ->relationship('marketplaceEvent', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                EditAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEventSeatingLayouts::route('/'),
            'create' => Pages\CreateEventSeatingLayout::route('/create'),
            'edit' => Pages\EditEventSeatingLayout::route('/{record}/edit'),
        ];
    }
}
