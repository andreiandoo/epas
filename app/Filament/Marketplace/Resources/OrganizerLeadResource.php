<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\OrganizerLeadResource\Pages;
use App\Models\Marketplace\OrganizerLead;
use App\Models\Marketplace\OrganizerLeadEvent;
use App\Models\MarketplaceOrganizer;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Filament admin resource for prospective-organizer leads coming through
 * /devino-partener + /inregistrare-locatie on bilete.online (and any
 * leisure marketplace wiring up the same flow).
 *
 * Marketplace-scoped: HasMarketplaceContext narrows the base query so
 * a marketplace admin only sees leads belonging to their marketplace.
 *
 * Uses Filament 4 conventions throughout:
 *   - record-level actions go in ->recordActions([])
 *   - bulk actions go in ->toolbarActions([BulkActionGroup::make([...])])
 *   - badge columns are TextColumn::make()->badge()->color(fn)
 */
class OrganizerLeadResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = OrganizerLead::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-user-plus';
    protected static ?string $navigationLabel = 'Lead-uri partener';
    protected static ?string $modelLabel = 'Lead';
    protected static ?string $pluralModelLabel = 'Lead-uri partener';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';

    // Hidden from Administrator / Moderator — Super Administrator only.
    public static function canAccess(): bool
    {
        if ((int) (static::getMarketplaceClientId() ?? 0) === 1) return false;
        return (bool) auth('marketplace_admin')->user()?->isSuperAdmin();
    }

    public static function shouldRegisterNavigation(): bool
    {
        if ((int) (static::getMarketplaceClientId() ?? 0) === 1) return false;
        return parent::shouldRegisterNavigation();
    }
    protected static ?int $navigationSort = 20;

    /**
     * Activity-type → tip code mapping used to generate personalized
     * outbound URLs for /parteneri. The keys are the EXACT codes
     * accepted by V2_PARTNER_ALIASES (includes/v2/partner-profiles.php, shared by /parteneri and /devino-partener), so
     * a saved lead with category_slug='muzeu' yields
     * https://bilete.online/parteneri?tip=muzeu&loc=…
     * and that page renders the muzeu-flavored copy on arrival.
     */
    public const CATEGORY_OPTIONS = [
        'escape'          => 'Escape rooms',
        'muzeu'           => 'Muzee & expoziții',
        'parc-distractii' => 'Parcuri de distracții',
        'parc-aventura'   => 'Parcuri de aventură',
        'natura'          => 'Natură & outdoor',
        'acvarii-zoo'     => 'Acvarii, zoo & animale',
        'ateliere'        => 'Ateliere creative',
        'tururi'          => 'Tururi turistice',
        'educatie'        => 'Educație experiențială',
        'familie'         => 'Familie & copii',
        'corporate'       => 'Corporate & grupuri',
        'cultura'         => 'Cultură & artă',
    ];

    /** meta.organizer_id: the account created with the lead, its status and a link to approve it. */
    protected static function accountSummary(int $organizerId): HtmlString|string
    {
        $organizer = $organizerId ? MarketplaceOrganizer::withTrashed()->find($organizerId) : null;
        if (!$organizer) {
            return $organizerId ? "#{$organizerId} (nu mai există)" : '—';
        }
        $status = match (true) {
            $organizer->trashed() => '<span class="text-danger-600 font-semibold">șters</span>',
            $organizer->isActive() => '<span class="text-success-600 font-semibold">aprobat</span>',
            $organizer->isSuspended() => '<span class="text-danger-600 font-semibold">suspendat</span>',
            default => '<span class="text-warning-600 font-semibold">în așteptarea aprobării</span>',
        };
        $url = $organizer->trashed() ? null : OrganizerResource::getUrl('edit', ['record' => $organizer]);

        return new HtmlString(
            ($url ? '<a href="' . e($url) . '" class="font-semibold text-primary-600 hover:underline">' . e($organizer->name) . ' (#' . $organizer->id . ')</a>' : e($organizer->name) . ' (#' . $organizer->id . ')')
            . ' · ' . e($organizer->email) . ' · ' . $status
        );
    }

    /** meta.company (see LeadsController::companyFromAnaf) as a few lines: name, CUI, reg. com., office, VAT, status. */
    protected static function companySummary(?array $company): HtmlString|string
    {
        if (empty($company['cui'])) {
            return '—';
        }
        if (empty($company['verified'])) {
            return new HtmlString('CUI <strong>' . e($company['cui']) . '</strong> · <span class="text-warning-600">neverificat la ANAF (nu a răspuns sau nu l-a găsit) — verifică manual</span>');
        }
        $flags = [];
        if (!empty($company['deregistered'])) {
            $flags[] = '<span class="text-danger-600 font-semibold">radiată</span>';
        } elseif (!empty($company['inactive'])) {
            $flags[] = '<span class="text-warning-600 font-semibold">inactivă fiscal</span>';
        }
        $lines = [
            '<strong>' . e($company['name'] ?? '') . '</strong>',
            'CUI ' . e(($company['vat_payer'] ?? false ? 'RO' : '') . $company['cui']) . (!empty($company['reg_com']) ? ' · ' . e($company['reg_com']) : ''),
            e(trim(implode(', ', array_filter([$company['address'] ?? '', $company['city'] ?? '', $company['county'] ?? '', $company['zip'] ?? ''])), ', ')),
            e(($company['vat_payer'] ?? false) ? 'Plătitor de TVA' : 'Neplătitor de TVA') . (!empty($company['legal_form']) ? ' · ' . e(mb_strtolower($company['legal_form'])) : '') . (!empty($company['caen']) ? ' · CAEN ' . e($company['caen']) : ''),
            e($company['status'] ?? '') . ($flags ? ' · ' . implode(' · ', $flags) : ''),
        ];

        return new HtmlString(implode('<br>', array_filter($lines, fn ($line) => $line !== '')));
    }

    /**
     * Build the public link a sales person should send to a lead. Used
     * both by the form preview (live) and by the View page (after save).
     * Returns empty string when no useful params are set, so callers can
     * decide whether to render a placeholder.
     */
    public static function buildCampaignLink(?string $tip, ?string $loc): string
    {
        $params = [];
        if ($tip) $params['tip'] = $tip;
        if ($loc) $params['loc'] = $loc;
        if (empty($params)) return '';
        return 'https://bilete.online/parteneri?' . http_build_query($params);
    }

    public static function getEloquentQuery(): Builder
    {
        $client = static::getMarketplaceClient();
        return parent::getEloquentQuery()
            ->when($client, fn ($q) => $q->where('marketplace_client_id', $client->id));
    }

    public static function getNavigationBadge(): ?string
    {
        $client = static::getMarketplaceClient();
        if (!$client) return null;
        $count = OrganizerLead::query()
            ->where('marketplace_client_id', $client->id)
            ->where('status', OrganizerLead::STATUS_NEW)
            ->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            // One wide section — collapsing contact + location + activity +
            // pipeline into a single grid so the page reads top-to-bottom
            // instead of jumping between fragmented section cards.
            SC\Section::make(__('Lead'))
                ->description(__('Datele despre lead + linkul pe care îl trimiți. Categoria + Numele locației construiesc automat URL-ul personalizat.'))
                ->columns(12)
                ->schema([
                    // ─── Contact ─────────────────────────────────────────
                    Forms\Components\TextInput::make('contact_name')
                        ->label(__('Nume contact'))->required()->maxLength(160)
                        ->columnSpan(['md' => 6, 'sm' => 12]),
                    Forms\Components\TextInput::make('email')
                        ->label(__('Email'))->email()->required()->maxLength(190)
                        ->columnSpan(['md' => 4, 'sm' => 12]),
                    Forms\Components\TextInput::make('phone')
                        ->label(__('Telefon'))->maxLength(40)
                        ->columnSpan(['md' => 2, 'sm' => 12]),

                    // ─── Locație ─────────────────────────────────────────
                    Forms\Components\TextInput::make('location_name')
                        ->label(__('Numele locației'))->required()->maxLength(200)
                        ->live(debounce: 400)
                        ->helperText(__('Va apărea ca „loc=…" în URL-ul personalizat'))
                        ->columnSpan(['md' => 6, 'sm' => 12]),
                    Forms\Components\TextInput::make('city')
                        ->label(__('Oraș'))->required()->maxLength(120)
                        ->columnSpan(['md' => 3, 'sm' => 12]),
                    Forms\Components\TextInput::make('website')
                        ->label(__('Website (opțional)'))->url()->maxLength(255)
                        ->placeholder('https://…')
                        ->columnSpan(['md' => 3, 'sm' => 12]),

                    // ─── Activitate ──────────────────────────────────────
                    Forms\Components\Select::make('category_slug')
                        ->label(__('Categorie activitate'))
                        ->options(self::CATEGORY_OPTIONS)
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set) {
                            // Keep the display name in sync so reports
                            // that read category_name still work.
                            $set('category_name', self::CATEGORY_OPTIONS[$state] ?? null);
                        })
                        ->searchable()
                        ->helperText(__('Determină „tip=…" din URL — pagina /parteneri afișează copy specific categoriei.'))
                        ->columnSpan(['md' => 6, 'sm' => 12]),
                    Forms\Components\TextInput::make('category_other')
                        ->label(__('Sau descriere alternativă (dacă nu se potrivește niciuna)'))
                        ->placeholder(__('ex. Centru de echitație, planetariu'))
                        ->maxLength(200)
                        ->columnSpan(['md' => 6, 'sm' => 12]),
                    Forms\Components\Hidden::make('category_name'),

                    Forms\Components\TextInput::make('volume_estimate')
                        ->label(__('Volum estimat bilete/lună (ex: 100-500)'))
                        ->maxLength(40)
                        ->columnSpan(['md' => 4, 'sm' => 12]),

                    // ─── Pipeline ────────────────────────────────────────
                    Forms\Components\Select::make('status')
                        ->options(OrganizerLead::STATUSES)
                        ->required()
                        ->default(OrganizerLead::STATUS_NEW)
                        ->columnSpan(['md' => 4, 'sm' => 12]),
                    Forms\Components\Select::make('source')
                        ->options(OrganizerLead::SOURCES)
                        ->default('manual')
                        ->required()
                        ->columnSpan(['md' => 4, 'sm' => 12]),
                    Forms\Components\Select::make('assigned_to_user_id')
                        ->label(__('Asignat lui'))
                        ->relationship('assignedTo', 'name')
                        ->searchable()->preload()
                        ->columnSpan(['md' => 4, 'sm' => 12]),
                    Forms\Components\DateTimePicker::make('next_action_at')
                        ->label(__('Următoarea acțiune'))
                        ->columnSpan(['md' => 4, 'sm' => 12]),
                    Forms\Components\Textarea::make('notes')
                        ->label(__('Note interne'))->rows(2)
                        ->columnSpan(12),
                ]),

            // What the public form collected beyond the columns: the company as ANAF has it (never typed by the
            // visitor) and the needs they ticked. Read-only; hidden on leads that came without them.
            SC\Section::make(__('Firmă (ANAF), nevoi și cont'))
                ->description(__('Din formularul /inregistrare-locatie: datele firmei sunt preluate de la ANAF după CUI, nevoile sunt bifate de lead, iar contul de operator se creează la trimitere (în așteptare până îl aprobi).'))
                ->visible(fn (?OrganizerLead $record) => filled($record?->meta['company'] ?? null) || filled($record?->meta['needs'] ?? null) || filled($record?->meta['organizer_id'] ?? null))
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('meta_account')
                        ->label(__('Cont de operator'))
                        ->columnSpanFull()
                        ->visible(fn (?OrganizerLead $record) => filled($record?->meta['organizer_id'] ?? null))
                        ->content(fn (?OrganizerLead $record) => self::accountSummary((int) ($record?->meta['organizer_id'] ?? 0))),
                    Forms\Components\Placeholder::make('meta_company')
                        ->label(__('Firmă'))
                        ->content(fn (?OrganizerLead $record) => self::companySummary($record?->meta['company'] ?? null)),
                    Forms\Components\Placeholder::make('meta_needs')
                        ->label(__('De ce are nevoie'))
                        ->content(function (?OrganizerLead $record) {
                            $needs = (array) ($record?->meta['needs'] ?? []);
                            if (!$needs) {
                                return '—';
                            }
                            $items = array_map(fn ($key) => '<li>' . e(OrganizerLead::NEEDS[$key] ?? $key) . '</li>', $needs);
                            return new HtmlString('<ul class="list-disc ps-5 space-y-0.5">' . implode('', $items) . '</ul>');
                        }),
                ]),

            // Live preview of the campaign URL — updates as the rep fills
            // in category + location. Hidden until both are set; clickable
            // anchor opens the destination in a new tab so the rep can
            // verify the page renders correctly with that personalization.
            SC\Section::make(__('Link partener personalizat'))
                ->description(__('Linkul pe care îl trimiți leadului. Se actualizează automat când completezi categoria + numele locației.'))
                ->schema([
                    Forms\Components\Placeholder::make('campaign_link')
                        ->hiddenLabel()
                        ->content(function (Get $get) {
                            $tip = $get('category_slug');
                            $loc = $get('location_name');
                            $url = self::buildCampaignLink($tip, $loc);
                            if ($url === '') {
                                return new HtmlString(
                                    '<em class="text-gray-500">Completează categoria + numele locației pentru a vedea linkul.</em>'
                                );
                            }
                            $safe = e($url);
                            return new HtmlString(<<<HTML
<div class="flex items-center gap-3">
    <a href="{$safe}" target="_blank" rel="noopener"
       class="font-mono text-sm text-primary-600 hover:text-primary-700 break-all underline">
        {$safe}
    </a>
    <button type="button"
            onclick="navigator.clipboard.writeText(this.previousElementSibling.href).then(() => { this.textContent = 'Copiat ✓'; setTimeout(() => this.textContent = 'Copiază', 1500); })"
            class="px-3 py-1 text-xs font-medium bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 rounded-md whitespace-nowrap">
        Copiază
    </button>
</div>
<p class="mt-2 text-xs text-gray-500">Pagina se va personaliza cu copy specific categoriei + va afișa banner-ul de bun-venit pentru locație.</p>
HTML);
                        }),
                ]),

            // Read-only acquisition context — collapsed by default; useful
            // when a lead actually arrived via the public form and the
            // utm/referrer fields got auto-filled.
            SC\Section::make(__('Sursă vizită (din public form)'))
                ->description(__('Aceste câmpuri sunt populate automat când leadul ajunge prin /inregistrare-locatie. La adăugare manuală pot fi lăsate goale.'))
                ->collapsed()
                ->columns(4)
                ->schema([
                    Forms\Components\TextInput::make('prefill_tip')->label(__('Prefill tip'))->disabled(),
                    Forms\Components\TextInput::make('prefill_loc')->label(__('Prefill loc'))->disabled(),
                    Forms\Components\TextInput::make('utm_source')->disabled(),
                    Forms\Components\TextInput::make('utm_medium')->disabled(),
                    Forms\Components\TextInput::make('utm_campaign')->disabled(),
                    Forms\Components\TextInput::make('utm_content')->disabled(),
                    Forms\Components\TextInput::make('utm_term')->disabled(),
                    Forms\Components\Textarea::make('referrer')->disabled()->rows(2)->columnSpan(4),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('location_name')->label(__('Locație'))->searchable()->wrap()->weight('bold')
                    ->description(fn (OrganizerLead $r) => $r->city),
                Tables\Columns\TextColumn::make('contact_name')->label(__('Contact'))->searchable()
                    ->description(fn (OrganizerLead $r) => $r->email),
                Tables\Columns\TextColumn::make('activity_type_label')->label(__('Tip activitate'))->wrap()->toggleable(),

                // Filament 4: TextColumn::make()->badge()->color(fn) — there's
                // no separate BadgeColumn class. Color callback uses match()
                // to return one Tailwind-equivalent color name per status.
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->html()
                    ->formatStateUsing(function ($state) {
                        $tone = match ($state) {
                            OrganizerLead::STATUS_NEW => 'warn',
                            OrganizerLead::STATUS_CONTACTED => 'info',
                            OrganizerLead::STATUS_IN_NEGOTIATION,
                            OrganizerLead::STATUS_DEMO_SCHEDULED => 'info',
                            OrganizerLead::STATUS_ACCEPTED => 'ok',
                            OrganizerLead::STATUS_REJECTED => 'bad',
                            default => 'mute',
                        };

                        return '<span class="ep-pill ep-pill--' . $tone . '">' . e(OrganizerLead::STATUSES[$state] ?? $state) . '</span>';
                    }),
                Tables\Columns\TextColumn::make('landing_views')->label(__('LP'))->numeric()->alignCenter()->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(__('Câte vizite a făcut pe paginile pentru parteneri (/parteneri, /devino-partener)')),
                Tables\Columns\TextColumn::make('onboarding_views')->label(__('OB'))->numeric()->alignCenter()->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(__('Câte vizite a făcut pe /inregistrare-locatie')),
                Tables\Columns\TextColumn::make('assignedTo.name')->label(__('Asignat'))->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('next_action_at')->label(__('Next action'))->dateTime('d.m.Y H:i')->toggleable(),
                Tables\Columns\TextColumn::make('submitted_at')->label(__('Trimis'))->dateTime('d.m.Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('utm_source')->label(__('UTM src'))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('utm_campaign')->label(__('Campanie'))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrganizerLead::STATUSES)->multiple(),
                SelectFilter::make('source')->options(OrganizerLead::SOURCES)->multiple(),
                SelectFilter::make('assigned_to_user_id')
                    ->label(__('Asignat lui'))
                    ->relationship('assignedTo', 'name'),
                Filter::make('city')->schema([Forms\Components\TextInput::make('city')])
                    ->query(fn ($query, array $data) => isset($data['city']) && $data['city'] !== ''
                        ? $query->where('city', 'ILIKE', '%'.$data['city'].'%')
                        : $query),
                Filter::make('has_phone')
                    ->label(__('Are telefon'))
                    ->query(fn ($query) => $query->whereNotNull('phone'))
                    ->toggle(),
                Filter::make('needs_action')
                    ->label(__('Necesită acțiune (next_action_at trecut)'))
                    ->query(fn ($query) => $query->where('next_action_at', '<', now()))
                    ->toggle(),
            ])
            // Filament 4 — record-level actions
            ->recordActions([
                ViewAction::make()->iconButton()->color('gray')->tooltip(__('Vezi')),
                EditAction::make()->iconButton()->color('gray')->tooltip(__('Editează')),
                Action::make('contacted')
                    ->iconButton()
                    ->tooltip(__('Marchează contactat'))
                    ->label(__('Marchează contactat'))
                    ->icon('heroicon-o-phone')
                    ->color('info')
                    ->visible(fn (OrganizerLead $r) => $r->status === OrganizerLead::STATUS_NEW)
                    ->action(function (OrganizerLead $r) {
                        $r->transitionTo(OrganizerLead::STATUS_CONTACTED, 'Marcat contactat din tabel', auth()->id());
                        Notification::make()->success()->title(__('Marcat contactat'))->send();
                    }),
            ])
            // Filament 4 — bulk actions live under ->toolbarActions()
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('assign')
                        ->label(__('Asignează lui…'))
                        ->icon('heroicon-o-user')
                        ->form([
                            Forms\Components\Select::make('user_id')
                                ->label(__('User'))
                                ->options(User::query()->pluck('name', 'id'))
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function ($records, array $data) {
                            foreach ($records as $r) {
                                $r->update(['assigned_to_user_id' => $data['user_id']]);
                                OrganizerLeadEvent::create([
                                    'lead_id'               => $r->id,
                                    'marketplace_client_id' => $r->marketplace_client_id,
                                    'event_type'            => OrganizerLeadEvent::TYPE_ASSIGNED,
                                    'summary'               => 'Asignat din bulk action',
                                    'payload'               => ['user_id' => $data['user_id']],
                                    'performed_by_user_id'  => auth()->id(),
                                ]);
                            }
                            Notification::make()->success()->title(__('Asignat'))->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListOrganizerLeads::route('/'),
            'create' => Pages\CreateOrganizerLead::route('/create'),
            'view'   => Pages\ViewOrganizerLead::route('/{record}'),
            'edit'   => Pages\EditOrganizerLead::route('/{record}/edit'),
        ];
    }
}
