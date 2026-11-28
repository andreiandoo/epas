<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\SupportTicketResource\Pages;
use App\Models\MarketplaceAdmin;
use App\Models\SupportDepartment;
use App\Models\SupportProblemType;
use App\Models\SupportTicket;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class SupportTicketResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SupportTicket::class;

    protected static ?string $navigationLabel = 'Tichete suport';
    protected static ?string $modelLabel = 'tichet';
    protected static ?string $pluralModelLabel = 'tichete';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-lifebuoy';
    protected static \UnitEnum|string|null $navigationGroup = 'Organizers';
    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'subject';

    public static function getNavigationBadge(): ?string
    {
        $admin = Auth::guard('marketplace_admin')->user();
        if (!$admin) return null;
        $count = static::getEloquentQuery()
            ->whereNotIn('status', [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED])
            ->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $admin = Auth::guard('marketplace_admin')->user();
        // Eager loads live here instead of Table::modifyQueryUsing() — using
        // a Closure modifier on the table breaks the listing view in this
        // Filament build (the table's query reaches Filament's filter
        // wrapping with a model-less builder, blowing up at where(Closure)).
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $admin?->marketplace_client_id)
            ->with(['department', 'problemType', 'assignee', 'opener']);
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make(__('Detalii tichet'))->schema([
                Forms\Components\TextInput::make('subject')
                    ->label(__('Subiect'))
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('support_department_id')
                    ->label(__('Departament'))
                    ->options(fn () => SupportDepartment::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn ($d) => [$d->id => $d->getTranslation('name', 'ro') ?: $d->slug])
                        ->all())
                    ->required(),

                Forms\Components\Select::make('support_problem_type_id')
                    ->label(__('Tip problemă'))
                    ->options(fn () => SupportProblemType::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn ($p) => [$p->id => $p->getTranslation('name', 'ro') ?: $p->slug])
                        ->all())
                    ->nullable(),

                Forms\Components\Select::make('priority')
                    ->label(__('Prioritate'))
                    ->options([
                        'low' => __('Scăzută'),
                        'normal' => __('Normală'),
                        'high' => __('Ridicată'),
                        'urgent' => __('Urgentă'),
                    ])
                    ->required()
                    ->default('normal'),

                Forms\Components\Select::make('status')
                    ->label(__('Status'))
                    ->options([
                        'open' => __('Deschis'),
                        'in_progress' => __('În lucru'),
                        'awaiting_organizer' => __('Așteaptă răspuns'),
                        'resolved' => __('Rezolvat'),
                        'closed' => __('Închis'),
                    ])
                    ->required(),

                Forms\Components\Select::make('assigned_to_marketplace_admin_id')
                    ->label(__('Asignat'))
                    ->options(fn () => MarketplaceAdmin::query()
                        ->where('marketplace_client_id', Auth::guard('marketplace_admin')->user()?->marketplace_client_id)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn ($u) => [$u->id => $u->name . ' — ' . $u->email])
                        ->all())
                    ->nullable()
                    ->searchable(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Subject with number, department and priority as the muted line
                // (those three stay available as columns in "Coloane").
                Tables\Columns\TextColumn::make('subject')
                    ->label(__('Tichet'))
                    ->searchable(['subject', 'ticket_number'])
                    ->weight('semibold')
                    ->limit(60)
                    ->description(fn (SupportTicket $r): HtmlString => static::subjectLine($r)),

                Tables\Columns\TextColumn::make('ticket_number')
                    ->label(__('Nr.'))
                    ->fontFamily('mono')
                    ->size('xs')
                    ->copyable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Opener with the opener type as the muted line.
                Tables\Columns\TextColumn::make('opener_summary')
                    ->label(__('De la'))
                    ->state(fn (SupportTicket $r) => static::openerLabel($r))
                    ->description(fn (SupportTicket $r): string => match ($r->opener_type) {
                        'organizer' => __('organizator'),
                        'customer' => __('client'),
                        default => (string) $r->opener_type,
                    })
                    ->wrap(),

                Tables\Columns\TextColumn::make('department_name')
                    ->label(__('Departament'))
                    ->state(fn (SupportTicket $r) => $r->department?->getTranslation('name', 'ro') ?? '—')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('priority')
                    ->label(__('Prioritate'))
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'urgent' => 'danger',
                        'high' => 'warning',
                        'normal' => 'gray',
                        'low' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => static::priorityLabel($state))
                    ->toggleable(isToggledHiddenByDefault: true),

                // Status as a pill; same labels as the filter.
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Stare'))
                    ->html()
                    ->state(function (SupportTicket $r): HtmlString {
                        [$label, $tone] = static::statusPill((string) $r->status);

                        return new HtmlString('<div class="ep-stare"><span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e($label) . '</span></div>');
                    })
                    ->toggleable(),

                Tables\Columns\TextColumn::make('assignee_name')
                    ->label(__('Asignat'))
                    ->state(fn (SupportTicket $r) => $r->assignee?->name)
                    ->placeholder(__('— nealocat —'))
                    ->toggleable(),

                // Last activity with the opening date as the muted line.
                Tables\Columns\TextColumn::make('last_activity_at')
                    ->label(__('Activitate'))
                    ->since()
                    ->description(fn (SupportTicket $r): ?string => $r->opened_at
                        ? __('deschis') . ' ' . \App\Support\MarketplaceTz::fmt($r->opened_at, 'd.m H:i', fallback: '')
                        : null)
                    ->sortable(),

                Tables\Columns\TextColumn::make('opened_at')
                    ->label(__('Deschis'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('closed_at')
                    ->label(__('Închis'))
                    ->dateTime('d M Y, H:i')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('last_activity_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('support_department_id')
                    ->label(__('Departament'))
                    ->options(fn () => SupportDepartment::query()
                        ->where('marketplace_client_id', Auth::guard('marketplace_admin')->user()?->marketplace_client_id)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn ($d) => [$d->id => $d->getTranslation('name', 'ro') ?: $d->slug])
                        ->all()),

                Tables\Filters\SelectFilter::make('status')
                    ->label(__('Stare'))
                    // Same labels as the status pill in the table.
                    ->options([
                        'open' => __('Deschis'),
                        'in_progress' => __('Așteaptă răspuns'),
                        'awaiting_organizer' => __('Răspuns trimis'),
                        'resolved' => __('Rezolvat'),
                        'closed' => __('Închis'),
                    ]),

                Tables\Filters\SelectFilter::make('priority')
                    ->label(__('Prioritate'))
                    ->options([
                        'low' => __('Scăzută'),
                        'normal' => __('Normală'),
                        'high' => __('Ridicată'),
                        'urgent' => __('Urgentă'),
                    ]),

                Tables\Filters\SelectFilter::make('assigned_to_marketplace_admin_id')
                    ->label(__('Asignat'))
                    ->options(fn () => MarketplaceAdmin::query()
                        ->where('marketplace_client_id', Auth::guard('marketplace_admin')->user()?->marketplace_client_id)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn ($u) => [$u->id => $u->name])
                        ->all()),
            ])
            ->recordUrl(fn (SupportTicket $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                \Filament\Actions\ViewAction::make(),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('close')
                        ->label(__('Închide selectate'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->update([
                            'status' => SupportTicket::STATUS_CLOSED,
                            'closed_at' => now(),
                            'last_activity_at' => now(),
                        ])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupportTickets::route('/'),
            'view' => Pages\ViewSupportTicket::route('/{record}'),
            'edit' => Pages\EditSupportTicket::route('/{record}/edit'),
        ];
    }

    public static function priorityLabel(?string $p): string
    {
        return match ($p) {
            'low' => __('Scăzută'),
            'high' => __('Ridicată'),
            'urgent' => __('Urgentă'),
            'normal' => __('Normală'),
            default => (string) $p,
        };
    }

    /**
     * Status label (staff perspective) and pill tone, shared by the list and the ticket page.
     * in_progress = the organizer replied, we owe an answer; awaiting_organizer = we replied.
     *
     * @return array{0: string, 1: string} [label, tone ok|warn|bad|mute|info]
     */
    public static function statusPill(string $status): array
    {
        return match ($status) {
            'open' => [__('Deschis'), 'warn'],
            'in_progress' => [__('Așteaptă răspuns'), 'warn'],
            'awaiting_organizer' => [__('Răspuns trimis'), 'info'],
            'resolved' => [__('Rezolvat'), 'ok'],
            'closed' => [__('Închis'), 'mute'],
            default => [$status, 'mute'],
        };
    }

    /** Muted line under the subject: number, department, priority. */
    public static function subjectLine(SupportTicket $r): HtmlString
    {
        $parts = [];
        if (filled($r->ticket_number)) {
            $parts[] = '<span class="ep-code">' . e($r->ticket_number) . '</span>';
        }
        $parts[] = e($r->department?->getTranslation('name', 'ro') ?? '—');
        $tone = match ($r->priority) {
            'urgent' => 'bad',
            'high' => 'warn',
            default => null,
        };
        $label = e(static::priorityLabel($r->priority));
        $parts[] = $tone ? '<span class="ep-pri--' . $tone . '">' . $label . '</span>' : $label;

        return new HtmlString(implode(' · ', $parts));
    }

    /**
     * Polymorphic opener summary string for table rows.
     * Falls back to type+id if the opener record was deleted.
     */
    public static function openerLabel(SupportTicket $t): string
    {
        $opener = $t->opener;
        if (!$opener) {
            return ucfirst($t->opener_type) . ' #' . $t->opener_id;
        }
        return $opener->name
            ?? $opener->public_name
            ?? $opener->email
            ?? (ucfirst($t->opener_type) . ' #' . $t->opener_id);
    }
}
