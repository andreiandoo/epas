<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\TicketTemplateResource\Pages;
use App\Models\TicketTemplate;
use BackedEnum;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class TicketTemplateResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = TicketTemplate::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Template bilete';

    protected static \UnitEnum|string|null $navigationGroup = 'Tools';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Template';

    protected static ?string $pluralModelLabel = 'Template bilete';

    protected static ?string $slug = 'ticket-templates';

    public static function getEloquentQuery(): Builder
    {
        $marketplaceClientId = static::getMarketplaceClientId();
        return parent::getEloquentQuery()->where('marketplace_client_id', $marketplaceClientId);
    }

        public static function shouldRegisterNavigation(): bool
    {
        return static::marketplaceHasMicroservice('ticket-customizer');
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();

        return $schema
            ->schema([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                SC\Section::make(__('Basic Information'))
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label(__('Template Name'))
                            ->required()
                            ->maxLength(255),

                        Forms\Components\Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3),

                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => __('Draft'),
                                'active' => __('Active'),
                                'archived' => __('Archived'),
                            ])
                            ->default('draft')
                            ->required(),

                        Forms\Components\Toggle::make('is_default')
                            ->label(__('Set as Default'))
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Make this the default template'),
                    ])->columns(2),

                SC\Section::make(__('Template Design'))
                    ->description(__('Canvas settings and dimensions'))
                    ->schema([
                        Forms\Components\Select::make('template_data.meta.orientation')
                            ->label(__('Orientation'))
                            ->options([
                                'portrait' => __('Portrait'),
                                'landscape' => __('Landscape'),
                            ])
                            ->default('landscape')
                            ->required()
                            ->live(),

                        Forms\Components\TextInput::make('template_data.meta.dpi')
                            ->label(__('DPI'))
                            ->numeric()
                            ->default(300)
                            ->required()
                            ->minValue(72)
                            ->maxValue(600)
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Print resolution (300 DPI recommended)'),

                        Forms\Components\TextInput::make('template_data.meta.size_mm.w')
                            ->label(__('Width (mm)'))
                            ->numeric()
                            ->default(200)
                            ->required()
                            ->minValue(10)
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Canvas width in millimeters'),

                        Forms\Components\TextInput::make('template_data.meta.size_mm.h')
                            ->label(__('Height (mm)'))
                            ->numeric()
                            ->default(100)
                            ->required()
                            ->minValue(10)
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Canvas height in millimeters'),

                        Forms\Components\TextInput::make('template_data.meta.bleed_mm')
                            ->label(__('Bleed (mm)'))
                            ->numeric()
                            ->default(3)
                            ->minValue(0)
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Print bleed area in millimeters'),

                        Forms\Components\TextInput::make('template_data.meta.safe_area_mm')
                            ->label(__('Safe Area (mm)'))
                            ->numeric()
                            ->default(5)
                            ->minValue(0)
                            ->hintIcon('heroicon-o-information-circle', tooltip: 'Safe area margin in millimeters'),
                    ])->columns(3),

                // Multi-page opt-in: cand toggle-ul e activ, PDF-ul contine pagina 1 (design
                // curent) + pagina 2 editabila separat prin Visual Editor. Util pentru
                // Termeni & Conditii / Verso al biletului.
                SC\Section::make(__('📄 Pagina 2 (Verso) — opțional'))
                    ->description(__('Activează dacă vrei ca PDF-ul biletului să includă o a doua pagină (ex. Termeni & Condiții, hartă, informații suplimentare).'))
                    ->schema([
                        Forms\Components\Toggle::make('template_data.page_2.enabled')
                            ->label(__('Activează pagina 2 (verso)'))
                            ->helperText(__('Când e activ, PDF-ul biletului va conține 2 pagini. Editează design-ul paginii 2 cu butonul Visual Editor Pagina 2 de mai jos.'))
                            ->live()
                            ->default(false),

                        Forms\Components\Placeholder::make('page_2_editor_link')
                            ->label('')
                            ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('template_data.page_2.enabled'))
                            ->content(fn ($record) => $record
                                ? new \Illuminate\Support\HtmlString(
                                    '<a href="' . e(route('marketplace.ticket-customizer.edit', ['template' => $record->id, 'page' => 2], false)) . '"
                                       target="_blank"
                                       class="inline-flex items-center gap-2 px-4 py-2 font-medium text-white transition bg-purple-600 rounded-lg hover:bg-purple-700">
                                       <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                       Visual Editor — Pagina 2 (Verso)
                                    </a>
                                    <p class="mt-2 text-xs text-gray-500">Se deschide într-un tab nou. Salvările pe pagina 2 nu afectează pagina 1.</p>'
                                )
                                : new \Illuminate\Support\HtmlString(
                                    '<span class="text-gray-500">Salvează template-ul mai întâi ca să poți edita pagina 2.</span>'
                                )
                            ),
                    ])->columns(1),

                SC\Section::make(__('Preview'))
                    ->schema([
                        Forms\Components\Placeholder::make('preview_display')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record) {
                                    return new \Illuminate\Support\HtmlString(
                                        '<div class="text-sm text-gray-500">Save the template first to see preview.</div>'
                                    );
                                }
                                if (!$record->preview_image) {
                                    return new \Illuminate\Support\HtmlString(
                                        '<div class="text-sm text-gray-500">No preview yet. Use the Visual Editor to design your ticket.</div>'
                                    );
                                }
                                $url = \Illuminate\Support\Facades\Storage::disk('public')->url($record->preview_image);
                                return new \Illuminate\Support\HtmlString(
                                    '<div class="inline-block p-2 border rounded-lg bg-gray-50">
                                        <img src="' . $url . '" class="max-w-full max-h-64" alt="Template Preview" />
                                    </div>'
                                );
                            }),

                        Forms\Components\Placeholder::make('editor_link')
                            ->label('')
                            ->content(fn ($record) => $record
                                ? new \Illuminate\Support\HtmlString(
                                    '<a href="' . e(route('marketplace.ticket-customizer.edit', ['template' => $record->id], false)) . '"
                                       target="_blank"
                                       class="inline-flex items-center gap-2 px-4 py-2 font-medium text-white transition bg-orange-600 rounded-lg hover:bg-orange-700">
                                       <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                       Open Visual Editor
                                    </a>'
                                )
                                : new \Illuminate\Support\HtmlString(
                                    '<span class="text-gray-500">Save the template first to access the visual editor</span>'
                                )
                            ),
                    ])->visible(fn ($record) => $record !== null),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('preview_image')
                    ->label(__('Preview'))
                    ->square()
                    ->size(60),

                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(function ($record) {
                        $meta = is_array($record->template_data) ? ($record->template_data['meta'] ?? []) : [];
                        $w = $meta['size_mm']['w'] ?? null;
                        $h = $meta['size_mm']['h'] ?? null;

                        return (is_scalar($w) && is_scalar($h)) ? "{$w}×{$h} mm" : null;
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'draft' => __('Draft'),
                        'active' => __('Active'),
                        'archived' => __('Archived'),
                        default => (string) $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'warning',
                        'active' => 'success',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('is_default')
                    ->label(__('Default'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Implicit') : '')
                    ->color('info'),

                Tables\Columns\TextColumn::make('size_display')
                    ->label(__('Size'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->getStateUsing(function ($record) {
                        $data = is_array($record->template_data) ? $record->template_data : [];
                        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];
                        $size = is_array($meta['size_mm'] ?? null) ? $meta['size_mm'] : [];
                        $w = $size['w'] ?? '?';
                        $h = $size['h'] ?? '?';
                        return "{$w}×{$h}mm";
                    }),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('Modified'))
                    ->dateTime('d.m.Y')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => __('Draft'),
                        'active' => __('Active'),
                        'archived' => __('Archived'),
                    ]),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                Actions\Action::make('editor')
                    ->label(__('Visual Editor'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->iconButton()
                    ->tooltip(__('Visual Editor'))
                    ->url(fn ($record) => route('marketplace.ticket-customizer.edit', ['template' => $record->id], false))
                    ->openUrlInNewTab(),
                Actions\ActionGroup::make([
                Actions\Action::make('duplicate')
                    ->label(__('Duplicate'))
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('This will create a copy of the template with status set to Draft.'))
                    ->action(function ($record) {
                        $duplicate = $record->replicate();
                        $duplicate->name = __('[Duplicat]') . ' ' . $record->name;
                        $duplicate->status = 'draft';
                        $duplicate->is_default = false;
                        $duplicate->last_used_at = null;
                        $duplicate->save();

                        \Filament\Notifications\Notification::make()
                            ->title(__('Template duplicated'))
                            ->success()
                            ->send();
                    }),
                Actions\Action::make('set_default')
                    ->label(__('Set Default'))
                    ->icon('heroicon-o-star')
                    ->color('gray')
                    ->visible(fn ($record) => !$record->is_default)
                    ->action(fn ($record) => $record->setAsDefault())
                    ->requiresConfirmation(),
                ])->icon('heroicon-m-ellipsis-horizontal')->tooltip(__('Mai multe')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTicketTemplates::route('/'),
            'create' => Pages\CreateTicketTemplate::route('/create'),
            'edit' => Pages\EditTicketTemplate::route('/{record}/edit'),
        ];
    }
}
