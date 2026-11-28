<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\EmailTemplateResource\Pages;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceEmailTemplate;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\EditAction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Support\HtmlString;

class EmailTemplateResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceEmailTemplate::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-text';
    protected static \UnitEnum|string|null $navigationGroup = 'Communications';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'Email Templates';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplace?->id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                SC\Grid::make(3)
                    ->schema([
                        // LEFT COLUMN — Email Content (2/3 width)
                        SC\Group::make([
                            SC\Section::make(__('Email Content'))
                                ->schema([
                                    Forms\Components\TextInput::make('subject')
                                        ->label(__('Subject'))
                                        ->required()
                                        ->maxLength(255)
                                        ->helperText(__('Suportă variabile: {{customer_name}}, {{order_number}}, etc.')),
                                    Forms\Components\Textarea::make('body_html')
                                        ->label(__('HTML Body'))
                                        ->required()
                                        ->rows(25)
                                        ->columnSpanFull()
                                        ->extraAttributes(['id' => 'body-html-editor'])
                                        ->helperText(__('Cod HTML complet al emailului. Folosește {{variable}} pentru conținut dinamic.')),
                                    SC\View::make('filament.marketplace.components.html-live-preview')
                                        ->columnSpanFull(),
                                    Forms\Components\Textarea::make('body_text')
                                        ->label(__('Plain Text Body'))
                                        ->rows(5)
                                        ->columnSpanFull()
                                        ->helperText(__('Versiune text simplu (opțional). Se generează automat din HTML dacă lipsește.')),
                                ]),
                        ])->columnSpan(2),

                        // RIGHT COLUMN — Template Details + Variables (1/3 width)
                        SC\Group::make([
                            SC\Section::make(__('Template Details'))
                                ->schema([
                                    Forms\Components\Select::make('slug')
                                        ->label(__('Template Type'))
                                        ->options(MarketplaceEmailTemplate::TEMPLATE_SLUGS)
                                        ->required()
                                        ->live()
                                        ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule) {
                                            $marketplace = static::getMarketplaceClient();
                                            return $rule->where('marketplace_client_id', $marketplace?->id);
                                        })
                                        ->helperText(__('Fiecare tip poate exista o singură dată')),
                                    Forms\Components\TextInput::make('name')
                                        ->required()
                                        ->maxLength(255)
                                        ->helperText(__('Nume intern')),
                                    Forms\Components\Select::make('category')
                                        ->options([
                                            'transactional' => __('Tranzacțional'),
                                            'notification' => __('Notificare'),
                                            'marketing' => __('Marketing'),
                                        ])
                                        ->default('transactional'),
                                    Forms\Components\Toggle::make('is_active')
                                        ->label(__('Active'))
                                        ->default(true),
                                    Forms\Components\Toggle::make('notify_organizer')
                                        ->label(__('Se trimite și organizatorului'))
                                        ->helperText(__('Dacă e activat, acest tip de email poate fi trimis și pe adresa organizatorului (dacă evenimentul are notificările activate).'))
                                        ->default(false),
                                ]),

                            SC\Section::make(__('Variabile disponibile'))
                                ->schema([
                                    Forms\Components\Placeholder::make('variables_help')
                                        ->content(function ($get) {
                                            $slug = $get('slug');
                                            if (!$slug) {
                                                return new HtmlString('<span class="text-sm text-gray-500">Selectează un tip de template pentru a vedea variabilele disponibile.</span>');
                                            }
                                            $template = new MarketplaceEmailTemplate(['slug' => $slug]);
                                            $vars = $template->getAvailableVariables();
                                            if (empty($vars)) {
                                                return new HtmlString('<span class="text-sm text-gray-500">Variabilele comune (customer_name, customer_email, marketplace_name) sunt disponibile.</span>');
                                            }
                                            $html = '<div class="space-y-1 text-sm">';
                                            foreach ($vars as $key => $desc) {
                                                $html .= '<div><code class="px-1.5 py-0.5 bg-gray-100 rounded text-xs font-mono">{{' . e($key) . '}}</code> <span class="text-gray-500">— ' . e($desc) . '</span></div>';
                                            }
                                            $html .= '</div>';
                                            return new HtmlString($html);
                                        })
                                        ->label(''),
                                ]),
                        ])->columnSpan(1),
                    ])->columns(1),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->weight('medium')
                    ->sortable(),
                Tables\Columns\TextColumn::make('slug')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => MarketplaceEmailTemplate::TEMPLATE_SLUGS[$state] ?? $state),
                Tables\Columns\TextColumn::make('category')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'transactional' => 'success',
                        'notification' => 'info',
                        'marketing' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('subject')
                    ->limit(40)
                    ->searchable(),
                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Activ') : __('Inactiv'))
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                Tables\Columns\IconColumn::make('notify_organizer')
                    ->label(__('Org.'))
                    ->boolean()
                    ->trueIcon('heroicon-o-user-plus')
                    ->falseIcon('heroicon-o-minus')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->tooltip(fn ($record) => $record->notify_organizer ? 'Se trimite și organizatorului' : 'Doar admin'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('Last Updated'))
                    ->dateTime('d.m.Y H:i')
                    ->extraAttributes(['class' => 'ep-nowrap'])
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('slug')
                    ->label(__('Type'))
                    ->options(MarketplaceEmailTemplate::TEMPLATE_SLUGS),
                Tables\Filters\SelectFilter::make('category')
                    ->options([
                        'transactional' => __('Tranzacțional'),
                        'notification' => __('Notificare'),
                        'marketing' => __('Marketing'),
                    ]),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Active')),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                Action::make('preview')
                    ->label(__('Previzualizare'))
                    ->iconButton()
                    ->tooltip(__('Previzualizare'))
                    ->icon('heroicon-o-eye')
                    ->modalContent(fn ($record) => view('filament.marketplace.email-preview', ['template' => $record]))
                    ->modalHeading(__('Email Preview'))
                    ->modalSubmitAction(false),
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
            'index' => Pages\ListEmailTemplates::route('/'),
            'create' => Pages\CreateEmailTemplate::route('/create'),
            'edit' => Pages\EditEmailTemplate::route('/{record}/edit'),
        ];
    }
}
