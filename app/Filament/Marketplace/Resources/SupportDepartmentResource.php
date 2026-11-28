<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\SupportDepartmentResource\Pages;
use App\Models\MarketplaceAdmin;
use App\Models\SupportDepartment;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SupportDepartmentResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SupportDepartment::class;
    protected static ?string $navigationLabel = 'Departamente suport';
    protected static ?string $modelLabel = 'departament';
    protected static ?string $pluralModelLabel = 'departamente';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-rectangle-stack';
    protected static \UnitEnum|string|null $navigationGroup = 'Settings';
    protected static ?int $navigationSort = 80;

    public static function getEloquentQuery(): Builder
    {
        $admin = Auth::guard('marketplace_admin')->user();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $admin?->marketplace_client_id);
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make()->schema([
                Forms\Components\TextInput::make('slug')
                    ->label(__('Slug'))
                    ->required()
                    ->maxLength(64)
                    ->helperText(__('Identificator stabil; nu schimba după ce ai tichete care folosesc departamentul.')),

                Forms\Components\KeyValue::make('name')
                    ->label(__('Nume (per limbă)'))
                    ->keyLabel(__('Cod limbă'))
                    ->valueLabel(__('Denumire'))
                    ->keyPlaceholder('ro')
                    ->valuePlaceholder(__('Tehnic'))
                    ->required(),

                Forms\Components\KeyValue::make('description')
                    ->label(__('Descriere (per limbă)'))
                    ->keyLabel(__('Cod limbă'))
                    ->valueLabel(__('Descriere')),

                Forms\Components\TagsInput::make('notify_emails')
                    ->label(__('Email-uri pentru notificare'))
                    ->placeholder(__('suport@ambilet.ro'))
                    ->helperText(__('Echipa care primește email când se deschide un tichet pe acest departament.')),

                Forms\Components\Select::make('admins')
                    ->label(__('Membri echipă alocați'))
                    ->helperText(__('Acești utilizatori vor putea fi asignați pe tichetele care ajung pe acest departament.'))
                    ->relationship(
                        'admins',
                        'name',
                        fn ($query) => $query->where(
                            'marketplace_client_id',
                            \Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user()?->marketplace_client_id
                        )->orderBy('name'),
                    )
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->getOptionLabelFromRecordUsing(fn (MarketplaceAdmin $admin) => $admin->name . ' — ' . $admin->email),

                Forms\Components\TextInput::make('sort_order')
                    ->label(__('Ordine'))
                    ->numeric()
                    ->default(0),

                Forms\Components\Toggle::make('is_active')
                    ->label(__('Activ'))
                    ->default(true),
            ])->columns(2),

            Section::make(__('Ce primește departamentul în bara de atenție'))
                ->description(__('Membrii departamentului văd în bara din dreapta doar ce bifezi aici. Nimic bifat înseamnă tot. Un operator din mai multe departamente primește tot ce primesc ele la un loc. Super-adminul vede mereu tot.'))
                ->schema([
                    Forms\Components\CheckboxList::make('cockpit_scope.categories')
                        ->label(__('Acțiuni (pătratele din bară)'))
                        ->options(fn () => \App\Services\OperatorCockpit\DepartmentScope::categoryOptions())
                        ->columns(1)
                        ->bulkToggleable(),

                    Forms\Components\CheckboxList::make('cockpit_scope.journal_types')
                        ->label(__('Jurnalul zilei (notificări informative)'))
                        ->helperText(__('Se aplică în plus față de rol: un moderator nu vede deconturile chiar dacă le bifezi aici.'))
                        ->options(fn () => \App\Services\OperatorCockpit\DepartmentScope::journalTypeOptions())
                        ->columns(2)
                        ->bulkToggleable()
                        ->searchable(),
                ])
                ->columns(2)
                ->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sort_order')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Nume'))
                    ->weight('semibold')
                    ->state(fn (SupportDepartment $r) => (string) ($r->getTranslation('name', 'ro') ?: $r->getTranslation('name', 'en') ?: $r->slug))
                    ->description(fn (SupportDepartment $r) => (string) $r->slug),
                Tables\Columns\TextColumn::make('slug')->fontFamily('mono')->size('xs')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('problem_types_count')
                    ->label(__('Tipuri probleme'))
                    ->counts('problemTypes')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('Activ'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Activ') : __('Inactiv'))
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('sort_order')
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
            'index' => Pages\ListSupportDepartments::route('/'),
            'create' => Pages\CreateSupportDepartment::route('/create'),
            'edit' => Pages\EditSupportDepartment::route('/{record}/edit'),
        ];
    }
}
