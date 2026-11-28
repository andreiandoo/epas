<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\MarketplaceAdminResource\Pages;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceAdmin;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;

class MarketplaceAdminResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceAdmin::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-users';
    protected static \UnitEnum|string|null $navigationGroup = 'Settings';
    protected static ?int $navigationSort = 0;
    protected static ?string $navigationLabel = 'Utilizatori';
    protected static ?string $modelLabel = 'Platform User';
    protected static ?string $pluralModelLabel = 'Utilizatori';

    public static function shouldRegisterNavigation(): bool
    {
        $admin = Auth::guard('marketplace_admin')->user();
        return $admin?->isSuperAdmin() || $admin?->hasPermission('admins.view');
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        $currentAdmin = Auth::guard('marketplace_admin')->user();

        $query = parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id);

        // Non-super admins can only see non-super admins
        if (!$currentAdmin?->isSuperAdmin()) {
            $query->where('role', '!=', 'super_admin');
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $marketplace = static::getMarketplaceClient();
        $currentAdmin = Auth::guard('marketplace_admin')->user();

        return $schema
            ->components([
                Forms\Components\Hidden::make('marketplace_client_id')
                    ->default($marketplace?->id),

                Section::make(__('Informații utilizator'))
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label(__('Nume complet'))
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        Forms\Components\TextInput::make('password')
                            ->label(__('Parolă'))
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrateStateUsing(fn ($state) => $state ? Hash::make($state) : null)
                            ->dehydrated(fn ($state) => filled($state))
                            ->maxLength(255)
                            ->helperText(fn (string $operation): string => $operation === 'edit' ? __('Lasă gol pentru a păstra parola curentă') : ''),

                        Forms\Components\TextInput::make('phone')
                            ->label(__('Telefon'))
                            ->tel()
                            ->maxLength(50),

                        Forms\Components\Select::make('role')
                            ->label(__('Rol'))
                            ->options(function () use ($currentAdmin) {
                                $roles = MarketplaceAdmin::roles();
                                if (!$currentAdmin?->isSuperAdmin()) {
                                    unset($roles['super_admin']);
                                }
                                return $roles;
                            })
                            ->required()
                            ->default('admin')
                            ->live(),

                        Forms\Components\Select::make('status')
                            ->label(__('Status'))
                            ->options([
                                'active' => __('Activ'),
                                'inactive' => __('Inactiv'),
                                'suspended' => __('Suspendat'),
                            ])
                            ->required()
                            ->default('active')
                            // Changing your own status would lock you out.
                            ->disabled(fn (?MarketplaceAdmin $record): bool => $record !== null && $record->id === $currentAdmin?->id)
                            ->helperText(__('Doar utilizatorii activi se pot loga. Un utilizator inactiv sau suspendat rămâne în sistem, cu tot istoricul lui.')),

                        Forms\Components\Select::make('locale')
                            ->label(__('Limbă'))
                            ->options([
                                'en' => __('English'),
                                'ro' => __('Română'),
                            ])
                            ->default('ro'),

                        Forms\Components\Select::make('timezone')
                            ->label(__('Fus orar'))
                            ->options([
                                'Europe/Bucharest' => __('Europe/Bucharest'),
                                'Europe/London' => __('Europe/London'),
                                'UTC' => __('UTC'),
                            ])
                            ->default('Europe/Bucharest'),

                        Forms\Components\CheckboxList::make('permissions')
                            ->label(__('Permisiuni'))
                            ->options(MarketplaceAdmin::availablePermissions())
                            ->columns(2)
                            ->visible(fn ($get) => $get('role') !== 'super_admin')
                            ->helperText(__('Super Admins au toate permisiunile automat.')),
                    ])->columns(1),

                Section::make(__('Date Împuternicit'))
                    ->description(__('Datele persoanei împuternicite pentru operațiuni fiscale și documente.'))
                    ->schema([
                        Forms\Components\TextInput::make('proxy_full_name')
                            ->label(__('Nume și prenume'))
                            ->maxLength(255),

                        Forms\Components\TextInput::make('proxy_role')
                            ->label(__('Calitate'))
                            ->placeholder(__('ex: Administrator, Director, Reprezentant legal'))
                            ->maxLength(255),

                        Forms\Components\TextInput::make('proxy_phone')
                            ->label(__('Telefon'))
                            ->tel()
                            ->maxLength(20),

                        Forms\Components\TextInput::make('proxy_address')
                            ->label(__('Adresa'))
                            ->maxLength(500),

                        Forms\Components\Select::make('proxy_country')
                            ->label(__('Țara'))
                            ->options([
                                'Romania' => __('România'),
                                'Germany' => __('Germania'),
                                'France' => __('Franța'),
                                'Italy' => __('Italia'),
                                'Spain' => __('Spania'),
                                'Austria' => __('Austria'),
                                'Hungary' => __('Ungaria'),
                                'Bulgaria' => __('Bulgaria'),
                                'Moldova' => __('Moldova'),
                            ])
                            ->default('Romania')
                            ->searchable(),

                        Forms\Components\TextInput::make('proxy_county')
                            ->label(__('Județ'))
                            ->maxLength(100),

                        Forms\Components\TextInput::make('proxy_city')
                            ->label(__('Oraș'))
                            ->maxLength(100)
                            ->live(onBlur: true),

                        Forms\Components\Select::make('proxy_sector')
                            ->label(__('Sector'))
                            ->options([
                                '1' => __('Sector 1'),
                                '2' => __('Sector 2'),
                                '3' => __('Sector 3'),
                                '4' => __('Sector 4'),
                                '5' => __('Sector 5'),
                                '6' => __('Sector 6'),
                            ])
                            ->visible(fn ($get) => in_array(
                                mb_strtolower(trim($get('proxy_city') ?? '')),
                                ['bucuresti', 'bucurești', 'bucharest']
                            )),

                        Forms\Components\TextInput::make('proxy_id_series')
                            ->label(__('Serie CI'))
                            ->placeholder(__('ex: XY'))
                            ->maxLength(10),

                        Forms\Components\TextInput::make('proxy_id_number')
                            ->label(__('Număr CI'))
                            ->placeholder(__('ex: 123456'))
                            ->maxLength(20),

                        Forms\Components\TextInput::make('proxy_cnp')
                            ->label(__('CNP'))
                            ->maxLength(13),

                        Forms\Components\FileUpload::make('proxy_id_card_file')
                            ->label(__('Buletin / Carte de identitate'))
                            ->disk('public')
                            ->directory('proxy-documents')
                            ->acceptedFileTypes(['image/*', 'application/pdf'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable(),

                        Forms\Components\FileUpload::make('proxy_signature_image')
                            ->label(__('Semnătură împuternicit'))
                            ->helperText(__('Imagine PNG/JPG cu semnătura. Va fi folosită automat în documentele generate prin împuternicit.'))
                            ->disk('public')
                            ->directory('proxy-signatures')
                            ->image()
                            ->imageEditor()
                            ->acceptedFileTypes(['image/png', 'image/jpeg'])
                            ->maxSize(2048)
                            ->downloadable()
                            ->openable(),
                    ])->columns(1),
            ]);
    }

    public static function table(Table $table): Table
    {
        $currentAdmin = Auth::guard('marketplace_admin')->user();

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->description(fn ($record) => (string) ($record->email ?? '')),

                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('role')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin' => 'danger',
                        'admin' => 'primary',
                        'moderator' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => MarketplaceAdmin::roles()[$state] ?? $state),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => __('Activ'),
                        'inactive' => __('Inactiv'),
                        'suspended' => __('Suspendat'),
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('last_login_at')
                    ->label(__('Ultima autentificare'))
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d.m.Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->options(function () use ($currentAdmin) {
                        $roles = MarketplaceAdmin::roles();
                        if (!$currentAdmin?->isSuperAdmin()) {
                            unset($roles['super_admin']);
                        }
                        return $roles;
                    }),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => __('Activ'),
                        'inactive' => __('Inactiv'),
                        'suspended' => __('Suspendat'),
                    ]),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip(__('Editează')),
                \Filament\Actions\ActionGroup::make([
                    static::deactivateAction(),
                    static::activateAction(),
                    DeleteAction::make()
                        ->visible(fn ($record) => $record->id !== $currentAdmin?->id),
                ])->icon('heroicon-m-ellipsis-horizontal')->color('gray')->tooltip(__('Mai multe')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Deactivate: the user can no longer log in at all, but the account (and
     * everything that references it) stays in place.
     */
    public static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label(__('Dezactivează'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Dezactivezi acest utilizator?'))
            ->modalDescription(__('Nu se va mai putea loga deloc în platformă și este scos imediat din sesiunile deschise. Contul și istoricul lui rămân neatinse și îl poți reactiva oricând.'))
            ->modalSubmitActionLabel(__('Dezactivează'))
            ->visible(fn (MarketplaceAdmin $record): bool => $record->isActive() && static::canChangeStatus($record))
            ->action(fn (MarketplaceAdmin $record, $livewire) => static::changeStatus($record, 'inactive', $livewire));
    }

    public static function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('Reactivează'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Reactivezi acest utilizator?'))
            ->modalDescription(__('Se va putea loga din nou cu parola pe care o avea.'))
            ->modalSubmitActionLabel(__('Reactivează'))
            ->visible(fn (MarketplaceAdmin $record): bool => !$record->isActive() && static::canChangeStatus($record))
            ->action(fn (MarketplaceAdmin $record, $livewire) => static::changeStatus($record, 'active', $livewire));
    }

    protected static function changeStatus(MarketplaceAdmin $record, string $status, $livewire): void
    {
        // Checked again here: Filament v4 actions don't go through can*().
        abort_unless(static::canChangeStatus($record), 403);

        $record->update(['status' => $status]);

        if ($livewire instanceof EditRecord) {
            $livewire->refreshFormData(['status']);
        }

        Notification::make()
            ->title($status === 'active' ? __('Utilizator reactivat') : __('Utilizator dezactivat'))
            ->success()
            ->send();
    }

    /**
     * Same rule as editing, and never on your own account.
     */
    public static function canChangeStatus(MarketplaceAdmin $record): bool
    {
        $admin = Auth::guard('marketplace_admin')->user();

        return $record->id !== $admin?->id && static::canEdit($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketplaceAdmins::route('/'),
            'create' => Pages\CreateMarketplaceAdmin::route('/create'),
            'edit' => Pages\EditMarketplaceAdmin::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        $admin = Auth::guard('marketplace_admin')->user();
        return $admin?->isSuperAdmin() || $admin?->hasPermission('admins.manage');
    }

    public static function canEdit($record): bool
    {
        $admin = Auth::guard('marketplace_admin')->user();
        return $admin?->isSuperAdmin() || $admin?->hasPermission('admins.manage');
    }

    public static function canDelete($record): bool
    {
        $admin = Auth::guard('marketplace_admin')->user();
        // Can't delete yourself
        if ($record->id === $admin?->id) {
            return false;
        }
        return $admin?->isSuperAdmin() || $admin?->hasPermission('admins.manage');
    }
}
