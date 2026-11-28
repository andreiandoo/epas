<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\AttractionTypeResource\Pages;
use App\Models\AttractionType;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * F4 — Attraction types taxonomy admin. Gated by `discovery-module`.
 */
class AttractionTypeResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = AttractionType::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Tipuri de atracții';

    protected static ?string $modelLabel = 'Tip de atracție';

    protected static ?string $pluralModelLabel = 'Tipuri de atracții';

    protected static ?string $navigationParentItem = 'Activități';

    protected static ?int $navigationSort = 23;

    public static function canAccess(): bool
    {
        return static::marketplaceHasMicroservice('discovery-module');
    }

    public static function getEloquentQuery(): Builder
    {
        $client = static::getMarketplaceClient();

        return parent::getEloquentQuery()->where('marketplace_client_id', $client?->id);
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();
        $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $schema->schema([
            Forms\Components\Hidden::make('marketplace_client_id')->default($marketplace?->id),
            SC\Section::make(__('Tip de atracție'))->schema([
                Forms\Components\TextInput::make("name.{$lang}")
                    ->label(__('Nume'))->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set, \Filament\Schemas\Components\Utilities\Get $get) {
                        if ($state && ! $get('slug')) {
                            $set('slug', Str::slug($state));
                        }
                    }),
                Forms\Components\TextInput::make('name.en')->label(__('Nume (EN)'))->maxLength(120),
                Forms\Components\TextInput::make('slug')->label(__('Slug'))->required()->maxLength(191)->rule('alpha_dash'),
                SC\Grid::make(3)->schema([
                    Forms\Components\TextInput::make('icon_emoji')->label(__('Emoji'))->maxLength(8)->placeholder('🏛️'),
                    Forms\Components\TextInput::make('color')->label(__('Culoare (hex)'))->maxLength(16),
                    Forms\Components\TextInput::make('sort_order')->label(__('Ordine'))->numeric()->default(0),
                ]),
                Forms\Components\Toggle::make('is_visible')->label(__('Vizibil'))->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $lang = $marketplace->language ?? $marketplace->locale ?? 'ro';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('icon_emoji')->label('')->width('3rem'),
                Tables\Columns\TextColumn::make('name')->label(__('Nume'))
                    ->getStateUsing(fn (AttractionType $r) => is_array($r->name) ? ($r->name[$lang] ?? $r->name['ro'] ?? $r->slug) : $r->name),
                Tables\Columns\TextColumn::make('slug')->label(__('Slug'))->color('gray'),
                Tables\Columns\TextColumn::make('attractions_count')->label(__('Atracții'))->counts('attractions')->badge(),
                Tables\Columns\ToggleColumn::make('is_visible')->label(__('Vizibil')),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([DeleteAction::make()])
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->tooltip(__('Mai multe')),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttractionTypes::route('/'),
            'create' => Pages\CreateAttractionType::route('/create'),
            'edit' => Pages\EditAttractionType::route('/{record}/edit'),
        ];
    }
}
