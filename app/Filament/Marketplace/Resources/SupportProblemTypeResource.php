<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\SupportProblemTypeResource\Pages;
use App\Models\SupportDepartment;
use App\Models\SupportProblemType;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SupportProblemTypeResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SupportProblemType::class;
    protected static ?string $navigationLabel = 'Tipuri probleme';
    protected static ?string $modelLabel = 'tip problemă';
    protected static ?string $pluralModelLabel = 'tipuri probleme';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-list-bullet';
    protected static \UnitEnum|string|null $navigationGroup = 'Settings';
    protected static ?int $navigationSort = 81;

    public static function getEloquentQuery(): Builder
    {
        $admin = Auth::guard('marketplace_admin')->user();
        // Eager load 'department' here — Table::modifyQueryUsing with a
        // Closure crashes Filament's filter wrapping in this build (same
        // regression that hit SupportTicketResource).
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $admin?->marketplace_client_id)
            ->with('department');
    }

    public static function requiredFieldOptions(): array
    {
        return [
            'url' => __('URL pagină'),
            'invoice_series' => __('Seria decont'),
            'invoice_number' => __('Număr decont'),
            'event_id' => __('Selector eveniment'),
            'module_name' => __('Nume modul'),
        ];
    }

    public static function openerOptions(): array
    {
        return [
            'organizer' => __('Organizatori'),
            'customer' => __('Cumpărători (viitor)'),
        ];
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make()->schema([
                Forms\Components\Select::make('support_department_id')
                    ->label(__('Departament'))
                    ->options(fn () => SupportDepartment::query()
                        ->where('marketplace_client_id', Auth::guard('marketplace_admin')->user()?->marketplace_client_id)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn ($d) => [$d->id => $d->getTranslation('name', 'ro') ?: $d->slug])
                        ->all())
                    ->required(),

                Forms\Components\TextInput::make('slug')
                    ->label(__('Slug'))
                    ->required()
                    ->maxLength(64),

                Forms\Components\KeyValue::make('name')
                    ->label(__('Nume (per limbă)'))
                    ->keyLabel(__('Cod limbă'))
                    ->valueLabel(__('Denumire'))
                    ->keyPlaceholder('ro')
                    ->required(),

                Forms\Components\KeyValue::make('description')
                    ->label(__('Descriere (per limbă)'))
                    ->keyLabel(__('Cod limbă'))
                    ->valueLabel(__('Descriere')),

                Forms\Components\CheckboxList::make('required_fields')
                    ->label(__('Câmpuri obligatorii pe formular'))
                    ->options(fn () => static::requiredFieldOptions())
                    ->columns(2)
                    ->helperText(__('Câmpurile selectate apar dinamic pe formularul organizatorului și sunt validate ca obligatorii.')),

                Forms\Components\CheckboxList::make('allowed_opener_types')
                    ->label(__('Vizibil pentru'))
                    ->options(fn () => static::openerOptions())
                    ->columns(2)
                    ->default(['organizer', 'customer']),

                Forms\Components\TextInput::make('sort_order')
                    ->label(__('Ordine'))
                    ->numeric()
                    ->default(0),

                Forms\Components\Toggle::make('is_active')
                    ->label(__('Activ'))
                    ->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('department.name')
                    ->label(__('Departament'))
                    ->state(fn (SupportProblemType $r) => $r->department?->getTranslation('name', 'ro') ?? '—')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Nume'))
                    ->weight('semibold')
                    ->state(fn (SupportProblemType $r) => (string) ($r->getTranslation('name', 'ro') ?: $r->getTranslation('name', 'en') ?: $r->slug))
                    ->description(fn (SupportProblemType $r) => (string) $r->slug),
                Tables\Columns\TextColumn::make('slug')->fontFamily('mono')->size('xs')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('required_fields')
                    ->label(__('Câmpuri'))
                    ->state(fn (SupportProblemType $r) => empty($r->required_fields) ? '—' : collect((array) $r->required_fields)->map(fn ($k) => static::requiredFieldOptions()[$k] ?? $k)->implode(', '))
                    ->size('xs'),
                Tables\Columns\TextColumn::make('allowed_opener_types')
                    ->label(__('Vizibil'))
                    ->state(fn (SupportProblemType $r) => empty($r->allowed_opener_types) ? __('toți') : collect((array) $r->allowed_opener_types)->map(fn ($k) => static::openerOptions()[$k] ?? $k)->implode(', '))
                    ->size('xs'),
                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Activ'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Activ') : __('Inactiv'))
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('sort_order')
            ->filters([
                Tables\Filters\SelectFilter::make('support_department_id')
                    ->label(__('Departament'))
                    ->options(fn () => SupportDepartment::query()
                        ->where('marketplace_client_id', Auth::guard('marketplace_admin')->user()?->marketplace_client_id)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn ($d) => [$d->id => $d->getTranslation('name', 'ro') ?: $d->slug])
                        ->all()),
            ])
            ->recordActions([
                \Filament\Actions\EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([
                    \Filament\Actions\DeleteAction::make(),
                ])->icon('heroicon-m-ellipsis-horizontal')->color('gray')->tooltip(__('Mai multe')),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupportProblemTypes::route('/'),
            'create' => Pages\CreateSupportProblemType::route('/create'),
            'edit' => Pages\EditSupportProblemType::route('/{record}/edit'),
        ];
    }
}
