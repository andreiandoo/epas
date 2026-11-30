<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\EventResource\Pages;
use App\Filament\Marketplace\Resources\ArtistResource;
use App\Filament\Marketplace\Resources\VenueResource;
use App\Models\Artist;
use App\Models\Event;
use App\Models\Tour;
use App\Models\EventGenre;
use App\Models\EventTag;
use App\Models\EventType;
use App\Models\MarketplaceCity;
use App\Models\MarketplaceEventCategory;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplaceRegion;
use App\Models\Tax\GeneralTax;
use App\Models\Venue;
use App\Models\Seating\SeatingLayout;
use App\Models\MarketplaceTaxTemplate;
use App\Models\EventGeneratedDocument;
use App\Models\OrganizerDocument;
use App\Models\MarketplaceEvent;
use App\Models\TicketType;
use Illuminate\Support\Facades\Storage;
use Filament\Forms;
use Illuminate\Support\HtmlString;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Components\Utilities\Get as SGet;
use Filament\Schemas\Components\Utilities\Set as SSet;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class EventResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = Event::class;
    protected static ?string $navigationLabel = 'Evenimente';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-calendar';
    protected static \UnitEnum|string|null $navigationGroup = null;
    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) return null;

        return (string) static::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();

        return parent::getEloquentQuery()
            ->with(['ticketTypes:id,event_id,status,active_until,sales_end_at,scheduled_at'])
            ->where('marketplace_client_id', $marketplace?->id)
            ->whereNull('parent_id'); // Hide child events from main list
    }

    /**
     * True when the `zoom-integration` microservice is active for the
     * given marketplace_client. Used to gate the "Eveniment online"
     * section in the event form — organizers whose marketplace hasn't
     * activated the module simply don't see it. Same tri-column-check
     * (status='active' + not expired) as isFacebookCapiMicroserviceActive.
     */
    public static function isZoomMicroserviceActive(?int $marketplaceClientId): bool
    {
        if (!$marketplaceClientId) return false;

        return \DB::table('marketplace_client_microservices as mcm')
            ->join('microservices as m', 'm.id', '=', 'mcm.microservice_id')
            ->where('mcm.marketplace_client_id', $marketplaceClientId)
            ->where('m.slug', 'zoom-integration')
            ->where('mcm.status', 'active')
            ->where(function ($q) {
                $q->whereNull('mcm.expires_at')->orWhere('mcm.expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * In-request memo for organizer lookups done by resolveInheritedCommission,
     * so re-rendering many ticket-type placeholders doesn't re-query the DB.
     *
     * @var array<int, \App\Models\MarketplaceOrganizer|null>
     */
    protected static array $orgCommissionCache = [];

    /**
     * "Bilet gratuit cu cod": set the code plus the defaults it implies —
     * price 0, max 3 per order (while still on the stock default of 10) and a
     * fixed 0-lei included commission (only while the type still inherits;
     * AmBilet can raise it, e.g. 2 lei per free ticket).
     */
    protected static function applyFreeCodeDefaults(string $code, SSet $set, SGet $get): void
    {
        $set('meta.free_with_code.code', $code);
        $set('price_max', 0);
        if ($get('meta.free_with_code.enabled') === null) {
            $set('meta.free_with_code.enabled', true);
        }
        $max = (int) $get('max_per_order');
        if ($max === 0 || $max === 10) {
            $set('max_per_order', 3);
            $set('free_max_per_order', 3);
        }
        $type = $get('commission_type');
        if (!$type || $type === 'inherit') {
            $set('commission_type', 'fixed');
            $set('commission_fixed', 0);
            $set('commission_mode', 'included');
        }
    }

    /**
     * "Bilet gratuit cu cod promo": fold the section's virtual
     * free_max_per_order select into max_per_order (never NULL — the column
     * is NOT NULL) and drop the virtual key before it reaches the model.
     */
    protected static function foldFreeMaxPerOrder(array $data): array
    {
        $freeMax = (int) ($data['free_max_per_order'] ?? 0);
        unset($data['free_max_per_order']);

        // Regular ticket types: don't persist the section's empty
        // {"free_with_code": {"code": null}} into meta — code-less leftovers
        // were mistaken for free types (organizer form hid every ticket).
        if (!filled($data['meta']['free_with_code']['code'] ?? null)
            && isset($data['meta']) && is_array($data['meta'])) {
            unset($data['meta']['free_with_code']);
        }

        if (filled($data['meta']['free_with_code']['code'] ?? null)) {
            $data['max_per_order'] = $freeMax >= 1
                ? $freeMax
                : ((int) ($data['max_per_order'] ?? 0) ?: 3);
        }

        return $data;
    }

    /**
     * Saved, paid, non-free ticket types of the event being edited — options
     * for the "bilet gratuit cu cod" trigger / seats-from selects.
     */
    protected static function paidSiblingTicketTypeOptions($items): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn ($i) => !empty($i['id'])
                && (float) ($i['price_max'] ?? 0) > 0
                && !filled($i['meta']['free_with_code']['code'] ?? null))
            ->mapWithKeys(fn ($i) => [(int) $i['id'] => (string) ($i['name'] ?? ('#' . $i['id']))])
            ->all();
    }

    /**
     * Conținutul secțiunii „Alte platforme (tics.ro)”: doar din snapshot-ul local, fără apel la tics.
     * Stiluri inline: tema panoului e precompilată, clasele noi n-ar exista în ea.
     */
    protected static function renderTicsListing(Event $record, callable $t): string
    {
        $listing = $record->ticsListing;
        $muted = 'color:#9ca3af;font-size:12px;';

        if (! $listing) {
            return "<div style='{$muted}'>" . e($t('Încă nesincronizat cu tics.ro. Apasă iconița de reîmprospătare.', 'Not synced with tics.ro yet. Use the refresh icon.')) . '</div>';
        }

        $synced = $listing->synced_at
            ? $listing->synced_at->copy()->setTimezone(\App\Support\MarketplaceTz::tz($record->marketplaceClient))->format('d.m.Y H:i')
            : '—';
        $footer = "<div style='{$muted}margin-top:8px;'>" . e($t('Actualizat', 'Updated')) . ': ' . e($synced) . '</div>';

        if (! $listing->found) {
            return "<div style='font-size:13px;'>" . e($t('tics.ro nu are încă acest eveniment. Evenimentele noi apar de obicei în câteva ore de la publicare.', 'tics.ro does not track this event yet. New events usually appear a few hours after publishing.')) . '</div>' . $footer;
        }

        $safeUrl = fn (?string $url) => ($url && preg_match('#^https?://#i', $url)) ? e($url) : null;
        $platforms = $listing->platforms ?? [];
        $active = $listing->other_active_count;

        $html = "<div style='font-size:13px;'>";
        $html .= $active > 0
            ? "<div style='font-weight:600;color:#d97706;'>" . e($t('Se vinde și pe ', 'Also sold on ') . $active . ($active === 1 ? $t(' altă platformă', ' other platform') : $t(' alte platforme', ' other platforms'))) . '</div>'
            : "<div style='font-weight:600;color:#16a34a;'>" . e($t('Nu apare pe alte platforme', 'Not listed on other platforms')) . '</div>';

        if ($active > 0 && $record->marketplaceOrganizer?->work_mode === 'exclusive') {
            $html .= "<div style='margin-top:6px;padding:6px 8px;border-radius:6px;background:rgba(220,38,38,.12);color:#dc2626;font-weight:600;'>"
                . e($t('Organizatorul are contract exclusiv.', 'The organizer has an exclusive contract.')) . '</div>';
        }
        // Încrederea contează doar când tics a grupat și alte platforme sub același eveniment.
        if ($active > 0 && $listing->match_confidence !== null && $listing->match_confidence < 0.85) {
            $html .= "<div style='{$muted}margin-top:6px;'>" . e($t('Potrivire aproximativă', 'Approximate match') . ' (' . round($listing->match_confidence * 100) . '%) — ' . $t('verifică linkurile.', 'check the links.')) . '</div>';
        }

        $tz = \App\Support\MarketplaceTz::tz($record->marketplaceClient);
        $hasSales = false;
        foreach ($platforms as $p) {
            $isActive = ($p['status'] ?? null) === 'active';
            $name = e($p['platform_name'] ?? $p['platform_slug'] ?? '?');
            $url = $safeUrl($p['url'] ?? null);
            $label = $url ? "<a href='{$url}' target='_blank' rel='noopener noreferrer' style='text-decoration:underline;'>{$name}</a>" : $name;

            $bits = [];
            if (! $isActive) {
                $bits[] = $t('încheiat', 'ended');
            } elseif (! empty($p['sold_out'])) {
                $bits[] = 'sold out';
            } elseif (isset($p['min_price']) && $p['min_price'] !== null) {
                $bits[] = $t('de la ', 'from ') . number_format((float) $p['min_price'], 2, ',', '.') . ' ' . ($p['currency'] ?? 'RON');
            }

            $soldLine = static::ticsSoldLine($p, $t, $tz);
            if ($soldLine !== '') {
                $hasSales = true;
            }

            $html .= "<div style='padding:4px 0;border-top:1px solid rgba(156,163,175,.25);" . ($isActive ? '' : 'opacity:.55;') . "'>"
                . "<div style='display:flex;justify-content:space-between;gap:8px;'>"
                . "<span>{$label}</span><span style='{$muted}white-space:nowrap;'>" . e(implode(' · ', $bits)) . '</span></div>'
                . ($soldLine !== '' ? "<div style='font-size:12px;font-weight:600;margin-top:1px;'>" . e($soldLine) . '</div>' : '')
                . '</div>';
        }

        if ($hasSales) {
            $html .= "<div style='{$muted}margin-top:6px;'>" . e($t(
                'Vânzările sunt estimate de tics.ro: din harta de locuri sau, fără hartă, din scăderea stocului de când urmărește evenimentul.',
                'Sales are estimated by tics.ro: from the seat map or, without one, from stock drops since it started tracking the event.'
            )) . '</div>';
        }

        if ($ticsUrl = $safeUrl($listing->tics_url)) {
            $html .= "<div style='margin-top:8px;'><a href='{$ticsUrl}' target='_blank' rel='noopener noreferrer' style='font-size:12px;text-decoration:underline;'>" . e($t('Vezi comparația pe tics.ro', 'See the comparison on tics.ro')) . '</a></div>';
        }

        return $html . '</div>' . $footer;
    }

    /** Biletele vândute pe o altă platformă, așa cum le estimează tics (gol când tics nu știe). */
    protected static function ticsSoldLine(array $p, callable $t, string $tz): string
    {
        $sold = isset($p['tickets_sold']) && is_numeric($p['tickets_sold']) ? (int) $p['tickets_sold'] : null;
        if (! $sold) {
            return '';
        }
        $n = fn (int $v) => number_format($v, 0, ',', '.');

        if (($p['sold_basis'] ?? null) === 'seat_map') {
            $total = (int) ($p['seats_total'] ?? 0);
            if ($total > 0) {
                return $n($sold) . ' / ' . $n($total) . ' ' . $t('locuri vândute', 'seats sold') . ' (' . round($sold / $total * 100) . '%)';
            }

            return $n($sold) . ' ' . $t('locuri vândute', 'seats sold');
        }

        $line = $t('min. ', 'at least ') . $n($sold) . ' ' . $t('bilete vândute', 'tickets sold');
        if (! empty($p['sold_tracked_since'])) {
            try {
                $line .= ' ' . $t('din ', 'since ') . \Illuminate\Support\Carbon::parse($p['sold_tracked_since'])->setTimezone($tz)->format('d.m.Y');
            } catch (\Throwable) {
            }
        }

        return $line;
    }

    /**
     * Resolve the commission defaults a ticket type INHERITS when its
     * commission_type is "inherit" (stored as null). This is a pure DISPLAY
     * helper for the ticket-type form: it mirrors the exact resolution order
     * used by the real calculation engines (CheckoutController +
     * SalesBreakdownService) — organizer overrides first, then the marketplace
     * client — plus whether the organizer floor (commission_use_floor +
     * fixed_commission_default) is active. NO money is computed here; the
     * actual commission is still computed by those services at sale/report
     * time. This only lets the admin SEE what "Moștenește" resolves to.
     *
     * @return array{rate: float, mode: string, floor_active: bool, fixed: float, source: string}
     */
    protected static function resolveInheritedCommission(mixed $organizerId, $marketplace): array
    {
        $mpRate = (float) ($marketplace?->commission_rate ?? 5);
        $mpMode = $marketplace?->commission_mode ?? 'included';

        $organizerId = is_numeric($organizerId) ? (int) $organizerId : null;

        if (!$organizerId) {
            return ['rate' => $mpRate, 'mode' => $mpMode, 'floor_active' => false, 'fixed' => 0.0, 'source' => 'marketplace'];
        }

        if (!array_key_exists($organizerId, static::$orgCommissionCache)) {
            static::$orgCommissionCache[$organizerId] = MarketplaceOrganizer::find($organizerId);
        }
        $org = static::$orgCommissionCache[$organizerId];

        if (!$org) {
            return ['rate' => $mpRate, 'mode' => $mpMode, 'floor_active' => false, 'fixed' => 0.0, 'source' => 'marketplace'];
        }

        $rate = $org->commission_rate !== null ? (float) $org->commission_rate : $mpRate;
        $mode = $org->default_commission_mode ?? $mpMode;
        $floorActive = (bool) ($org->commission_use_floor);
        $fixed = (float) ($org->fixed_commission_default ?? 0);
        $source = ($org->commission_rate !== null || $org->default_commission_mode !== null || $floorActive)
            ? 'organizer'
            : 'marketplace';

        return ['rate' => $rate, 'mode' => $mode, 'floor_active' => $floorActive, 'fixed' => $fixed, 'source' => $source];
    }

    /**
     * Per-request memoized organizer lookup. Reuses the same cache as
     * resolveInheritedCommission so the many ticket-type field closures
     * (issuing_company options/helperText, etc.) that reference the SAME
     * organizer don't re-query it dozens of times per render.
     */
    protected static function cachedOrganizer(mixed $organizerId): ?MarketplaceOrganizer
    {
        $organizerId = is_numeric($organizerId) ? (int) $organizerId : null;
        if (! $organizerId) {
            return null;
        }
        if (! array_key_exists($organizerId, static::$orgCommissionCache)) {
            static::$orgCommissionCache[$organizerId] = MarketplaceOrganizer::find($organizerId);
        }

        return static::$orgCommissionCache[$organizerId];
    }

    /**
     * Per-request memo of ticket counts for every ticket type of an event,
     * built with ONE grouped query instead of 2 count(*) per ticket type
     * re-run on every closure re-evaluation. Keyed by event id.
     *
     * @var array<int, array<int, array{active:int, cancelled:int}>>
     */
    protected static array $eventTicketCountsCache = [];

    /**
     * @return array{active:int, cancelled:int}
     */
    protected static function ticketTypeCounts(mixed $ticketTypeId, mixed $eventId): array
    {
        $eventId = is_numeric($eventId) ? (int) $eventId : null;
        $ticketTypeId = is_numeric($ticketTypeId) ? (int) $ticketTypeId : null;
        $empty = ['active' => 0, 'cancelled' => 0];

        if (! $eventId || ! $ticketTypeId) {
            return $empty;
        }

        if (! array_key_exists($eventId, static::$eventTicketCountsCache)) {
            $typeIds = \App\Models\TicketType::where('event_id', $eventId)->pluck('id');
            $map = [];
            if ($typeIds->isNotEmpty()) {
                $rows = \App\Models\Ticket::whereIn('ticket_type_id', $typeIds)
                    ->selectRaw('ticket_type_id, status, count(*) as c')
                    ->groupBy('ticket_type_id', 'status')
                    ->get();
                foreach ($rows as $row) {
                    $tid = (int) $row->ticket_type_id;
                    if (! isset($map[$tid])) {
                        $map[$tid] = ['active' => 0, 'cancelled' => 0];
                    }
                    if (in_array($row->status, ['valid', 'used'], true)) {
                        $map[$tid]['active'] += (int) $row->c;
                    } elseif (in_array($row->status, ['cancelled', 'refunded'], true)) {
                        $map[$tid]['cancelled'] += (int) $row->c;
                    }
                }
            }
            static::$eventTicketCountsCache[$eventId] = $map;
        }

        return static::$eventTicketCountsCache[$eventId][$ticketTypeId] ?? $empty;
    }

    /**
     * Per-request memo of the total valid/used tickets across an event's
     * NON-independent-stock ticket types (used to compute remaining shared
     * general quota). Same value for every ticket type of the event, so it's
     * computed once per event instead of once per repeater item.
     *
     * @var array<int, int>
     */
    protected static array $eventActiveNonIndepCache = [];

    protected static function activeNonIndepCount(mixed $eventId): int
    {
        $eventId = is_numeric($eventId) ? (int) $eventId : null;
        if (! $eventId) {
            return 0;
        }
        if (! array_key_exists($eventId, static::$eventActiveNonIndepCache)) {
            $nonIndepIds = \App\Models\TicketType::where('event_id', $eventId)
                ->where('is_independent_stock', false)
                ->pluck('id');
            static::$eventActiveNonIndepCache[$eventId] = $nonIndepIds->isEmpty() ? 0
                : \App\Models\Ticket::whereIn('ticket_type_id', $nonIndepIds)
                    ->whereIn('status', ['valid', 'used'])
                    ->count();
        }

        return static::$eventActiveNonIndepCache[$eventId];
    }

    /**
     * Whether the record being edited is a leisure venue. Only these events
     * carry the huge ticket-type repeater that we defer for performance — every
     * other event renders its ticket types inline as before.
     */
    protected static function isLeisureRecord(\Livewire\Component $livewire): bool
    {
        $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof Event
            && ($record->display_template ?? 'standard') === 'leisure_venue';
    }

    public static function form(Schema $schema): Schema
    {
        $today = Carbon::today();
        $marketplace = static::getMarketplaceClient();

        // For past/ended OR already-started events, remove minDate
        // constraints so admins can tweak other fields without being forced
        // to push the historical start date forward. Constraint stays for
        // brand-new events (creating) and for upcoming events that haven't
        // begun yet.
        $minDateForEvent = function (mixed $record = null) use ($today) {
            $r = $record instanceof Event ? $record : null;
            if (!$r) {
                return $today;
            }
            if (static::isEventEnded($r) || static::isEventStarted($r)) {
                return null;
            }
            return $today;
        };

        // Inline labels for ticket type fields — set to true for inline, false for stacked
        $il = false;

        // Get tenant's language (check both 'language' and 'locale' columns)
        // Default to 'ro' (Romanian) for this marketplace
        // Use empty() check because ?? doesn't catch empty strings ''
        $lang = $marketplace->language ?? $marketplace->locale ?? null;
        $marketplaceLanguage = (!empty($lang)) ? $lang : 'ro';

        // Translation helper for labels
        $t = function (string $ro, string $en) use ($marketplaceLanguage): string {
            return $marketplaceLanguage === 'ro' ? $ro : $en;
        };

        return $schema->schema([
            // Hidden marketplace_client_id field
            Forms\Components\Hidden::make('marketplace_client_id')
                ->default($marketplace?->id),

            SC\Grid::make(4)->schema([
                // ========== COLOANA STÂNGĂ (3/4) ==========
                SC\Group::make()
                    ->columnSpan(3)
                    ->schema([
                        SC\Tabs::make('EventTabs')
                            ->persistTabInQueryString()
                            ->tabs([
                                // ========== TAB 1: DETALII ==========
                                SC\Tabs\Tab::make($t('Detalii', 'Details'))
                                    ->key('detalii')
                                    ->icon('heroicon-o-document-text')
                                    ->schema([
                        // FLAGS (section with background but no visible heading)
                        // Pentru leisure_venue, ascundem aceste toggle-uri — nu au sens
                        // pentru o locatie permanenta de agrement (nu "se anuleaza" sezonul).
                        SC\Section::make()
                            ->visible(fn (SGet $get) => ($get('display_template') ?? 'standard') !== 'leisure_venue')
                            ->headerActions([])
                            ->schema([
                                SC\Grid::make(5)->schema([
                                    Forms\Components\Toggle::make('is_sold_out')
                                        ->label($t('Sold out', 'Sold out'))
                                        ->onIcon('heroicon-m-lock-closed')
                                        ->offIcon('heroicon-m-lock-open')
                                        ->live()
                                        ->partiallyRenderAfterStateUpdated()
                                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                            if ($state) {
                                                if ($get('is_cancelled')) $set('is_cancelled', false);
                                            }
                                        })
                                        ->disabled(fn (SGet $get) => (bool) $get('is_cancelled')),
                                    Forms\Components\Toggle::make('door_sales_only')
                                        ->label($t('Doar la intrare', 'Door sales only'))
                                        ->onIcon('heroicon-m-key')
                                        ->offIcon('heroicon-m-key')
                                        ->disabled(fn (SGet $get) => (bool) $get('is_cancelled')),
                                    Forms\Components\Toggle::make('is_cancelled')
                                        ->label($t('Anulat', 'Cancelled'))
                                        ->onIcon('heroicon-m-x-circle')
                                        ->offIcon('heroicon-m-x-circle')
                                        ->live()
                                        ->partiallyRenderAfterStateUpdated()
                                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                            if ($state) {
                                                if ($get('is_postponed')) $set('is_postponed', false);
                                                if ($get('is_sold_out'))  $set('is_sold_out', false);
                                                if ($get('is_promoted'))  $set('is_promoted', false);
                                                $set('promoted_until', null);
                                            }
                                        }),
                                    Forms\Components\Toggle::make('is_postponed')
                                        ->label($t('Amânat', 'Postponed'))
                                        ->onIcon('heroicon-m-clock')
                                        ->offIcon('heroicon-m-clock')
                                        ->live()
                                        ->partiallyRenderAfterStateUpdated()
                                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                            if ($state) {
                                                if ($get('is_cancelled')) $set('is_cancelled', false);
                                            } else {
                                                $set('postponed_date', null);
                                                $set('postponed_start_time', null);
                                                $set('postponed_door_time', null);
                                                $set('postponed_end_time', null);
                                                $set('postponed_reason', null);
                                            }
                                        })
                                        ->disabled(fn (SGet $get) => (bool) $get('is_cancelled')),
                                    Forms\Components\Toggle::make('is_promoted')
                                        ->label($t('Promovat', 'Promoted'))
                                        ->onIcon('heroicon-m-sparkles')
                                        ->offIcon('heroicon-m-sparkles')
                                        ->live()
                                        ->partiallyRenderAfterStateUpdated()
                                        ->afterStateUpdated(function ($state, SSet $set) {
                                            if (!$state) $set('promoted_until', null);
                                        })
                                        ->disabled(fn (SGet $get) => (bool) $get('is_cancelled')),
                                ]),

                                Forms\Components\RichEditor::make('cancel_reason')
                                    ->label($t('Motivul anulării', 'Cancellation reason'))
                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList', 'undo', 'redo'])
                                    ->visible(fn (SGet $get) => (bool) $get('is_cancelled')),

                                SC\Grid::make(4)->schema([
                                    Forms\Components\DatePicker::make('postponed_date')
                                        ->label($t('Data nouă', 'New date'))
                                        ->minDate($minDateForEvent)
                                        ->native(false),
                                    Forms\Components\TimePicker::make('postponed_start_time')
                                        ->label($t('Ora start', 'Start time'))
                                        ->seconds(false)
                                        ->native(true),
                                    Forms\Components\TimePicker::make('postponed_door_time')
                                        ->label($t('Ora acces', 'Door time'))
                                        ->seconds(false)
                                        ->native(true),
                                    Forms\Components\TimePicker::make('postponed_end_time')
                                        ->label($t('Ora final', 'End time'))
                                        ->seconds(false)
                                        ->native(true),
                                ])->visible(fn (SGet $get) => (bool) $get('is_postponed')),

                                Forms\Components\RichEditor::make('postponed_reason')
                                    ->label($t('Motivul amânării', 'Postponement reason'))
                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList', 'undo', 'redo'])
                                    ->visible(fn (SGet $get) => (bool) $get('is_postponed')),

                                Forms\Components\DatePicker::make('promoted_until')
                                    ->label($t('Promovat până la', 'Promoted until'))
                                    ->minDate($minDateForEvent)
                                    ->native(false)
                                    ->visible(fn (SGet $get) => (bool) $get('is_promoted')),
                            ])->columns(1),
                        // BASICS - Single Language based on Tenant setting
                        SC\Section::make()
                            ->schema([
                                SC\Group::make()
                                    ->schema([
                                        Forms\Components\TextInput::make("title.{$marketplaceLanguage}")
                                            ->label($t('Titlu eveniment', 'Event title'))
                                            ->required()
                                            ->maxLength(190)
                                            ->live(onBlur: true)
                                            ->skipRenderAfterStateUpdated()
                                            ->afterStateUpdated(function ($state, SSet $set, SGet $get, ?Event $record) {
                                                // Slug is auto-generated ONLY on initial create.
                                                // On edit, never auto-overwrite an existing slug from title changes;
                                                // the admin can edit the slug manually if desired.
                                                if (!$state) {
                                                    return;
                                                }
                                                $baseSlug = Str::slug($state);
                                                if ($record && $record->exists && $record->id) {
                                                    // EDIT: only fill slug if it's currently empty; never overwrite.
                                                    if (!$get('slug')) {
                                                        $set('slug', $baseSlug . '-' . $record->id);
                                                    }
                                                    if (!$get('event_series')) {
                                                        $set('event_series', 'AMB-' . $record->id);
                                                    }
                                                } else {
                                                    // CREATE: auto-generate from title using next expected ID.
                                                    $nextId = (Event::max('id') ?? 0) + 1;
                                                    $set('slug', $baseSlug . '-' . $nextId);
                                                    if (!$get('event_series')) {
                                                        $set('event_series', 'AMB-' . $nextId);
                                                    }
                                                }
                                            }),
                                        Forms\Components\TextInput::make('slug')
                                            ->label(__('Slug'))
                                            ->maxLength(190)
                                            ->rule('alpha_dash')
                                            // Slugs must be lowercase — the ambilet /bilete/{slug}
                                            // route only matches [a-z0-9-]+, so an uppercase slug
                                            // (alpha_dash allows caps) 404s the public + preview page.
                                            ->dehydrateStateUsing(fn (?string $state) => $state !== null ? \Illuminate\Support\Str::lower($state) : $state)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: $t('ID-ul se generează automat din titlu', 'ID is auto-generated from title')),
                                        Forms\Components\TextInput::make('event_series')
                                            ->label($t('Serie eveniment', 'Event series'))
                                            ->placeholder($t('Se generează automat: AMB-[ID]', 'Auto-generated: AMB-[ID]'))
                                            ->maxLength(50)
                                            ->hintIcon('heroicon-o-information-circle', tooltip: $t('Codul unic al seriei de bilete pentru acest eveniment', 'Unique ticket series code for this event'))
                                            ->disabled(fn (?Event $record) => $record && $record->exists && $record->event_series)
                                            ->dehydrated(true)
                                            ->afterStateHydrated(function ($state, SSet $set, ?Event $record) {
                                                // Auto-generate event_series if not set and record exists
                                                if (!$state && $record && $record->exists && $record->id) {
                                                    $set('event_series', 'AMB-' . $record->id);
                                                }
                                            }),
                                    ])->columns(3)->columnSpanFull(),
                            ]),


                        // SCHEDULE — ascuns pentru leisure_venue (folosesc venue_config.seasons in tab-ul propriu)
                        SC\Section::make()
                            ->visible(fn (SGet $get) => ($get('display_template') ?? 'standard') !== 'leisure_venue')
                            ->schema([
                                Forms\Components\Radio::make('duration_mode')
                                    ->label($t('Durată', 'Duration'))
                                    ->options([
                                        'single_day' => $t('O singură zi', 'Single day'),
                                        'range' => $t('Interval', 'Range'),
                                        'multi_day' => $t('Mai multe zile', 'Multiple days'),
                                        'recurring' => $t('Recurent', 'Recurring'),
                                    ])
                                    ->inline()
                                    ->default('single_day')
                                    ->required()
                                    ->live(),

                                // Single day
                                SC\Grid::make(4)->schema([
                                    Forms\Components\DatePicker::make('event_date')
                                        ->label($t('Data', 'Date'))
                                        ->minDate($minDateForEvent)
                                        ->native(false),
                                    Forms\Components\TimePicker::make('start_time')
                                        ->label($t('Ora start', 'Start time'))
                                        ->required(fn (SGet $get) => $get('duration_mode') === 'single_day'),
                                    Forms\Components\TimePicker::make('door_time')
                                        ->label($t('Ora acces', 'Door time'))
                                        ->seconds(false)
                                        ->native(true),
                                    Forms\Components\TimePicker::make('end_time')
                                        ->label($t('Ora final', 'End time'))
                                        ->seconds(false)
                                        ->native(true),
                                ])->visible(fn (SGet $get) => $get('duration_mode') === 'single_day'),

                                // Range
                                SC\Grid::make(4)->schema([
                                    Forms\Components\DatePicker::make('range_start_date')
                                        ->label($t('Data început', 'Start date'))
                                        ->minDate($minDateForEvent)
                                        ->native(false),
                                    Forms\Components\DatePicker::make('range_end_date')
                                        ->label($t('Data final', 'End date'))
                                        ->native(false),
                                    Forms\Components\TimePicker::make('range_start_time')
                                        ->label($t('Ora start', 'Start time'))
                                        ->seconds(false)
                                        ->native(true),
                                    Forms\Components\TimePicker::make('range_end_time')
                                        ->label($t('Ora final', 'End time'))
                                        ->seconds(false)
                                        ->native(true),
                                ])->visible(fn (SGet $get) => $get('duration_mode') === 'range'),

                                // Multi day
                                Forms\Components\Repeater::make('multi_slots')
                                    ->label($t('Zile și ore', 'Days & times'))
                                    ->schema([
                                        Forms\Components\DatePicker::make('date')
                                            ->label($t('Data', 'Date'))
                                            ->minDate(function (SGet $get) use ($today) {
                                                $currentDate = $get('date');
                                                if ($currentDate && \Carbon\Carbon::parse($currentDate)->isPast()) {
                                                    return null;
                                                }
                                                return $today;
                                            })
                                            ->native(false)
                                            ->required(),
                                        Forms\Components\TimePicker::make('start_time')
                                            ->label($t('Start', 'Start'))
                                            ->seconds(false)
                                            ->native(true),
                                        Forms\Components\TimePicker::make('door_time')
                                            ->label($t('Acces', 'Door'))
                                            ->seconds(false)
                                            ->native(true),
                                        Forms\Components\TimePicker::make('end_time')
                                            ->label($t('Final', 'End'))
                                            ->seconds(false)
                                            ->native(true),
                                    ])
                                    ->addActionLabel($t('Adaugă altă dată', 'Add another date'))
                                    ->default([])
                                    ->visible(fn (SGet $get) => $get('duration_mode') === 'multi_day')
                                    ->columns(4),

                                // Recurring
                                SC\Group::make()
                                    ->visible(fn (SGet $get) => $get('duration_mode') === 'recurring')
                                    ->schema([
                                        SC\Grid::make(4)->schema([
                                            Forms\Components\DatePicker::make('recurring_start_date')
                                                ->label($t('Data inițială', 'Initial date'))
                                                ->minDate($minDateForEvent)
                                                ->native(false)
                                                ->live(onBlur: true)
                                                ->skipRenderAfterStateUpdated()
                                                ->afterStateUpdated(function ($state, SSet $set) {
                                                    if (!$state) { $set('recurring_weekday', null); return; }
                                                    $w = Carbon::parse($state)->dayOfWeekIso;
                                                    $set('recurring_weekday', $w);
                                                }),
                                            Forms\Components\TextInput::make('recurring_weekday')
                                                ->label($t('Ziua săptămânii', 'Weekday'))
                                                ->disabled()
                                                ->dehydrated(false)
                                                ->formatStateUsing(function (SGet $get) use ($t) {
                                                    $mapRo = [1=>'Lun',2=>'Mar',3=>'Mie',4=>'Joi',5=>'Vin',6=>'Sâm',7=>'Dum'];
                                                    $mapEn = [1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun'];
                                                    $map = $t('ro', 'en') === 'ro' ? $mapRo : $mapEn;
                                                    return $map[$get('recurring_weekday')] ?? '';
                                                }),
                                            Forms\Components\Select::make('recurring_frequency')
                                                ->label($t('Recurență', 'Recurrence'))
                                                ->options([
                                                    'weekly' => $t('Săptămânal', 'Weekly'),
                                                    'monthly_nth' => $t('Lunar (a N-a zi)', 'Monthly (Nth weekday)'),
                                                ])
                                                ->required()
                                                ->live(onBlur: true),
                                            Forms\Components\TextInput::make('recurring_count')
                                                ->label($t('Ocurențe', 'Occurrences'))
                                                ->numeric()
                                                ->minValue(1),
                                        ]),
                                        SC\Grid::make(2)
                                            ->visible(fn (SGet $get) => $get('recurring_frequency') === 'monthly_nth')
                                            ->schema([
                                                Forms\Components\Select::make('recurring_week_of_month')
                                                    ->label($t('Săptămâna din lună', 'Week of month'))
                                                    ->options([
                                                        1 => $t('Prima', 'First'),
                                                        2 => $t('A doua', 'Second'),
                                                        3 => $t('A treia', 'Third'),
                                                        4 => $t('A patra', 'Fourth'),
                                                        -1 => $t('Ultima', 'Last'),
                                                    ])
                                                    ->required(),
                                            ]),
                                        SC\Grid::make(3)->schema([
                                            Forms\Components\TimePicker::make('recurring_start_time')
                                                ->label($t('Ora start', 'Start time'))
                                                ->seconds(false)->native(true)
                                                ->required(),
                                            Forms\Components\TimePicker::make('recurring_door_time')
                                                ->label($t('Ora acces', 'Door time'))
                                                ->seconds(false)->native(true),
                                            Forms\Components\TimePicker::make('recurring_end_time')
                                                ->label($t('Ora final', 'End time'))
                                                ->seconds(false)->native(true),
                                        ]),
                                    ]),
                            ])->columns(1),

                        // LOCATION & LINKS
                        SC\Section::make($t('Locație și Link-uri', 'Location & Links'))
                            ->schema([
                                Forms\Components\Select::make('venue_id')
                                    ->label($t('Locație', 'Venue'))
                                    // Monument-tax awareness badge next to
                                    // the label. Yellow pill only appears
                                    // when the selected venue has
                                    // has_historical_monument_tax=true, so
                                    // the operator sees the surcharge is
                                    // active without scrolling to the Taxe
                                    // section. Same visual as the previous
                                    // below-select hint, now inline.
                                    ->hint(function (SGet $get) {
                                        $venueId = $get('venue_id');
                                        if (!$venueId || !Venue::where('id', $venueId)->value('has_historical_monument_tax')) {
                                            return null;
                                        }
                                        return new HtmlString(
                                            '<span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;background:#fef3c7;border:1px solid #fbbf24;border-radius:9999px;font-size:11px;color:#92400e;font-weight:500;">'
                                            . '<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M3 10h18M5 6l7-3 7 3M4 10v11M20 10v11M8 14v3M12 14v3M16 14v3"/></svg>'
                                            . 'Monument Istoric'
                                            . '</span>'
                                        );
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->options(function () use ($marketplace) {
                                        $venueCountries = self::expandCountryVariants($marketplace?->settings['venue_countries'] ?? []);
                                        return Venue::query()
                                            ->when(!empty($venueCountries), fn ($q) => $q->whereIn('country', $venueCountries))
                                            ->get()
                                            ->mapWithKeys(fn ($venue) => [
                                                $venue->id => $venue->getTranslation('name', app()->getLocale())
                                                    . ($venue->city ? ' (' . $venue->city . ')' : '')
                                            ])
                                            ->sort();
                                    })
                                    ->getOptionLabelUsing(function ($value) {
                                        $venue = Venue::find($value);
                                        if (!$venue) return $value;
                                        return $venue->getTranslation('name', app()->getLocale())
                                            . ($venue->city ? ' (' . $venue->city . ')' : '');
                                    })
                                    ->afterStateUpdated(function ($state, SSet $set) use ($marketplace, $marketplaceLanguage) {
                                        // Changing the venue invalidates any seating
                                        // layout previously chosen (layouts are
                                        // venue-scoped). Without this reset the
                                        // form keeps the old seating_layout_id in
                                        // state — the "Harta Locuri" tab visibility
                                        // is gated on that field, so it stays
                                        // visible and still renders the stale
                                        // layout. Clearing the performance id too
                                        // because it's tied to a specific layout.
                                        $set('seating_layout_id', null);
                                        $set('seating_performance_id', null);

                                        if ($state) {
                                            $venue = Venue::find($state);
                                            if ($venue) {
                                                $set('address', $venue->address ?? $venue->full_address ?? '');
                                                $set('website_url', $venue->website_url ?? '');

                                                // Auto-fill marketplace_city_id by matching venue city name
                                                if ($venue->city) {
                                                    $cityName = strtolower(trim(Str::ascii($venue->city)));
                                                    $matchedCity = MarketplaceCity::where('marketplace_client_id', $marketplace?->id)
                                                        ->where('is_visible', true)
                                                        ->get()
                                                        ->first(function ($city) use ($cityName) {
                                                            // Check all language variants (diacritic-insensitive)
                                                            $nameVariants = is_array($city->name) ? $city->name : [];
                                                            foreach ($nameVariants as $lang => $name) {
                                                                if (strtolower(trim(Str::ascii($name))) === $cityName) {
                                                                    return true;
                                                                }
                                                            }
                                                            return false;
                                                        });

                                                    if ($matchedCity) {
                                                        $set('marketplace_city_id', $matchedCity->id);
                                                    } else {
                                                        // City doesn't exist in marketplace — auto-create it
                                                        // Normalize country to ISO 2-letter code
                                                        $countryRaw = $venue->country ?? 'RO';
                                                        $countryCode = mb_strlen($countryRaw) === 2 ? strtoupper($countryRaw) : (collect([
                                                            'Romania' => 'RO', 'Germany' => 'DE', 'France' => 'FR', 'Spain' => 'ES',
                                                            'Italy' => 'IT', 'Austria' => 'AT', 'Hungary' => 'HU', 'Bulgaria' => 'BG',
                                                            'Moldova' => 'MD', 'Serbia' => 'RS', 'Croatia' => 'HR', 'Greece' => 'GR',
                                                            'Poland' => 'PL', 'Czech Republic' => 'CZ', 'Slovakia' => 'SK',
                                                            'United Kingdom' => 'GB', 'Netherlands' => 'NL', 'Belgium' => 'BE',
                                                            'Switzerland' => 'CH', 'Portugal' => 'PT', 'Sweden' => 'SE',
                                                            'România' => 'RO', 'Deutschland' => 'DE',
                                                        ])->get($countryRaw, strtoupper(mb_substr($countryRaw, 0, 2))));

                                                        // Promote the raw venue.city to its canonical
                                                        // native spelling via the centralized geo
                                                        // dataset, so a venue typed "Bucuresti"
                                                        // creates a MarketplaceCity named "București"
                                                        // instead of perpetuating the non-diacritic
                                                        // form. Falls back to the raw value when
                                                        // geo has no match (other countries / typos).
                                                        $cityName = $venue->city;
                                                        $cityLat = $venue->lat;
                                                        $cityLng = $venue->lng;
                                                        $geoLoc = \App\Support\GeoLocations::matchLocality($venue->city, null, $countryCode);
                                                        if ($geoLoc) {
                                                            $cityName = $geoLoc->name_native;
                                                            $cityLat = $cityLat ?: $geoLoc->latitude;
                                                            $cityLng = $cityLng ?: $geoLoc->longitude;
                                                        }

                                                        $newCity = MarketplaceCity::create([
                                                            'marketplace_client_id' => $marketplace?->id,
                                                            'name' => ['ro' => $cityName, 'en' => $cityName],
                                                            'country' => $countryCode,
                                                            'latitude' => $cityLat,
                                                            'longitude' => $cityLng,
                                                            'is_visible' => true,
                                                        ]);
                                                        $set('marketplace_city_id', $newCity->id);
                                                    }
                                                }

                                                // Auto-match the fiscal directorate from the venue's
                                                // location. Shared with the Duplicate action so both
                                                // derive the registry identically.
                                                $matchedRegistry = \App\Models\MarketplaceTaxRegistry::matchForVenue($venue, $marketplace?->id);
                                                $set('marketplace_tax_registry_id', $matchedRegistry?->id);
                                            }
                                        }
                                    })
                                    ->suffixActions([
                                        Action::make('edit_venue')
                                            ->icon('heroicon-o-pencil-square')
                                            ->tooltip($t('Editează locația', 'Edit venue'))
                                            ->url(fn (SGet $get) => $get('venue_id')
                                                ? VenueResource::getUrl('edit', ['record' => $get('venue_id')])
                                                : null)
                                            ->openUrlInNewTab()
                                            ->visible(fn (SGet $get) => (bool) $get('venue_id')),
                                        Action::make('create_venue')
                                            ->icon('heroicon-o-plus-circle')
                                            ->tooltip($t('Adaugă locație nouă', 'Add new venue'))
                                            ->url(fn () => VenueResource::getUrl('create'))
                                            ->openUrlInNewTab(),
                                    ])
                                    ->nullable(),

                                Forms\Components\TextInput::make('suggested_venue_name')
                                    ->label($t('Locație sugerată de organizator', 'Suggested venue by organizer'))
                                    ->disabled()
                                    ->visible(fn (?Event $record) => $record && !empty($record->suggested_venue_name))
                                    ->helperText($t(
                                        'Organizatorul a introdus manual acest nume de locație. Adaugă locația în bibliotecă și selecteaz-o din câmpul de mai sus.',
                                        'The organizer manually entered this venue name. Add it to the venue library and select it above.'
                                    ))
                                    ->prefixIcon('heroicon-o-exclamation-triangle')
                                    ->extraAttributes(['class' => 'bg-amber-50 dark:bg-amber-900/20']),
                                Forms\Components\Select::make('seating_layout_id')
                                    ->label($t('Harta de locuri', 'Seating Layout'))
                                    ->searchable()
                                    ->preload()
                                    ->live(onBlur: true)
                                    ->visible(function (SGet $get) {
                                        $venueId = $get('venue_id');
                                        if (!$venueId) return false;
                                        return SeatingLayout::where('venue_id', $venueId)
                                            ->where('status', 'published')
                                            ->exists();
                                    })
                                    ->options(function (SGet $get) {
                                        $venueId = $get('venue_id');
                                        if (!$venueId) return [];

                                        return SeatingLayout::query()
                                            ->where('venue_id', $venueId)
                                            ->where('status', 'published')
                                            ->orderBy('name')
                                            ->get()
                                            ->mapWithKeys(fn ($layout) => [
                                                $layout->id => $layout->name . ' (' . $layout->sections()->count() . ' sections)'
                                            ]);
                                    })
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Selectează o hartă de locuri pentru locuri numerotate. Lasă gol pentru acces general.', 'Select a seating layout for assigned seating. Leave empty for general admission.'))
                                    ->nullable(),
                                Forms\Components\Select::make('marketplace_city_id')
                                    ->label($t('Oraș', 'City'))
                                    ->options(function (\Filament\Schemas\Components\Utilities\Get $get) use ($marketplace, $marketplaceLanguage) {
                                        $list = MarketplaceCity::query()
                                            ->where('marketplace_client_id', $marketplace?->id)
                                            ->where('is_visible', true)
                                            ->with('region')
                                            ->orderBy('sort_order')
                                            ->get();

                                        // Always include the currently-selected city even if it
                                        // isn't in the visible list yet. The venue's
                                        // afterStateUpdated handler can auto-create a new
                                        // MarketplaceCity inside the same request; without this
                                        // the Select would render empty until the page reloads.
                                        $selectedId = $get('marketplace_city_id');
                                        if ($selectedId && ! $list->contains('id', (int) $selectedId)) {
                                            $extra = MarketplaceCity::with('region')->find($selectedId);
                                            if ($extra) {
                                                $list->push($extra);
                                            }
                                        }

                                        return $list->mapWithKeys(fn ($city) => [
                                            $city->id => ($city->region ? ($city->region->name[$marketplaceLanguage] ?? $city->region->name['ro'] ?? '') . ' > ' : '')
                                                . ($city->name[$marketplaceLanguage] ?? $city->name['ro'] ?? 'Unnamed')
                                        ]);
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->placeholder($t('Selectează un oraș', 'Select a city'))
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Filtrează evenimentele pe site după oraș', 'Filter events by city on the website'))
                                    ->nullable(),
                                Forms\Components\TextInput::make('address')
                                    ->label($t('Adresă', 'Address'))
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('website_url')
                                    ->label(__('Website'))
                                    ->url()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('facebook_url')
                                    ->label($t('Eveniment Facebook', 'Facebook Event'))
                                    ->url()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('event_website_url')
                                    ->label($t('Website Eveniment', 'Event Website'))
                                    ->url()
                                    ->maxLength(255),
                            ])->columns(2),

                        // ONLINE EVENT — visible only when the marketplace
                        // has the `zoom-integration` microservice activated.
                        // MVP: URL manual + passcode; Phase 2 will add OAuth
                        // + auto-meeting creation (the "Conectează Zoom"
                        // button below is a stub advertising the roadmap).
                        SC\Section::make($t('Eveniment online', 'Online event'))
                            ->icon('heroicon-o-video-camera')
                            ->description($t(
                                'Bilete pentru un webinar sau eveniment livestream (Zoom, Meet, custom). Participanții primesc un link unic de acces pe email + în cont.',
                                'Tickets for a webinar or livestream event (Zoom, Meet, custom). Attendees receive a unique access link by email + in their account.'
                            ))
                            ->collapsed(fn (?Event $record) => !($record?->is_online))
                            ->visible(fn () => self::isZoomMicroserviceActive($marketplace?->id))
                            ->schema([
                                Forms\Components\Toggle::make('is_online')
                                    ->label($t('Acesta este un eveniment online', 'This is an online event'))
                                    ->helperText($t(
                                        'Bifează pentru a marca evenimentul ca desfășurat online. Locația fizică rămâne opțională.',
                                        'Toggle to mark this event as online. The physical venue stays optional.'
                                    ))
                                    ->live()
                                    ->columnSpanFull(),
                                Forms\Components\Select::make('online_provider')
                                    ->label($t('Provider', 'Provider'))
                                    ->options([
                                        'zoom'        => 'Zoom',
                                        'google_meet' => 'Google Meet',
                                        'teams'       => 'Microsoft Teams',
                                        'custom'      => $t('Alt livestream (URL custom)', 'Other livestream (custom URL)'),
                                    ])
                                    ->default('zoom')
                                    ->native(false)
                                    ->required(fn (SGet $get) => (bool) $get('is_online'))
                                    ->visible(fn (SGet $get) => (bool) $get('is_online')),
                                Forms\Components\TextInput::make('online_meeting_url')
                                    ->label($t('URL meeting', 'Meeting URL'))
                                    ->helperText($t(
                                        'Lipește URL-ul de invitație. Nu îl trimitem direct clientului — link-ul e afișat prin gateway-ul nostru /join/{cod bilet} după validare.',
                                        'Paste the invitation URL. We do NOT share it directly with the customer — it\'s revealed through our /join/{ticket-code} gateway after validation.'
                                    ))
                                    ->url()
                                    ->maxLength(500)
                                    ->required(fn (SGet $get) => (bool) $get('is_online'))
                                    ->visible(fn (SGet $get) => (bool) $get('is_online'))
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('online_passcode')
                                    ->label($t('Parolă meeting (opțional)', 'Meeting passcode (optional)'))
                                    ->helperText($t(
                                        'Parola e criptată în baza de date și afișată clientului DOAR după validarea biletului.',
                                        'The passcode is encrypted at rest and shown to the customer ONLY after ticket validation.'
                                    ))
                                    ->maxLength(64)
                                    ->visible(fn (SGet $get) => (bool) $get('is_online')),
                                Forms\Components\TextInput::make('online_lobby_opens_minutes_before')
                                    ->label($t('Lobby deschide cu (min. înainte)', 'Lobby opens (minutes before)'))
                                    ->helperText($t(
                                        'Câte minute înainte de start devine link-ul de acces activ. Default 15.',
                                        'How many minutes before start the access link becomes active. Default 15.'
                                    ))
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(120)
                                    ->default(15)
                                    ->visible(fn (SGet $get) => (bool) $get('is_online')),
                                Forms\Components\Select::make('online_capacity_hint')
                                    ->label($t('Capacitate provider (opțional)', 'Provider capacity (optional)'))
                                    ->options([
                                        100  => __('100 participanți (Zoom Basic / Pro)'),
                                        300  => __('300 participanți (Zoom Business)'),
                                        500  => __('500 participanți (Zoom Enterprise)'),
                                        1000 => __('1000 participanți (Zoom Enterprise Plus)'),
                                    ])
                                    ->helperText($t(
                                        'Setează planul tău Zoom ca să te avertizăm dacă vinzi mai multe bilete decât încap în meeting.',
                                        'Set your Zoom plan cap so we warn you when tickets exceed the meeting capacity.'
                                    ))
                                    ->native(false)
                                    ->nullable()
                                    ->visible(fn (SGet $get) => (bool) $get('is_online') && $get('online_provider') === 'zoom'),
                                // Soft capacity warning — visible only on Edit
                                // (needs an existing record to count tickets)
                                // when the aggregate ticket stock exceeds the
                                // provider cap declared above.
                                Forms\Components\Placeholder::make('online_capacity_warning')
                                    ->label('')
                                    ->content(function (?Event $record, SGet $get) {
                                        if (!$record) return null;
                                        $cap = (int) ($get('online_capacity_hint') ?? 0);
                                        if ($cap <= 0) return null;
                                        try {
                                            $totalCapacity = (int) $record->total_capacity;
                                        } catch (\Throwable $e) {
                                            return null;
                                        }
                                        if ($totalCapacity <= $cap) return null;
                                        return new \Illuminate\Support\HtmlString(
                                            '<div class="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4">'
                                            . '<svg class="h-5 w-5 flex-shrink-0 text-amber-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>'
                                            . '<div class="text-sm text-amber-800">'
                                            . '<div class="font-semibold text-amber-900">Ai vândut mai multe locuri decât încap în meeting</div>'
                                            . '<p class="mt-1">Ai declarat o capacitate de <strong>' . $cap . '</strong> participanți în platformă, dar tipurile tale de bilete totalizează <strong>' . $totalCapacity . '</strong> locuri. Verifică-ți planul Zoom sau redu stocul biletelor.</p>'
                                            . '</div>'
                                            . '</div>'
                                        );
                                    })
                                    ->visible(fn (?Event $record, SGet $get) => $record && (bool) $get('is_online') && (int) ($get('online_capacity_hint') ?? 0) > 0)
                                    ->columnSpanFull(),
                                Forms\Components\RichEditor::make('online_instructions')
                                    ->label($t('Instrucțiuni de acces (opțional)', 'Access instructions (optional)'))
                                    ->helperText($t(
                                        'Afișat clientului pe pagina de acces (dresscode virtual, tips audio, browser recomandat etc.).',
                                        'Shown to the customer on the access page (virtual dresscode, audio tips, recommended browser, etc.).'
                                    ))
                                    ->columnSpanFull()
                                    ->visible(fn (SGet $get) => (bool) $get('is_online')),
                                Forms\Components\Placeholder::make('zoom_oauth_stub')
                                    ->label('')
                                    ->content(new \Illuminate\Support\HtmlString(
                                        '<div class="flex items-start gap-3 rounded-xl border border-dashed border-primary-200 bg-primary-50/50 p-4">'
                                        . '<svg class="h-6 w-6 flex-shrink-0 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>'
                                        . '<div class="flex-1">'
                                        . '<div class="font-semibold text-primary-800">Conectare directă la contul Zoom</div>'
                                        . '<p class="mt-1 text-sm text-primary-700/80">În curând vei putea conecta contul tău Zoom pentru ca meeting-urile să fie create automat + fiecare bilet să primească un link unic de registrant (anti-share nativ).</p>'
                                        . '<button type="button" disabled class="mt-3 inline-flex items-center gap-2 rounded-full bg-primary-100 px-4 py-1.5 text-xs font-semibold text-primary-500 cursor-not-allowed">'
                                        . 'Conectează cont Zoom (în curând)'
                                        . '</button>'
                                        . '</div>'
                                        . '</div>'
                                    ))
                                    ->columnSpanFull()
                                    ->visible(fn (SGet $get) => (bool) $get('is_online') && $get('online_provider') === 'zoom'),
                            ])->columns(2),

                        // TAX REGISTRY (linked to venue location)
                        SC\Section::make($t('Direcție fiscală (Tax Registry)', 'Tax Registry'))
                            ->icon('heroicon-o-building-library')
                            ->headerActions([
                                Action::make('taxRegistryInfo')
                                    ->label('')
                                    ->icon('heroicon-o-information-circle')
                                    ->color('gray')
                                    ->tooltip($t('Direcția fiscală locală folosită pentru declarațiile de impozit pe spectacole.', 'Local tax authority used for entertainment tax declarations.'))
                                    ->action(fn () => null),
                            ])
                            ->visible(fn (SGet $get) => (bool) $get('venue_id'))
                            ->schema([
                                Forms\Components\Placeholder::make('tax_registry_match_info')
                                    ->hiddenLabel()
                                    ->content(function (SGet $get) use ($t) {
                                        $registryId = $get('marketplace_tax_registry_id');
                                        if ($registryId) {
                                            $registry = \App\Models\MarketplaceTaxRegistry::find($registryId);
                                            if ($registry) {
                                                $name = e($registry->name);
                                                $location = e(implode(', ', array_filter([$registry->city, $registry->county, $registry->country])));
                                                // Campul „Cotă" (tax_rate) al registrului: taxa folosita in
                                                // declaratiile de impozit pe spectacole.
                                                $rateRaw = $registry->tax_rate;
                                                $rateHtml = ($rateRaw !== null && $rateRaw !== '')
                                                    ? '<div style="font-size:12px;margin-top:4px;">' . $t('are setată taxa de', 'has the tax rate set to') . ' <strong>'
                                                        . e(rtrim(rtrim(number_format((float) $rateRaw, 2, ',', '.'), '0'), ',')) . '%</strong></div>'
                                                    : '<div style="font-size:12px;margin-top:4px;color:#b45309;">' . $t('nu are completată nicio cotă (câmpul Cotă e gol)', 'has no tax rate set (the Rate field is empty)') . '</div>';
                                                return new HtmlString(
                                                    '<div style="display:flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid #10b981;background:#f0fdf4;border-radius:6px;color:#065f46;font-size:13px;">'
                                                    . '<svg style="width:18px;height:18px;flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                                                    . '<div><strong>' . $t('Tax Registry identificat:', 'Tax Registry found:') . '</strong> ' . $name
                                                    . '<div style="font-size:11px;color:#047857;margin-top:2px;">' . $location . '</div>'
                                                    . $rateHtml . '</div>'
                                                    . '</div>'
                                                );
                                            }
                                        }
                                        return new HtmlString(
                                            '<div style="display:flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid #f59e0b;background:#fffbeb;border-radius:6px;color:#92400e;font-size:13px;">'
                                            . '<svg style="width:18px;height:18px;flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>'
                                            . '<div>' . $t('Niciun Tax Registry nu se potrivește automat. Selectează manual din dropdown-ul de mai jos.', 'No Tax Registry matches automatically. Select manually from dropdown below.') . '</div>'
                                            . '</div>'
                                        );
                                    }),

                                Forms\Components\Select::make('marketplace_tax_registry_id')
                                    ->label($t('Tax Registry', 'Tax Registry'))
                                    ->options(function () use ($marketplace) {
                                        return \App\Models\MarketplaceTaxRegistry::where('marketplace_client_id', $marketplace?->id)
                                            ->where('is_active', true)
                                            ->get()
                                            ->mapWithKeys(fn ($r) => [
                                                $r->id => $r->name . ' — ' . implode(', ', array_filter([$r->city, $r->county, $r->country])),
                                            ]);
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->nullable()
                                    ->live()
                                    ->suffixActions([
                                        Action::make('edit_tax_registry')
                                            ->icon('heroicon-o-pencil-square')
                                            ->tooltip($t('Editează Tax Registry', 'Edit Tax Registry'))
                                            ->url(fn (SGet $get) => $get('marketplace_tax_registry_id')
                                                ? \App\Filament\Marketplace\Resources\TaxRegistryResource::getUrl('edit', ['record' => $get('marketplace_tax_registry_id')])
                                                : null)
                                            ->openUrlInNewTab()
                                            ->visible(fn (SGet $get) => (bool) $get('marketplace_tax_registry_id')),
                                    ]),
                            ]),
                        // FEATURED SETTINGS (Marketplace only)
                        SC\Section::make($t('Setări Featured', 'Featured Settings'))
                            ->headerActions([
                                Action::make('featuredInfo')
                                    ->label('')
                                    ->icon('heroicon-o-information-circle')
                                    ->color('gray')
                                    ->tooltip($t('Controlează unde apare acest eveniment ca featured pe site', 'Control where this event appears as featured on the marketplace website'))
                                    ->action(fn () => null),
                            ])
                            ->schema([
                                SC\Grid::make(3)->schema([
                                    Forms\Components\Toggle::make('is_homepage_featured')
                                        ->label($t('Featured pe Homepage', 'Homepage Featured'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Afișează în secțiunea hero/featured de pe homepage', 'Show on homepage hero/featured section'))
                                        ->onIcon('heroicon-m-home')
                                        ->offIcon('heroicon-m-home')
                                        ->live(onBlur: true)
                                        ->partiallyRenderAfterStateUpdated(),
                                    Forms\Components\Toggle::make('is_general_featured')
                                        ->label($t('Featured General', 'General Featured'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Afișează în listele generale de evenimente featured', 'Show in general featured events lists'))
                                        ->onIcon('heroicon-m-star')
                                        ->offIcon('heroicon-m-star')
                                        ->live(onBlur: true)
                                        ->partiallyRenderAfterStateUpdated(),
                                    Forms\Components\Toggle::make('is_category_featured')
                                        ->label($t('Featured în Categorie', 'Category Featured'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Afișează ca featured pe pagina categoriei sale', 'Show as featured in its category page'))
                                        ->onIcon('heroicon-m-tag')
                                        ->offIcon('heroicon-m-tag')
                                        ->live(onBlur: true)
                                        ->partiallyRenderAfterStateUpdated(),
                                ]),

                                // FOMO + Custom Related toggles on the SAME row.
                                // generate_fomo: pills/scarcity bar/toast on the
                                // public page when on. has_custom_related: manual
                                // "Îți recomandăm" selection.
                                SC\Grid::make(2)->schema([
                                    Forms\Components\Toggle::make('generate_fomo')
                                        ->label($t('Generate FOMO', 'Generate FOMO'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t(
                                            'Activează micro-elemente de social proof (pills cu vânzări 24h și viewers, „Cerere ridicată" cu locuri rămase, mesaje toast) pe pagina publică. Cifrele afișate sunt parțial bazate pe stocul real, parțial generate pentru atmosferă.',
                                            'Enables social-proof micro-elements (24h sold + viewers pills, "high demand" scarcity bar, toast messages) on the public page. Numbers are partly derived from real stock, partly generated for vibe.'
                                        ))
                                        ->onIcon('heroicon-m-fire')
                                        ->offIcon('heroicon-m-fire'),

                                    Forms\Components\Toggle::make('has_custom_related')
                                        ->label($t('Evenimente Conexe Personalizate', 'Custom Related Events'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Selectează manual ce evenimente să apară în secțiunea "Îți recomandăm"', 'Manually select which events to show in the "Îți recomandăm" section'))
                                        ->onIcon('heroicon-m-queue-list')
                                        ->offIcon('heroicon-m-queue-list')
                                        ->live(onBlur: true)
                                        ->partiallyRenderAfterStateUpdated(),
                                ]),

                                Forms\Components\Select::make('custom_related_event_ids')
                                    ->label($t('Selectează Evenimente Conexe', 'Select Related Events'))
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Alege evenimentele de afișat în secțiunea "Îți recomandăm" (max 8)', 'Choose events to display in the "Îți recomandăm" section (max 8)'))
                                    ->multiple()
                                    ->searchable()
                                    ->preload()
                                    ->maxItems(8)
                                    ->options(function (?Event $record) use ($marketplace) {
                                        return Event::query()
                                            ->where('marketplace_client_id', $marketplace?->id)
                                            ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                            ->where('is_cancelled', false)
                                            ->orderBy('event_date', 'desc')
                                            ->limit(100)
                                            ->get()
                                            ->mapWithKeys(fn ($event) => [
                                                $event->id => ($event->title['ro'] ?? $event->title['en'] ?? 'Unnamed')
                                                    . ' (' . ($event->event_date?->format('d.m.Y') ?? 'No date') . ')'
                                            ]);
                                    })
                                    ->visible(fn (SGet $get) => (bool) $get('has_custom_related'))
                                    ->columnSpanFull(),

                                // Homepage Featured Image - only shown when Homepage Featured is enabled
                                Forms\Components\FileUpload::make('homepage_featured_image')
                                    ->label($t('Imagine Featured Homepage', 'Homepage Featured Image'))
                                    ->helperText($t('Imagine specială pentru secțiunea featured de pe homepage (recomandat: 1920x600px)', 'Special image for homepage featured section (recommended: 1920x600px)'))
                                    ->image()
                                    ->directory('events/featured/homepage')
                                    ->disk('public')
                                    ->visibility('public')
                                    ->imageResizeMode('cover')
                                    ->imagePreviewHeight('150')
                                    ->visible(fn (SGet $get) => (bool) $get('is_homepage_featured'))
                                    ->columnSpanFull(),

                                // General/Category Featured Image (shared) - only shown when General or Category Featured is enabled
                                Forms\Components\FileUpload::make('featured_image')
                                    ->label($t('Imagine Featured (General/Categorie)', 'Featured Image (General/Category)'))
                                    ->helperText($t('Imagine pentru secțiunile featured generale și de categorie (recomandat: 800x450px)', 'Image for general and category featured sections (recommended: 800x450px)'))
                                    ->image()
                                    ->directory('events/featured')
                                    ->disk('public')
                                    ->visibility('public')
                                    ->imageResizeMode('cover')
                                    ->imagePreviewHeight('150')
                                    ->visible(fn (SGet $get) => (bool) $get('is_general_featured') || (bool) $get('is_category_featured'))
                                    ->columnSpanFull(),
                            ])->columns(1),

                        // Alerts / lipsuri operaționale — afișează ce documente
                        // trebuie generate sau refăcute pentru acest eveniment
                        // (cerere avizare, decont, factură, impozit spectacole,
                        // PV distrugere). Calculat de EventAlertsService pe
                        // baza state-ului live (docs generate, ticket types
                        // modificate, eveniment publicat / trecut). Rendering
                        // apare doar dacă există alerte — record inexistent
                        // (create form) sau clean sheet ascunde secțiunea.
                        SC\Section::make($t('Alerte operaționale', 'Operational alerts'))
                            ->description($t(
                                'Documente / acțiuni ce lipsesc pentru acest eveniment. Rezolvă-le înainte de a considera evenimentul închis administrativ.',
                                'Documents / actions still missing for this event. Resolve before closing it out administratively.'
                            ))
                            ->icon('heroicon-o-exclamation-triangle')
                            // Alerts now sit in the page header (EditEvent::getSubheading) on every tab.
                            ->visible(fn (?Event $record): bool => false
                                && $record !== null
                                && $record->exists
                                && count(app(\App\Services\EventAlertsService::class)->getAlerts($record)) > 0)
                            ->schema([
                                Forms\Components\Placeholder::make('event_alerts_list')
                                    ->label('')
                                    ->content(function (?Event $record) {
                                        if (!$record || !$record->exists) return '';
                                        $alerts = app(\App\Services\EventAlertsService::class)->getAlerts($record);
                                        if (empty($alerts)) return '';

                                        $html = '<div style="display:flex;flex-direction:column;gap:10px;">';
                                        foreach ($alerts as $a) {
                                            $title = htmlspecialchars((string) ($a['title'] ?? ''));
                                            $msg = htmlspecialchars((string) ($a['message'] ?? ''));
                                            $url = $a['action_url'] ?? null;
                                            $html .= '<div style="display:flex;gap:12px;padding:12px 14px;border:1px solid rgba(239,68,68,0.35);background:rgba(239,68,68,0.06);border-radius:8px;align-items:flex-start;">';
                                            $html .= '<div style="flex-shrink:0;width:24px;height:24px;border-radius:50%;background:#ef4444;color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:14px;">!</div>';
                                            $html .= '<div style="flex:1;min-width:0;">';
                                            $html .= '<div style="font-weight:600;font-size:14px;">' . $title . '</div>';
                                            $html .= '<div style="font-size:13px;opacity:0.8;margin-top:2px;">' . $msg . '</div>';
                                            $html .= '</div>';
                                            if ($url) {
                                                $html .= '<a href="' . htmlspecialchars($url) . '" style="flex-shrink:0;padding:6px 14px;background:#ef4444;color:#fff;border-radius:6px;font-size:13px;font-weight:600;text-decoration:none;white-space:nowrap;">Rezolvă</a>';
                                            }
                                            $html .= '</div>';
                                        }
                                        $html .= '</div>';
                                        return new HtmlString($html);
                                    })
                                    ->columnSpanFull(),
                            ]),
                                    ]), // End Tab 1: Detalii

                                // ========== TAB 2: VANZARI ==========
                                SC\Tabs\Tab::make($t('Vânzări', 'Sales'))
                                    ->key('vanzari')
                                    ->icon('heroicon-o-chart-bar')
                                    ->lazy()
                                    ->schema([

                        // 1. Quick Stats Card - Vânzări LIVE
                        SC\Section::make(fn () => new HtmlString($t('Vânzări', 'Sales') . ' <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-500/20 text-green-400 ring-1 ring-inset ring-green-500/30">LIVE</span>'))
                            ->icon('heroicon-o-chart-bar')
                            ->compact()
                            ->extraAttributes(['class' => 'fi-section-sales-live'])
                            ->headerActions([
                                Action::make('edit_views_count')
                                    ->label($t('Vizualizări', 'Views'))
                                    ->icon('heroicon-o-eye')
                                    ->tooltip($t('Editează numărul de vizualizări', 'Edit view count'))
                                    ->color('gray')
                                    ->visible(fn (?Event $record) => $record && $record->exists)
                                    ->fillForm(fn (?Event $record) => [
                                        'views_count' => (int) ($record->views_count ?? 0),
                                    ])
                                    ->schema([
                                        Forms\Components\TextInput::make('views_count')
                                            ->label($t('Vizualizări', 'Views'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->required()
                                            ->helperText($t(
                                                'Modifică manual numărul afișat. Se folosește pentru a corecta date sau a echivala traficul migrat de pe alte platforme.',
                                                'Override the displayed count. Used to correct data or match traffic migrated from other platforms.'
                                            )),
                                    ])
                                    ->modalHeading($t('Editează vizualizări', 'Edit views'))
                                    ->modalSubmitActionLabel($t('Salvează', 'Save'))
                                    ->action(function (array $data, ?Event $record) use ($t): void {
                                        if (!$record) return;
                                        $record->update(['views_count' => (int) $data['views_count']]);
                                        \Filament\Notifications\Notification::make()
                                            ->title($t('Vizualizări actualizate', 'Views updated'))
                                            ->success()
                                            ->send();
                                    }),
                            ])
                            ->schema([
                                Forms\Components\Placeholder::make('stats_overview')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || !$record->exists) {
                                            return new HtmlString('<div class="text-sm text-gray-500">' . $t('Salvează evenimentul pentru a vedea statisticile.', 'Save the event to see statistics.') . '</div>');
                                        }

                                        // Revenue now comes from the "valid tickets only" breakdown below.
                                        $eventId = $record->id;

                                        // Count valid tickets — EXCLUDE external imports AND restrict to orders that
                                        // produced revenue (paid/confirmed/completed). Otherwise tickets stuck as
                                        // `valid` in failed/pending orders inflate this count without contributing to
                                        // Venituri/Net (which already filter by these statuses in SalesBreakdownService).
                                        // Standalone invitations (order_id = null, meta.is_invitation = true) are
                                        // also included — they're emitted directly via /organizator/invitatii and
                                        // would otherwise be missing from the Bilete counter even though they show
                                        // up in the per-ticket-type breakdown below.
                                        $ticketsSold = \App\Models\Ticket::where(fn($q) => $q->where('event_id', $eventId)->orWhere('marketplace_event_id', $eventId))
                                            ->whereIn('status', ['valid', 'used'])
                                            // Test POS nu intra in statistici
                                            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
                                            ->where(function ($q) {
                                                $q->whereHas('order', fn($oq) => $oq
                                                    ->whereNotIn('source', array_merge(['external_import'], \App\Support\TestPos::ORDER_SOURCES))
                                                    ->whereIn('status', ['paid', 'confirmed', 'completed']))
                                                ->orWhere(fn ($iq) => $iq
                                                    ->whereNull('order_id')
                                                    ->where('meta->is_invitation', true));
                                            })
                                            ->count();

                                        $totalCapacity = $record->general_quota ?? $record->capacity ?? $record->ticketTypes->reject(fn ($tt) => $tt->isTestPos())->sum(fn ($tt) => $tt->capacity ?? 0) ?? 0;
                                        $views = $record->views ?? $record->views_count ?? 0;

                                        $percentSold = $totalCapacity > 0 ? round(($ticketsSold / $totalCapacity) * 100) : 0;
                                        $conversion = $views > 0 ? round(($ticketsSold / $views) * 100, 1) : 0;

                                        $ticketsLabel = $t('Bilete', 'Tickets');
                                        $revenueLabel = $t('Venituri (RON)', 'Revenue (RON)');
                                        $capacityLabel = $t('Capacitate totală', 'Total capacity');
                                        $conversionLabel = $t('Conversie', 'Conversion');
                                        $viewsLabel = $t('Vizualizări', 'Views');

                                        $statisticsUrl = static::getUrl('statistics', ['record' => $record]);
                                        $analyticsUrl = static::getUrl('analytics', ['record' => $record]);
                                        $statisticsLabel = $t('Statistici', 'Statistics');
                                        $analyticsLabel = $t('Analiză', 'Analytics');

                                        // Tickets & Orders counts and URLs — EXCLUDE external imports.
                                        // Bilete (valid) is restricted to paid/confirmed/completed so it matches
                                        // Venituri/Net. Anulate/Rambursate keep the loose filter to match the
                                        // /marketplace/tickets list page (which doesn't filter by order status),
                                        // since cancelled tickets in failed/abandoned orders are still operationally
                                        // relevant even though they never produced revenue.
                                        $eventId = $record->id;
                                        // Base query: tickets that either have a non-external order, or are
                                        // standalone invitations (order_id=null + meta.is_invitation=true).
                                        // Standalone invitations should appear in Valid count but never in
                                        // Anulate/Rambursate (those are order-status driven).
                                        $ticketsQuery = \App\Models\Ticket::where(fn ($q) => $q->where('event_id', $eventId)->orWhere('marketplace_event_id', $eventId))
                                            ->where(function ($q) {
                                                $q->whereHas('order', fn($oq) => $oq->whereNotIn('source', array_merge(['external_import'], \App\Support\TestPos::ORDER_SOURCES)))
                                                  ->orWhere(fn ($iq) => $iq->whereNull('order_id')->where('meta->is_invitation', true));
                                            })
                                            // Test POS nu intra in statistici
                                            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'));
                                        $ticketCountValid = (clone $ticketsQuery)
                                            ->whereIn('status', ['valid', 'used'])
                                            ->where(function ($q) {
                                                $q->whereHas('order', fn($oq) => $oq->whereIn('status', ['paid', 'confirmed', 'completed']))
                                                  ->orWhere(fn ($iq) => $iq->whereNull('order_id')->where('meta->is_invitation', true));
                                            })
                                            ->count();
                                        $ticketCountCancelled = (clone $ticketsQuery)->where('status', 'cancelled')->count();
                                        $ticketCountRefunded = (clone $ticketsQuery)->whereIn('status', ['refunded', 'void'])->count();
                                        $ordersQuery = \App\Models\Order::where(fn ($q) => $q
                                            ->where('event_id', $eventId)
                                            ->orWhereHas('tickets', fn ($tq) => $tq->where('event_id', $eventId)->orWhere('marketplace_event_id', $eventId))
                                        )->whereNotIn('source', ['external_import', 'test_order', 'pos_test']);
                                        $orderCountCompleted = (clone $ordersQuery)->whereIn('status', ['completed', 'confirmed'])->count();
                                        $ticketsUrl = \App\Filament\Marketplace\Resources\TicketResource::getUrl('index') . '?event_id=' . $eventId;
                                        $ordersUrl = \App\Filament\Marketplace\Resources\OrderResource::getUrl('index') . '?event_id=' . $eventId;
                                        $ticketsBtnLabel = $t('Vezi bilete', 'View tickets') . ($ticketCountValid > 0 ? " ({$ticketCountValid})" : '');
                                        $ordersBtnLabel = $t('Vezi comenzi', 'View orders') . ($orderCountCompleted > 0 ? " ({$orderCountCompleted})" : '');

                                        $btnClass = 'inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-lg transition-colors no-underline';

                                        $cancelledLabel = $t('Anulate', 'Cancelled');
                                        $refundedLabel = $t('Rambursate', 'Refunded');

                                        // Shared helper: Revenue/Net/Commission/Extras/Discount all derived from
                                        // the same breakdown. Revenue reflects money customers paid for CURRENTLY
                                        // VALID tickets (excludes later-cancelled portion). See getSalesBreakdown.
                                        $breakdown = self::getSalesBreakdown($record);
                                        // Commission the platform earned on this event = commission on
                                        // still-valid tickets PLUS commission kept from refunded orders
                                        // where the operator chose "fara taxa" (commission_refunded=false).
                                        // The service intentionally keeps the raw total_commission untouched
                                        // — payout math already accounts for refund commission on its own
                                        // side — so we fold in the kept portion at the display layer.
                                        // Same portion must also be added to Venituri so the identity
                                        // Net + Comisioane = Venituri holds. The kept 16.80 on order
                                        // MKT-FFNIQWKJ / event 4601 is real revenue for the platform
                                        // (customer paid it, we kept it) — it just isn't Net for the
                                        // organizer. Without adding it to $totalRevenue the header
                                        // reads "Venituri 6.307, Net+Com 6.323,80" and the operator
                                        // immediately spots the mismatch.
                                        $keptFromRefunds = (float) ($breakdown['total_commission_kept_from_refunds'] ?? 0);
                                        $totalRevenue = $breakdown['total_revenue'] + $keptFromRefunds;
                                        $totalNet = $breakdown['total_net'];
                                        $totalCommission = $breakdown['total_commission'] + $keptFromRefunds;
                                        $totalExtras = $breakdown['total_extras'];
                                        $totalDiscount = $breakdown['total_discount'];
                                        $totalRevenuePos = $breakdown['total_revenue_pos'] ?? 0;
                                        // Refunds only happen on ONLINE orders (the POS pipeline
                                        // isn't wired for card refunds), so attribute all kept
                                        // commission to the online split. Without this the
                                        // Online + POS sub-labels would sum to less than the
                                        // Total Comisioane card and the operator would spot the
                                        // discrepancy immediately.
                                        $totalCommissionOnline = ($breakdown['total_commission_online'] ?? $breakdown['total_commission']) + $keptFromRefunds;
                                        $totalCommissionPos = $breakdown['total_commission_pos'] ?? 0;
                                        $totalNetOnline = $breakdown['total_net_online'] ?? $totalNet;
                                        $totalNetPos = $breakdown['total_net_pos'] ?? 0;
                                        $revenueFormatted = number_format($totalRevenue, 2, ',', '.');
                                        // Hint under Venituri when a portion came from refund-
                                        // kept commission — otherwise the operator sees
                                        // Venituri (6.323,80) on the event vs Total brut (6.307,00)
                                        // on the linked payout and there's no visible reason
                                        // for the 16,80 gap. Empty string when there's nothing
                                        // to disclose, so no card layout shifts on normal events.
                                        $keptFromRefundsHint = $keptFromRefunds > 0.01
                                            ? "<div class='text-[10px] text-gray-500 mt-1'>" . $t('din care ', 'incl. ') . number_format($keptFromRefunds, 2, ',', '.') . " " . $t('reținuți din refund', 'kept from refund') . "</div>"
                                            : '';
                                        $netLabel = $t('Net (RON)', 'Net (RON)');
                                        $commissionLabel = $t('Comisioane (RON)', 'Commissions (RON)');
                                        $extrasLabel = $t('Taxe / Asigurări (RON)', 'Fees / Insurance (RON)');
                                        $discountLabel = $t('Discounturi (RON)', 'Discounts (RON)');
                                        $posSalesLabel = $t('Vânzări POS (RON)', 'POS Sales (RON)');
                                        $onlineLabel = $t('Online', 'Online');
                                        $posLabel = $t('POS', 'POS');
                                        $netSubLabel = $t('Net', 'Net');
                                        $commissionSubLabel = $t('Comision', 'Commission');
                                        $netFormatted = number_format($totalNet, 2, ',', '.');
                                        $netOnlineFormatted = number_format($totalNetOnline, 2, ',', '.');
                                        $netPosFormatted = number_format($totalNetPos, 2, ',', '.');
                                        $commissionFormatted = number_format($totalCommission, 2, ',', '.');
                                        $commissionOnlineFormatted = number_format($totalCommissionOnline, 2, ',', '.');
                                        $commissionPosFormatted = number_format($totalCommissionPos, 2, ',', '.');
                                        $extrasFormatted = number_format($totalExtras, 2, ',', '.');
                                        $discountFormatted = number_format($totalDiscount, 2, ',', '.');
                                        $posSalesFormatted = number_format($totalRevenuePos, 2, ',', '.');

                                        // Defalcarea cardului „Taxe / Asigurari": se deschide la click pe
                                        // card. Randurile sunt exact comenzile din care SalesBreakdownService
                                        // aduna total_extras (asigurare bilet + supliment card cultural).
                                        $extrasRows = collect($breakdown['extras_by_order'] ?? [])->sortByDesc('created_at')->values();
                                        $hasExtras = $extrasRows->isNotEmpty();
                                        $extrasCardAttrs = $hasExtras
                                            ? " role='button' tabindex='0' @click='showExtras = !showExtras' @keydown.enter='showExtras = !showExtras' style='cursor:pointer' :style=\"showExtras ? { outline: '2px solid #c084fc' } : {}\""
                                            : '';
                                        $extrasHint = $hasExtras
                                            ? "<div class='text-[10px] text-gray-500 mt-1' x-text=\"showExtras ? '" . $t('ascunde detalii', 'hide details') . "' : '" . $t('click pentru detalii', 'click for details') . "'\"></div>"
                                            : '';
                                        $extrasPanel = '';
                                        if ($hasExtras) {
                                            $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
                                            $insTotal = $extrasRows->sum('insurance');
                                            $ccTotal = $extrasRows->sum('cultural_card');
                                            $insCount = $extrasRows->where('insurance', '>', 0)->count();
                                            $ccCount = $extrasRows->where('cultural_card', '>', 0)->count();
                                            $partialCount = $extrasRows->filter(fn ($r) => $r['order_tickets'] > $r['valid_tickets'])->count();
                                            $ordersWord = $t('comenzi', 'orders');
                                            $th = "style='padding:6px 8px;text-align:left;font-weight:600;color:#9ca3af;white-space:nowrap'";
                                            $thR = "style='padding:6px 8px;text-align:right;font-weight:600;color:#9ca3af;white-space:nowrap'";
                                            $td = "style='padding:6px 8px;border-top:1px solid #374151;white-space:nowrap'";
                                            $tdR = "style='padding:6px 8px;border-top:1px solid #374151;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums'";
                                            $partialTitle = e($t('Nu toate biletele comenzii sunt valide la acest eveniment; suma e numărată integral.', 'Not all tickets of this order are valid for this event; the full amount is counted.'));
                                            $rowsHtml = '';
                                            foreach ($extrasRows as $r) {
                                                $url = \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $r['order_id']]);
                                                $date = $r['created_at'] ? \Carbon\Carbon::parse($r['created_at'])->timezone('Europe/Bucharest')->format('d.m.Y H:i') : '—';
                                                $partial = $r['order_tickets'] > $r['valid_tickets'];
                                                $ticketsCell = $r['valid_tickets'] . ' / ' . $r['order_tickets'] . ($partial ? " <span style='color:#fbbf24' title='{$partialTitle}'>⚠</span>" : '');
                                                $rowsHtml .= '<tr>'
                                                    . "<td {$td}><a href='" . e($url) . "' target='_blank' style='color:#c084fc;text-decoration:underline'>" . e($r['order_number']) . '</a></td>'
                                                    . "<td {$td}>{$date}</td>"
                                                    . "<td {$td}>" . e((string) ($r['customer'] ?? '—')) . '</td>'
                                                    . "<td {$td}>" . e((string) ($r['source'] ?? '—')) . '</td>'
                                                    . "<td {$tdR}>" . ($r['insurance'] > 0 ? $fmt($r['insurance']) : '—') . '</td>'
                                                    . "<td {$tdR}>" . ($r['cultural_card'] > 0 ? $fmt($r['cultural_card']) : '—') . '</td>'
                                                    . "<td {$tdR}>" . $fmt($r['insurance'] + $r['cultural_card']) . '</td>'
                                                    . "<td {$tdR}>{$ticketsCell}</td>"
                                                    . '</tr>';
                                            }
                                            $partialNote = $partialCount > 0
                                                ? "<div style='margin-top:6px;color:#fbbf24'>⚠ " . $partialCount . ' ' . e($t('comenzi au și bilete anulate/rambursate sau pentru alt eveniment — suma lor e numărată integral, din comandă.', 'orders also hold cancelled/refunded tickets or tickets for another event — their amount is counted in full, from the order.')) . '</div>'
                                                : '';
                                            $extrasPanel = "
                                                <div x-show='showExtras' x-cloak style='grid-column:1 / -1' class='p-3 bg-gray-800 rounded-lg text-xs text-gray-300'>
                                                    <div class='text-sm font-semibold text-white'>" . e($t('De unde vin Taxe / Asigurări', 'Where Fees / Insurance come from')) . "</div>
                                                    <div style='display:flex;flex-wrap:wrap;gap:16px;margin-top:8px'>
                                                        <div>" . e($t('Asigurare bilet', 'Ticket insurance')) . ": <b class='text-purple-300'>" . $fmt($insTotal) . "</b> <span class='text-gray-500'>({$insCount} {$ordersWord})</span></div>
                                                        <div>" . e($t('Supliment card cultural', 'Cultural card surcharge')) . ": <b class='text-purple-300'>" . $fmt($ccTotal) . "</b> <span class='text-gray-500'>({$ccCount} {$ordersWord})</span></div>
                                                        <div>" . e($t('Total', 'Total')) . ": <b class='text-white'>{$extrasFormatted}</b></div>
                                                    </div>
                                                    <div class='text-gray-500' style='margin-top:6px'>" . e($t('Sumele vin din comenzile plătite care au bilete valide la acest eveniment (asigurarea și suplimentul sunt salvate pe comandă). Comenzile de test nu sunt incluse.', 'Amounts come from paid orders holding valid tickets for this event (insurance and surcharge are stored on the order). Test orders are excluded.')) . "</div>
                                                    {$partialNote}
                                                    <div style='max-height:24rem;overflow:auto;margin-top:10px'>
                                                        <table style='width:100%;border-collapse:collapse'>
                                                            <thead><tr>
                                                                <th {$th}>" . e($t('Comandă', 'Order')) . "</th>
                                                                <th {$th}>" . e($t('Data', 'Date')) . "</th>
                                                                <th {$th}>" . e($t('Client', 'Customer')) . "</th>
                                                                <th {$th}>" . e($t('Sursă', 'Source')) . "</th>
                                                                <th {$thR}>" . e($t('Asigurare', 'Insurance')) . "</th>
                                                                <th {$thR}>" . e($t('Card cultural', 'Cultural card')) . "</th>
                                                                <th {$thR}>" . e($t('Total', 'Total')) . "</th>
                                                                <th {$thR}>" . e($t('Bilete valide / comandă', 'Valid / order tickets')) . "</th>
                                                            </tr></thead>
                                                            <tbody>{$rowsHtml}</tbody>
                                                        </table>
                                                    </div>
                                                </div>";
                                        }

                                        // Defalcarea cardului „Discounturi": se deschide la click pe card.
                                        // allocated = partea din reducerea comenzii alocata biletelor valide
                                        // ale ACESTUI eveniment (aceeasi regula ca in SalesBreakdownService),
                                        // deci Σ allocated == cardul (± rotunjiri de bani).
                                        $discountRows = collect($breakdown['discount_by_order'] ?? [])->sortByDesc('created_at')->values();
                                        $hasDiscounts = $discountRows->isNotEmpty();
                                        $discountCardAttrs = $hasDiscounts
                                            ? " role='button' tabindex='0' @click='showDiscounts = !showDiscounts' @keydown.enter='showDiscounts = !showDiscounts' style='cursor:pointer' :style=\"showDiscounts ? { outline: '2px solid #fb923c' } : {}\""
                                            : '';
                                        $discountHint = $hasDiscounts
                                            ? "<div class='text-[10px] text-gray-500 mt-1' x-text=\"showDiscounts ? '" . $t('ascunde detalii', 'hide details') . "' : '" . $t('click pentru detalii', 'click for details') . "'\"></div>"
                                            : '';
                                        $discountPanel = '';
                                        if ($hasDiscounts) {
                                            $fmtD = fn ($v) => number_format((float) $v, 2, ',', '.');
                                            $typeLabel = function ($r) use ($t, $fmtD) {
                                                if (($r['promo_type'] ?? null) === 'percentage' && $r['promo_value'] !== null) {
                                                    return rtrim(rtrim(number_format($r['promo_value'], 2, ',', '.'), '0'), ',') . '%';
                                                }
                                                if ($r['promo_code'] && $r['promo_value'] !== null) {
                                                    return $fmtD($r['promo_value']) . ' RON';
                                                }
                                                if (($r['loyalty_discount'] ?? 0) > 0) {
                                                    return $t('puncte fidelitate', 'loyalty points');
                                                }
                                                return '—';
                                            };
                                            // Rezumat pe cod: de unde vine suma.
                                            $byCode = $discountRows->groupBy(fn ($r) => $r['promo_code'] ?: (($r['loyalty_discount'] ?? 0) > 0 ? '__loyalty' : '__none'))
                                                ->map(fn ($g, $code) => [
                                                    'label' => $code === '__loyalty' ? $t('Puncte fidelitate', 'Loyalty points') : ($code === '__none' ? $t('Fără cod', 'No code') : $code),
                                                    'type' => $typeLabel($g->first()),
                                                    'orders' => $g->count(),
                                                    'allocated' => $g->sum('allocated'),
                                                ])
                                                ->sortByDesc('allocated')
                                                ->values();
                                            $partialD = $discountRows->filter(fn ($r) => $r['allocated'] + 0.005 < $r['order_discount'])->count();
                                            $th = "style='padding:6px 8px;text-align:left;font-weight:600;color:#9ca3af;white-space:nowrap'";
                                            $thR = "style='padding:6px 8px;text-align:right;font-weight:600;color:#9ca3af;white-space:nowrap'";
                                            $td = "style='padding:6px 8px;border-top:1px solid #374151;white-space:nowrap'";
                                            $tdR = "style='padding:6px 8px;border-top:1px solid #374151;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums'";
                                            $codesHtml = '';
                                            foreach ($byCode as $c) {
                                                $codesHtml .= "<div><b class='text-white'>" . e($c['label']) . "</b> <span class='text-gray-500'>(" . e($c['type']) . ")</span>: <b class='text-orange-300'>" . $fmtD($c['allocated']) . "</b> <span class='text-gray-500'>· {$c['orders']} " . e($t('comenzi', 'orders')) . "</span></div>";
                                            }
                                            $partialTitleD = e($t('Reducerea comenzii e împărțită: doar partea biletelor valide la acest eveniment intră în card.', 'The order discount is split: only the share of this event\'s valid tickets counts in the card.'));
                                            $rowsHtmlD = '';
                                            foreach ($discountRows as $r) {
                                                $url = \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $r['order_id']]);
                                                $date = $r['created_at'] ? \Carbon\Carbon::parse($r['created_at'])->timezone('Europe/Bucharest')->format('d.m.Y H:i') : '—';
                                                $partial = $r['allocated'] + 0.005 < $r['order_discount'];
                                                $allocCell = $fmtD($r['allocated']) . ($partial ? " <span style='color:#fbbf24' title='{$partialTitleD}'>⚠</span>" : '');
                                                $rowsHtmlD .= '<tr>'
                                                    . "<td {$td}><a href='" . e($url) . "' target='_blank' style='color:#fb923c;text-decoration:underline'>" . e($r['order_number']) . '</a></td>'
                                                    . "<td {$td}>{$date}</td>"
                                                    . "<td {$td}>" . e((string) ($r['customer'] ?? '—')) . '</td>'
                                                    . "<td {$td}>" . e((string) ($r['promo_code'] ?? '—')) . '</td>'
                                                    . "<td {$td}>" . e($typeLabel($r)) . '</td>'
                                                    . "<td {$tdR}>" . $fmtD($r['order_discount']) . '</td>'
                                                    . "<td {$tdR}>{$allocCell}</td>"
                                                    . "<td {$tdR}>{$r['valid_tickets']} / {$r['order_tickets']}</td>"
                                                    . '</tr>';
                                            }
                                            $partialNoteD = $partialD > 0
                                                ? "<div style='margin-top:6px;color:#fbbf24'>⚠ " . $partialD . ' ' . e($t('comenzi au reducerea împărțită (bilete anulate/rambursate sau pentru alt eveniment) — în card intră doar partea biletelor valide de aici.', 'orders have their discount split (cancelled/refunded tickets or another event) — only the share of valid tickets here counts.')) . '</div>'
                                                : '';
                                            $discountPanel = "
                                                <div x-show='showDiscounts' x-cloak style='grid-column:1 / -1' class='p-3 bg-gray-800 rounded-lg text-xs text-gray-300'>
                                                    <div class='text-sm font-semibold text-white'>" . e($t('De unde vin Discounturile', 'Where Discounts come from')) . "</div>
                                                    <div style='display:flex;flex-direction:column;gap:4px;margin-top:8px'>{$codesHtml}
                                                        <div>" . e($t('Total', 'Total')) . ": <b class='text-white'>{$discountFormatted}</b></div>
                                                    </div>
                                                    <div class='text-gray-500' style='margin-top:6px'>" . e($t('Reducerea e salvată pe comandă. La cod procentual, partea evenimentului = procentul aplicat biletelor valide de aici; altfel reducerea se împarte egal pe biletele comenzii.', 'The discount is stored on the order. For a percentage code, this event\'s share = the rate applied to its valid tickets; otherwise the discount is split evenly across the order\'s tickets.')) . "</div>
                                                    {$partialNoteD}
                                                    <div style='max-height:24rem;overflow:auto;margin-top:10px'>
                                                        <table style='width:100%;border-collapse:collapse'>
                                                            <thead><tr>
                                                                <th {$th}>" . e($t('Comandă', 'Order')) . "</th>
                                                                <th {$th}>" . e($t('Data', 'Date')) . "</th>
                                                                <th {$th}>" . e($t('Client', 'Customer')) . "</th>
                                                                <th {$th}>" . e($t('Cod', 'Code')) . "</th>
                                                                <th {$th}>" . e($t('Tip', 'Type')) . "</th>
                                                                <th {$thR}>" . e($t('Reducere comandă', 'Order discount')) . "</th>
                                                                <th {$thR}>" . e($t('În card (eveniment)', 'In card (event)')) . "</th>
                                                                <th {$thR}>" . e($t('Bilete valide / comandă', 'Valid / order tickets')) . "</th>
                                                            </tr></thead>
                                                            <tbody>{$rowsHtmlD}</tbody>
                                                        </table>
                                                    </div>
                                                </div>";
                                        }

                                        return new HtmlString("
                                            <div class='grid grid-cols-3 gap-3' x-data='{ showExtras: false, showDiscounts: false }'>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-white'>" . number_format($ticketsSold) . "</div>
                                                    <div class='text-xs text-gray-400'>{$ticketsLabel}</div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-red-400'>" . number_format($ticketCountCancelled) . "</div>
                                                    <div class='text-xs text-gray-400'>{$cancelledLabel}</div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-amber-400'>" . number_format($ticketCountRefunded) . "</div>
                                                    <div class='text-xs text-gray-400'>{$refundedLabel}</div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-emerald-400'>{$revenueFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$revenueLabel}</div>
                                                    {$keptFromRefundsHint}
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'{$extrasCardAttrs}>
                                                    <div class='text-2xl font-bold text-purple-400'>{$extrasFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$extrasLabel}</div>
                                                    {$extrasHint}
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'{$discountCardAttrs}>
                                                    <div class='text-2xl font-bold text-orange-400'>{$discountFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$discountLabel}</div>
                                                    {$discountHint}
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-emerald-300'>{$netFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$netLabel}</div>
                                                    <div class='flex justify-between gap-2 pt-3 mt-3 text-[10px] text-gray-400 border-t border-gray-700'>
                                                        <span class='flex flex-col items-start'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$onlineLabel}</span>
                                                            <span class='font-semibold text-emerald-300 text-xs'>{$netOnlineFormatted}</span>
                                                        </span>
                                                        <span class='flex flex-col items-end'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$posLabel}</span>
                                                            <span class='font-semibold text-indigo-300 text-xs'>{$netPosFormatted}</span>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-sky-400'>{$commissionFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$commissionLabel}</div>
                                                    <div class='flex justify-between gap-2 pt-3 mt-3 text-[10px] text-gray-400 border-t border-gray-700'>
                                                        <span class='flex flex-col items-start'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$onlineLabel}</span>
                                                            <span class='font-semibold text-sky-300 text-xs'>{$commissionOnlineFormatted}</span>
                                                        </span>
                                                        <span class='flex flex-col items-end'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$posLabel}</span>
                                                            <span class='font-semibold text-indigo-300 text-xs'>{$commissionPosFormatted}</span>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-indigo-300'>{$posSalesFormatted}</div>
                                                    <div class='text-xs text-gray-400'>{$posSalesLabel}</div>
                                                    <div class='flex justify-between gap-2 pt-3 mt-3 text-[10px] text-gray-400 border-t border-gray-700'>
                                                        <span class='flex flex-col items-start'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$netSubLabel}</span>
                                                            <span class='font-semibold text-emerald-300 text-xs'>{$netPosFormatted}</span>
                                                        </span>
                                                        <span class='flex flex-col items-end'>
                                                            <span class='uppercase tracking-wider text-gray-500'>{$commissionSubLabel}</span>
                                                            <span class='font-semibold text-sky-300 text-xs'>{$commissionPosFormatted}</span>
                                                        </span>
                                                    </div>
                                                </div>
                                                {$extrasPanel}
                                                {$discountPanel}
                                            </div>
                                            <div class='mt-3'>
                                                <div class='flex justify-between mb-1 text-xs text-gray-400'>
                                                    <span>{$capacityLabel}</span>
                                                    <span>" . number_format($ticketsSold) . " / " . number_format($totalCapacity) . " ({$percentSold}%)</span>
                                                </div>
                                                <div class='h-2 overflow-hidden bg-gray-700 rounded-full'>
                                                    <div class='h-full transition-all rounded-full' style='width: {$percentSold}%; background: linear-gradient(to right, #10b981, #34d399);'></div>
                                                </div>
                                            </div>
                                            <div class='flex justify-between mt-3 text-xs'>
                                                <span class='text-gray-400'>{$conversionLabel}</span>
                                                <span class='font-semibold text-primary-400'>{$conversion}%</span>
                                            </div>
                                            <div class='flex justify-between mt-1 text-xs'>
                                                <span class='text-gray-400'>{$viewsLabel}</span>
                                                <span class='text-white'>" . number_format($views) . "</span>
                                            </div>
                                            <div class='grid grid-cols-3 gap-2 pt-3 mt-4 border-t border-gray-700'>
                                                <a href='{$ticketsUrl}' class='{$btnClass} text-gray-200 bg-gray-700 hover:bg-gray-600'>
                                                    <svg class='w-3.5 h-3.5' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z'/></svg>
                                                    {$ticketsBtnLabel}
                                                </a>
                                                <a href='{$ordersUrl}' class='{$btnClass} text-gray-200 bg-gray-700 hover:bg-gray-600'>
                                                    <svg class='w-3.5 h-3.5' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'/></svg>
                                                    {$ordersBtnLabel}
                                                </a>
                                                <a href='{$analyticsUrl}' class='{$btnClass} text-white bg-emerald-600 hover:bg-emerald-800'>
                                                    <svg class='w-3.5 h-3.5' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'/></svg>
                                                    {$analyticsLabel}
                                                </a>
                                            </div>
                                        ");
                                    }),

                                Forms\Components\Placeholder::make('ticket_type_breakdown')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || !$record->exists) return '';

                                        $eventId = $record->id;
                                        $totals = ['online' => 0, 'app' => 0, 'invitations' => 0];

                                        // Pull per-type Net from the same breakdown used by the top metric so
                                        // the table rows sum to the headline Net (discounts allocated, commission
                                        // inheritance resolved, invitations excluded from Net).
                                        $breakdown = self::getSalesBreakdown($record);
                                        $perType = $breakdown['per_type']; // keyed by tt_id

                                        // Commission defaults — same chain SalesBreakdownService uses, so the
                                        // displayed mode/rate matches what's actually applied to each ticket.
                                        $defaultCommissionRate = (float) (
                                            $record->commission_rate
                                            ?? $record->marketplaceOrganizer?->commission_rate
                                            ?? $record->tenant?->commission_rate
                                            ?? $record->marketplaceClient?->commission_rate
                                            ?? 5
                                        );
                                        $defaultCommissionMode = $record->commission_mode
                                            ?? $record->marketplaceOrganizer?->default_commission_mode
                                            ?? $record->marketplaceClient?->commission_mode
                                            ?? 'included';

                                        $formatCommission = function ($tt) use ($t, $defaultCommissionRate, $defaultCommissionMode) {
                                            $eff = $tt->getEffectiveCommission($defaultCommissionRate, $defaultCommissionMode);
                                            $isOnTop = in_array($eff['mode'] ?? null, ['on_top', 'added_on_top'], true);
                                            $modeLabel = $isOnTop ? $t('peste preț', 'on top') : $t('inclus', 'included');
                                            if (($eff['type'] ?? null) === 'fixed') {
                                                $value = (float) ($eff['fixed'] ?? 0);
                                                if ($value <= 0) return null;
                                                $valueFmt = rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
                                                return $valueFmt . ' RON ' . $modeLabel;
                                            }
                                            $rate = (float) ($eff['rate'] ?? 0);
                                            if ($rate <= 0) return null;
                                            $rateFmt = rtrim(rtrim(number_format($rate, 2, ',', '.'), '0'), ',');
                                            return $rateFmt . '% ' . $modeLabel;
                                        };

                                        // Test POS are cardul lui separat, nu apare in tabel
                                        $rows = $record->ticketTypes->reject(fn ($tt) => $tt->isTestPos())->map(function ($tt) use (&$totals, $perType, $formatCommission) {
                                            // Valid/cancelled counts include all non-external-import tickets
                                            // (including invitations without an order) — displayed for inventory.
                                            $base = \App\Models\Ticket::where('ticket_type_id', $tt->id)
                                                ->where(function ($q) {
                                                    $q->whereDoesntHave('order')
                                                      ->orWhereHas('order', fn ($qq) => $qq->whereNotIn('source', array_merge(['external_import'], \App\Support\TestPos::ORDER_SOURCES)));
                                                });
                                            $valid = (clone $base)->whereIn('status', ['valid', 'used'])->count();
                                            $cancelled = (clone $base)->where('status', 'cancelled')->count();
                                            $stock = $tt->quota_total ?? $tt->capacity ?? 0;

                                            // Net comes from the authoritative breakdown (paid orders only).
                                            $netTotal = $perType[$tt->id]['net'] ?? 0.0;

                                            $isInvitation = ($tt->name === 'Invitatie') || ($tt->meta['is_invitation'] ?? false);
                                            if ($isInvitation) {
                                                $totals['invitations'] += $valid;
                                            } elseif ($tt->is_entry_ticket) {
                                                $totals['app'] += $valid;
                                            } else {
                                                $totals['online'] += $valid;
                                            }

                                            return [
                                                'name' => $tt->name,
                                                // Pretul biletului (catalog, fara comision peste pret).
                                                'price' => $isInvitation ? null : (float) $tt->display_price,
                                                'commission' => $isInvitation ? null : $formatCommission($tt),
                                                'valid' => $valid,
                                                'cancelled' => $cancelled,
                                                'stock' => $stock,
                                                'net' => $netTotal,
                                            ];
                                        });

                                        $nameLabel = $t('Tip bilet', 'Ticket type');
                                        $validLabel = $t('Valide', 'Valid');
                                        $cancelledLabel = $t('Anulate', 'Cancelled');
                                        $stockLabel = $t('Stoc', 'Stock');
                                        $netLabel = $t('Net', 'Net');

                                        $rowsHtml = '';
                                        foreach ($rows as $r) {
                                            $name = e($r['name'] ?? '—');
                                            $commission = $r['commission'] ?? null;
                                            $parts = [];
                                            if ($r['price'] !== null) {
                                                $parts[] = rtrim(rtrim(number_format($r['price'], 2, ',', '.'), '0'), ',') . ' RON';
                                            }
                                            if ($commission) {
                                                $parts[] = $commission;
                                            }
                                            $commissionHtml = $parts
                                                ? " <span class='text-gray-400 font-normal'>(" . e(implode(' · ', $parts)) . ")</span>"
                                                : '';
                                            $netFmt = number_format($r['net'] ?? 0, 2, ',', '.');
                                            $rowsHtml .= "
                                                <tr class='border-t border-gray-700'>
                                                    <td class='py-2 pr-2 text-gray-200'>{$name}{$commissionHtml}</td>
                                                    <td class='py-2 px-2 text-right text-emerald-400 font-semibold'>{$r['valid']}</td>
                                                    <td class='py-2 px-2 text-right text-red-400 font-semibold'>{$r['cancelled']}</td>
                                                    <td class='py-2 px-2 text-right text-gray-300'>{$r['stock']}</td>
                                                    <td class='py-2 pl-2 text-right text-emerald-300 font-semibold'>{$netFmt}</td>
                                                </tr>";
                                        }

                                        $exportUrl = url('/marketplace/tickets-export-csv?event_id=' . $eventId);
                                        $exportLabel = $t('Export date', 'Export data');
                                        $printInvitationsUrl = url('/marketplace/events/' . $eventId . '/print-invitations');
                                        $printInvitationsLabel = $t('Printează invitații', 'Print invitations');

                                        // Count invitations issued for this event (via batches).
                                        // Batches store the event id in `event_ref` (marketplace
                                        // admin flow, string/int) OR `marketplace_event_id`
                                        // (organizer/tenant flow). Match either.
                                        $invitationCount = (int) \App\Models\Invite::query()
                                            ->whereHas('batch', function ($q) use ($eventId) {
                                                $q->where('event_ref', (string) $eventId)
                                                    ->orWhere('event_ref', $eventId)
                                                    ->orWhere('marketplace_event_id', $eventId);
                                            })
                                            ->whereNotIn('status', ['void'])
                                            ->count();

                                        $onlineLabel = $t('Online', 'Online');
                                        $appLabel = $t('Aplicație', 'App');
                                        $invitationsLabel = $t('Invitații', 'Invitations');

                                        return new HtmlString("
                                            <div class='pt-3 mt-3 border-t border-gray-700'>
                                                <table class='w-full text-xs'>
                                                    <thead>
                                                        <tr class='text-gray-400 uppercase tracking-wide'>
                                                            <th class='py-1 pr-2 text-left'>{$nameLabel}</th>
                                                            <th class='py-1 px-2 text-right'>{$validLabel}</th>
                                                            <th class='py-1 px-2 text-right'>{$cancelledLabel}</th>
                                                            <th class='py-1 px-2 text-right'>{$stockLabel}</th>
                                                            <th class='py-1 pl-2 text-right'>{$netLabel}</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>{$rowsHtml}</tbody>
                                                </table>
                                                <div class='grid grid-cols-3 gap-2 mt-3'>
                                                    <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                        <div class='text-lg font-bold text-emerald-400'>" . number_format($totals['online']) . "</div>
                                                        <div class='text-[10px] text-gray-400 leading-tight'>{$onlineLabel}</div>
                                                    </div>
                                                    <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                        <div class='text-lg font-bold text-sky-400'>" . number_format($totals['app']) . "</div>
                                                        <div class='text-[10px] text-gray-400 leading-tight'>{$appLabel}</div>
                                                    </div>
                                                    <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                        <div class='text-lg font-bold text-purple-400'>" . number_format($totals['invitations']) . "</div>
                                                        <div class='text-[10px] text-gray-400 leading-tight'>{$invitationsLabel}</div>
                                                    </div>
                                                </div>
                                                <div class='grid grid-cols-2 gap-2 mt-3'>
                                                    <a href='{$exportUrl}' class='inline-flex items-center justify-center gap-1.5 px-3 py-2 text-sm font-semibold text-white transition-colors rounded-lg bg-indigo-600 hover:bg-indigo-700 no-underline'>
                                                        <svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3'/></svg>
                                                        {$exportLabel}
                                                    </a>
                                                    <a href='{$printInvitationsUrl}' target='_blank' class='inline-flex items-center justify-center gap-1.5 px-3 py-2 text-sm font-semibold text-white transition-colors rounded-lg bg-purple-600 hover:bg-purple-700 no-underline'>
                                                        <svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z'/></svg>
                                                        {$printInvitationsLabel} ({$invitationCount})
                                                    </a>
                                                </div>
                                            </div>
                                        ");
                                    }),
                            ]),
                                    ]), // End Tab 2: Vanzari

                                // ========== TAB: DECONTURI (leisure venues only) ==========
                                SC\Tabs\Tab::make($t('Deconturi', 'Settlements'))
                                    ->key('deconturi')
                                    ->icon('heroicon-o-banknotes')
                                    ->visible(fn (?Event $record) => (bool) $record?->isLeisureVenue())
                                    ->lazy()
                                    ->schema([
                                        Forms\Components\Placeholder::make('deconturi_list')
                                            ->hiddenLabel()
                                            ->content(fn (?Event $record, $livewire) => new HtmlString(
                                                $record
                                                    ? view('filament.marketplace.events.leisure-deconturi', [
                                                        'periods' => $livewire->getLeisureSettlementPeriods(),
                                                        'payoutUrl' => \App\Filament\Marketplace\Resources\PayoutResource::getUrl('index'),
                                                        'eventId' => $record->id,
                                                        'orgId' => $record->marketplace_organizer_id,
                                                    ])->render()
                                                    : '<div class="p-6 text-center text-gray-500">' . $t('Salvați evenimentul întâi.', 'Save the event first.') . '</div>'
                                            ))
                                            ->columnSpanFull(),
                                    ]),


                                // ========== TAB 3: CONȚINUT ==========
                                SC\Tabs\Tab::make($t('Conținut', 'Content'))
                                    ->key('continut')
                                    ->icon('heroicon-o-pencil-square')
                                    ->lazy()
                                    ->schema([
                        // CONTENT - Single Language
                        SC\Section::make($t('Conținut', 'Content'))
                            ->schema([
                                Forms\Components\Textarea::make("short_description.{$marketplaceLanguage}")
                                    ->label($t('Descriere scurtă', 'Short description'))
                                    ->rows(3)
                                    ->maxLength(1000)
                                    ->live(onBlur: true)
                                    ->helperText(function ($state) use ($t) {
                                        $wordCount = $state ? str_word_count(strip_tags($state)) : 0;
                                        $remaining = 120 - $wordCount;
                                        $color = $remaining < 0 ? 'text-danger-500' : ($remaining < 20 ? 'text-warning-500' : 'text-gray-500');
                                        return new \Illuminate\Support\HtmlString(
                                            "<span class='{$color}'>{$wordCount}/120 " . $t('cuvinte', 'words') . "</span>" .
                                            ($remaining < 0 ? " <span class='font-semibold text-danger-500'>(" . $t('depășit cu', 'exceeded by') . " " . abs($remaining) . " " . $t('cuvinte', 'words') . ")</span>" : '')
                                        );
                                    })
                                    ->rules([
                                        function () use ($t) {
                                            return function (string $attribute, $value, \Closure $fail) use ($t) {
                                                $wordCount = str_word_count(strip_tags($value ?? ''));
                                                if ($wordCount > 120) {
                                                    $fail($t("Descrierea scurtă nu poate depăși 120 de cuvinte. Ai {$wordCount} cuvinte.", "Short description cannot exceed 120 words. You have {$wordCount} words."));
                                                }
                                            };
                                        },
                                    ])
                                    ->columnSpanFull(),
                                Forms\Components\RichEditor::make("description.{$marketplaceLanguage}")
                                    ->label($t('Descriere', 'Description'))
                                    ->columnSpanFull()
                                    ->fileAttachmentsDisk('public')
                                    ->fileAttachmentsDirectory('event-descriptions')
                                    ->fileAttachmentsVisibility('public'),
                                Forms\Components\RichEditor::make("ticket_terms.{$marketplaceLanguage}")
                                    ->label($t('Termeni bilete', 'Ticket terms'))
                                    ->columnSpanFull()
                                    ->default($marketplace?->ticket_terms ?? null),
                                Forms\Components\RichEditor::make("thank_you_message.{$marketplaceLanguage}")
                                    ->label($t('Mesaj post-achiziție (thank-you)', 'Post-purchase message'))
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t(
                                        'Afișat clientului pe pagina de confirmare a comenzii, imediat după plată. Poate conține text formatat, linkuri, imagini și embed video YouTube/Vimeo. Se sanitizează automat pentru XSS.',
                                        'Shown to the customer on the order confirmation page right after payment. Supports formatted text, links, images and YouTube/Vimeo video embeds. Automatically sanitized against XSS.'
                                    ))
                                    ->columnSpanFull()
                                    ->fileAttachmentsDisk('public')
                                    ->fileAttachmentsDirectory('event-thank-you')
                                    ->fileAttachmentsVisibility('public'),
                                Forms\Components\TextInput::make('video_url')
                                    ->label($t('Videoclip YouTube', 'YouTube video'))
                                    ->url()
                                    ->maxLength(500)
                                    ->placeholder('https://www.youtube.com/watch?v=...')
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t(
                                        'Lipește orice link YouTube (watch, share sau embed). Va fi afișat ca videoclip pe pagina publică a evenimentului.',
                                        'Paste any YouTube link (watch, share or embed). It will be shown as an embedded video on the public event page.'
                                    ))
                                    ->columnSpanFull(),
                            ])->columns(1),

                        // MEDIA - only visible when at least one image is uploaded (use header action to upload)
                        SC\Section::make(__('Media'))
                            ->visible(fn (?Event $record) => $record && (!empty($record->poster_url) || !empty($record->hero_image_url)))
                            ->schema([
                                Forms\Components\Placeholder::make('poster_preview')
                                    ->label($t('Poster (vertical)', 'Poster (vertical)'))
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || empty($record->poster_url)) {
                                            return $t('Nicio imagine', 'No image');
                                        }
                                        $url = \Illuminate\Support\Facades\Storage::disk('public')->url($record->poster_url);
                                        $storedName = e(basename($record->poster_url));
                                        $originalName = e($record->poster_original_filename ?? '');
                                        $originalRow = $originalName !== ''
                                            ? "<div class='flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400'><span class='font-medium'>" . e($t('Original:', 'Original:')) . "</span><span class='break-all'>{$originalName}</span></div>"
                                            : '';
                                        return new \Illuminate\Support\HtmlString(
                                            "<div class='space-y-2'>"
                                            . "<img src='{$url}' alt='Poster' class='rounded-lg shadow max-h-48' style='object-fit: contain;' />"
                                            . "<div class='flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400'><span class='font-medium'>" . e($t('Stocat:', 'Stored:')) . "</span><span class='break-all font-mono'>{$storedName}</span></div>"
                                            . $originalRow
                                            . "</div>"
                                        );
                                    }),
                                Forms\Components\Placeholder::make('hero_preview')
                                    ->label($t('Imagine hero (orizontală)', 'Hero image (horizontal)'))
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || empty($record->hero_image_url)) {
                                            return $t('Nicio imagine', 'No image');
                                        }
                                        $url = \Illuminate\Support\Facades\Storage::disk('public')->url($record->hero_image_url);
                                        $storedName = e(basename($record->hero_image_url));
                                        $originalName = e($record->hero_image_original_filename ?? '');
                                        $originalRow = $originalName !== ''
                                            ? "<div class='flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400'><span class='font-medium'>" . e($t('Original:', 'Original:')) . "</span><span class='break-all'>{$originalName}</span></div>"
                                            : '';
                                        return new \Illuminate\Support\HtmlString(
                                            "<div class='space-y-2'>"
                                            . "<img src='{$url}' alt='Hero' class='rounded-lg shadow max-h-48' style='object-fit: contain;' />"
                                            . "<div class='flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400'><span class='font-medium'>" . e($t('Stocat:', 'Stored:')) . "</span><span class='break-all font-mono'>{$storedName}</span></div>"
                                            . $originalRow
                                            . "</div>"
                                        );
                                    }),
                            ])->columns(2),

                        // TAXONOMIES
                        SC\Section::make($t('Taxonomii și Relații', 'Taxonomies & Relations'))
                            ->schema([
                                Forms\Components\Select::make('marketplace_event_category_id')
                                    ->label($t('Categorie eveniment', 'Event Category'))
                                    ->options(function () use ($marketplace, $marketplaceLanguage) {
                                        return MarketplaceEventCategory::query()
                                            ->where('marketplace_client_id', $marketplace?->id)
                                            ->where('is_visible', true)
                                            ->with('parent')
                                            ->orderBy('sort_order')
                                            ->get()
                                            ->mapWithKeys(fn ($cat) => [
                                                $cat->id => ($cat->icon_emoji ? $cat->icon_emoji . ' ' : '')
                                                    . ($cat->parent ? ($cat->parent->name[$marketplaceLanguage] ?? $cat->parent->name['ro'] ?? '') . ' > ' : '')
                                                    . ($cat->name[$marketplaceLanguage] ?? $cat->name['ro'] ?? 'Unnamed')
                                            ]);
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->placeholder($t('Selectează o categorie', 'Select a category'))
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Categorie personalizată de eveniment marketplace', 'Custom marketplace event category'))
                                    ->live(onBlur: true)
                                    ->partiallyRenderAfterStateUpdated()
                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                        // Auto-fill eventTypes from the category's linked event types
                                        if ($state) {
                                            $category = MarketplaceEventCategory::find($state);
                                            if ($category && !empty($category->event_type_ids)) {
                                                $set('eventTypes', $category->event_type_ids);
                                            }
                                            // "Tip manifestare" from category + its types (only while empty)
                                            if ($category && !$get('manifestation_type')) {
                                                $guess = \App\Models\Event::manifestationTypeFromLabels([
                                                    $category->name,
                                                    $category->slug,
                                                    \App\Models\EventType::whereIn('id', (array) ($category->event_type_ids ?? []))->get()->map(fn ($t) => $t->name)->all(),
                                                ]);
                                                if ($guess) {
                                                    $set('manifestation_type', $guess);
                                                }
                                            }
                                        }
                                    })
                                    ->nullable(),

                                Forms\Components\Select::make('manifestation_type')
                                    ->label($t('Tip manifestare', 'Manifestation Type'))
                                    ->options([
                                        'muzicala' => $t('Muzicală', 'Musical'),
                                        'artistica' => $t('Artistică', 'Artistic'),
                                        'teatrala' => $t('Teatrală', 'Theatrical'),
                                        'standup' => $t('Stand-up', 'Stand-up'),
                                        'sportiva' => $t('Sportivă', 'Sports'),
                                        'altele' => $t('Altele', 'Other'),
                                    ])
                                    ->placeholder($t('Selectează tipul', 'Select type'))
                                    ->live()
                                    ->nullable(),

                                Forms\Components\Select::make('eventTypes')
                                    ->label($t('Tipuri eveniment', 'Event types'))
                                    ->relationship(
                                        name: 'eventTypes',
                                        modifyQueryUsing: fn (Builder $query) => $query->whereNotNull('parent_id')
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->getTranslation('name', app()->getLocale()))
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->maxItems(2)
                                    ->live(onBlur: true)
                                    ->partiallyRenderAfterStateUpdated()
                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                        $typeIds = (array) ($get('eventTypes') ?? []);
                                        // "Tip manifestare" from the chosen types (only while empty)
                                        if ($typeIds && !$get('manifestation_type')) {
                                            $guess = \App\Models\Event::manifestationTypeFromLabels(
                                                \App\Models\EventType::whereIn('id', $typeIds)->get()->map(fn ($t) => $t->name)->all()
                                            );
                                            if ($guess) {
                                                $set('manifestation_type', $guess);
                                            }
                                        }
                                        if (!$typeIds) {
                                            $set('eventGenres', []);
                                            return;
                                        }
                                        $allowed = EventGenre::query()
                                            ->whereExists(function ($sub) use ($typeIds) {
                                                $sub->selectRaw('1')
                                                    ->from('event_type_event_genre as eteg')
                                                    ->whereColumn('eteg.event_genre_id', 'event_genres.id')
                                                    ->whereIn('eteg.event_type_id', $typeIds);
                                            })
                                            ->pluck('id')
                                            ->all();
                                        $current = (array) ($get('eventGenres') ?? []);
                                        $filtered = array_values(array_intersect($current, $allowed));
                                        if (count($filtered) !== count($current)) {
                                            $set('eventGenres', $filtered);
                                        }
                                    }),

                                Forms\Components\Select::make('eventGenres')
                                    ->label($t('Genuri eveniment', 'Event genres'))
                                    ->relationship(
                                        name: 'eventGenres',
                                        modifyQueryUsing: function (Builder $query, SGet $get) {
                                            $typeIds = (array) ($get('eventTypes') ?? []);
                                            if (!$typeIds) {
                                                $query->whereRaw('1=0');
                                                return;
                                            }
                                            $query->whereExists(function ($sub) use ($typeIds) {
                                                $sub->selectRaw('1')
                                                    ->from('event_type_event_genre as eteg')
                                                    ->whereColumn('eteg.event_genre_id', 'event_genres.id')
                                                    ->whereIn('eteg.event_type_id', $typeIds);
                                            });
                                        }
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->getTranslation('name', app()->getLocale()))
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->disabled(fn (SGet $get) => empty($get('eventTypes')))
                                    ->maxItems(5),

                                Forms\Components\Select::make('artists')
                                    ->label($t('Artiști', 'Artists'))
                                    ->relationship('artists', 'name')
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->live(onBlur: true)
                                    ->partiallyRenderAfterStateUpdated()
                                    ->suffixAction(
                                        Action::make('create_artist')
                                            ->icon('heroicon-o-plus-circle')
                                            ->tooltip($t('Adaugă artist nou', 'Add new artist'))
                                            ->url(fn () => ArtistResource::getUrl('create'))
                                            ->openUrlInNewTab()
                                    ),

                                Forms\Components\Select::make('tags')
                                    ->label($t('Tag-uri eveniment', 'Event tags'))
                                    ->relationship('tags', 'name')
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('name')
                                            ->label($t('Nume tag', 'Tag name'))
                                            ->required()
                                            ->maxLength(100)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, SSet $set) {
                                                if ($state) {
                                                    $set('slug', Str::slug($state));
                                                }
                                            }),
                                        Forms\Components\TextInput::make('slug')
                                            ->label(__('Slug'))
                                            ->maxLength(100)
                                            ->rule('alpha_dash'),
                                    ])
                                    ->createOptionUsing(function (array $data) use ($marketplace): int {
                                        $tag = EventTag::create([
                                            'marketplace_client_id' => $marketplace?->id,
                                            'name' => $data['name'],
                                            'slug' => $data['slug'] ?: Str::slug($data['name']),
                                        ]);
                                        return $tag->id;
                                    }),

                                // Artist ordering and headliner settings (visible when >2 artists)
                                SC\Section::make($t('Setări afișare artiști', 'Artist Display Settings'))
                                    ->description($t('Configurează ordinea afișării și statusul de headliner pentru artiști', 'Configure display order and headliner status for artists'))
                                    ->visible(fn (SGet $get) => count($get('artists') ?? []) > 2)
                                    ->collapsed()
                                    ->schema([
                                        Forms\Components\Repeater::make('artist_settings')
                                            ->label($t('Ordine și status artiști', 'Artist Order & Status'))
                                            ->hiddenLabel()
                                            ->default([])
                                            ->reorderable()
                                            ->reorderableWithButtons()
                                            ->columns(12)
                                            ->addable(false)
                                            ->deletable(false)
                                            ->schema([
                                                Forms\Components\Select::make('artist_id')
                                                    ->label($t('Artist', 'Artist'))
                                                    ->options(function () use ($marketplace) {
                                                        return \App\Models\Artist::query()
                                                            ->orderBy('name')
                                                            ->pluck('name', 'id');
                                                    })
                                                    ->disabled()
                                                    ->columnSpan(5),
                                                Forms\Components\Toggle::make('is_headliner')
                                                    ->label($t('Headliner', 'Headliner'))
                                                    ->inline(false)
                                                    ->columnSpan(3),
                                                Forms\Components\Toggle::make('is_co_headliner')
                                                    ->label($t('Co-Headliner', 'Co-Headliner'))
                                                    ->inline(false)
                                                    ->columnSpan(3),
                                                Forms\Components\Hidden::make('sort_order'),
                                            ])
                                            ->afterStateHydrated(function (SSet $set, SGet $get, ?Event $record) {
                                                if (!$record) return;

                                                $artists = $record->artists()->orderByPivot('sort_order')->get();
                                                $settings = $artists->map(function ($artist, $index) {
                                                    return [
                                                        'artist_id' => $artist->id,
                                                        'is_headliner' => (bool) $artist->pivot->is_headliner,
                                                        'is_co_headliner' => (bool) $artist->pivot->is_co_headliner,
                                                        'sort_order' => $index,
                                                    ];
                                                })->toArray();

                                                $set('artist_settings', $settings);
                                            })
                                            // No ->dehydrated(false) here on purpose: the Repeater's reordered
                                            // state is read in EditEvent::afterSave() via $this->data['artist_settings']
                                            // and persisted to event_artist pivot. dehydrated(false) silently
                                            // strips the field from $this->data, dropping every reorder.
                                            // Event model doesn't have artist_settings in $fillable, so the
                                            // attribute is harmlessly ignored when Filament fills the model.
                                            ->columnSpanFull(),

                                        Forms\Components\Placeholder::make('artist_settings_help')
                                            ->content('Drag and drop to reorder artists. The order here determines how they appear on the event page. Headliners will be displayed prominently.')
                                            ->columnSpanFull(),
                                    ])->columnSpanFull(),

                                // Dynamic tax display based on selected event types
                                Forms\Components\Placeholder::make('applicable_taxes')
                                    ->label(__('Taxe aplicabile'))
                                    ->columnSpanFull()
                                    ->visible(fn (SGet $get) => !empty($get('eventTypes')) || !empty($get('manifestation_type')))
                                    ->content(function (SGet $get) use ($marketplace) {
                                        $eventTypeIds = (array) ($get('eventTypes') ?? []);
                                        $manifestation = (string) ($get('manifestation_type') ?? '');
                                        if (empty($eventTypeIds) && $manifestation === '') {
                                            return '';
                                        }

                                        // Ticket VAT is the organizer's, not the marketplace's own VAT.
                                        $eventOrganizer = $get('marketplace_organizer_id')
                                            ? \App\Models\MarketplaceOrganizer::find($get('marketplace_organizer_id'))
                                            : null;
                                        $isVatPayer = $eventOrganizer
                                            ? (bool) ($eventOrganizer->getIssuerData('primary')['vat_payer'] ?? false)
                                            : (bool) ($marketplace?->vat_payer ?? false);
                                        $taxDisplayMode = $marketplace?->tax_display_mode ?? 'included';

                                        // Get applicable taxes using the new forEventTypes scope
                                        $taxBase = GeneralTax::query()
                                            ->whereNull('tenant_id') // Global taxes only (not tenant-specific)
                                            ->active()
                                            ->validOn(\Carbon\Carbon::today());

                                        // Aceeași regulă ca declarația de impozit: cu „Tip manifestare”
                                        // setat și taxe etichetate, taxele etichetate se aleg după tipul
                                        // de manifestare, iar cele neetichetate doar dacă sunt globale.
                                        $byManifestation = $manifestation !== ''
                                            && (clone $taxBase)->whereNotNull('manifestation_types')->get(['id', 'manifestation_types'])
                                                ->contains(fn ($t) => !empty($t->manifestation_types));

                                        if ($byManifestation) {
                                            $allTaxes = (clone $taxBase)->with('eventTypes:id')->orderByDesc('priority')->get()
                                                ->filter(fn ($t) => !empty($t->manifestation_types)
                                                    ? in_array($manifestation, (array) $t->manifestation_types, true)
                                                    : $t->eventTypes->isEmpty())
                                                ->unique('id')
                                                ->values();
                                        } else {
                                            $allTaxes = $taxBase
                                                ->forEventTypes($eventTypeIds)
                                                ->orderByDesc('priority')
                                                ->get()
                                                ->unique('id');
                                        }

                                        if ($allTaxes->isEmpty()) {
                                            return new HtmlString('<div class="text-sm italic text-gray-500">Nu există taxe configurate pentru tipul de eveniment selectat.</div>');
                                        }

                                        $html = '<div class="space-y-2">';

                                        // VAT payer status and tax display mode
                                        $vatBadge = $isVatPayer
                                            ? '<span class="inline-flex items-center px-2 py-1 text-xs font-medium text-green-800 bg-green-100 rounded-full dark:bg-green-900 dark:text-green-200">Plătitor TVA</span>'
                                            : '<span class="inline-flex items-center px-2 py-1 text-xs font-medium text-gray-600 bg-gray-100 rounded-full dark:bg-gray-700 dark:text-gray-300">Neplătitor TVA</span>';

                                        $modeBadge = $taxDisplayMode === 'added'
                                            ? '<span class="inline-flex items-center px-2 py-1 ml-2 text-xs font-medium rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200">Taxe adăugate la preț</span>'
                                            : '<span class="inline-flex items-center px-2 py-1 ml-2 text-xs font-medium text-blue-800 bg-blue-100 rounded-full dark:bg-blue-900 dark:text-blue-200">Taxe incluse în preț</span>';

                                        $html .= '<div class="flex flex-wrap items-center gap-2 mb-3">' . $vatBadge . $modeBadge . '</div>';

                                        $html .= '<div class="grid grid-cols-1 gap-2 md:grid-cols-2">';

                                        // Check if venue has historical monument tax enabled
                                        $venueId = $get('venue_id');
                                        $venueHasMonumentTax = $venueId
                                            ? Venue::where('id', $venueId)->value('has_historical_monument_tax')
                                            : false;

                                        foreach ($allTaxes as $tax) {
                                            $isVatTax = str_contains(strtolower($tax->name ?? ''), 'tva') ||
                                                        str_contains(strtolower($tax->name ?? ''), 'vat');

                                            // Skip VAT if tenant is not a VAT payer
                                            if ($isVatTax && !$isVatPayer) {
                                                continue;
                                            }

                                            // Skip monument tax if venue doesn't have it enabled
                                            $isMonumentTax = str_contains(strtolower($tax->name ?? ''), 'monument');
                                            if ($isMonumentTax && !$venueHasMonumentTax) {
                                                continue;
                                            }

                                            $rateDisplay = $tax->value_type === 'percent'
                                                ? number_format($tax->value, 2) . '%'
                                                : number_format($tax->value, 2) . ' ' . ($tax->currency ?? 'RON');

                                            $includedBadge = $tax->is_added_to_price
                                                ? '<span class="text-xs text-amber-600 dark:text-amber-400">(se adaugă la preț)</span>'
                                                : '<span class="text-xs text-gray-500">(inclus în preț)</span>';

                                            $vatBadgeSmall = $isVatTax
                                                ? '<span class="ml-1 px-1.5 py-0.5 text-xs font-medium rounded bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200">TVA</span>'
                                                : '';

                                            // Custom SVG icon
                                            $iconHtml = $tax->icon_svg ? '<span class="inline-flex items-center mr-1">' . $tax->icon_svg . '</span>' : '';

                                            $html .= '<div class="flex items-center justify-between p-2 border border-gray-200 rounded-lg bg-gray-50 dark:bg-gray-800 dark:border-gray-700">';
                                            $html .= '<div class="flex items-center gap-2">';
                                            $html .= $iconHtml;
                                            $html .= '<span class="text-sm font-medium text-gray-900 dark:text-white">' . e($tax->name) . '</span>';
                                            $html .= $vatBadgeSmall;
                                            $html .= '</div>';
                                            $html .= '<div class="text-right">';
                                            $html .= '<span class="font-semibold text-primary">' . $rateDisplay . '</span>';
                                            $html .= '<br>' . $includedBadge;
                                            $html .= '</div>';
                                            $html .= '</div>';
                                        }

                                        $html .= '</div></div>';

                                        return new HtmlString($html);
                                    }),
                            ])->columns(3),
                                    ]), // End Tab 3: Conținut

                                // ========== TAB: CONFIGURARE LOCAȚIE (doar leisure_venue) ==========
                                SC\Tabs\Tab::make($t('Configurare Locație', 'Venue Config'))
                                    ->key('venue-config')
                                    ->icon('heroicon-o-building-office')
                                    ->visible(fn (SGet $get) => ($get('display_template') ?? 'standard') === 'leisure_venue')
                                    ->lazy()
                                    ->schema([
                                        // Schema venue-config (Sezoane + General + Pricing + Hero + Atractii + Trasee
                                        // + Flora + Galerie + FAQ etc.) consuma peste 512MB la CONSTRUIREA Schema-ului
                                        // Filament 4 pentru evenimentul Lacul Sf. Ana — randarea Blade ulterioara aduce
                                        // depasirea. Editarea acestui continut e oricum facuta de operator prin
                                        // /organizator/leisure tab Setari (interfata dedicata, mai rapida si fara
                                        // overhead-ul de Schema PHP).
                                        Forms\Components\Placeholder::make('venue_config_redirect')
                                            ->label('')
                                            ->content(function (?Event $record) use ($t) {
                                                // URL-ul de impersonation foloseste ruta marketplace.organizers.login-as
                                                // care emite token Sanctum + redirecteaza la /organizator/leisure pe
                                                // domeniul marketplace-ului. Lipsa organizer_id pe event → link gri.
                                                $orgId = $record?->marketplace_organizer_id;
                                                $btn = $orgId
                                                    ? '<a href="' . url('/marketplace/organizers/' . $orgId . '/login-as') . '" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg transition-colors">' . $t('Login ca organizator → deschide panou', 'Login as organizer → open panel') . '</a>'
                                                    : '<span class="inline-flex items-center gap-2 px-4 py-2 bg-gray-300 text-gray-600 text-sm font-semibold rounded-lg cursor-not-allowed">' . $t('Evenimentul nu are organizator asignat', 'Event has no organizer assigned') . '</span>';

                                                return new \Illuminate\Support\HtmlString(
                                                    '<div class="p-6 rounded-lg border border-amber-300 bg-amber-50 space-y-3">'
                                                    . '<p class="text-base font-semibold text-amber-900">' . $t('Configurare conținut locație', 'Venue content configuration') . '</p>'
                                                    . '<p class="text-sm text-amber-900">' . $t(
                                                        'Conținutul paginii publice (Hero, Atracții, Trasee, Floră, Galerie, FAQ, Sezoane, Reguli preț etc.) se editează din panoul de organizator al evenimentului.',
                                                        'The public-page content (Hero, Attractions, Trails, Flora, Gallery, FAQ, Seasons, Pricing rules, etc.) is edited from the event organizer panel.'
                                                    ) . '</p>'
                                                    . '<p class="text-xs text-amber-700">' . $t(
                                                        'Click pe butonul de mai jos te loghează automat ca organizatorul evenimentului (token cu expirare 30 minute) și te trimite pe panoul de leisure de pe marketplace.',
                                                        'The button below logs you in as the event organizer (30-minute token) and sends you to the marketplace leisure panel.'
                                                    ) . '</p>'
                                                    . '<p>' . $btn . '</p>'
                                                    . '</div>'
                                                );
                                            }),
                                    ]),

                                // ========== TAB 4: BILETE ==========
                                SC\Tabs\Tab::make($t('Bilete', 'Tickets'))
                                    ->key('bilete')
                                    ->icon('heroicon-o-ticket')
                                    ->lazy()
                                    ->schema([
                        // 0. Test POS ticket card — auto-provisioned per event
                        // (10 lei × 10 buc, meta.is_test = true). Excluded from
                        // every payout / revenue calculation via
                        // Order.source = 'pos_test' so listing it here can't
                        // pollute the numbers below. Reset button wipes the
                        // emitted tickets + pos_test orders and zeroes
                        // quota_sold so the organizer can run another smoke
                        // test without CLI access.
                        SC\Section::make($t('Bilete Test POS', 'Test POS tickets'))
                            ->icon('heroicon-o-beaker')
                            ->compact()
                            ->collapsible()
                            ->visible(fn (?Event $record) => $record
                                && $record->exists
                                && ($record->display_template ?? null) !== 'leisure_venue')
                            ->headerActions([
                                Action::make('testPosInfo')
                                    ->label('')
                                    ->icon('heroicon-o-information-circle')
                                    ->color('gray')
                                    ->tooltip($t(
                                        'Bilet de test la 10 lei pentru testarea aplicației Tixello POS (vânzare + print + scan). NU se contorizează în vânzări, decont sau facturi.',
                                        'A 10-lei ticket for smoke-testing the Tixello POS app (sell + print + scan). NOT counted in any sales report, payout, or invoice.'
                                    ))
                                    ->action(fn () => null),
                                Action::make('reset_test_pos_stock')
                                    ->label($t('Reset stoc', 'Reset stock'))
                                    ->icon('heroicon-o-arrow-path')
                                    ->color('warning')
                                    ->requiresConfirmation()
                                    ->modalHeading($t('Resetează stocul de test', 'Reset test stock'))
                                    ->modalDescription($t(
                                        'Șterge cele emise deja și readuce stocul la 10 buc. Comenzile aferente sunt șterse.',
                                        'Deletes previously emitted test tickets and their orders, then restores stock to 10.'
                                    ))
                                    ->modalSubmitActionLabel($t('Resetează', 'Reset'))
                                    ->action(function (?Event $record) use ($t): void {
                                        if (!$record) return;
                                        $tt = $record->ensureTestTicketType();
                                        if (!$tt) return;
                                        \Illuminate\Support\Facades\DB::transaction(function () use ($tt) {
                                            $tickets = \App\Models\Ticket::where('ticket_type_id', $tt->id)->get(['id', 'order_id']);
                                            $orderIds = $tickets->pluck('order_id')->filter()->unique()->all();
                                            // Comenzile care au DOAR bilete Test POS de sters (orice sursa, inclusiv
                                            // vechile pos_app), calculate inainte de stergerea biletelor.
                                            // O comanda cu macar un alt bilet (real) nu se atinge.
                                            $testOnlyOrderIds = empty($orderIds) ? [] : \App\Models\Order::whereIn('id', $orderIds)
                                                ->whereNotExists(function ($q) use ($tt) {
                                                    $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('tickets')
                                                        ->whereColumn('tickets.order_id', 'orders.id')
                                                        ->where(fn ($w) => $w->whereNull('tickets.ticket_type_id')
                                                            ->orWhere('tickets.ticket_type_id', '<>', $tt->id));
                                                })
                                                ->pluck('id')
                                                ->all();
                                            \App\Models\Ticket::where('ticket_type_id', $tt->id)->delete();
                                            if (!empty($testOnlyOrderIds)) {
                                                \App\Models\Order::whereIn('id', $testOnlyOrderIds)->delete();
                                            }
                                            $tt->update(['quota_sold' => 0]);
                                        });
                                        \Filament\Notifications\Notification::make()
                                            ->title($t('Stoc resetat', 'Stock reset'))
                                            ->success()
                                            ->send();
                                    }),
                            ])
                            ->schema([
                                Forms\Components\Placeholder::make('test_pos_stats')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || !$record->exists) {
                                            return new HtmlString('<div class="text-sm text-gray-500">' . $t('Salvează evenimentul pentru a activa biletul de test.', 'Save the event first.') . '</div>');
                                        }
                                        $tt = $record->ticketTypes()
                                            ->where(function ($q) {
                                                $q->whereRaw("(meta->>'is_test')::boolean = true")
                                                    ->orWhere('name', 'Test POS');
                                            })
                                            ->first();
                                        if (!$tt) {
                                            return new HtmlString('<div class="text-sm text-amber-600">' . $t('Biletul de test nu există încă (evenimentul e vechi sau leisure).', 'No test ticket yet (legacy or leisure event).') . '</div>');
                                        }
                                        $sold = (int) ($tt->quota_sold ?? 0);
                                        $total = (int) ($tt->capacity ?? $tt->quota_total ?? 10);
                                        $remaining = max(0, $total - $sold);
                                        $soldLabel = $t('Vândute', 'Sold');
                                        $remainingLabel = $t('Rămase', 'Remaining');
                                        $totalLabel = $t('Total', 'Total');
                                        $capExhausted = $remaining === 0
                                            ? "<span class='ml-2 text-xs text-rose-500'>" . $t('epuizate — apasă Reset stoc', 'exhausted — click Reset stock') . "</span>"
                                            : '';
                                        return new HtmlString(
                                            "<div class='grid grid-cols-3 gap-3'>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-white'>{$sold}</div>
                                                    <div class='text-xs text-gray-400'>{$soldLabel}</div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-emerald-400'>{$remaining}</div>
                                                    <div class='text-xs text-gray-400'>{$remainingLabel}{$capExhausted}</div>
                                                </div>
                                                <div class='p-3 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-2xl font-bold text-purple-400'>{$total}</div>
                                                    <div class='text-xs text-gray-400'>{$totalLabel}</div>
                                                </div>
                                            </div>"
                                        );
                                    }),
                            ])
                            ->columns(1),
                        // TICKETS
                        SC\Section::make($t('Bilete', 'Tickets'))
                            ->schema([
                                // Warning: Cerere avizare document exists
                                Forms\Components\Placeholder::make('cerere_avizare_warning')
                                    ->hiddenLabel()
                                    ->visible(fn (?Event $record) => $record && OrganizerDocument::where('event_id', $record->id)
                                        ->where('document_type', 'cerere_avizare')->exists())
                                    ->content(fn () => new HtmlString(
                                        '<div class="flex items-center gap-2 p-3 text-sm border rounded-lg bg-warning-50 border-warning-300 text-warning-800">' .
                                            '<svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.072 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>' .
                                            '<span><strong>' . $t('Atenție:', 'Warning:') . '</strong> ' . $t('Există o Cerere de Avizare generată pentru acest eveniment. Modificarea tipurilor de bilete poate necesita regenerarea documentului.', 'A Cerere de Avizare document has been generated for this event. Modifying ticket types may require regenerating the document.') . '</span>' .
                                        '</div>'
                                    ))
                                    ->columnSpanFull(),

                                // Ticket Template, General Quota, Door Price row
                                SC\Grid::make(3)->schema([
                                    Forms\Components\Select::make('ticket_template_id')
                                        ->label($t('Șablon bilet', 'Ticket Template'))
                                        ->relationship(
                                            name: 'ticketTemplate',
                                            modifyQueryUsing: fn (Builder $query) => $query
                                                ->where('marketplace_client_id', static::getMarketplaceClient()?->id)
                                                ->where('status', 'active')
                                        )
                                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->name . ($record->is_default ? ' (Default)' : ''))
                                        ->placeholder($t('Folosește șablonul implicit', 'Use default template'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Selectează un șablon pentru biletele generate pentru acest eveniment. Lasă gol pentru a folosi șablonul implicit.', 'Select a template for tickets generated for this event. Leave empty to use the default template.'))
                                        ->searchable()
                                        ->preload()
                                        ->nullable()
                                        ->visible(fn () => static::getMarketplaceClient()?->microservices()
                                            ->where('slug', 'ticket-customizer')
                                            ->wherePivot('is_active', true)
                                            ->exists() ?? false),
                                    Forms\Components\TextInput::make('general_quota')
                                        ->label($t('Capacitate generală', 'General Capacity'))
                                        ->numeric()
                                        ->minValue(1)
                                        ->nullable()
                                        ->required(fn ($operation) => $operation === 'create')
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Numărul maxim total de bilete care pot fi vândute (pool partajat). Obligatoriu la creare. La editare, lasă gol pentru fără limită.', 'Maximum total tickets that can be sold (shared pool). Required on create. On edit, leave empty for no limit.'))
                                        ->placeholder(fn ($operation) => $operation === 'create' ? $t('obligatoriu', 'required') : $t('gol = fără limită', 'empty = no limit'))
                                        ->live(onBlur: true)
                                        ->hint(function (SGet $get, ?Event $record) use ($t) {
                                            $quota = $get('general_quota');
                                            if (!$quota || !$record) return null;
                                            // Count sold tickets (valid/used only) from non-independent types
                                            $nonIndepIds = $record->ticketTypes()
                                                ->where('is_independent_stock', false)
                                                ->pluck('id');
                                            $activeCount = $nonIndepIds->isEmpty() ? 0 : \App\Models\Ticket::whereIn('ticket_type_id', $nonIndepIds)
                                                ->whereIn('status', ['valid', 'used'])
                                                ->count();
                                            $remaining = max(0, (int) $quota - $activeCount);
                                            return new HtmlString(
                                                '<span class="text-xs">' . $t('Disponibil', 'Available') . ': <strong>' . $remaining . '</strong> / ' . $quota . '</span>'
                                            );
                                        }),
                                    Forms\Components\TextInput::make('target_price')
                                        ->label($t('Preț la intrare', 'Door Price'))
                                        ->numeric()
                                        ->minValue(0)
                                        ->step(0.01)
                                        ->suffix($marketplace?->currency ?? 'RON')
                                        ->placeholder($t('ex: 100.00', 'e.g. 100.00'))
                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Preț de referință pentru planificare și negocieri. Nu este afișat public.', 'Reference price for planning and negotiations. Not displayed publicly.')),
                                ]),

                                SC\Grid::make(3)->schema([
                                    Forms\Components\Toggle::make('has_per_performance_pricing')
                                        ->label($t('Prețuri diferite per reprezentare', 'Different prices per performance'))
                                        ->visible(fn (SGet $get) => $get('duration_mode') === 'multi_day')
                                        ->live()
                                        ->partiallyRenderAfterStateUpdated()
                                        ->dehydrated(false)
                                        ->afterStateHydrated(function ($component, ?Event $record) {
                                            if (!$record) { $component->state(false); return; }
                                            $hasOverrides = $record->performances()
                                                ->whereNotNull('ticket_overrides')
                                                ->where('ticket_overrides', '!=', '[]')
                                                ->exists();
                                            $component->state($hasOverrides);
                                        }),
                                    Forms\Components\Toggle::make('enable_ticket_groups')
                                        ->label($t('Grupează tipurile de bilete', 'Group ticket types'))
                                        ->live()
                                        ->default(false),
                                    Forms\Components\Toggle::make('enable_ticket_perks')
                                        ->label($t('Condiții / Beneficii per tip bilet', 'Perks / Conditions per ticket type'))
                                        ->live()
                                        ->default(false),
                                ]),

                                // Lazy-load prompt — shown on the edit page until the admin
                                // clicks "Încarcă biletele". Keeps the page + Vânzări tab fast
                                // for events with many ticket types (the repeater below is the
                                // expensive part to render).
                                SC\Group::make()
                                    ->visible(fn (\Livewire\Component $livewire) => static::isLeisureRecord($livewire)
                                        && property_exists($livewire, 'loadTickets')
                                        && $livewire->loadTickets !== true)
                                    ->schema([
                                        Forms\Components\Placeholder::make('tickets_lazy_hint')
                                            ->hiddenLabel()
                                            ->content(function (\Livewire\Component $livewire) use ($t) {
                                                $count = (method_exists($livewire, 'getRecord') && $livewire->getRecord())
                                                    ? $livewire->getRecord()->ticketTypes()->count()
                                                    : 0;
                                                return new HtmlString(
                                                    '<div class="flex items-center gap-2 p-3 text-sm border rounded-lg bg-primary-50 border-primary-200 text-primary-800 dark:bg-primary-950/40 dark:border-primary-800 dark:text-primary-200">' .
                                                        '<svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>' .
                                                        '<span>' . $t('Biletele nu sunt încărcate (pentru viteză). Acest eveniment are', 'Ticket types are not loaded (for speed). This event has') . ' <strong>' . $count . '</strong> ' . $t('tipuri de bilete. Apasă butonul de mai jos ca să le editezi.', 'ticket types. Click the button below to edit them.') . '</span>' .
                                                    '</div>'
                                                );
                                            })
                                            ->columnSpanFull(),
                                        SC\Actions::make([
                                            Action::make('load_tickets')
                                                ->label($t('Încarcă biletele', 'Load ticket types'))
                                                ->icon('heroicon-o-arrow-down-tray')
                                                ->color('primary')
                                                // Full reload with ?loadTickets=1 so the repeater is visible
                                                // from mount and hydrates its relationship normally.
                                                ->url(fn (\Livewire\Component $livewire) => (method_exists($livewire, 'getRecord') && $livewire->getRecord())
                                                    ? static::getUrl('edit', ['record' => $livewire->getRecord(), 'loadTickets' => 1, 'tab' => 'bilete'])
                                                    : null),
                                        ]),
                                    ]),

                                Forms\Components\Repeater::make('ticketTypes')
                                    ->relationship()
                                    // Deferred render — LEISURE EVENTS ONLY. These have the huge
                                    // per-item schema × many ticket types that made the edit page
                                    // slow. For leisure, the repeater renders only after the admin
                                    // clicks "Încarcă biletele" (keeps the page + Vânzări tab fast).
                                    // Every non-leisure event (and the create page) renders inline
                                    // as before. While hidden the relationship is NOT saved (Filament
                                    // skips saveRelationships for hidden components), so ticket types
                                    // are never wiped by a save from another tab.
                                    ->visible(fn (\Livewire\Component $livewire) => ! static::isLeisureRecord($livewire)
                                        || (property_exists($livewire, 'loadTickets') && $livewire->loadTickets === true))
                                    ->label($t('Tipuri de bilete', 'Ticket types'))
                                    ->collapsible()
                                    ->collapsed()
                                    ->reorderable()
                                    ->reorderableWithDragAndDrop()
                                    ->orderColumn('sort_order')
                                    ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => \App\Support\TicketTypeSaleEnd::apply(static::foldFreeMaxPerOrder($data)))
                                    ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => \App\Support\TicketTypeSaleEnd::apply(static::foldFreeMaxPerOrder($data)))
                                    ->addActionLabel($t('Adaugă tip bilet', 'Add ticket type'))
                                    ->itemLabel(function (array $state) use ($t) {
                                        $name = e($state['name'] ?? $t('Bilet', 'Ticket'));
                                        $isActive = $state['is_active'] ?? true;
                                        $isEntryTicket = $state['is_entry_ticket'] ?? false;
                                        $isDeclarable = $state['is_declarable'] ?? true;
                                        $isRefundable = $state['is_refundable'] ?? false;
                                        $isSubscription = $state['is_subscription'] ?? false;
                                        $isSoldOut = $state['is_sold_out'] ?? false;

                                        $badges = '';
                                        // Sold Out badge (manual flag) — shown first, most prominent
                                        if ($isSoldOut) {
                                            $badges .= '<span style="font-size:10px;font-weight:700;color:#dc2626;background:#fef2f2;padding:1px 6px;border-radius:4px;margin-left:6px;">SOLD OUT</span>';
                                        }
                                        // Channel badge: Online (default) or Offline (app ticket)
                                        $badges .= $isEntryTicket
                                            ? '<span style="font-size:10px;font-weight:600;color:#7c3aed;background:#f5f3ff;padding:1px 6px;border-radius:4px;margin-left:6px;">Offline</span>'
                                            : '<span style="font-size:10px;font-weight:600;color:#0891b2;background:#ecfeff;padding:1px 6px;border-radius:4px;margin-left:6px;">Online</span>';
                                        // App badge (only when enabled)
                                        if ($isEntryTicket) {
                                            $badges .= '<span style="font-size:10px;font-weight:600;color:#7c3aed;background:#f5f3ff;padding:1px 6px;border-radius:4px;margin-left:4px;">App</span>';
                                        }
                                        // Declarabil badge
                                        if ($isDeclarable) {
                                            $badges .= '<span style="font-size:10px;font-weight:600;color:#0e7490;background:#ecfeff;padding:1px 6px;border-radius:4px;margin-left:4px;">Declarabil</span>';
                                        }
                                        // Returnabil badge
                                        if ($isRefundable) {
                                            $badges .= '<span style="font-size:10px;font-weight:600;color:#059669;background:#ecfdf5;padding:1px 6px;border-radius:4px;margin-left:4px;">Returnabil</span>';
                                        }
                                        // Abonament badge with subscription icon
                                        if ($isSubscription) {
                                            $badges .= '<span style="font-size:10px;font-weight:600;color:#a16207;background:#fefce8;padding:1px 6px;border-radius:4px;margin-left:4px;display:inline-flex;align-items:center;gap:3px;"><svg style="width:11px;height:11px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Abonament</span>';
                                        }

                                        // Bilet gratuit cu cod (flyer)
                                        $freeCode = $state['meta']['free_with_code']['code'] ?? null;
                                        if (filled($freeCode)) {
                                            $freeOn = (bool) ($state['meta']['free_with_code']['enabled'] ?? true);
                                            $badges .= '<span style="font-size:10px;font-weight:700;color:' . ($freeOn ? '#be185d;background:#fdf2f8' : '#6b7280;background:#f3f4f6') . ';padding:1px 6px;border-radius:4px;margin-left:4px;">🎁 ' . e(strtoupper($freeCode)) . ($freeOn ? '' : ' (oprit)') . '</span>';
                                        }

                                        $badges .= \App\Support\TicketTypeSaleEnd::badge($state);

                                        if ($isActive) {
                                            return new \Illuminate\Support\HtmlString('✓ ' . $name . $badges);
                                        }

                                        // Expired: active_until is set and in the past
                                        $activeUntil = $state['active_until'] ?? null;
                                        if ($activeUntil && \Carbon\Carbon::parse($activeUntil, 'Europe/Bucharest')->isPast()) {
                                            return new \Illuminate\Support\HtmlString(
                                                '○ ' . $name . $badges . ' <span style="font-size:11px;font-weight:600;color:#dc2626;background:#fef2f2;padding:1px 6px;border-radius:4px;margin-left:6px;">Expirat</span>'
                                            );
                                        }

                                        // Scheduled: scheduled_at is set and in the future
                                        $scheduledAt = $state['scheduled_at'] ?? null;
                                        if ($scheduledAt) {
                                            try {
                                                $scheduledDate = \Carbon\Carbon::parse($scheduledAt, 'Europe/Bucharest');
                                                if ($scheduledDate->isFuture()) {
                                                    return new \Illuminate\Support\HtmlString(
                                                        '○ ' . $name . $badges . ' <span style="font-size:11px;font-weight:600;color:#7c3aed;background:#f5f3ff;padding:1px 6px;border-radius:4px;margin-left:6px;">Programat ' . $scheduledDate->format('d.m.Y H:i') . '</span>'
                                                    );
                                                }
                                            } catch (\Exception $e) {}
                                        }

                                        // Autostart: waiting for previous ticket type to sell out
                                        if ($state['autostart_when_previous_sold_out'] ?? false) {
                                            return new \Illuminate\Support\HtmlString(
                                                '○ ' . $name . $badges . ' <span style="font-size:11px;font-weight:600;color:#2563eb;background:#eff6ff;padding:1px 6px;border-radius:4px;margin-left:6px;">Autostart</span>'
                                            );
                                        }

                                        // Manually deactivated
                                        return new \Illuminate\Support\HtmlString(
                                            '○ ' . $name . $badges . ' <span style="font-size:11px;font-weight:600;color:#d97706;background:#fffbeb;padding:1px 6px;border-radius:4px;margin-left:6px;">Dezactivat</span>'
                                        );
                                    })
                                    ->extraItemActions([
                                        Action::make('toggleApp')
                                            ->iconButton()
                                            ->icon(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_entry_ticket'] ?? false)
                                                    ? 'heroicon-s-device-phone-mobile'
                                                    : 'heroicon-o-device-phone-mobile'
                                            )
                                            ->color(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_entry_ticket'] ?? false)
                                                    ? 'success' : 'gray'
                                            )
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                ($component->getState()[$arguments['item']]['is_entry_ticket'] ?? false)
                                                    ? 'App: ON (click to disable)' : 'App: OFF (click to enable)'
                                            )
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $state[$arguments['item']]['is_entry_ticket'] = !($state[$arguments['item']]['is_entry_ticket'] ?? false);
                                                $component->state($state);
                                            }),
                                        Action::make('toggleDeclarabil')
                                            ->iconButton()
                                            ->icon(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_declarable'] ?? true)
                                                    ? 'heroicon-s-document-check'
                                                    : 'heroicon-o-document-check'
                                            )
                                            ->color(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_declarable'] ?? true)
                                                    ? 'info' : 'gray'
                                            )
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                ($component->getState()[$arguments['item']]['is_declarable'] ?? true)
                                                    ? 'Declarabil: ON (click to disable)' : 'Declarabil: OFF (click to enable)'
                                            )
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $state[$arguments['item']]['is_declarable'] = !($state[$arguments['item']]['is_declarable'] ?? true);
                                                $component->state($state);
                                            }),
                                        Action::make('toggleReturnabil')
                                            ->iconButton()
                                            ->icon(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_refundable'] ?? false)
                                                    ? 'heroicon-s-arrow-uturn-left'
                                                    : 'heroicon-o-arrow-uturn-left'
                                            )
                                            ->color(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_refundable'] ?? false)
                                                    ? 'warning' : 'gray'
                                            )
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                ($component->getState()[$arguments['item']]['is_refundable'] ?? false)
                                                    ? 'Returnabil: ON (click to disable)' : 'Returnabil: OFF (click to enable)'
                                            )
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $state[$arguments['item']]['is_refundable'] = !($state[$arguments['item']]['is_refundable'] ?? false);
                                                $component->state($state);
                                            }),
                                        Action::make('toggleAbonament')
                                            ->iconButton()
                                            ->icon(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_subscription'] ?? false)
                                                    ? 'heroicon-s-clock'
                                                    : 'heroicon-o-clock'
                                            )
                                            ->color(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_subscription'] ?? false)
                                                    ? 'warning' : 'gray'
                                            )
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                ($component->getState()[$arguments['item']]['is_subscription'] ?? false)
                                                    ? 'Abonament: ON (click to disable)' : 'Abonament: OFF (click to enable)'
                                            )
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $state[$arguments['item']]['is_subscription'] = !($state[$arguments['item']]['is_subscription'] ?? false);
                                                $component->state($state);
                                            }),
                                        Action::make('toggleSoldOut')
                                            ->iconButton()
                                            ->icon(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_sold_out'] ?? false)
                                                    ? 'heroicon-s-no-symbol'
                                                    : 'heroicon-o-no-symbol'
                                            )
                                            ->color(fn (array $arguments, Forms\Components\Repeater $component): string =>
                                                ($component->getState()[$arguments['item']]['is_sold_out'] ?? false)
                                                    ? 'danger' : 'gray'
                                            )
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                ($component->getState()[$arguments['item']]['is_sold_out'] ?? false)
                                                    ? 'Sold Out: ON (click pentru a repune în vânzare)' : 'Sold Out: OFF (click pentru a marca sold out)'
                                            )
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $state[$arguments['item']]['is_sold_out'] = !($state[$arguments['item']]['is_sold_out'] ?? false);
                                                $component->state($state);
                                            }),
                                        Action::make('duplicateTicketType')
                                            ->icon('heroicon-m-document-duplicate')
                                            ->color('gray')
                                            ->tooltip($t('Duplică tipul de bilet', 'Duplicate ticket type'))
                                            ->action(function (array $arguments, Forms\Components\Repeater $component) {
                                                $state = $component->getState();
                                                $itemKey = $arguments['item'];
                                                $itemData = $state[$itemKey] ?? null;
                                                if (!$itemData) return;

                                                $newData = $itemData;
                                                $newData['name'] = '[DUP] ' . ($newData['name'] ?? '');
                                                $newData['id'] = null;
                                                $newData['sku'] = '';
                                                $newData['quota_sold'] = 0;
                                                $newData['series_start'] = null;
                                                $newData['series_end'] = null;

                                                $newUuid = (string) Str::uuid();
                                                $state[$newUuid] = $newData;
                                                $component->state($state);
                                            }),
                                        // Twin "POS <nume>": vandut doar din aplicatie (App ON, ascuns online),
                                        // acelasi pret si stoc, comision mereu inclus in pret. Alocarea pe
                                        // harta se copiaza dupa salvare (EditEvent::copyPosTwinSeating).
                                        Action::make('createPosVariant')
                                            ->iconButton()
                                            ->icon('heroicon-o-building-storefront')
                                            ->color('gray')
                                            ->visible(function (array $arguments, Forms\Components\Repeater $component): bool {
                                                $item = $component->getState()[$arguments['item'] ?? ''] ?? null;
                                                if (!is_array($item) || ($item['is_entry_ticket'] ?? false)) {
                                                    return false;
                                                }
                                                $meta = is_array($item['meta'] ?? null) ? $item['meta'] : [];
                                                if (!empty($meta['is_invitation']) || !empty($meta['is_test']) || filled($meta['free_with_code']['code'] ?? null)) {
                                                    return false;
                                                }
                                                $name = is_array($item['name'] ?? null) ? ($item['name']['ro'] ?? reset($item['name'])) : ($item['name'] ?? '');
                                                $name = trim(mb_strtolower((string) $name));
                                                return $name !== 'test pos' && $name !== 'invitatie';
                                            })
                                            ->disabled(fn (array $arguments, Forms\Components\Repeater $component): bool =>
                                                empty($component->getState()[$arguments['item'] ?? '']['id'] ?? null))
                                            ->tooltip(fn (array $arguments, Forms\Components\Repeater $component) =>
                                                empty($component->getState()[$arguments['item'] ?? '']['id'] ?? null)
                                                    ? $t('Salvează întâi biletul, apoi poți crea varianta POS', 'Save the ticket first, then create the POS variant')
                                                    : $t('Creează varianta POS (vânzare doar din aplicație, comision inclus în preț)', 'Create POS variant (app-only, commission included in price)'))
                                            ->action(function (array $arguments, Forms\Components\Repeater $component, \Livewire\Component $livewire) use ($t) {
                                                $state = $component->getState();
                                                $itemKey = $arguments['item'];
                                                $src = $state[$itemKey] ?? null;
                                                if (!is_array($src) || empty($src['id'])) return;

                                                $srcName = is_array($src['name'] ?? null) ? ($src['name']['ro'] ?? reset($src['name'])) : ($src['name'] ?? '');

                                                $new = $src;
                                                $new['id'] = null;
                                                $new['name'] = \App\Services\Marketplace\PosTwinTicketService::posName($srcName);
                                                $new['sku'] = '';
                                                $new['quota_sold'] = 0;
                                                $new['series_start'] = null;
                                                $new['series_end'] = null;

                                                // Canal: doar aplicatie, activ
                                                $new['is_entry_ticket'] = true;
                                                $new['is_active'] = true;
                                                $new['is_sold_out'] = false;

                                                // Pret intreg, fara promotie
                                                $new['has_sale'] = false;
                                                $new['price'] = null;
                                                $new['discount_percent'] = null;
                                                $new['sales_start_at'] = null;
                                                $new['sales_end_at'] = null;
                                                $new['sale_stock'] = null;

                                                // Setari de vanzare online — nu se copiaza
                                                $new['scheduled_at'] = null;
                                                $new['active_until'] = null;
                                                $new['autostart_when_previous_sold_out'] = false;
                                                $new['min_per_order'] = 1;
                                                $new['max_per_order'] = 10;
                                                $new['multiplier'] = 1;
                                                $new['perks'] = [];
                                                $new['bulk_discounts'] = [];
                                                $new['is_refundable'] = false;
                                                $new['is_subscription'] = false;
                                                $new['admin_notes'] = null;

                                                $meta = is_array($new['meta'] ?? null) ? $new['meta'] : [];
                                                unset($meta['free_with_code'], $meta['is_invitation'], $meta['is_test'], $meta['pos_seating_copied']);
                                                if (!empty($meta['performance_prices']) && is_array($meta['performance_prices'])) {
                                                    foreach ($meta['performance_prices'] as $pk => $pp) {
                                                        if (is_array($pp)) {
                                                            $meta['performance_prices'][$pk]['series_start'] = null;
                                                            $meta['performance_prices'][$pk]['series_end'] = null;
                                                        }
                                                    }
                                                }
                                                $meta['pos_source_ticket_type_id'] = (int) $src['id'];
                                                if (static::isLeisureRecord($livewire)) {
                                                    $meta['pos_only'] = true;
                                                }
                                                $new['meta'] = $meta;

                                                // Comision: aceeasi valoare ca originalul, dar mereu inclus in pret.
                                                $eventRecord = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;
                                                if ($eventRecord instanceof Event) {
                                                    $new = array_merge($new, \App\Services\Marketplace\PosTwinTicketService::commission($eventRecord, $src));
                                                }

                                                // Inserat imediat sub original
                                                $newUuid = (string) Str::uuid();
                                                $result = [];
                                                foreach ($state as $k => $v) {
                                                    $result[$k] = $v;
                                                    if ($k === $itemKey) {
                                                        $result[$newUuid] = $new;
                                                    }
                                                }
                                                $component->state($result);

                                                \Filament\Notifications\Notification::make()
                                                    ->title($t('Varianta POS a fost adăugată', 'POS variant added'))
                                                    ->body($t('„POS ' . $srcName . '” apare sub biletul original. Apasă Salvează ca să fie creat.', '"POS ' . $srcName . '" was added below the original. Click Save to create it.'))
                                                    ->success()
                                                    ->send();
                                            }),
                                    ])
                                    ->columns(12)
                                    ->schema([
                                        Forms\Components\Hidden::make('id'),

                                        // ── Section 1: Identificare (always visible, not collapsible) ──
                                        SC\Section::make($t('Identificare', 'Identification'))
                                            ->extraAttributes(['class' => 'ep-tt-section'])
                                            ->schema([
                                                // Row 1: Name, SKU, Price, Stock
                                                SC\Grid::make(4)->schema([
                                                    Forms\Components\TextInput::make('name')
                                                        ->label($t('Nume', 'Name'))
                                                        ->placeholder($t('ex: Early Bird, Standard, VIP', 'e.g. Early Bird, Standard, VIP'))
                                                        ->datalist(['Early Bird','Standard','VIP','Backstage','Student','Senior','Child'])
                                                        ->required()
                                                        ->inlineLabel($il)
                                                        ->live(onBlur: true)
                                                        ->skipRenderAfterStateUpdated()
                                                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                            if ($get('sku')) return;
                                                            $set('sku', Str::upper(Str::slug($state, '-')));
                                                        }),
                                                    Forms\Components\TextInput::make('sku')
                                                        ->label(__('SKU'))
                                                        ->inlineLabel($il)
                                                        ->placeholder($t('Se generează automat dacă lași gol', 'AUTO-GEN if left empty')),
                                                    Forms\Components\TextInput::make('price_max')
                                                        ->label($t('Preț', 'Price'))
                                                        ->inlineLabel($il)
                                                        ->placeholder($t('ex: 120.00', 'e.g. 120.00'))
                                                        ->numeric()
                                                        ->minValue(0)
                                                        ->required()
                                                        ->suffix($marketplace?->currency ?? 'RON')
                                                        ->live(onBlur: true)
                                                        ->partiallyRenderAfterStateUpdated()
                                                        ->hint(function (SGet $get) use ($t) {
                                                            $targetPrice = (float) ($get('../../target_price') ?: 0);
                                                            $price = (float) ($get('price_max') ?: 0);
                                                            if ($targetPrice > 0 && $price > $targetPrice) {
                                                                return new \Illuminate\Support\HtmlString(
                                                                    '<span style="color:#dc2626;font-weight:600;">⚠ ' . $t('Depășește prețul la intrare', 'Exceeds door price') . ' (' . number_format($targetPrice, 2) . ')</span>'
                                                                );
                                                            }
                                                            return null;
                                                        }),
                                                    Forms\Components\TextInput::make('capacity')
                                                        ->label($t('Stoc', 'Stock'))
                                                        ->inlineLabel($il)
                                                        ->placeholder($t('obligatoriu', 'required'))
                                                        ->numeric()
                                                        ->minValue(-1)
                                                        ->required()
                                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('-1 = nelimitat', '-1 = unlimited'))
                                                        ->live(onBlur: true)
                                                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                            // Regenerate series_end when stock changes
                                                            $eventSeries = $get('../../event_series');
                                                            // ID-only: no SKU fallback. For NEW ticket types the
                                                            // id is null here (model not yet saved); leaving series
                                                            // blank lets TicketType::saved() backfill with the real
                                                            // id once the row gets persisted. The old fallback put
                                                            // the slug (e.g. "ACCES") into the identifier slot.
                                                            $ticketTypeIdentifier = $get('id') ?: null;
                                                            if (!$eventSeries || !$ticketTypeIdentifier) return;

                                                            $capacity = (int) ($state ?: 0);
                                                            if ($capacity === -1) $capacity = 1000;
                                                            if ($capacity <= 0) return;

                                                            $set('series_end', $eventSeries . '-' . $ticketTypeIdentifier . '-' . str_pad($capacity, 5, '0', STR_PAD_LEFT));
                                                            // Ensure series_start is set too
                                                            if (!$get('series_start')) {
                                                                $set('series_start', $eventSeries . '-' . $ticketTypeIdentifier . '-00001');
                                                            }
                                                        })
                                                        ->afterStateHydrated(function ($component, $state, SGet $get, $record) {
                                                            // Default for NEW ticket types: remaining pool capacity
                                                            if ($state === null || $state === '') {
                                                                $generalQuota = (int) ($get('../../general_quota') ?: 0);
                                                                if ($generalQuota > 0) {
                                                                    // $record is TicketType inside repeater, get parent event
                                                                    $eventRecord = ($record instanceof \App\Models\TicketType)
                                                                        ? $record->event
                                                                        : (($record instanceof Event) ? $record : null);
                                                                    if (!$eventRecord) {
                                                                        $eventId = $get('../../id');
                                                                        $eventRecord = $eventId ? Event::find($eventId) : null;
                                                                    }
                                                                    if ($eventRecord) {
                                                                        $activeCount = static::activeNonIndepCount($eventRecord->id);
                                                                        $remaining = max(0, $generalQuota - $activeCount);
                                                                        $component->state($remaining);
                                                                    } else {
                                                                        $component->state($generalQuota);
                                                                    }
                                                                }
                                                            }
                                                        })
                                                        ->suffixAction(
                                                            Action::make('toggle_independent')
                                                                ->icon(fn (SGet $get) => $get('is_independent_stock') ? 'heroicon-s-lock-open' : 'heroicon-s-lock-closed')
                                                                ->color(fn (SGet $get) => $get('is_independent_stock') ? 'success' : 'gray')
                                                                ->tooltip(fn (SGet $get) => $get('is_independent_stock')
                                                                    ? $t('Stoc independent (nu consumă din capacitatea generală). Click pentru a dezactiva.', 'Independent stock. Click to disable.')
                                                                    : $t('Stoc partajat (consumă din capacitatea generală). Click pentru a face independent.', 'Shared stock. Click to make independent.'))
                                                                ->action(function (SGet $get, SSet $set) {
                                                                    $set('is_independent_stock', !$get('is_independent_stock'));
                                                                })
                                                        )
                                                        ->hint(function ($record, SGet $get) use ($t) {
                                                            $hints = [];
                                                            if ($record) {
                                                                // Match the same "valid/used" filter used by the Sales table and stats cards
                                                                // so counts reconcile across the UI.
                                                                $__counts = static::ticketTypeCounts($record->id, $record->event_id ?? $get('../../id'));
                                                                $activeCount = $__counts['active'];
                                                                $cancelledCount = $__counts['cancelled'];
                                                            if ($activeCount > 0 || $cancelledCount > 0) {
                                                                $capacity = $record->quota_total ?? $record->capacity ?? null;
                                                                $soldText = $t('Active', 'Active') . ": {$activeCount}";
                                                                if ($cancelledCount > 0) {
                                                                    $soldText .= ' · <span style="color:#dc2626;">' . $t('Anulate', 'Cancelled') . ": {$cancelledCount}</span>";
                                                                }
                                                                if ($capacity !== null && (int) $capacity > 0) {
                                                                    $soldText .= " / {$capacity}";
                                                                }
                                                                $hints[] = '<span class="text-xs">' . $soldText . '</span>';
                                                            }}
                                                            $generalQuota = (int) ($get('../../general_quota') ?: 0);
                                                            $isIndependent = (bool) $get('is_independent_stock');
                                                            $capacity = (int) ($get('capacity') ?: 0);
                                                            if ($generalQuota > 0 && !$isIndependent && $capacity > $generalQuota) {
                                                                $hints[] = '<span style="color:#dc2626;font-weight:600;">⚠ ' . $t('Depășește capacitatea generală', 'Exceeds general capacity') . ' (' . $generalQuota . ')</span>';
                                                            }
                                                            if ($isIndependent) {
                                                                $hints[] = '<span class="text-xs" style="color:#059669;">🔓 ' . $t('Independent', 'Independent') . '</span>';
                                                            }
                                                            return !empty($hints) ? new \Illuminate\Support\HtmlString(implode(' · ', $hints)) : null;
                                                        }),
                                                    Forms\Components\Hidden::make('is_independent_stock')
                                                        ->default(false)
                                                        ->dehydrated(true),
                                                    Forms\Components\Hidden::make('currency')
                                                        ->default($marketplace?->currency ?? 'RON')
                                                        ->dehydrated(true),
                                                ])->columnSpan(12),

                                                // Row 2: Ticket group, Min/order, Max/order, Multiplier
                                                SC\Grid::make(4)->schema([
                                                    Forms\Components\Select::make('ticket_group')
                                                        ->label($t('Grup', 'Group'))
                                                        ->placeholder($t('Selectează sau creează un grup...', 'Select or create a group...'))
                                                        ->options(function (SGet $get) {
                                                            // Collect all group names from sibling ticket types
                                                            $allTicketTypes = $get('../../ticketTypes') ?? [];
                                                            $groups = [];
                                                            foreach ($allTicketTypes as $tt) {
                                                                $g = $tt['ticket_group'] ?? null;
                                                                if ($g && !isset($groups[$g])) {
                                                                    $groups[$g] = $g;
                                                                }
                                                            }
                                                            // Add default suggestions
                                                            foreach (['Bilete Acces', 'Camping', 'Parcări', 'VIP', 'Add-ons'] as $suggestion) {
                                                                if (!isset($groups[$suggestion])) {
                                                                    $groups[$suggestion] = $suggestion;
                                                                }
                                                            }
                                                            ksort($groups);
                                                            return $groups;
                                                        })
                                                        ->searchable()
                                                        ->createOptionForm([
                                                            Forms\Components\TextInput::make('group_name')
                                                                ->label($t('Nume grup nou', 'New group name'))
                                                                ->required(),
                                                        ])
                                                        ->createOptionUsing(fn (array $data) => $data['group_name'])
                                                        ->visible(fn (SGet $get) => (bool) $get('../../enable_ticket_groups')),
                                                    Forms\Components\TextInput::make('min_per_order')
                                                        ->label($t('Min bilete/comandă', 'Min tickets/order'))
                                                        ->inlineLabel($il)
                                                        ->numeric()
                                                        ->minValue(1)
                                                        ->default(1)
                                                        ->live(onBlur: true)
                                                        ->afterStateUpdated(fn ($state, SSet $set, SGet $get) =>
                                                            ($get('max_per_order') && (int) $state > (int) $get('max_per_order'))
                                                                ? $set('max_per_order', $state) : null
                                                        )
                                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Numărul minim de bilete care pot fi cumpărate într-o comandă', 'Minimum tickets that can be purchased in a single order')),
                                                    Forms\Components\TextInput::make('max_per_order')
                                                        ->label($t('Max bilete/comandă', 'Max tickets/order'))
                                                        // Free-with-code types edit this in their own section (1–10 select).
                                                        ->visible(fn (SGet $get) => !filled($get('meta.free_with_code.code')))
                                                        ->inlineLabel($il)
                                                        ->numeric()
                                                        ->minValue(1)
                                                        ->default(10)
                                                        ->live(onBlur: true)
                                                        ->rules([
                                                            fn (SGet $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                                $min = (int) ($get('min_per_order') ?: 1);
                                                                if ($value && (int) $value < $min) {
                                                                    $fail("Max bilete/comandă ({$value}) nu poate fi mai mic decât Min bilete/comandă ({$min}).");
                                                                }
                                                            },
                                                        ])
                                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Numărul maxim de bilete care pot fi cumpărate într-o comandă', 'Maximum tickets that can be purchased in a single order')),
                                                    Forms\Components\TextInput::make('multiplier')
                                                        ->label($t('Multiplicator', 'Multiplier'))
                                                        ->inlineLabel($il)
                                                        ->numeric()
                                                        ->minValue(1)
                                                        ->default(1)
                                                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Pasul de incrementare la +/- pe frontend. Ex: 2 = se adaugă câte 2 bilete per click.', 'Step increment for +/- on frontend. E.g. 2 = adds 2 tickets per click.')),
                                                ])->columnSpan(12),

                                                // Row 3: Description + Admin notes side by side
                                                SC\Grid::make(2)->schema([
                                                    Forms\Components\Textarea::make('description')
                                                        ->label($t('Descriere', 'Description'))
                                                        ->placeholder($t('Descriere opțională tip bilet', 'Optional ticket type description'))
                                                        ->rows(2)
                                                        ->afterStateHydrated(function ($state, SSet $set, SGet $get) {
                                                            if (!$state && $get('sales_end_at') && $get('price')) {
                                                                $date = Carbon::parse($get('sales_end_at'))->format('d.m.Y');
                                                                $set('description', "Reducere până la {$date}");
                                                            }
                                                        }),
                                                    Forms\Components\Textarea::make('admin_notes')
                                                        ->label($t('Note interne', 'Internal Notes'))
                                                        ->placeholder($t('Vizibil doar în admin...', 'Visible only in admin...'))
                                                        ->rows(2),
                                                ])->columnSpan(12),

                                                // Color picker (conditional on seating)
                                                Forms\Components\ColorPicker::make('color')
                                                    ->label($t('Culoare pe hartă', 'Map color'))
                                                    ->hexColor()
                                                    ->visible(fn (SGet $get) => (bool) $get('../../seating_layout_id'))
                                                    ->columnSpan(3),

                                                // Hidden fields for header toggle buttons (App, Declarabil, Returnabil, Abonament)
                                                // These are toggled via extraItemActions in the repeater header
                                                Forms\Components\Hidden::make('is_entry_ticket')->default(false),
                                                Forms\Components\Hidden::make('is_declarable')->default(true),
                                                Forms\Components\Hidden::make('is_refundable')->default(false),
                                                Forms\Components\Hidden::make('is_subscription')->default(false),
                                                Forms\Components\Hidden::make('is_sold_out')->default(false),
                                                // Legatura twin POS → bilet original (pentru copierea alocarii pe harta)
                                                Forms\Components\Hidden::make('meta.pos_source_ticket_type_id')
                                                    ->dehydrated(fn ($state) => filled($state)),

                                                // Single-day ticket date (visible only for range events)
                                                Forms\Components\DatePicker::make('valid_date')
                                                    ->label($t('Bilet de 1 zi — valabil în data', 'Single-day ticket — valid on date'))
                                                    ->inlineLabel($il)
                                                    ->native(true)
                                                    ->extraInputAttributes(['lang' => 'ro-RO'])
                                                    ->minDate(fn (SGet $get) => $get('../../range_start_date') ? \Carbon\Carbon::parse($get('../../range_start_date'))->format('Y-m-d') : null)
                                                    ->maxDate(fn (SGet $get) => $get('../../range_end_date') ? \Carbon\Carbon::parse($get('../../range_end_date'))->format('Y-m-d') : null)
                                                    ->placeholder($t('Completează doar pentru bilete valabile o singură zi', 'Fill only for tickets valid on a single day'))
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Lasă gol dacă biletul e valabil pe toată durata evenimentului. Completează o dată specifică pentru bilete de o zi.', 'Leave empty if ticket is valid for the entire event. Fill a specific date for single-day tickets.'))
                                                    ->visible(fn (SGet $get) => $get('../../duration_mode') === 'range')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: split fiscal (categorie + societate emitenta) ──
                                                SC\Grid::make(2)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12)
                                                    ->schema([
                                                        Forms\Components\Select::make('service_category')
                                                            ->label($t('Categorie serviciu', 'Service category'))
                                                            ->options([
                                                                'access'   => $t('Acces (bilet intrare)', 'Access (entry ticket)'),
                                                                'parking'  => $t('Parcare', 'Parking'),
                                                                'rental'   => $t('Închiriere', 'Rental'),
                                                                'activity' => $t('Activitate / serviciu', 'Activity / service'),
                                                                'extra'    => $t('Alt produs', 'Other'),
                                                                'package'  => $t('🎁 Pachet (combinație de produse)', '🎁 Package (bundle)'),
                                                            ])
                                                            ->placeholder($t('Acces (implicit)', 'Access (default)'))
                                                            ->helperText($t('Lasă gol pentru bilet de acces', 'Leave empty for access ticket'))
                                                            ->columnSpan(1),
                                                        Forms\Components\Select::make('issuing_company')
                                                            ->label($t('Societate emitentă', 'Issuing company'))
                                                            ->options(function (\Livewire\Component $livewire) use ($t) {
                                                                $organizer = static::cachedOrganizer($livewire->record?->marketplace_organizer_id);

                                                                $primaryName = $organizer?->company_name
                                                                    ?: $organizer?->name
                                                                    ?: $t('Societate principală', 'Primary company');
                                                                $secondaryName = $organizer?->secondary_company_name
                                                                    ?: $t('Societate secundară (necompletată)', 'Secondary company (not set)');

                                                                $opts = ['primary' => $primaryName];
                                                                if ($organizer?->has_secondary_issuer) {
                                                                    $opts['secondary'] = $secondaryName;
                                                                }
                                                                return $opts;
                                                            })
                                                            ->placeholder($t('Principală (implicit)', 'Primary (default)'))
                                                            ->helperText(function (\Livewire\Component $livewire) use ($t) {
                                                                $organizer = static::cachedOrganizer($livewire->record?->marketplace_organizer_id);
                                                                if (!$organizer?->has_secondary_issuer) {
                                                                    return $t('Activează "A doua societate emitentă" pe profilul organizatorului pentru a putea selecta societatea secundară.', 'Enable secondary issuer on organizer profile to select it here.');
                                                                }
                                                                return $t('Lasă gol pentru societatea principală a organizatorului.', 'Leave empty for the organizer primary company.');
                                                            })
                                                            ->columnSpan(1),
                                                    ]),

                                                // ── Leisure Venue: capacitate + parcare ──
                                                SC\Grid::make(3)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12)
                                                    ->schema([
                                                        Forms\Components\TextInput::make('daily_capacity')
                                                            ->label($t('Capacitate zilnică', 'Daily capacity'))
                                                            ->numeric()
                                                            ->minValue(1)
                                                            ->placeholder($t('Lasă gol pentru nelimitat', 'Leave empty for unlimited'))
                                                            ->helperText(function (SGet $get) use ($t) {
                                                                $cat = $get('service_category') ?: 'access';
                                                                if ($cat === 'access') {
                                                                    return $t('Bilete acces maxime pe zi (limită strictă).', 'Max access tickets per day (strict limit).');
                                                                }
                                                                if ((bool) $get('requires_access_ticket')) {
                                                                    return $t('Lasă gol = nelimitat (în limita biletelor de acces vândute pe acea zi).', 'Empty = unlimited (capped by access tickets sold that day).');
                                                                }
                                                                return $t('Stoc zilnic propriu pentru acest serviciu. Lasă gol pentru stoc nelimitat.', 'Daily stock for this service. Leave empty for unlimited.');
                                                            })
                                                            ->columnSpan(1),
                                                        Forms\Components\Toggle::make('is_parking')
                                                            ->label($t('Bilet de parcare', 'Parking ticket'))
                                                            ->live()
                                                            ->columnSpan(1),
                                                        Forms\Components\Toggle::make('requires_vehicle_info')
                                                            ->label($t('Necesită nr. înmatriculare', 'Requires license plate'))
                                                            ->visible(fn (SGet $get) => (bool) $get('is_parking'))
                                                            ->columnSpan(1),
                                                    ]),

                                                // ── Leisure Venue: durata + corelare cu bilet acces ──
                                                SC\Grid::make(2)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array($get('service_category'), ['parking', 'rental', 'activity', 'extra'], true))
                                                    ->columnSpan(12)
                                                    ->schema([
                                                        Forms\Components\Select::make('service_duration_minutes')
                                                            ->label($t('Durată serviciu', 'Service duration'))
                                                            ->options([
                                                                15 => $t('15 minute', '15 minutes'),
                                                                30 => $t('30 minute', '30 minutes'),
                                                                60 => $t('1 oră', '1 hour'),
                                                                120 => $t('2 ore', '2 hours'),
                                                                180 => $t('3 ore', '3 hours'),
                                                                240 => $t('4 ore', '4 hours'),
                                                                360 => $t('6 ore', '6 hours'),
                                                                480 => $t('8 ore', '8 hours'),
                                                                720 => $t('12 ore', '12 hours'),
                                                                1440 => $t('1 zi', '1 day'),
                                                                2880 => $t('2 zile', '2 days'),
                                                            ])
                                                            ->placeholder($t('Selectează durata...', 'Select duration...'))
                                                            ->helperText($t('Durata folosirii serviciului (ex: parcare 1h, kayak 2h).', 'How long the service can be used.'))
                                                            ->visible(fn (SGet $get) => in_array($get('service_category'), ['parking', 'rental'], true))
                                                            ->columnSpan(1),
                                                        Forms\Components\Toggle::make('requires_access_ticket')
                                                            ->label($t('Necesită bilet de acces valid', 'Requires valid access ticket'))
                                                            ->helperText($t('Activează dacă acest serviciu poate fi cumpărat doar împreună cu un bilet de acces pe aceeași zi.', 'Enable if this service can only be purchased with a valid access ticket for the same day.'))
                                                            ->columnSpan(1),
                                                    ]),

                                                // ── Leisure Venue: iconită bilet (DOAR pentru categoria 'access') ──
                                                Forms\Components\TextInput::make('meta.icon')
                                                    ->label($t('Iconită bilet (emoji)', 'Ticket icon (emoji)'))
                                                    ->placeholder('🚗')
                                                    ->maxLength(10)
                                                    ->helperText($t('Emoji afișat în pătrățelul rotund din stânga numelui (ex: 🚗 pentru mașină, 🚶 pentru pieton, 🏕️ pentru camping).', 'Emoji shown in the rounded badge next to ticket name.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue' && (($get('service_category') ?: 'access') === 'access'))
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: imagine cover (DOAR pentru servicii ne-access) ──
                                                Forms\Components\FileUpload::make('meta.image')
                                                    ->label($t('Imagine card serviciu', 'Service card image'))
                                                    ->image()
                                                    ->disk('public')
                                                    ->directory(fn (\Livewire\Component $livewire) => 'events/' . ($livewire->record?->id ?? 'tmp') . '/services')
                                                    ->helperText($t('Imagine cover afișată în cardul de serviciu pe pagina publică (1:1 sau 4:3).', 'Cover image on service card on public page.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue' && (($get('service_category') ?: 'access') !== 'access'))
                                                    ->columnSpan(12),

                                                // ── F9: Preț POS (vânzare la fața locului — diferit de prețul online) ──
                                                Forms\Components\TextInput::make('meta.pos_price')
                                                    ->label($t('Preț POS (la fața locului)', 'POS price (on-site)'))
                                                    ->numeric()
                                                    ->step(0.01)
                                                    ->minValue(0)
                                                    ->placeholder($t('Lasă gol = folosește prețul online', 'Empty = use online price'))
                                                    ->helperText($t('Preț folosit doar la vânzarea prin POS. Lasă gol pentru a folosi prețul standard.', 'Used only at POS sales. Empty = standard price.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                // ── POS visibility flag — produsul apare DOAR in POS, ascuns de pe pagina publica ──
                                                Forms\Components\Toggle::make('meta.pos_only')
                                                    ->label($t('🏪 Doar pentru vânzare POS (ascuns online)', '🏪 POS-only (hidden online)'))
                                                    ->helperText($t('Produsul apare DOAR în /organizator/leisure-pos și în aplicația mobilă. Este ascuns de pe pagina publică ambilet.ro.', 'Product appears ONLY in the POS panel and mobile app. Hidden from the public site.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                // ── F8: Marker bilet copil (pentru distincție în asociere acces adult_only) ──
                                                Forms\Components\Toggle::make('meta.is_child_ticket')
                                                    ->label($t('🧒 Bilet copil (gratuit)', '🧒 Child ticket (free)'))
                                                    ->helperText($t('Marchează biletele acces pentru copii (0-5 ani). Setează prețul = 0. Nu permite asociere cu bărci.', 'Marks access tickets for children (under 5). Set price = 0. Cannot be associated with boats.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && (($get('service_category') ?: 'access') === 'access'))
                                                    ->columnSpan(6),

                                                // ── F6: Cerere asociere acces (pentru vaporașe / bărci) ──
                                                Forms\Components\Select::make('meta.access_requirement')
                                                    ->label($t('Necesită bilet acces', 'Requires access ticket'))
                                                    ->options([
                                                        'none' => $t('Nu necesită', 'No requirement'),
                                                        'any' => $t('Da — orice bilet acces (adult/copil)', 'Yes — any access ticket'),
                                                        'adult_only' => $t('Da — DOAR bilet acces ADULT', 'Yes — adult access ONLY'),
                                                    ])
                                                    ->default('none')
                                                    ->helperText($t('Vaporașe = "orice" (1:1 cu pasagerul). Bărci = "adult only" (1 bilet adult per barcă închiriată).', 'Pontoon = "any" (1:1 per passenger). Boats = "adult only" (1 adult per boat).'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),

                                                // ── F10: Blocare intervale orare (informativ) ──
                                                Forms\Components\Repeater::make('meta.blocked_time_ranges')
                                                    ->label($t('🚫 Blocare intervale orare (informativ)', '🚫 Time range blocks (informational)'))
                                                    ->helperText($t('Afișează banner-uri pe pagina publică și POS pentru date/ore specifice când produsul nu e disponibil din motive interne (ex: grup organizat). Nu blochează vânzarea automată.', 'Shows banners on public page + POS for specific dates/times when product is unavailable for internal reasons (e.g. private group). Does NOT auto-block sales.'))
                                                    ->schema([
                                                        Forms\Components\DatePicker::make('date')
                                                            ->label($t('Dată', 'Date'))
                                                            ->required()
                                                            ->columnSpan(3),
                                                        Forms\Components\TextInput::make('start_time')
                                                            ->label($t('Start (HH:MM)', 'Start (HH:MM)'))
                                                            ->placeholder('13:00')
                                                            ->required()
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('end_time')
                                                            ->label($t('Sfârșit (HH:MM)', 'End (HH:MM)'))
                                                            ->placeholder('14:00')
                                                            ->required()
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('reason')
                                                            ->label($t('Motiv (afișat clienților)', 'Reason (shown to customers)'))
                                                            ->placeholder($t('Grup privat', 'Private group'))
                                                            ->maxLength(200)
                                                            ->columnSpan(5),
                                                    ])
                                                    ->columns(12)
                                                    ->reorderable(true)
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->addActionLabel($t('+ Adaugă blocare', '+ Add block'))
                                                    ->itemLabel(fn (array $state) => ($state['date'] ?? '—') . ' · ' . ($state['start_time'] ?? '') . '–' . ($state['end_time'] ?? ''))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: unit label (gen "/ mașină / 3h", "/ persoană / zi") ──
                                                Forms\Components\TextInput::make('meta.unit_label')
                                                    ->label($t('Unitate preț (mic, sub preț)', 'Price unit (small, below price)'))
                                                    ->placeholder($t('ex: / mașină / 3h sau / persoană / zi', 'e.g. / car / 3h or / person / day'))
                                                    ->helperText($t('Apare gri sub prețul afișat pe card.', 'Shown in gray below the price.'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: beneficii / includes (pillule sub nume) ──
                                                Forms\Components\TagsInput::make('meta.includes')
                                                    ->label($t('Beneficii incluse (pillule sub denumire)', 'Includes (pills below name)'))
                                                    ->placeholder($t('Tastează beneficiul + Enter', 'Type benefit + Enter'))
                                                    ->helperText($t('ex: "Parcare 3 ore inclusă", "Acces Lacul Sf. Ana", "Vizită Tinov Mohoș cu ghid"', 'e.g. specific included features'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: descriere produs (WYSIWYG) ──
                                                Forms\Components\RichEditor::make('product_description')
                                                    ->label($t('Descriere produs', 'Product description'))
                                                    ->placeholder($t('Detalii afișate pe pagina publică (ex: ce include, recomandări de utilizare).', 'Public-facing details (what is included, usage recommendations).'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: condiții de utilizare ──
                                                Forms\Components\RichEditor::make('usage_terms')
                                                    ->label($t('Condiții de utilizare / termeni', 'Usage terms / conditions'))
                                                    ->placeholder($t('Reguli, restricții de vârstă, depozite, ce se întâmplă în caz de pierdere/deteriorare.', 'Rules, age restrictions, deposits, lost/damaged item handling.'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: Traduceri HU + EN (opt-in) ──
                                                // Stocate in meta.translations.{field}.{locale}. Daca lipsesc,
                                                // pagina publica afișeaza valoarea RO (campurile de mai sus).
                                                Forms\Components\Placeholder::make('translations_intro')
                                                    ->label('')
                                                    ->content(new \Illuminate\Support\HtmlString(
                                                        '<div style="background:#fef3c7;border:1px solid #fbbf24;border-radius:6px;padding:10px;font-size:13px;color:#78350f;">'
                                                        . '🌐 <strong>' . $t('Traduceri opționale (HU + EN)', 'Optional translations (HU + EN)') . '</strong><br>'
                                                        . '<span style="font-size:11px;">' . $t('Completează doar limbile dorite. Câmpurile goale rămân în limba română (textul de mai sus).', 'Fill only the languages you want. Empty fields fall back to the Romanian text above.') . '</span>'
                                                        . '</div>'
                                                    ))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                Forms\Components\TextInput::make('meta.translations.name.hu')
                                                    ->label('🇭🇺 ' . $t('Nume bilet (HU)', 'Ticket name (HU)'))
                                                    ->maxLength(255)
                                                    ->placeholder($t('lasă gol = folosește numele RO', 'empty = use RO name'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),
                                                Forms\Components\TextInput::make('meta.translations.name.en')
                                                    ->label('🇬🇧 ' . $t('Nume bilet (EN)', 'Ticket name (EN)'))
                                                    ->maxLength(255)
                                                    ->placeholder($t('lasă gol = folosește numele RO', 'empty = use RO name'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                Forms\Components\Textarea::make('meta.translations.description.hu')
                                                    ->label('🇭🇺 ' . $t('Descriere scurtă (HU)', 'Short description (HU)'))
                                                    ->rows(2)
                                                    ->placeholder($t('lasă gol = folosește descrierea RO', 'empty = use RO description'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),
                                                Forms\Components\Textarea::make('meta.translations.description.en')
                                                    ->label('🇬🇧 ' . $t('Descriere scurtă (EN)', 'Short description (EN)'))
                                                    ->rows(2)
                                                    ->placeholder($t('lasă gol = folosește descrierea RO', 'empty = use RO description'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                Forms\Components\TextInput::make('meta.translations.unit_label.hu')
                                                    ->label('🇭🇺 ' . $t('Unitate preț (HU)', 'Price unit (HU)'))
                                                    ->placeholder($t('ex: / autó / 3 óra', 'e.g. / car / 3h'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),
                                                Forms\Components\TextInput::make('meta.translations.unit_label.en')
                                                    ->label('🇬🇧 ' . $t('Unitate preț (EN)', 'Price unit (EN)'))
                                                    ->placeholder($t('ex: / car / 3h', 'e.g. / car / 3h'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                Forms\Components\TagsInput::make('meta.translations.includes.hu')
                                                    ->label('🇭🇺 ' . $t('Beneficii incluse (HU)', 'Includes (HU)'))
                                                    ->placeholder($t('Tastează beneficiul HU + Enter', 'Type HU benefit + Enter'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),
                                                Forms\Components\TagsInput::make('meta.translations.includes.en')
                                                    ->label('🇬🇧 ' . $t('Beneficii incluse (EN)', 'Includes (EN)'))
                                                    ->placeholder($t('Tastează beneficiul EN + Enter', 'Type EN benefit + Enter'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(6),

                                                Forms\Components\RichEditor::make('meta.translations.product_description.hu')
                                                    ->label('🇭🇺 ' . $t('Descriere produs (HU)', 'Product description (HU)'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),
                                                Forms\Components\RichEditor::make('meta.translations.product_description.en')
                                                    ->label('🇬🇧 ' . $t('Descriere produs (EN)', 'Product description (EN)'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                Forms\Components\RichEditor::make('meta.translations.usage_terms.hu')
                                                    ->label('🇭🇺 ' . $t('Condiții utilizare (HU)', 'Usage terms (HU)'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),
                                                Forms\Components\RichEditor::make('meta.translations.usage_terms.en')
                                                    ->label('🇬🇧 ' . $t('Condiții utilizare (EN)', 'Usage terms (EN)'))
                                                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'bulletList', 'orderedList'])
                                                    ->dehydrated(true)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue')
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: Variante (durată/preț — Bărci 30m/1h, Sanii etc.) ──
                                                Forms\Components\Repeater::make('meta.variants')
                                                    ->label($t('Variante (durată / preț)', 'Variants (duration / price)'))
                                                    ->helperText($t('Aceeași entitate fizică, opțiuni diferite. Stocul rămâne partajat din capacitatea biletului — fiecare rezervare consumă 1 unitate indiferent de durată.', 'Same physical resource, different options. Stock stays shared from ticket capacity — each reservation consumes 1 unit regardless of duration.'))
                                                    ->schema([
                                                        Forms\Components\TextInput::make('id')
                                                            ->label($t('ID (slug)', 'ID (slug)'))
                                                            ->placeholder(__('30m, 1h, 1zi'))
                                                            ->maxLength(32)
                                                            ->helperText($t('Identificator stabil — folosit la check-in/raportare. Doar litere mici, cifre, liniuțe.', 'Stable identifier — used in check-in/reporting. Lowercase, digits, dashes only.'))
                                                            ->columnSpan(3),
                                                        Forms\Components\TextInput::make('label')
                                                            ->label($t('Etichetă afișată', 'Display label'))
                                                            ->placeholder($t('30 minute', '30 minutes'))
                                                            ->required()
                                                            ->maxLength(80)
                                                            ->columnSpan(4),
                                                        Forms\Components\TextInput::make('duration_minutes')
                                                            ->label($t('Durată (min)', 'Duration (min)'))
                                                            ->numeric()
                                                            ->minValue(1)
                                                            ->maxValue(10080)
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('price')
                                                            ->label($t('Preț (RON)', 'Price (RON)'))
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->step(0.01)
                                                            ->required()
                                                            ->columnSpan(3),
                                                    ])
                                                    ->columns(12)
                                                    ->reorderable(true)
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->itemLabel(fn (array $state) => ($state['label'] ?? '—') . (isset($state['price']) ? ' · ' . $state['price'] . ' RON' : ''))
                                                    ->addActionLabel($t('+ Adaugă variantă', '+ Add variant'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),

                                                // ── F3: Slot-uri pe oră (Vaporașe etc.) ──
                                                Forms\Components\Placeholder::make('slots_section_header')
                                                    ->hiddenLabel()
                                                    ->content(new HtmlString('<div style="border-top:1px solid #e5e7eb;padding-top:12px;margin-top:8px"><div style="font-weight:600;font-size:13px;color:#374151">🕐 Slot-uri pe oră (booking pe interval)</div><div style="font-size:11px;color:#6b7280;margin-top:2px">Pentru produse cu curse repetitive (vaporașe, ghidaj).</div></div>'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),
                                                Forms\Components\Toggle::make('meta.slots_config.enabled')
                                                    ->label($t('Activează booking pe slot-uri', 'Enable slot-based booking'))
                                                    ->live()
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),
                                                Forms\Components\TextInput::make('meta.slots_config.first_slot')
                                                    ->label($t('Prima cursă', 'First slot'))
                                                    ->placeholder('09:00')
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('meta.slots_config.last_slot')
                                                    ->label($t('Ultima cursă', 'Last slot'))
                                                    ->placeholder('18:00')
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('meta.slots_config.interval_minutes')
                                                    ->label($t('Interval (min)', 'Interval (min)'))
                                                    ->numeric()
                                                    ->minValue(5)
                                                    ->default(30)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('meta.slots_config.duration_minutes')
                                                    ->label($t('Durată cursă (min)', 'Slot duration (min)'))
                                                    ->numeric()
                                                    ->minValue(5)
                                                    ->default(30)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('meta.slots_config.capacity_per_slot')
                                                    ->label($t('Capacitate / cursă', 'Capacity / slot'))
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->default(14)
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(6),
                                                Forms\Components\Select::make('meta.slots_config.unit_pricing')
                                                    ->label($t('Vânzare', 'Pricing'))
                                                    ->options([
                                                        'per_person' => $t('Per persoană', 'Per person'),
                                                        'per_slot' => $t('Per cursă', 'Per slot'),
                                                    ])
                                                    ->default('per_person')
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.slots_config.enabled'))
                                                    ->columnSpan(6),

                                                // ── F5: Inventar fizic (lock pe interval — Bărci etc.) ──
                                                Forms\Components\Placeholder::make('physical_inventory_section_header')
                                                    ->hiddenLabel()
                                                    ->content(new HtmlString('<div style="border-top:1px solid #e5e7eb;padding-top:12px;margin-top:8px"><div style="font-weight:600;font-size:13px;color:#374151">🔒 Inventar fizic (lock pe interval)</div><div style="font-size:11px;color:#6b7280;margin-top:2px">Pentru unități fizice (bărci, kayak-uri). O unitate nu poate fi rezervată în intervale care se suprapun.</div></div>'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),
                                                Forms\Components\Toggle::make('meta.physical_inventory.enabled')
                                                    ->label($t('Activează inventory pe interval', 'Enable interval inventory'))
                                                    ->live()
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity']))
                                                    ->columnSpan(12),
                                                Forms\Components\TextInput::make('meta.physical_inventory.count')
                                                    ->label($t('Număr unități fizice', 'Physical unit count'))
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->default(10)
                                                    ->helperText($t('ex: 10 bărci', 'e.g. 10 boats'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity'])
                                                        && (bool) $get('meta.physical_inventory.enabled'))
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: Add-ons (opționale, ex: Sanii cu tractare extra) ──
                                                Forms\Components\Repeater::make('meta.addons')
                                                    ->label($t('Add-ons opționale', 'Optional add-ons'))
                                                    ->helperText($t('Servicii opționale legate de acest produs. Ex: "Tractare suplimentară" la sanii. "Incluse" = câte sunt gratuite per bilet cumpărat (calculate real, nu doar marketing).', 'Optional services tied to this product. e.g. "Extra tow" for sleds. "Included" = how many are free per ticket purchased (real calculation, not just marketing).'))
                                                    ->schema([
                                                        Forms\Components\TextInput::make('id')
                                                            ->label($t('ID (slug)', 'ID (slug)'))
                                                            ->placeholder('tractare-extra')
                                                            ->maxLength(32)
                                                            ->columnSpan(3),
                                                        Forms\Components\TextInput::make('label')
                                                            ->label($t('Etichetă afișată', 'Display label'))
                                                            ->placeholder($t('Tractare suplimentară', 'Extra tow'))
                                                            ->required()
                                                            ->maxLength(80)
                                                            ->columnSpan(4),
                                                        Forms\Components\TextInput::make('price')
                                                            ->label($t('Preț / buc (RON)', 'Price / unit (RON)'))
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->step(0.01)
                                                            ->required()
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('included_qty')
                                                            ->label($t('Incluse / bilet', 'Included / ticket'))
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->default(0)
                                                            ->helperText($t('Gratuite per bilet', 'Free per ticket'))
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('max_per_unit')
                                                            ->label($t('Max plătite / bilet', 'Max paid / ticket'))
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->default(5)
                                                            ->helperText($t('Suplimentar la incluse', 'On top of included'))
                                                            ->columnSpan(2),
                                                    ])
                                                    ->columns(12)
                                                    ->reorderable(true)
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->addActionLabel($t('+ Adaugă add-on', '+ Add add-on'))
                                                    ->itemLabel(fn (array $state) => ($state['label'] ?? '—') . (isset($state['price']) ? ' · ' . $state['price'] . ' RON' : '') . (!empty($state['included_qty']) ? ' (' . $state['included_qty'] . ' incluse)' : ''))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && in_array(($get('service_category') ?: 'access'), ['rental', 'activity', 'access']))
                                                    ->columnSpan(12),

                                                // ── Leisure Venue: Conținut pachet (pentru service_category=package) ──
                                                Forms\Components\Repeater::make('meta.package_outputs')
                                                    ->label($t('Conține (componente pachet)', 'Includes (package components)'))
                                                    ->helperText($t('Pachetul emite automat aceste bilete la cumpărare. Prețul de mai sus este fix (manual) — afișajul public calculează economiile fata de suma componentelor.', 'Package auto-issues these tickets at checkout. Price above is manual — public display calculates savings vs sum of components.'))
                                                    ->schema([
                                                        Forms\Components\Select::make('ticket_type_id')
                                                            ->label($t('Produs component', 'Component product'))
                                                            ->options(function (SGet $get) {
                                                                $repeaterPath = '../../';
                                                                $eventId = $get($repeaterPath . 'id');
                                                                if (!$eventId) return [];
                                                                return \App\Models\TicketType::query()
                                                                    ->where('event_id', $eventId)
                                                                    ->where(function ($q) {
                                                                        $q->whereNull('service_category')
                                                                          ->orWhere('service_category', '!=', 'package');
                                                                    })
                                                                    ->pluck('name', 'id')
                                                                    ->mapWithKeys(fn ($name, $id) => [
                                                                        $id => (is_array($name) ? ($name['ro'] ?? reset($name)) : $name) ?: ('TT #' . $id),
                                                                    ]);
                                                            })
                                                            ->required()
                                                            ->reactive()
                                                            ->columnSpan(5),
                                                        Forms\Components\TextInput::make('variant_id')
                                                            ->label($t('Variantă (opțional)', 'Variant (optional)'))
                                                            ->placeholder($t('ex: 1h (lasă gol = preț de bază)', 'e.g. 1h (empty = base price)'))
                                                            ->maxLength(32)
                                                            ->helperText($t('Slug-ul variantei (din meta.variants ale componentului)', 'Variant slug from component meta.variants'))
                                                            ->columnSpan(4),
                                                        Forms\Components\TextInput::make('qty')
                                                            ->label($t('Cantitate', 'Quantity'))
                                                            ->numeric()
                                                            ->minValue(1)
                                                            ->default(1)
                                                            ->required()
                                                            ->columnSpan(3),
                                                    ])
                                                    ->columns(12)
                                                    ->reorderable(true)
                                                    ->collapsible()
                                                    ->addActionLabel($t('+ Adaugă component', '+ Add component'))
                                                    ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') === 'leisure_venue'
                                                        && ($get('service_category') === 'package'))
                                                    ->columnSpan(12),
                                            ])
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 2: Prețuri per reprezentație (collapsible, collapsed) ──
                                        SC\Section::make($t('Prețuri per reprezentație', 'Prices per performance'))
                                            ->visible(fn (SGet $get) => $get('../../duration_mode') === 'multi_day' && $get('../../has_per_performance_pricing'))
                                            ->schema([
                                                Forms\Components\Placeholder::make('perf_prices_hint')
                                                    ->hiddenLabel()
                                                    ->content(function (\Livewire\Component $livewire) use ($t) {
                                                        $eventId = $livewire->record?->id ?? null;
                                                        if (!$eventId) {
                                                            return new HtmlString('<p class="text-sm text-amber-600 dark:text-amber-400">' . $t('Salvează evenimentul mai întâi pentru a configura prețurile per reprezentație.', 'Save the event first to configure prices per performance.') . '</p>');
                                                        }
                                                        $count = \App\Models\Performance::where('event_id', $eventId)->count();
                                                        if ($count === 0) {
                                                            return new HtmlString('<p class="text-sm text-amber-600 dark:text-amber-400">' . $t('Salvează evenimentul pentru a genera reprezentațiile din tab-ul Program, apoi revino aici.', 'Save the event to generate performances from the Program tab, then come back here.') . '</p>');
                                                        }
                                                        return '';
                                                    }),
                                                Forms\Components\Repeater::make('meta.performance_prices')
                                                    ->label($t('Prețuri per reprezentare', 'Prices per performance'))
                                                    ->visible(fn (\Livewire\Component $livewire) => $livewire->record && \App\Models\Performance::where('event_id', $livewire->record->id)->exists())
                                                    ->schema([
                                                        Forms\Components\Select::make('perf_id')
                                                            ->hiddenLabel()
                                                            ->placeholder($t('Alege reprezentarea...', 'Choose performance...'))
                                                            ->options(function (SGet $get, \Livewire\Component $livewire) {
                                                                $eventId = $livewire->record?->id ?? null;

                                                                // Try Performance records first
                                                                if ($eventId) {
                                                                    $performances = \App\Models\Performance::where('event_id', $eventId)
                                                                        ->where(fn ($q) => $q->where('status', 'active')->orWhereNull('status'))
                                                                        ->orderBy('starts_at')
                                                                        ->get();

                                                                    if ($performances->isNotEmpty()) {
                                                                        return $performances->mapWithKeys(fn ($p) => [
                                                                            $p->id => $p->starts_at->format('D, d M Y · H:i')
                                                                        ])->toArray();
                                                                    }
                                                                }

                                                                // Fallback: build options from multi_slots JSON (before first save)
                                                                $multiSlots = $get('../../multi_slots') ?? [];
                                                                if (!empty($multiSlots)) {
                                                                    $options = [];
                                                                    foreach ($multiSlots as $idx => $slot) {
                                                                        $date = $slot['date'] ?? null;
                                                                        if (!$date) continue;
                                                                        $startTime = $slot['start_time'] ?? '00:00';
                                                                        $label = \Carbon\Carbon::parse("{$date} {$startTime}")->format('D, d M Y · H:i');
                                                                        $options["slot_{$idx}"] = $label;
                                                                    }
                                                                    return $options;
                                                                }

                                                                return [];
                                                            })
                                                            ->disableOptionWhen(function (string $value, SGet $get, $component) {
                                                                $currentPerfId = $get('perf_id');
                                                                // Get the full state path and derive the repeater path
                                                                $statePath = $component->getStatePath();
                                                                // statePath: data.ticketTypes.record-XXX.meta.performance_prices.UUID.perf_id
                                                                // We need: data.ticketTypes.record-XXX.meta.performance_prices
                                                                $repeaterPath = preg_replace('/\.[^.]+\.perf_id$/', '', $statePath);
                                                                $allItems = data_get($component->getLivewire()->data, str_replace('data.', '', $repeaterPath), []);
                                                                $usedIds = collect($allItems)->pluck('perf_id')->filter()->map(fn ($v) => (string) $v)->toArray();
                                                                if ((string) $value === (string) $currentPerfId) return false;
                                                                return in_array((string) $value, $usedIds);
                                                            })
                                                            ->required()
                                                            ->searchable()
                                                            ->live()
                                                            ->columnSpan(3),
                                                        Forms\Components\TextInput::make('price')
                                                            ->hiddenLabel()
                                                            ->numeric()
                                                            ->step(0.01)
                                                            ->placeholder($t('Preț', 'Price'))
                                                            ->columnSpan(1),
                                                        Forms\Components\TextInput::make('stock')
                                                            ->hiddenLabel()
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->placeholder($t('Stoc (gol = stoc tip bilet)', 'Stock (empty = ticket type stock)'))
                                                            ->columnSpan(1),
                                                        Forms\Components\TextInput::make('series_start')
                                                            ->hiddenLabel()
                                                            ->placeholder(__('Serie start'))
                                                            ->disabled()
                                                            ->dehydrated(true)
                                                            ->extraAttributes(['style' => 'font-family:monospace;font-size:9px;'])
                                                            ->columnSpan(2),
                                                        Forms\Components\TextInput::make('series_end')
                                                            ->hiddenLabel()
                                                            ->placeholder(__('Serie end'))
                                                            ->disabled()
                                                            ->dehydrated(true)
                                                            ->extraAttributes(['style' => 'font-family:monospace;font-size:9px;'])
                                                            ->columnSpan(2),
                                                    ])
                                                    ->columns(9)
                                                    ->grid(1)
                                                    ->itemLabel(fn () => null)
                                                    ->addActionLabel($t('+ Adaugă preț', '+ Add price'))
                                                    ->defaultItems(0)
                                                    ->reorderable(false)
                                                    ->extraAttributes(['class' => 'perf-prices-compact'])
                                                    ->columnSpan(12),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Bilet gratuit cu cod promo: hidden 0-lei type unlocked on the event page ──
                                        SC\Section::make($t('🎁 Bilet gratuit cu cod promo', '🎁 Free ticket with promo code'))
                                            ->description($t(
                                                'Bilet gratuit, ascuns pe site, deblocat pe pagina evenimentului cu codul promo. Se acordă doar împreună cu un bilet plătit.',
                                                'Free ticket, hidden on the site, unlocked on the event page with the promo code. Granted only together with a paid ticket.'
                                            ))
                                            ->schema([
                                                Forms\Components\TextInput::make('meta.free_with_code.code')
                                                    ->label($t('Cod promo', 'Promo code'))
                                                    ->placeholder($t('gol = bilet normal', 'empty = normal ticket'))
                                                    ->helperText($t('Litere, cifre, cratimă (3–30). Evită O/0 și I/1. Golirea codului face biletul vizibil tuturor.', 'Letters, digits, dash (3–30). Clearing the code makes the ticket public.'))
                                                    ->maxLength(30)
                                                    ->regex('/^[A-Za-z0-9-]{3,30}$/')
                                                    ->validationMessages(['regex' => 'Codul: 3–30 caractere, doar litere, cifre și cratimă.'])
                                                    ->dehydrateStateUsing(fn ($state) => filled($state) ? strtoupper(trim($state)) : null)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                        if (filled($state)) {
                                                            static::applyFreeCodeDefaults(strtoupper(trim($state)), $set, $get);
                                                        }
                                                    })
                                                    ->suffixAction(
                                                        Action::make('generateFreeCode')
                                                            ->icon('heroicon-m-sparkles')
                                                            ->tooltip($t('Generează cod', 'Generate code'))
                                                            ->action(function (SSet $set, SGet $get) {
                                                                // Digits 2–9 only: no 0/O or 1/I mix-ups on paper.
                                                                $digits = '';
                                                                for ($i = 0; $i < 4; $i++) {
                                                                    $digits .= random_int(2, 9);
                                                                }
                                                                static::applyFreeCodeDefaults('FAMILIE' . $digits, $set, $get);
                                                            })
                                                    )
                                                    ->rules([
                                                        fn (SGet $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                                            if (!filled($value)) {
                                                                return;
                                                            }
                                                            if ((float) ($get('price_max') ?: 0) > 0) {
                                                                $fail('Biletul gratuit cu cod trebuie să aibă prețul 0.');
                                                            }
                                                            $sameCode = collect($get('../../ticketTypes') ?? [])
                                                                ->filter(fn ($i) => strtoupper(trim((string) ($i['meta']['free_with_code']['code'] ?? ''))) === strtoupper(trim((string) $value)))
                                                                ->count();
                                                            if ($sameCode > 1) {
                                                                $fail('Același cod e folosit de două tipuri de bilet la acest eveniment.');
                                                            }
                                                        },
                                                    ])
                                                    ->columnSpan(5),
                                                Forms\Components\Toggle::make('meta.free_with_code.enabled')
                                                    ->label($t('Cod activ', 'Code active'))
                                                    ->default(true)
                                                    ->formatStateUsing(fn ($state) => $state ?? true)
                                                    ->helperText($t('Oprit = codul nu mai funcționează; biletele emise rămân valabile, biletul rămâne ascuns.', 'Off = the code stops working; issued tickets stay valid.'))
                                                    ->visible(fn (SGet $get) => filled($get('meta.free_with_code.code')))
                                                    ->columnSpan(7),
                                                Forms\Components\Select::make('meta.free_with_code.trigger_ticket_type_ids')
                                                    ->label($t('Se acordă la cumpărarea', 'Granted when buying'))
                                                    ->multiple()
                                                    ->options(fn (SGet $get) => static::paidSiblingTicketTypeOptions($get('../../ticketTypes')))
                                                    ->placeholder($t('Oricare bilet plătit', 'Any paid ticket'))
                                                    ->visible(fn (SGet $get) => filled($get('meta.free_with_code.code')))
                                                    ->columnSpan(6),
                                                // Virtual key, folded into max_per_order on save by
                                                // foldFreeMaxPerOrder() (checkout + event page read
                                                // max_per_order as the free-ticket cap). Must NOT share the
                                                // max_per_order state path with the general input (hidden
                                                // meanwhile): two fields on one path saved it as NULL.
                                                Forms\Components\Select::make('free_max_per_order')
                                                    ->label($t('Max. bilete gratuite / comandă', 'Max free tickets / order'))
                                                    ->options(array_combine(range(1, 10), range(1, 10)))
                                                    ->selectablePlaceholder(false)
                                                    ->afterStateHydrated(function ($component, SGet $get) {
                                                        $current = (int) ($get('max_per_order') ?: 0);
                                                        $component->state($current >= 1 && $current <= 10 ? $current : 3);
                                                    })
                                                    ->helperText($t('Câte bilete gratuite poate alege cumpărătorul într-o comandă.', 'How many free tickets the buyer can pick per order.'))
                                                    ->visible(fn (SGet $get) => filled($get('meta.free_with_code.code')))
                                                    ->columnSpan(6),
                                                Forms\Components\Placeholder::make('free_with_code_issued')
                                                    ->hiddenLabel()
                                                    ->content(function (SGet $get) {
                                                        $issued = 0;
                                                        if ($id = $get('id')) {
                                                            $issued = \App\Models\Ticket::where('ticket_type_id', $id)
                                                                ->where(fn ($q) => $q->where('is_cancelled', false)->orWhereNull('is_cancelled'))
                                                                ->whereHas('order', fn ($q) => $q->whereIn('status', ['paid', 'confirmed', 'completed', 'partially_refunded']))
                                                                ->count();
                                                        }
                                                        return "Bilete gratuite emise până acum: {$issued}";
                                                    })
                                                    ->visible(fn (SGet $get) => filled($get('meta.free_with_code.code')))
                                                    ->columnSpan(12),
                                            ])
                                            ->visible(fn (SGet $get) => ($get('../../display_template') ?? 'standard') !== 'leisure_venue')
                                            ->collapsible()
                                            ->collapsed(fn (SGet $get) => !filled($get('meta.free_with_code.code')))
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 3: Comision personalizat (collapsible, collapsed) ──
                                        SC\Section::make($t('Comision personalizat', 'Custom commission'))
                                            ->schema([
                                                Forms\Components\Select::make('commission_type')
                                                    ->label($t('Tip comision', 'Commission type'))
                                                    ->inlineLabel($il)
                                                    ->options([
                                                        'inherit' => $t('Moștenește setările', 'Inherit settings'),
                                                        'percentage' => $t('Procentual', 'Percentage'),
                                                        'fixed' => $t('Fix', 'Fixed'),
                                                        'both' => $t('Procentual + Fix', 'Percentage + Fixed'),
                                                    ])
                                                    ->default('inherit')
                                                    ->formatStateUsing(fn ($state) => $state ?: 'inherit')
                                                    ->dehydrateStateUsing(fn ($state) => $state === 'inherit' ? null : $state)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get, $component) use ($marketplace) {
                                                        // Pre-fill with the ORGANIZER's inherited defaults (not the
                                                        // marketplace default) so switching away from "Moștenește"
                                                        // starts from what was actually being applied.
                                                        $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                        if ($state === 'percentage' || $state === 'both') {
                                                            $set('commission_rate', $inh['rate']);
                                                            $set('commission_mode', $inh['mode']);
                                                        }
                                                        if ($state === 'fixed' || $state === 'both') {
                                                            $set('commission_mode', $inh['mode']);
                                                        }
                                                    })
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('commission_rate')
                                                    ->label($t('Procent %', 'Rate %'))
                                                    ->inlineLabel($il)
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->maxValue(100)
                                                    ->step(0.01)
                                                    ->placeholder(function (SGet $get) use ($marketplace) {
                                                        $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                        return rtrim(rtrim(number_format($inh['rate'], 2), '0'), '.') . '%';
                                                    })
                                                    ->visible(fn (SGet $get) => in_array($get('commission_type'), ['percentage', 'both']))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('commission_fixed')
                                                    ->label($t('Sumă fixă', 'Fixed amount'))
                                                    ->inlineLabel($il)
                                                    ->numeric()
                                                    // Floor guard: when the organizer has a
                                                    // commission floor enabled, the fixed amount
                                                    // per ticket cannot dip below that floor.
                                                    // Prevents the "operator sets fix 2 lei but
                                                    // organizer floor is 2.5 → sales charge 2.5"
                                                    // silent divergence seen on event 4744 tt 12000
                                                    // (2026-08-22).
                                                    // A custom rule instead of minValue(): type "Fix" with
                                                    // amount 0 is the explicit "no commission, no floor" opt-out
                                                    // (TicketType::allowsCommissionFloor), so 0 must stay saveable.
                                                    ->minValue(0)
                                                    ->rules([
                                                        fn (SGet $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get, $marketplace, $t) {
                                                            // Free-with-code tickets: the fixed fee is AmBilet's call
                                                            // (0 or e.g. 2 lei) — the organizer floor doesn't apply to 0-lei tickets.
                                                            if (filled($get('meta.free_with_code.code'))) {
                                                                return;
                                                            }
                                                            if ($get('commission_type') === 'fixed' && (float) $value === 0.0) {
                                                                return;
                                                            }
                                                            $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                            if ($inh['floor_active'] && $inh['fixed'] > 0 && (float) $value < $inh['fixed']) {
                                                                $fixedStr = number_format($inh['fixed'], 2);
                                                                $cur = $marketplace?->currency ?? 'RON';
                                                                $fail($t(
                                                                    "Floor comision activ: minim $fixedStr $cur/bilet (sau 0 la tipul Fix, pentru bilet fără comision).",
                                                                    "Commission floor active: min $fixedStr $cur/ticket (or 0 on the Fixed type, for a ticket without commission)."
                                                                ));
                                                            }
                                                        },
                                                    ])
                                                    ->step(0.01)
                                                    ->placeholder('2.00')
                                                    ->suffix($marketplace?->currency ?? 'RON')
                                                    ->visible(fn (SGet $get) => in_array($get('commission_type'), ['fixed', 'both']))
                                                    ->columnSpan(3),
                                                Forms\Components\Select::make('commission_mode')
                                                    ->label($t('Mod comision', 'Commission mode'))
                                                    ->inlineLabel($il)
                                                    ->options([
                                                        'included' => $t('Inclus în preț', 'Included in price'),
                                                        'added_on_top' => $t('Adăugat la preț', 'Added on top'),
                                                    ])
                                                    ->placeholder(function (SGet $get) use ($marketplace, $t) {
                                                        $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                        return in_array($inh['mode'], ['added_on_top', 'on_top'], true) ? $t('Adăugat', 'Added') : $t('Inclus', 'Included');
                                                    })
                                                    // Only a real override (percentage/fixed/both) exposes the mode
                                                    // selector. On "Moștenește" the mode is inherited from the
                                                    // organizer and any value here would be ignored at calc time,
                                                    // so we hide it and show the read-only inherited line instead.
                                                    ->visible(fn (SGet $get) => in_array($get('commission_type'), ['percentage', 'fixed', 'both']))
                                                    ->columnSpan(3),

                                                // Read-only transparency line: shows exactly what a
                                                // "Moștenește" ticket type resolves to (organizer → marketplace)
                                                // and whether the organizer commission floor is active. Purely
                                                // informational — the real computation lives in the services.
                                                Forms\Components\Placeholder::make('commission_inherit_info')
                                                    ->hiddenLabel()
                                                    ->content(function (SGet $get) use ($marketplace, $t) {
                                                        $type = $get('commission_type');
                                                        $isInherit = empty($type) || $type === 'inherit';
                                                        $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                        $modeLabel = in_array($inh['mode'], ['added_on_top', 'on_top'], true)
                                                            ? $t('Adăugat la preț', 'Added on top')
                                                            : $t('Inclus în preț', 'Included in price');
                                                        $rateStr = rtrim(rtrim(number_format($inh['rate'], 2), '0'), '.');
                                                        $cur = $marketplace?->currency ?? 'RON';
                                                        $lines = [];
                                                        if ($isInherit) {
                                                            $src = $inh['source'] === 'organizer' ? $t('organizator, conform contract', 'organizer, per contract') : $t('marketplace', 'marketplace');
                                                            $lines[] = $t("Moștenit de la $src: $rateStr% · $modeLabel", "Inherited from $src: $rateStr% · $modeLabel");
                                                        }
                                                        if ($inh['floor_active'] && $inh['fixed'] > 0) {
                                                            $fixedStr = number_format($inh['fixed'], 2);
                                                            $lines[] = $type === 'fixed'
                                                                ? $t("Floor comision activ: minim $fixedStr $cur/bilet · Sumă fixă 0 = bilet fără comision (floor-ul nu se aplică)", "Commission floor active: min $fixedStr $cur/ticket · Fixed amount 0 = ticket without commission (floor not applied)")
                                                                : $t("Floor comision activ: minim $fixedStr $cur/bilet", "Commission floor active: min $fixedStr $cur/ticket");
                                                        }
                                                        if (empty($lines)) {
                                                            return null;
                                                        }
                                                        // Floor line renders red so it visually
                                                        // matches the numeric-min blocker on
                                                        // commission_fixed above — the operator
                                                        // sees the same constraint before and
                                                        // after they try to save. Inheritance
                                                        // line stays gray.
                                                        $floorActive = $inh['floor_active'] && $inh['fixed'] > 0;
                                                        $baseColor = $floorActive ? '#dc2626' : '#6b7280';
                                                        return new HtmlString('<span style="color:' . $baseColor . ';font-size:0.78rem;line-height:1.4;font-weight:500;">' . implode('<br>', array_map('e', $lines)) . '</span>');
                                                    })
                                                    ->visible(function (SGet $get) use ($marketplace) {
                                                        $type = $get('commission_type');
                                                        $isInherit = empty($type) || $type === 'inherit';
                                                        $inh = static::resolveInheritedCommission($get('../../marketplace_organizer_id'), $marketplace);
                                                        return $isInherit || ($inh['floor_active'] && $inh['fixed'] > 0);
                                                    })
                                                    ->columnSpan(12),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 4: Condiții & Beneficii (collapsible, collapsed) ──
                                        SC\Section::make($t('Condiții & Beneficii', 'Perks & Conditions'))
                                            ->visible(fn (SGet $get) => (bool) $get('../../enable_ticket_perks'))
                                            ->schema([
                                                Forms\Components\Repeater::make('perks')
                                                    ->label($t('Condiții / Beneficii', 'Perks / Conditions'))
                                                    ->simple(
                                                        Forms\Components\TextInput::make('text')
                                                            ->placeholder($t('ex: Include acces la zona VIP', 'e.g. Includes VIP area access'))
                                                            ->required()
                                                    )
                                                    ->defaultItems(0)
                                                    ->addActionLabel($t('Adaugă condiție / beneficiu', 'Add perk / condition'))
                                                    ->reorderable()
                                                    ->columnSpan(12),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 5: Disponibilitate (collapsible, collapsed) ──
                                        SC\Section::make($t('Disponibilitate', 'Availability'))
                                            ->schema([
                                                Forms\Components\Toggle::make('is_active')
                                                    ->label($t('Activ', 'Active'))
                                                    ->default(true)
                                                    ->columnSpan(2),
                                                Forms\Components\DateTimePicker::make('scheduled_at')
                                                    ->label($t('Programează activare', 'Schedule Activation'))
                                                    ->inlineLabel($il)
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Când acest tip de bilet ar trebui să devină automat activ', 'When this ticket type should automatically become active'))
                                                    ->native(true)
                                                    ->seconds(false)
                                                    ->extraInputAttributes(['lang' => 'ro-RO'])
                                                    ->columnSpan(3),
                                                Forms\Components\DateTimePicker::make('active_until')
                                                    ->label($t('Activ până la', 'Active until'))
                                                    ->inlineLabel($il)
                                                    ->native(true)
                                                    ->seconds(false)
                                                    ->extraInputAttributes(['lang' => 'ro-RO'])
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Când se atinge această dată, tipul de bilet va fi marcat ca sold out, chiar dacă mai sunt bilete în stoc.', 'When this date is reached, the ticket type will be marked as sold out, even if there are still tickets in stock.'))
                                                    ->columnSpan(3),
                                                Forms\Components\Toggle::make('autostart_when_previous_sold_out')
                                                    ->label($t('Autostart când precedentul e sold out', 'Autostart when previous sold out'))
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Activează automat când tipurile de bilete anterioare ajung la capacitate 0', 'Activate automatically when previous ticket types reach 0 capacity'))
                                                    ->columnSpan(4),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 6: Reducere (collapsible, collapsed) ──
                                        SC\Section::make($t('Reducere', 'Discount'))
                                            ->schema([
                                                Forms\Components\Toggle::make('has_sale')
                                                    ->label($t('Activează reducere', 'Enable Sale Discount'))
                                                    ->live()
                                                    // No partiallyRenderAfterStateUpdated() — sibling
                                                    // fields (price, discount_percent, sales_start_at,
                                                    // sales_end_at, sale_stock) use visible(fn => $get('has_sale')),
                                                    // so toggling the switch must re-render the whole
                                                    // section so those closures re-evaluate. Without
                                                    // this the conditional fields never appear for a
                                                    // ticket type that has no pre-existing sale data,
                                                    // and the toggle silently reverts on refresh
                                                    // because dehydrated(false) means the toggle
                                                    // state is rebuilt from data fields that the
                                                    // user could never fill in.
                                                    ->default(false)
                                                    ->dehydrated(false)
                                                    ->afterStateHydrated(function ($state, SSet $set, SGet $get) {
                                                        $hasSaleData = $get('price') || $get('discount_percent') || $get('sales_start_at') || $get('sales_end_at') || $get('sale_stock');
                                                        if ($hasSaleData) {
                                                            $set('has_sale', true);
                                                        }
                                                    })
                                                    ->afterStateUpdated(function ($state, SSet $set) {
                                                        if (!$state) {
                                                            // Clear all sale-related fields when toggle is disabled
                                                            $set('price', null);
                                                            $set('sale_price_cents', null);
                                                            $set('discount_percent', null);
                                                            $set('sales_start_at', null);
                                                            $set('sales_end_at', null);
                                                            $set('sale_stock', null);
                                                        }
                                                    })
                                                    ->columnSpan(12),

                                                Forms\Components\TextInput::make('price')
                                                    ->label($t('Preț promoțional', 'Sale price'))
                                                    ->inlineLabel($il)
                                                    ->placeholder($t('lasă gol dacă nu e reducere', 'leave empty if no sale'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->suffix($marketplace?->currency ?? 'RON')
                                                    ->live(onBlur: true)
                                                    ->skipRenderAfterStateUpdated()
                                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                        $price = (float) ($get('price_max') ?: 0);
                                                        $sale = $state !== null && $state !== '' ? (float)$state : null;
                                                        if ($price > 0 && $sale) {
                                                            $d = round((1 - ($sale / $price)) * 100, 2);
                                                            $set('discount_percent', max(0, min(100, $d)));
                                                        } else {
                                                            $set('discount_percent', null);
                                                        }
                                                    })
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(3),
                                                Forms\Components\TextInput::make('discount_percent')
                                                    ->label($t('Reducere %', 'Discount %'))
                                                    ->inlineLabel($il)
                                                    ->placeholder($t('ex: 20', 'e.g. 20'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->maxValue(100)
                                                    ->live(onBlur: true)
                                                    ->skipRenderAfterStateUpdated()
                                                    ->formatStateUsing(function ($state, SGet $get) {
                                                        if ($state !== null && $state !== '') {
                                                            return $state;
                                                        }
                                                        $priceMax = (float) ($get('price_max') ?: 0);
                                                        $salePrice = $get('price');
                                                        if ($priceMax > 0 && $salePrice !== null && $salePrice !== '') {
                                                            $sale = (float) $salePrice;
                                                            return round((1 - ($sale / $priceMax)) * 100, 2);
                                                        }
                                                        return null;
                                                    })
                                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                        $price = (float) ($get('price_max') ?: 0);
                                                        if ($price <= 0) return;
                                                        if ($state === null || $state === '') {
                                                            $set('price', null);
                                                            return;
                                                        }
                                                        $disc = max(0, min(100, (float)$state));
                                                        $set('price', round($price * (1 - $disc/100), 2));
                                                    })
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(3),
                                                Forms\Components\DateTimePicker::make('sales_start_at')
                                                    ->label($t('Început reducere', 'Sale starts'))
                                                    ->inlineLabel($il)
                                                    ->native(true)
                                                    ->seconds(false)
                                                    ->extraInputAttributes(['lang' => 'ro-RO'])
                                                    ->live(onBlur: true)
                                                    ->skipRenderAfterStateUpdated()
                                                    ->afterStateUpdated(function ($state, SSet $set) {
                                                        if (!$state) return;

                                                        $selectedDate = Carbon::parse($state);
                                                        $now = Carbon::now();

                                                        if ($selectedDate->isToday() && $selectedDate->format('H:i') === '00:00') {
                                                            $newTime = $now->copy()->addMinutes(5 - ($now->minute % 5))->second(0);
                                                            $set('sales_start_at', $newTime->format('Y-m-d H:i'));
                                                        }
                                                        elseif ($selectedDate->lt($now)) {
                                                            $newTime = $now->copy()->addMinutes(5 - ($now->minute % 5))->second(0);
                                                            $set('sales_start_at', $newTime->format('Y-m-d H:i'));
                                                        }
                                                    })
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(3),
                                                Forms\Components\DateTimePicker::make('sales_end_at')
                                                    ->label($t('Sfârșit reducere', 'Sale ends'))
                                                    ->inlineLabel($il)
                                                    ->native(true)
                                                    ->seconds(false)
                                                    ->extraInputAttributes(['lang' => 'ro-RO'])
                                                    ->live(onBlur: true)
                                                    ->skipRenderAfterStateUpdated()
                                                    ->afterStateUpdated(function ($state, SSet $set, SGet $get) {
                                                        if ($state && !$get('description')) {
                                                            $date = Carbon::parse($state)->format('d.m.Y');
                                                            $set('description', "Reducere până la {$date}");
                                                        }
                                                    })
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(3),

                                                Forms\Components\Radio::make(\App\Support\TicketTypeSaleEnd::FIELD)
                                                    ->label($t('După expirarea reducerii', 'After the sale ends'))
                                                    ->options(\App\Support\TicketTypeSaleEnd::options())
                                                    ->descriptions(\App\Support\TicketTypeSaleEnd::descriptions())
                                                    ->afterStateHydrated(fn ($component, SGet $get) => $component->state(\App\Support\TicketTypeSaleEnd::resolve([
                                                        'sales_end_at' => $get('sales_end_at'),
                                                        'active_until' => $get('active_until'),
                                                    ])))
                                                    ->required(fn (SGet $get) => filled($get('sales_end_at')))
                                                    ->validationMessages(['required' => $t('Alege ce se întâmplă cu biletul după expirarea reducerii.', 'Choose what happens to the ticket after the sale ends.')])
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(12),

                                                Forms\Components\TextInput::make('sale_stock')
                                                    ->label($t('Stoc reducere', 'Sale stock'))
                                                    ->inlineLabel($il)
                                                    ->placeholder($t('Nelimitat', 'Unlimited'))
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->nullable()
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Numărul de bilete disponibile la preț redus. Când se consumă stocul, oferta se închide automat.', 'Number of tickets available at discounted price. When stock runs out, the offer closes automatically.'))
                                                    ->visible(fn (SGet $get) => $get('has_sale'))
                                                    ->columnSpan(6),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 7: Reduceri la cantitate (collapsible, collapsed) ──
                                        SC\Section::make($t('Reduceri la cantitate', 'Bulk discounts'))
                                            ->schema([
                                                Forms\Components\Repeater::make('bulk_discounts')
                                                    ->label('')
                                                    ->hiddenLabel()
                                                    ->default([])
                                                    ->addActionLabel($t('+ Adaugă reducere', '+ Add discount'))
                                                    ->partiallyRenderAfterActionsCalled()
                                                    ->itemLabel(fn (array $state) => match($state['rule_type'] ?? null) {
                                                        'buy_x_get_y' => $t('Cumperi', 'Buy') . ' ' . ($state['buy_qty'] ?? '?') . ' → ' . $t('primești', 'get') . ' ' . ($state['get_qty'] ?? '?') . ' ' . $t('gratis', 'free'),
                                                        'buy_x_percent_off' => $t('Min', 'Min') . ' ' . ($state['min_qty'] ?? '?') . ' → ' . ($state['percent_off'] ?? '?') . '% off',
                                                        'amount_off_per_ticket' => $t('Min', 'Min') . ' ' . ($state['min_qty'] ?? '?') . ' → -' . ($state['amount_off'] ?? '?') . '/bilet',
                                                        'bundle_price' => ($state['min_qty'] ?? '?') . ' ' . $t('bilete', 'tickets') . ' = ' . ($state['bundle_total_price'] ?? '?'),
                                                        default => $t('Regulă nouă', 'New rule'),
                                                    })
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->persistCollapsed()
                                                    ->columns(12)
                                                    ->columnSpan(12)
                                                    ->schema([
                                                        Forms\Components\Select::make('rule_type')
                                                            ->label($t('Tip regulă', 'Rule type'))
                                                            ->options([
                                                                'buy_x_get_y' => $t('Cumperi X primești Y gratis', 'Buy X get Y free'),
                                                                'buy_x_percent_off' => $t('Cumperi X bilete → % reducere (în curând)', 'Buy X tickets → % off (coming soon)'),
                                                                'amount_off_per_ticket' => $t('Reducere pe bilet, min cantitate (în curând)', 'Amount off per ticket, min qty (coming soon)'),
                                                                'bundle_price' => $t('Preț pachet, X bilete la preț total (în curând)', 'Bundle price, X tickets for total (coming soon)'),
                                                            ])
                                                            // Only buy X get Y works at checkout for now; the rest stay
                                                            // listed (not selectable) so we know they're still to do.
                                                            // A rule already saved with one of them stays valid on save.
                                                            ->disableOptionWhen(fn (string $value, $state): bool => $value !== 'buy_x_get_y' && $value !== $state)
                                                            ->required()
                                                            ->columnSpan(4)
                                                            ->live()
                                                            // Re-render only the dependent fields, not the whole form
                                                            // (a full render collapses the ticket types).
                                                            ->partiallyRenderComponentsAfterStateUpdated(['bulk_rule_fields']),
                                                        SC\Group::make()
                                                            ->key('bulk_rule_fields')
                                                            ->columns(8)
                                                            ->columnSpan(8)
                                                            ->schema([
                                                                Forms\Components\TextInput::make('buy_qty')
                                                                    ->label($t('Cumperi', 'Buy'))
                                                                    ->integer()->minValue(1)
                                                                    ->required(fn ($get) => $get('rule_type') === 'buy_x_get_y')
                                                                    ->visible(fn ($get) => $get('rule_type') === 'buy_x_get_y')
                                                                    ->columnSpan(4),
                                                                Forms\Components\TextInput::make('get_qty')
                                                                    ->label($t('Primești gratis', 'Get free'))
                                                                    ->integer()->minValue(1)
                                                                    ->required(fn ($get) => $get('rule_type') === 'buy_x_get_y')
                                                                    ->visible(fn ($get) => $get('rule_type') === 'buy_x_get_y')
                                                                    ->helperText(fn ($get) => $get('rule_type') === 'buy_x_get_y'
                                                                        ? $t('Biletele gratuite se emit ca „Invitatie”, fără comision.', 'Free tickets are issued as "Invitatie", with no commission.')
                                                                        : null)
                                                                    ->columnSpan(4),
                                                                Forms\Components\TextInput::make('min_qty')
                                                                    ->label($t('Cantitate min', 'Min qty'))
                                                                    ->numeric()->minValue(1)
                                                                    ->visible(fn ($get) => in_array($get('rule_type'), ['buy_x_percent_off','amount_off_per_ticket','bundle_price']))
                                                                    ->columnSpan(4),
                                                                Forms\Components\TextInput::make('percent_off')
                                                                    ->label($t('% reducere', '% off'))
                                                                    ->numeric()->minValue(1)->maxValue(100)
                                                                    ->visible(fn ($get) => $get('rule_type') === 'buy_x_percent_off')
                                                                    ->columnSpan(4),
                                                                Forms\Components\TextInput::make('amount_off')
                                                                    ->label($t('Reducere/bilet', 'Amount off/ticket'))
                                                                    ->numeric()->minValue(0.01)
                                                                    ->visible(fn ($get) => $get('rule_type') === 'amount_off_per_ticket')
                                                                    ->columnSpan(4),
                                                                Forms\Components\TextInput::make('bundle_total_price')
                                                                    ->label($t('Preț total pachet', 'Bundle total price'))
                                                                    ->numeric()->minValue(0.01)
                                                                    ->visible(fn ($get) => $get('rule_type') === 'bundle_price')
                                                                    ->columnSpan(4),
                                                            ]),
                                                    ]),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),

                                        // ── Section 8: Serie bilete (collapsible, collapsed) ──
                                        SC\Section::make($t('Abonamente', 'Passes'))
                                            ->schema([
                                                Forms\Components\TextInput::make('meta.pass_category')
                                                    ->label($t('Categorie abonament', 'Pass category'))
                                                    ->placeholder($t('Gol = după numele biletului', 'Empty = by ticket name'))
                                                    ->maxLength(255),
                                                Forms\Components\TextInput::make('meta.pass_quota')
                                                    ->label($t('Locuri pentru abonați', 'Seats for pass holders'))
                                                    ->numeric()->integer()->minValue(0)
                                                    ->placeholder($t('Gol = fără plafon', 'Empty = no cap')),
                                                Forms\Components\Toggle::make('meta.pass_walkin')
                                                    ->label($t('Intrare la ușă cu abonamentul', 'Walk-in with pass'))
                                                    ->helperText($t('Abonatul intră fără rezervare: la scanare se arată codul abonamentului. Doar pentru bilete fără loc pe hartă.', 'Pass holders enter without booking by showing the pass code. Only for tickets without assigned seats.'))
                                                    ->columnSpanFull(),
                                            ])
                                            ->columns(2)
                                            ->collapsible()
                                            ->collapsed()
                                            // doar unde există abonamente definite
                                            ->visible(fn () => \App\Models\MarketplacePassProduct::marketplaceHasAny(static::getMarketplaceClientId())),

                                        SC\Section::make($t('Serie bilete', 'Ticket series'))
                                            ->schema([
                                                Forms\Components\TextInput::make('series_start')
                                                    ->label($t('Serie start', 'Series start'))
                                                    ->inlineLabel($il)
                                                    ->placeholder($t('Ex: AMB-5-00001', 'E.g. AMB-5-00001'))
                                                    ->maxLength(50)
                                                    ->afterStateHydrated(function ($state, SSet $set, SGet $get) {
                                                        if (!$state) {
                                                            $eventSeries = $get('../../event_series');
                                                            $capacity = $get('capacity');
                                                            // ID-only: no SKU fallback. For NEW ticket types the
                                                            // id is null here (model not yet saved); leaving series
                                                            // blank lets TicketType::saved() backfill with the real
                                                            // id once the row gets persisted. The old fallback put
                                                            // the slug (e.g. "ACCES") into the identifier slot.
                                                            $ticketTypeIdentifier = $get('id') ?: null;
                                                            if ($eventSeries && $capacity && (int)$capacity > 0 && $ticketTypeIdentifier) {
                                                                $set('series_start', $eventSeries . '-' . $ticketTypeIdentifier . '-00001');
                                                            }
                                                        }
                                                    })
                                                    ->columnSpan(6),
                                                Forms\Components\TextInput::make('series_end')
                                                    ->label($t('Serie end', 'Series end'))
                                                    ->inlineLabel($il)
                                                    ->placeholder($t('Ex: AMB-5-00500', 'E.g. AMB-5-00500'))
                                                    ->maxLength(50)
                                                    ->afterStateHydrated(function ($state, SSet $set, SGet $get) {
                                                        if (!$state) {
                                                            $eventSeries = $get('../../event_series');
                                                            $capacity = (int) ($get('capacity') ?: 0);
                                                            // ID-only: no SKU fallback. For NEW ticket types the
                                                            // id is null here (model not yet saved); leaving series
                                                            // blank lets TicketType::saved() backfill with the real
                                                            // id once the row gets persisted. The old fallback put
                                                            // the slug (e.g. "ACCES") into the identifier slot.
                                                            $ticketTypeIdentifier = $get('id') ?: null;
                                                            // Use 1000 as default when stock is unlimited (-1)
                                                            if ($capacity === -1) $capacity = 1000;
                                                            if ($eventSeries && $capacity > 0 && $ticketTypeIdentifier) {
                                                                $set('series_end', $eventSeries . '-' . $ticketTypeIdentifier . '-' . str_pad($capacity, 5, '0', STR_PAD_LEFT));
                                                            }
                                                        }
                                                    })
                                                    ->columnSpan(6),
                                            ])
                                            ->collapsible()
                                            ->collapsed()
                                            ->persistCollapsed()
                                            ->compact()
                                            ->columns(12)
                                            ->columnSpan(12),
                                    ]),
                            ]),
                                    ]), // End Tab 4: Bilete


                                // ========== TAB 6: HARTA LOCURI ==========
                                SC\Tabs\Tab::make($t('Harta', 'Map'))
                                    ->key('harta')
                                    ->icon('heroicon-o-map')
                                    ->visible(fn (SGet $get) => (bool) $get('seating_layout_id'))
                                    ->lazy()
                                    ->schema([
                        // Performance selector for multi-day events with seating
                        Forms\Components\Select::make('seating_performance_id')
                            ->label($t('Reprezentare', 'Performance'))
                            ->helperText($t('Selectează reprezentarea pentru care configurezi harta de locuri', 'Select the performance for which you configure the seating map'))
                            ->options(function (?Event $record) {
                                if (!$record) return [];
                                return $record->performances()
                                    ->where(fn ($q) => $q->where('status', 'active')->orWhereNull('status'))
                                    ->orderBy('starts_at')
                                    ->get()
                                    ->mapWithKeys(fn ($p) => [
                                        $p->id => ($p->hasSeatingSnapshot() ? "\u{2713} " : '')
                                                 . $p->starts_at->format('D, d M Y · H:i')
                                    ])
                                    ->toArray();
                            })
                            ->placeholder($t('Toate reprezentările (layout partajat)', 'All performances (shared layout)'))
                            ->live()
                            ->partiallyRenderAfterStateUpdated()
                            ->dehydrated(false)
                            ->visible(fn (SGet $get) => $get('duration_mode') === 'multi_day')
                            ->columnSpanFull(),

                        // Warning for multi-day + seating without per-performance
                        Forms\Components\Placeholder::make('seating_multiday_warning')
                            ->hiddenLabel()
                            ->visible(fn (SGet $get) => $get('duration_mode') === 'multi_day' && !$get('seating_performance_id'))
                            ->content(fn () => new HtmlString(
                                '<div class="flex items-center gap-2 p-3 text-sm border rounded-lg bg-amber-50 border-amber-300 text-amber-800 dark:bg-amber-900/20 dark:border-amber-700 dark:text-amber-300">' .
                                    '<svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.072 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>' .
                                    '<span>' . $t('Harta de locuri este partajată între toate reprezentările. Fiecare loc vândut pe o reprezentare va fi indisponibil și pe celelalte. Selectează o reprezentare pentru inventar separat.', 'The seating map is shared between all performances. Each seat sold on one performance will be unavailable on others. Select a performance for separate inventory.') . '</span>' .
                                '</div>'
                            ))
                            ->columnSpanFull(),

                        // Interactive seating map editor with zoom/pan and row assignment
                        Forms\Components\Placeholder::make('seating_map_editor')
                            ->hiddenLabel()
                            ->content(function (?Event $record) use ($t) {
                                if (!$record || !$record->seating_layout_id) {
                                    return new HtmlString(
                                        '<div class="p-6 text-center text-gray-500">' .
                                        $t('Salvați evenimentul cu o hartă de locuri pentru a vedea vizualizarea.', 'Save the event with a seating layout to see the visualization.') .
                                        '</div>'
                                    );
                                }
                                return new HtmlString(
                                    view('filament.forms.components.seating-map-editor', [
                                        'record' => $record,
                                    ])->render()
                                );
                            })
                            ->columnSpanFull(),
                                    ]), // End Tab 6: Harta Locuri

                                // ========== TAB 7: GRUPARE ==========
                                SC\Tabs\Tab::make($t('Grupare', 'Grouping'))
                                    ->key('turneu')
                                    ->visible(fn (SGet $get) => ($get('display_template') ?? 'standard') !== 'leisure_venue')
                                    ->icon('heroicon-o-map-pin')
                                    ->lazy()
                                    ->schema([
                        SC\Section::make($t('Setări Grupare', 'Grouping Settings'))
                            ->schema([
                                Forms\Components\Toggle::make('is_in_tour')
                                    ->label($t('Face parte dintr-o grupare', 'Part of a Grouping'))
                                    ->helperText($t('Bifează dacă acest eveniment face parte dintr-o grupare (serie sau turneu)', 'Check if this event is part of a grouping (series or tour)'))
                                    ->dehydrated(false)
                                    ->live()
                                    ->partiallyRenderAfterStateUpdated(),

                                Forms\Components\Radio::make('grouping_type')
                                    ->label($t('Tip grupare', 'Grouping type'))
                                    ->options([
                                        'serie_evenimente' => $t('Serie evenimente', 'Event Series'),
                                        'turneu'           => $t('Turneu', 'Tour'),
                                    ])
                                    ->default('serie_evenimente')
                                    ->dehydrated(false)
                                    ->live()
                                    ->partiallyRenderAfterStateUpdated()
                                    ->visible(fn (SGet $get) => (bool) $get('is_in_tour')),

                                Forms\Components\Radio::make('tour_mode')
                                    ->label($t('Mod grupare', 'Grouping mode'))
                                    ->options([
                                        'new'      => $t('Grupare nouă', 'New grouping'),
                                        'existing' => $t('Grupare existentă', 'Existing grouping'),
                                    ])
                                    ->default('new')
                                    ->dehydrated(false)
                                    ->live()
                                    ->partiallyRenderAfterStateUpdated()
                                    ->visible(fn (SGet $get) => (bool) $get('is_in_tour')),

                                Forms\Components\TextInput::make('tour_name')
                                    ->label($t('Nume grupare', 'Grouping name'))
                                    ->helperText($t('Introduceți un nume pentru grupare (ex: "Dirtylicious Decade Tour")', 'Enter a name for the grouping'))
                                    ->dehydrated(false)
                                    ->maxLength(255)
                                    ->visible(fn (SGet $get) => (bool) $get('is_in_tour') && $get('tour_mode') === 'new'),

                                Forms\Components\TextInput::make('tour_slug')
                                    ->label($t('Slug grupare (pentru URL)', 'Grouping slug (for URL)'))
                                    ->helperText($t('Folosit pentru link-uri anchor: /artist#slug. Ex: "ploiesti"', 'Used for anchor links: /artist#slug. E.g. "ploiesti"'))
                                    ->dehydrated(false)
                                    ->maxLength(100)
                                    ->regex('/^[a-z0-9-]*$/')
                                    ->visible(fn (SGet $get) => (bool) $get('is_in_tour')),

                                Forms\Components\Select::make('existing_tour_id')
                                    ->label($t('Selectează gruparea', 'Select grouping'))
                                    ->helperText($t('Alege o grupare existentă. Lista este filtrată după formațiile acestui eveniment.', 'Choose an existing grouping. List is filtered by this event\'s artists.'))
                                    ->searchable()
                                    ->dehydrated(false)
                                    ->options(function (?Event $record) use ($marketplace) {
                                        if (!$marketplace) return [];

                                        $query = Tour::where('marketplace_client_id', $marketplace->id);

                                        // Filter by tours that share artists with this event
                                        $artistIds = $record?->artists?->pluck('id')->toArray() ?? [];
                                        if (!empty($artistIds)) {
                                            $tourIds = Event::whereHas('artists', fn ($q) => $q->whereIn('artists.id', $artistIds))
                                                ->whereNotNull('tour_id')
                                                ->pluck('tour_id')
                                                ->unique()
                                                ->toArray();

                                            if (!empty($tourIds)) {
                                                // Include current event's tour even if artist filter misses it
                                                if ($record?->tour_id) {
                                                    $tourIds[] = $record->tour_id;
                                                }
                                                $query->whereIn('id', array_unique($tourIds));
                                            }
                                        }

                                        return $query->orderBy('name')->get()->mapWithKeys(fn ($tour) => [
                                            $tour->id => $tour->name ?: ('Grupare #' . $tour->id),
                                        ]);
                                    })
                                    ->visible(fn (SGet $get) => (bool) $get('is_in_tour') && $get('tour_mode') === 'existing'),
                            ]),
                                    ]), // End Tab 7: Grupare

                                SC\Tabs\Tab::make($t('Observații', 'Notes'))
                                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                                    ->schema([
                                        SC\Section::make($t('Observații interne eveniment', 'Internal Event Notes'))
                                            ->schema([
                                                Forms\Components\Textarea::make('admin_notes')
                                                    ->label($t('Observații', 'Notes'))
                                                    ->placeholder($t('Adaugă observații interne despre acest eveniment...', 'Add internal notes about this event...'))
                                                    ->rows(5)
                                                    ->columnSpanFull(),
                                            ]),

                                        SC\Section::make($t('Observații pe tipuri de bilete', 'Ticket Type Notes'))
                                            ->schema([
                                                Forms\Components\Placeholder::make('ticket_notes_list')
                                                    ->hiddenLabel()
                                                    ->content(function (?Event $record) use ($t) {
                                                        if (!$record || !$record->exists) {
                                                            return $t('Salvează evenimentul pentru a vedea observațiile de pe tipurile de bilete.', 'Save the event to see ticket type notes.');
                                                        }

                                                        $ticketTypes = $record->ticketTypes()->get();
                                                        $hasNotes = $ticketTypes->filter(fn ($tt) => !empty($tt->admin_notes));

                                                        if ($hasNotes->isEmpty()) {
                                                            return new \Illuminate\Support\HtmlString(
                                                                '<p class="text-sm text-gray-500">' . $t('Nicio observație pe tipurile de bilete.', 'No notes on ticket types.') . '</p>'
                                                            );
                                                        }

                                                        $html = '<div class="space-y-3">';
                                                        foreach ($hasNotes as $tt) {
                                                            $name = e($tt->name);
                                                            $notes = nl2br(e($tt->admin_notes));
                                                            $html .= '<div class="p-3 border border-gray-200 rounded-lg bg-gray-50 dark:bg-gray-800 dark:border-gray-700">';
                                                            $html .= '<div class="mb-1 text-xs font-semibold text-primary-600 dark:text-primary-400">🎫 ' . $name . '</div>';
                                                            $html .= '<div class="text-sm text-gray-700 dark:text-gray-300">' . $notes . '</div>';
                                                            $html .= '</div>';
                                                        }
                                                        $html .= '</div>';

                                                        return new \Illuminate\Support\HtmlString($html);
                                                    }),
                                            ]),
                                    ]), // End Tab 8: Observatii

                                // ── TAB 9: Documente ──
                                SC\Tabs\Tab::make($t('Documente', 'Documents'))
                                    ->key('documente')
                                    ->icon('heroicon-o-document-text')
                                    ->badge(function (?Event $record) {
                                        if (!$record || !$record->exists) return null;

                                        $isEventFinished = $record->isPast() || $record->status === 'archived';
                                        $isEventPublished = (bool) $record->is_published;
                                        $hasSales = \App\Models\Order::where('event_id', $record->id)
                                            ->whereIn('status', ['paid', 'confirmed', 'completed'])
                                            ->where('total', '>', 0)
                                            ->exists();
                                        $decontTypes = ['decont', 'decont_ontop', 'decont_inclus'];

                                        $templates = MarketplaceTaxTemplate::where('marketplace_client_id', $record->marketplace_client_id)
                                            ->where('is_active', true)
                                            ->where(function ($q) {
                                                $q->whereIn('trigger', ['after_event_published', 'after_event_finished', 'after_payout_completed'])
                                                  ->orWhereNull('trigger')
                                                  ->orWhereIn('type', ['cerere_avizare', 'declaratie_impozite', 'decont', 'decont_ontop', 'decont_inclus', 'pv_distrugere']);
                                            })
                                            ->where('type', '!=', 'organizer_contract')
                                            ->get();

                                        $generatedTemplateIds = \App\Models\EventGeneratedDocument::where('event_id', $record->id)
                                            ->pluck('marketplace_tax_template_id')
                                            ->toArray();
                                        $organizerDocTypes = \App\Models\OrganizerDocument::where('event_id', $record->id)
                                            ->pluck('document_type')
                                            ->toArray();

                                        $available = 0;
                                        foreach ($templates as $template) {
                                            if (in_array($template->id, $generatedTemplateIds)) continue;
                                            if (in_array($template->type, $organizerDocTypes)) continue;
                                            // Decont templates require sales
                                            if (in_array($template->type, $decontTypes) && !$hasSales) continue;

                                            $canGenerate = match ($template->trigger) {
                                                'after_event_published' => $isEventPublished,
                                                'after_event_finished' => $isEventFinished,
                                                'after_payout_completed' => true,
                                                default => true,
                                            };

                                            if ($canGenerate) $available++;
                                        }

                                        return $available > 0 ? (string) $available : null;
                                    })
                                    ->badgeColor('warning')
                                    ->schema([
                                        SC\Section::make()
                                            ->visible(fn (?Event $record) => $record && $record->exists)
                                            ->schema([
                                                Forms\Components\Placeholder::make('document_status_list_tab')
                                                    ->hiddenLabel()
                                                    ->content(function (?Event $record) {
                                                        if (!$record) return '';

                                                        $eventTemplates = MarketplaceTaxTemplate::where('marketplace_client_id', $record->marketplace_client_id)
                                                            ->where('is_active', true)
                                                            ->where(function ($q) {
                                                                $q->whereIn('trigger', ['after_event_published', 'after_event_finished', 'after_payout_completed'])
                                                                  ->orWhereNull('trigger')
                                                                  ->orWhereIn('type', ['cerere_avizare', 'declaratie_impozite', 'decont', 'decont_ontop', 'decont_inclus', 'pv_distrugere']);
                                                            })
                                                            ->where('type', '!=', 'organizer_contract')
                                                            ->orderBy('name')
                                                            ->get();

                                                        $generatedDocs = \App\Models\EventGeneratedDocument::where('event_id', $record->id)->get();
                                                        $organizerDocs = \App\Models\OrganizerDocument::where('event_id', $record->id)->get();

                                                        return new HtmlString(
                                                            view('filament.marketplace.components.event-document-status', [
                                                                'event' => $record,
                                                                'templates' => $eventTemplates,
                                                                'generatedDocs' => $generatedDocs,
                                                                'organizerDocs' => $organizerDocs,
                                                            ])->render()
                                                        );
                                                    }),
                                            ]),

                                        // Filing with the city hall: send by email or confirm the
                                        // filing made through the registry's third-party solution.
                                        SC\Section::make($t('Depunere la primărie', 'Filing with the city hall'))
                                            ->icon('heroicon-o-paper-airplane')
                                            ->visible(fn (?Event $record) => $record && $record->exists
                                                && \App\Services\Marketplace\EventDocumentFilingService::available())
                                            ->schema([
                                                Forms\Components\Placeholder::make('event_document_filing')
                                                    ->hiddenLabel()
                                                    ->content(function (?Event $record) {
                                                        if (!$record) return '';

                                                        $service = app(\App\Services\Marketplace\EventDocumentFilingService::class);

                                                        // Never let this block take the event page down with it.
                                                        try {
                                                            $groups = array_map(
                                                                fn ($group) => $service->status($record, $group),
                                                                array_keys($service::GROUPS)
                                                            );
                                                        } catch (\Throwable $e) {
                                                            report($e);

                                                            return 'Secțiunea de depunere nu a putut fi încărcată.';
                                                        }

                                                        return new HtmlString(
                                                            view('filament.marketplace.components.event-document-filing', [
                                                                'event' => $record,
                                                                'groups' => $groups,
                                                                'isSuperAdmin' => (bool) auth('marketplace_admin')->user()?->isSuperAdmin(),
                                                            ])->render()
                                                        );
                                                    }),
                                            ]),

                                        // New section — every PDF actually generated for this event,
                                        // from any source (EventGeneratedDocument, OrganizerDocument
                                        // for payout PDFs, plus Invoice records linked via payout).
                                        // Sorted desc by date so the latest doc is on top.
                                        SC\Section::make($t('Documente generate', 'Generated documents'))
                                            ->icon('heroicon-o-folder-open')
                                            ->visible(fn (?Event $record) => $record && $record->exists)
                                            ->schema([
                                                Forms\Components\Placeholder::make('event_generated_documents_list')
                                                    ->hiddenLabel()
                                                    ->content(function (?Event $record) {
                                                        if (!$record) return '';

                                                        $eventGeneratedDocs = \App\Models\EventGeneratedDocument::with('template')
                                                            ->where('event_id', $record->id)
                                                            ->orderByDesc('created_at')
                                                            ->get();

                                                        // Dedupe: event doc generation dual-writes into
                                                        // organizer_documents (so it shows in
                                                        // /marketplace/organizer-documents), which caused
                                                        // this list to render the SAME doc twice (once
                                                        // per source). Both rows point at the same file
                                                        // on disk, so we filter out organizer_documents
                                                        // rows whose file_path already appears in the
                                                        // event_generated_documents set for this event.
                                                        // Genuine standalone OrganizerDocument rows
                                                        // (decont PDFs) still render because their
                                                        // file_path never overlaps.
                                                        $eventGenPaths = $eventGeneratedDocs->pluck('file_path')->filter()->all();
                                                        $organizerDocs = \App\Models\OrganizerDocument::where('event_id', $record->id)
                                                            ->orderByDesc('created_at')
                                                            ->get()
                                                            ->reject(fn ($d) => $d->file_path && in_array($d->file_path, $eventGenPaths, true));

                                                        // Invoices linked to any payout of this event.
                                                        $invoices = \App\Models\Invoice::with('payout')
                                                            ->whereHas('payout', fn ($q) => $q->where('event_id', $record->id))
                                                            ->orderByDesc('created_at')
                                                            ->get();

                                                        return new HtmlString(
                                                            view('filament.marketplace.components.event-generated-documents-list', [
                                                                'event' => $record,
                                                                'eventGeneratedDocs' => $eventGeneratedDocs,
                                                                'organizerDocs' => $organizerDocs,
                                                                'invoices' => $invoices,
                                                            ])->render()
                                                        );
                                                    }),
                                            ])
                                            ->collapsible()
                                            ->collapsed(false),
                                    ]), // End Tab 9: Documente

                            ]), // End Tabs component
                        // SEO - sectiune de sine statatoare sub tab-uri (fost tab SEO).
                        SC\Section::make(__('SEO'))
                ->schema([
                    Forms\Components\Select::make('seo_presets')
                        ->label($t('Adaugă chei SEO din șablon', 'Add SEO keys from template'))
                        ->multiple()
                        ->dehydrated(false)
                        ->options([
                            'core'        => $t('De bază (title/description/canonical/robots)', 'Core (title/description/canonical/robots)'),
                            'intl'        => $t('Internațional (hreflang, og:locale)', 'International (hreflang, og:locale)'),
                            'open_graph'  => 'Open Graph (og:*)',
                            'article'     => $t('OG Articol extras', 'OG Article extras'),
                            'product'     => $t('OG Produs extras', 'OG Product extras'),
                            'twitter'     => 'Twitter Cards',
                            'jsonld'      => $t('Date structurate (JSON-LD)', 'Structured Data (JSON-LD)'),
                            'robots_adv'  => $t('Robots avansat', 'Robots advanced'),
                            'verify'      => $t('Verificare (Google/Bing/etc.)', 'Verification (Google/Bing/etc.)'),
                            'feeds'       => 'Feeds (RSS/Atom/oEmbed)',
                        ])
                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Selectează șabloane pentru a adăuga chei. Valorile vor fi pre-completate din datele evenimentului unde este disponibil.', 'Select templates to add keys. Values will be pre-filled from event data where available.'))
                        ->live()
                        ->partiallyRenderAfterStateUpdated()
                        ->afterStateUpdated(function ($state, SSet $set, SGet $get) use ($marketplaceLanguage, $marketplace) {
                            $seo = (array) ($get('seo') ?? []);

                            // Get event data for auto-fill
                            $title = $get("title.{$marketplaceLanguage}") ?? '';
                            $slug = $get('slug') ?? '';
                            $description = $get("short_description.{$marketplaceLanguage}") ?? $get("description.{$marketplaceLanguage}") ?? '';
                            $shortDesc = strip_tags($description);
                            if (strlen($shortDesc) > 160) {
                                $shortDesc = substr($shortDesc, 0, 157) . '...';
                            }
                            $posterUrl = $get('poster_url') ?? '';
                            $heroUrl = $get('hero_image_url') ?? '';
                            $imageUrl = $posterUrl ?: $heroUrl;
                            $eventDate = $get('event_date') ?? '';
                            $startTime = $get('start_time') ?? '';
                            $endTime = $get('end_time') ?? '';
                            $venueName = '';
                            $venueAddress = '';

                            // Try to get venue info
                            $venueId = $get('venue_id');
                            if ($venueId) {
                                $venue = \App\Models\Venue::find($venueId);
                                if ($venue) {
                                    $venueName = $venue->getTranslation('name', $marketplaceLanguage) ?? $venue->name ?? '';
                                    $venueAddress = $venue->address ?? '';
                                }
                            }

                            // Get marketplace's website URL (MarketplaceClient doesn't have domains like Tenant)
                            $baseUrl = $marketplace?->website ?? '';
                            // Ensure it has https:// prefix
                            if ($baseUrl && ! str_starts_with($baseUrl, 'http://') && ! str_starts_with($baseUrl, 'https://')) {
                                $baseUrl = 'https://' . $baseUrl;
                            }

                            // Build absolute event URL
                            $eventUrl = $baseUrl && $slug ? "{$baseUrl}/event/{$slug}" : '';

                            // Build absolute image URL
                            $absoluteImageUrl = '';
                            if ($imageUrl) {
                                // If it's already an absolute URL, use as-is
                                if (str_starts_with($imageUrl, 'http://') || str_starts_with($imageUrl, 'https://')) {
                                    $absoluteImageUrl = $imageUrl;
                                } else {
                                    // Build absolute URL using storage
                                    $absoluteImageUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($imageUrl);
                                }
                            }

                            // Current timestamp for article times
                            $now = now()->toIso8601String();

                            $templates = [
                                'core' => [
                                    'meta_title'       => $title,
                                    'meta_description' => $shortDesc,
                                    'canonical_url'    => $eventUrl,
                                    'robots'           => 'index,follow',
                                    'viewport'         => 'width=device-width, initial-scale=1',
                                    'referrer'         => 'no-referrer-when-downgrade',
                                ],
                                'intl' => [
                                    'og:locale'        => $marketplaceLanguage === 'ro' ? 'ro_RO' : 'en_US',
                                    'hreflang_map'     => '[]',
                                ],
                                'open_graph' => [
                                    'og:title'         => $title,
                                    'og:description'   => $shortDesc,
                                    'og:type'          => 'event',
                                    'og:url'           => $eventUrl,
                                    'og:image'         => $absoluteImageUrl,
                                    'og:image:alt'     => $title,
                                    'og:image:width'   => '1200',
                                    'og:image:height'  => '630',
                                    'og:site_name'     => $marketplace?->public_name ?? $marketplace?->name ?? '',
                                ],
                                'article' => [
                                    'article:author'         => $marketplace?->public_name ?? '',
                                    'article:section'        => 'Events',
                                    'article:tag'            => '',
                                    'article:published_time' => $now,
                                    'article:modified_time'  => $now,
                                ],
                                'product' => [
                                    'product:price:amount'   => '',
                                    'product:price:currency' => $marketplace?->currency ?? 'RON',
                                    'product:availability'   => 'instock',
                                ],
                                'twitter' => [
                                    'twitter:card'        => 'summary_large_image',
                                    'twitter:title'       => $title,
                                    'twitter:description' => $shortDesc,
                                    'twitter:image'       => $absoluteImageUrl,
                                    'twitter:site'        => '',
                                    'twitter:creator'     => '',
                                    'twitter:player'        => '',
                                    'twitter:player:width'  => '',
                                    'twitter:player:height' => '',
                                ],
                                'jsonld' => [
                                    'structured_data' => json_encode([
                                        '@context' => 'https://schema.org',
                                        '@type'    => 'Event',
                                        'name'     => $title,
                                        'description' => $shortDesc,
                                        'image'    => $absoluteImageUrl,
                                        'startDate'=> $eventDate && $startTime ? "{$eventDate}T{$startTime}" : $eventDate,
                                        'endDate'  => $eventDate && $endTime ? "{$eventDate}T{$endTime}" : '',
                                        'location' => [
                                            '@type'   => 'Place',
                                            'name'    => $venueName,
                                            'address' => $venueAddress,
                                        ],
                                        'organizer' => [
                                            '@type' => 'Organization',
                                            'name'  => $marketplace?->public_name ?? $marketplace?->name ?? '',
                                            'url'   => $baseUrl,
                                        ],
                                        'url'     => $eventUrl,
                                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                                ],
                                'robots_adv' => [
                                    'max-snippet'       => '-1',
                                    'max-image-preview' => 'large',
                                    'max-video-preview' => '-1',
                                    'noarchive'         => '',
                                    'nosnippet'         => '',
                                    'noimageindex'      => '',
                                    'indexifembedded'   => '',
                                    'googlebot'         => '',
                                    'bingbot'           => '',
                                ],
                                'verify' => [
                                    'google-site-verification'     => '',
                                    'msvalidate.01'                 => '',
                                    'p:domain_verify'               => '',
                                    'yandex-verification'           => '',
                                    'ahrefs-site-verification'      => '',
                                    'facebook-domain-verification'  => '',
                                ],
                                'feeds' => [
                                    'rss_url'         => $baseUrl ? "{$baseUrl}/feed/rss" : '',
                                    'atom_url'        => $baseUrl ? "{$baseUrl}/feed/atom" : '',
                                    'oembed_json'     => $eventUrl ? "{$eventUrl}/oembed.json" : '',
                                    'oembed_xml'      => $eventUrl ? "{$eventUrl}/oembed.xml" : '',
                                ],
                            ];

                            foreach ((array) $state as $group) {
                                foreach (($templates[$group] ?? []) as $k => $v) {
                                    if (! array_key_exists($k, $seo)) {
                                        $seo[$k] = $v;
                                    }
                                }
                            }

                            $set('seo', $seo);
                        }),

                    Forms\Components\KeyValue::make('seo')
                        ->keyLabel($t('Cheie meta', 'Meta key'))
                        ->valueLabel($t('Valoare meta', 'Meta value'))
                        ->addable()
                        ->deletable()
                        ->reorderable()
                        ->columnSpanFull()
                        ->default([
                            'meta_title'       => '',
                            'meta_description' => '',
                            'canonical_url'    => '',
                            'robots'           => 'index,follow',
                        ])
                        ->hintIcon('heroicon-o-information-circle', tooltip: $t('Adaugă tag-uri meta SEO personalizate. Folosește șabloanele de mai sus pentru a adăuga rapid seturi comune.', 'Add custom SEO meta tags. Use templates above to quickly add common sets.')),
                ])
                ->collapsible()
                ->collapsed(),
                    ]),
                // ========== COLOANA DREAPTĂ - SIDEBAR (1/4) ==========
                SC\Group::make()
                    ->columnSpan(1)
                    ->schema([
                        // Approve / Reject — surface only for events that an
                        // organizer submitted for approval (submitted_at set,
                        // not yet published). Approving publishes the event;
                        // rejecting collects a reason, clears submitted_at-as-
                        // pending, and lets the organizer edit + resubmit.
                        SC\Actions::make([
                            \Filament\Actions\Action::make('approveEvent')
                                ->label($t('Aprobă evenimentul', 'Approve event'))
                                ->icon('heroicon-m-check-circle')
                                ->color('success')
                                ->size('lg')
                                ->requiresConfirmation()
                                ->modalHeading($t('Aprobă evenimentul?', 'Approve event?'))
                                ->modalDescription($t('Evenimentul va deveni vizibil pe site-ul marketplace și organizatorul va fi notificat.', 'The event will go live on the marketplace and the organizer will be notified.'))
                                ->modalSubmitActionLabel($t('Da, aprobă', 'Yes, approve'))
                                ->visible(fn (?Event $record) => $record && $record->exists && !$record->is_published && $record->submitted_at && !$record->rejected_at)
                                ->action(function (?Event $record) use ($t) {
                                    if (!$record) {
                                        return;
                                    }
                                    $record->forceFill([
                                        'is_published' => true,
                                        'rejected_at' => null,
                                        'rejection_reason' => null,
                                    ])->save();

                                    self::notifyOrganizerEventDecision($record, 'approved');

                                    \Filament\Notifications\Notification::make()
                                        ->title($t('Eveniment aprobat și publicat.', 'Event approved and published.'))
                                        ->success()
                                        ->send();
                                }),

                            \Filament\Actions\Action::make('rejectEvent')
                                ->label($t('Respinge', 'Reject'))
                                ->icon('heroicon-m-x-circle')
                                ->color('danger')
                                ->size('lg')
                                ->visible(fn (?Event $record) => $record && $record->exists && !$record->is_published && $record->submitted_at && !$record->rejected_at)
                                ->form([
                                    Forms\Components\Textarea::make('rejection_reason')
                                        ->label($t('Motivul respingerii', 'Rejection reason'))
                                        ->required()
                                        ->minLength(5)
                                        ->maxLength(2000)
                                        ->rows(4)
                                        ->placeholder($t('Ex: Lipsește o imagine de poster, descrierea trebuie reformulată, etc.', 'e.g. Missing poster image, description needs rewording, etc.'))
                                        ->helperText($t('Va fi trimis organizatorului prin email și ca notificare în cont. Organizatorul poate edita evenimentul și retrimite.', 'Sent to the organizer by email + in-app notification. They can edit and resubmit.')),
                                ])
                                ->modalHeading($t('Respinge evenimentul', 'Reject event'))
                                ->modalSubmitActionLabel($t('Trimite respingerea', 'Send rejection'))
                                ->action(function (?Event $record, array $data) use ($t) {
                                    if (!$record) {
                                        return;
                                    }
                                    $reason = trim((string) ($data['rejection_reason'] ?? ''));
                                    if ($reason === '') {
                                        return;
                                    }

                                    $record->forceFill([
                                        'rejected_at' => now(),
                                        'rejection_reason' => $reason,
                                    ])->save();

                                    self::notifyOrganizerEventDecision($record, 'rejected', $reason);

                                    \Filament\Notifications\Notification::make()
                                        ->title($t('Eveniment respins. Organizatorul a fost notificat.', 'Event rejected. Organizer notified.'))
                                        ->warning()
                                        ->send();
                                }),
                        ])
                            ->visible(fn (?Event $record) => $record && $record->exists && !$record->is_published && $record->submitted_at && !$record->rejected_at),

                        SC\Grid::make(2)->schema([
                            Forms\Components\Toggle::make('is_published')
                                ->label($t('Publicat', 'Published'))
                                ->hintIcon('heroicon-o-information-circle', tooltip: $t('Când este activat, evenimentul va fi vizibil pe site-ul marketplace. Când este dezactivat, evenimentul nu va apărea nicăieri.', 'When enabled, the event will be visible on the marketplace site. When disabled, the event will not appear anywhere.'))
                                ->onIcon('heroicon-m-eye')
                                ->offIcon('heroicon-m-eye-slash')
                                ->default(false)
                                ->columnSpan(1),
                            Forms\Components\Placeholder::make('event_status_badge_inline')
                                ->hiddenLabel()
                                ->columnSpan(1)
                                ->visible(fn (?Event $record) => $record && $record->exists)
                                ->content(function (?Event $record) {
                                    if (!$record || !$record->exists) {
                                        return null;
                                    }

                                    if ($record->is_cancelled) {
                                        return new HtmlString('<span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-semibold text-red-400 rounded-full bg-red-500/20 ring-1 ring-inset ring-red-500/30"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>ANULAT</span>');
                                    }

                                    if ($record->is_postponed) {
                                        return new HtmlString('<span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-semibold rounded-full bg-amber-500/20 text-amber-400 ring-1 ring-inset ring-amber-500/30"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>AMÂNAT</span>');
                                    }

                                    $eventEndDateTime = null;
                                    if ($record->duration_mode === 'single_day' && $record->event_date) {
                                        $endTime = $record->end_time ?? '23:59';
                                        $eventEndDateTime = Carbon::parse($record->event_date->format('Y-m-d') . ' ' . $endTime);
                                    } elseif ($record->duration_mode === 'range' && $record->range_end_date) {
                                        $endTime = $record->range_end_time ?? '23:59';
                                        $eventEndDateTime = Carbon::parse($record->range_end_date->format('Y-m-d') . ' ' . $endTime);
                                    } elseif ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
                                        $slots = collect($record->multi_slots);
                                        $lastSlot = $slots->sortByDesc('date')->first();
                                        if ($lastSlot) {
                                            $endTime = $lastSlot['end_time'] ?? '23:59';
                                            $eventEndDateTime = Carbon::parse($lastSlot['date'] . ' ' . $endTime);
                                        }
                                    }

                                    if ($eventEndDateTime && $eventEndDateTime->isPast()) {
                                        return new HtmlString('<span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-semibold text-gray-400 rounded-full bg-gray-500/20 ring-1 ring-inset ring-gray-500/30"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>ÎNCHEIAT</span>');
                                    }

                                    return null;
                                }),
                            Forms\Components\Placeholder::make('preview_link')
                                ->hiddenLabel()
                                ->content(function (?Event $record) use ($marketplace, $t) {
                                    if (!$record || !$record->exists) {
                                        return new \Illuminate\Support\HtmlString('<span class="text-gray-500">' . $t('Salvați evenimentul pentru a genera link-ul de previzualizare', 'Save the event to generate the preview link') . '</span>');
                                    }
                                    // Use the marketplace from form context (not from record) for consistency
                                    $eventMarketplace = $record->marketplaceClient ?? $marketplace;
                                    if (!$eventMarketplace) {
                                        return new \Illuminate\Support\HtmlString('<span class="text-warning-600">' . $t('Niciun marketplace configurat', 'No marketplace configured') . '</span>');
                                    }
                                    // MarketplaceClient has a single 'domain' field, not a 'domains' relationship
                                    $domain = $eventMarketplace->domain;
                                    if (!$domain) {
                                        return new \Illuminate\Support\HtmlString('<span class="text-warning-600">' . $t('Niciun domeniu configurat pentru marketplace', 'No domain configured for marketplace') . '</span>');
                                    }
                                    // Strip any existing protocol from domain (handle various formats)
                                    $domain = preg_replace('#^(https?:?/?/?|//)#i', '', $domain);
                                    $domain = ltrim($domain, '/');
                                    $protocol = str_contains($domain, 'localhost') ? 'http' : 'https';
                                    $eventUrl = $protocol . '://' . $domain . '/bilete/' . $record->slug;
                                    $previewUrl = $eventUrl . '?preview=1';

                                    return new \Illuminate\Support\HtmlString(
                                        '<a href="' . e($previewUrl) . '" target="_blank" class="inline-flex items-center justify-center gap-2 w-full px-3 py-2 text-sm font-semibold text-white rounded-lg bg-primary-600 hover:bg-primary-500 transition-colors shadow-sm">' .
                                            '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' .
                                            $t('Previzualizare', 'Preview') .
                                        '</a>'
                                    );
                                }),
                            Forms\Components\Placeholder::make('test_order_link')
                                ->hiddenLabel()
                                ->visible(fn (?Event $record) => $record && $record->exists)
                                ->content(function (?Event $record) use ($marketplace, $t) {
                                    if (!$record || !$record->exists || !$marketplace) {
                                        return null;
                                    }
                                    $slug = $record->slug ?? $record->id;
                                    $domain = $marketplace->domain ?? $marketplace->primary_domain ?? 'localhost';
                                    $domain = preg_replace('#^https?://#', '', rtrim($domain, '/'));
                                    $protocol = str_contains($domain, 'localhost') ? 'http' : 'https';
                                    $token = \App\Http\Controllers\Api\MarketplaceClient\BaseController::generatePreviewToken($record->id, (int) (auth('marketplace_admin')->id() ?? auth()->id() ?? 0));
                                    $url = "{$protocol}://{$domain}/bilete/{$slug}?preview=1&preview_token={$token}";

                                    return new \Illuminate\Support\HtmlString(
                                        '<button type="button" onclick="navigator.clipboard.writeText(\'' . e($url) . '\'); this.querySelector(\'span\').textContent=\'' . $t('Copiat!', 'Copied!') . '\'; setTimeout(() => this.querySelector(\'span\').textContent=\'' . $t('Link test', 'Test link') . '\', 2000);" class="inline-flex items-center justify-center w-full gap-2 px-4 py-2 text-sm font-semibold no-underline transition-colors rounded-lg cursor-pointer text-amber-200 bg-amber-600/30 hover:bg-amber-600/50">' .
                                            '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>' .
                                            '<span>' . $t('Link test', 'Test link') . '</span>' .
                                        '</button>'
                                    );
                                }),
                            Forms\Components\TextInput::make('access_password')
                                ->label($t('Parolă acces eveniment', 'Event access password'))
                                ->hintIcon('heroicon-o-information-circle', tooltip: $t('Dacă setezi o parolă, pagina evenimentului va fi accesibilă doar după introducerea parolei. Lasă gol pentru acces liber.', 'If you set a password, the event page will only be accessible after entering the password. Leave empty for open access.'))
                                ->placeholder($t('Lasă gol pentru acces liber', 'Leave empty for open access'))
                                ->helperText(fn (?Event $record) => $record?->access_password
                                    ? new \Illuminate\Support\HtmlString('<span class="font-medium text-warning-600">' . $t('🔒 Evenimentul este protejat cu parolă', '🔒 Event is password protected') . '</span>')
                                    : null
                                )
                                ->prefixIcon('heroicon-o-lock-closed')
                                ->columnSpanFull(),
                            Forms\Components\Select::make('display_template')
                                ->label($t('Tip pagină', 'Page template'))
                                ->options([
                                    'standard' => $t('Standard (eveniment)', 'Standard (event)'),
                                    'leisure_venue' => $t('Locație de agrement', 'Leisure venue'),
                                ])
                                ->default('standard')
                                ->live()
                                ->hintIcon('heroicon-o-information-circle', tooltip: $t('Locație de agrement: calendar + bilete zilnice + parcare', 'Leisure venue: calendar + daily tickets + parking'))
                                ->columnSpanFull(),
                            Forms\Components\TextInput::make('redirect_url')
                                ->label($t('Redirect', 'Redirect'))
                                ->url()
                                ->maxLength(500)
                                ->placeholder('https://...')
                                ->prefixIcon('heroicon-o-arrow-top-right-on-square')
                                ->hintIcon('heroicon-o-information-circle', tooltip: $t(
                                    'Dacă setezi un URL, evenimentul va apărea în listări dar link-ul va duce către acest URL (filă nouă). Pagina evenimentului nu va fi accesibilă direct.',
                                    'If you set a URL, the event will appear in listings but the link will go to this URL (new tab). The event page will not be directly accessible.'
                                ))
                                ->columnSpanFull(),
                        ]),


                        // External Sales Section (only if external imports exist)
                        SC\Section::make(fn () => new HtmlString($t('Vânzări terți', 'Third-party Sales') . ' <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-indigo-500/20 text-indigo-400 ring-1 ring-inset ring-indigo-500/30">EXTERN</span>'))
                            ->icon('heroicon-o-globe-alt')
                            ->compact()
                            ->visible(function (?Event $record) {
                                if (!$record?->exists) return false;
                                return \App\Models\Order::where('event_id', $record->id)
                                    ->where('source', 'external_import')
                                    ->exists();
                            })
                            ->schema([
                                Forms\Components\Placeholder::make('external_sales')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record?->exists) return '';
                                        $eventId = $record->id;

                                        $extRevenue = (float) \App\Models\Order::where('event_id', $eventId)
                                            ->where('source', 'external_import')
                                            ->whereIn('status', ['paid', 'confirmed', 'completed'])
                                            ->sum('total');

                                        $extTickets = \App\Models\Ticket::where('event_id', $eventId)
                                            ->whereNotIn('status', ['cancelled', 'refunded', 'void'])
                                            ->whereHas('order', fn($q) => $q->where('source', 'external_import'))
                                            ->count();

                                        $extOrders = \App\Models\Order::where('event_id', $eventId)
                                            ->where('source', 'external_import')
                                            ->whereIn('status', ['paid', 'confirmed', 'completed'])
                                            ->count();

                                        // Get platforms
                                        $platforms = \App\Models\Order::where('event_id', $eventId)
                                            ->where('source', 'external_import')
                                            ->get()
                                            ->pluck('meta.external_platform')
                                            ->filter()
                                            ->unique()
                                            ->implode(', ');

                                        $ticketsLabel = $t('Bilete', 'Tickets');
                                        $revenueLabel = $t('Venituri (RON)', 'Revenue (RON)');
                                        $ordersLabel = $t('Comenzi', 'Orders');

                                        return new HtmlString("
                                            <div style='font-size:11px;color:#818CF8;margin-bottom:8px;'>🌐 {$platforms}</div>
                                            <div class='grid grid-cols-3 gap-2'>
                                                <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-lg font-bold text-indigo-400'>" . number_format($extTickets) . "</div>
                                                    <div class='text-xs text-gray-400'>{$ticketsLabel}</div>
                                                </div>
                                                <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-lg font-bold text-indigo-400'>" . number_format($extRevenue, 2, ',', '.') . "</div>
                                                    <div class='text-xs text-gray-400'>{$revenueLabel}</div>
                                                </div>
                                                <div class='p-2 text-center bg-gray-800 rounded-lg'>
                                                    <div class='text-lg font-bold text-indigo-400'>" . number_format($extOrders) . "</div>
                                                    <div class='text-xs text-gray-400'>{$ordersLabel}</div>
                                                </div>
                                            </div>
                                        ");
                                    }),
                            ]),

                        // Blocked Seats Overview
                        SC\Section::make($t('Locuri Blocate', 'Blocked Seats'))
                            ->icon('heroicon-o-lock-closed')
                            ->compact()
                            ->visible(fn (?Event $record) => $record && $record->exists && $record->venue?->seatingLayouts()->withoutGlobalScopes()->where('status', 'published')->exists())
                            ->schema([
                                Forms\Components\Placeholder::make('blocked_seats_overview')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record || !$record->exists) {
                                            return '';
                                        }

                                        // Get event seating layout
                                        $eventSeating = \App\Models\Seating\EventSeatingLayout::where('event_id', $record->id)
                                            ->published()
                                            ->first();

                                        if (!$eventSeating) {
                                            return new HtmlString('<div class="text-xs text-gray-500">' . $t('Nu există layout de locuri activ.', 'No active seating layout.') . '</div>');
                                        }

                                        // Get all blocked seats
                                        $blockedSeats = \App\Models\Seating\EventSeat::where('event_seating_id', $eventSeating->id)
                                            ->where('status', 'blocked')
                                            ->orderBy('section_name')
                                            ->orderByRaw(\DB::getDriverName() === 'pgsql'
                                                ? "CASE WHEN row_label ~ '^[0-9]+$' THEN CAST(row_label AS INTEGER) ELSE 0 END, row_label"
                                                : "CAST(row_label AS UNSIGNED), row_label")
                                            ->orderByRaw(\DB::getDriverName() === 'pgsql'
                                                ? "CASE WHEN seat_label ~ '^[0-9]+$' THEN CAST(seat_label AS INTEGER) ELSE 0 END, seat_label"
                                                : "CAST(seat_label AS UNSIGNED), seat_label")
                                            ->get();

                                        if ($blockedSeats->isEmpty()) {
                                            return new HtmlString('<div class="text-xs text-gray-500">' . $t('Nu există locuri blocate.', 'No blocked seats.') . '</div>');
                                        }

                                        // Get invitations for this event that have seat_ref
                                        $batchIds = \App\Models\InviteBatch::where('marketplace_client_id', $record->marketplace_client_id)
                                            ->where('event_ref', $record->id)
                                            ->pluck('id')
                                            ->toArray();

                                        $inviteSeatRefs = [];
                                        if (!empty($batchIds)) {
                                            $inviteSeatRefs = \App\Models\Invite::whereIn('batch_id', $batchIds)
                                                ->whereNotNull('seat_ref')
                                                ->where('seat_ref', '!=', '')
                                                ->where('status', '!=', 'void')
                                                ->pluck('seat_ref')
                                                ->map(fn ($ref) => trim($ref))
                                                ->toArray();
                                        }

                                        // Build display
                                        $totalBlocked = $blockedSeats->count();
                                        $totalWithInvite = 0;

                                        $html = "<div class='space-y-2'>";
                                        $html .= "<div class='flex items-center justify-between'>";
                                        $html .= "<span class='text-sm font-semibold text-red-400'>{$totalBlocked} locuri blocate</span>";
                                        $html .= "</div>";

                                        // Group by section then row
                                        $grouped = $blockedSeats->groupBy('section_name');
                                        foreach ($grouped as $sectionName => $sectionSeats) {
                                            $html .= "<div class='mt-2'>";
                                            $html .= "<div class='mb-1 text-xs font-medium text-gray-300'>" . e($sectionName) . "</div>";

                                            $byRow = $sectionSeats->groupBy('row_label');
                                            foreach ($byRow as $rowLabel => $rowSeats) {
                                                $html .= "<div class='flex flex-wrap items-center gap-1 mb-1 ml-3 text-xs text-gray-400'>";
                                                $html .= "<span class='text-gray-500 shrink-0'>R{$rowLabel}:</span> ";

                                                foreach ($rowSeats->sortBy(fn($s) => (int)$s->seat_label) as $seat) {
                                                    $seatLabel = $seat->seat_label;
                                                    // Check if this seat has an invitation by matching seat_ref
                                                    $hasInvite = in_array($seatLabel, $inviteSeatRefs);
                                                    if ($hasInvite) {
                                                        $totalWithInvite++;
                                                        $html .= "<span class='inline-flex items-center px-1.5 py-0.5 rounded bg-purple-900/50 text-purple-300 ring-1 ring-purple-700/50' title='Are invitație'>{$seatLabel}</span>";
                                                    } else {
                                                        $html .= "<span class='inline-flex items-center px-1.5 py-0.5 rounded bg-red-900/40 text-red-300 ring-1 ring-red-800/50'>{$seatLabel}</span>";
                                                    }
                                                }

                                                $html .= "</div>";
                                            }

                                            $html .= "</div>";
                                        }

                                        // Legend
                                        $html .= "<div class='flex flex-wrap gap-3 pt-2 mt-3 text-xs border-t border-gray-700/50'>";
                                        $html .= "<span class='flex items-center gap-1'><span class='w-3 h-3 rounded bg-red-900/40 ring-1 ring-red-800/50'></span> Blocat</span>";
                                        $html .= "<span class='flex items-center gap-1'><span class='w-3 h-3 rounded bg-purple-900/50 ring-1 ring-purple-700/50'></span> Cu invitație</span>";
                                        $html .= "</div>";

                                        if ($totalWithInvite > 0) {
                                            $html .= "<div class='mt-1 text-xs text-purple-400'>{$totalWithInvite} din {$totalBlocked} au invitații</div>";
                                        }

                                        $html .= "</div>";
                                        return new HtmlString($html);
                                    }),
                            ]),

                            // 2. Organizer Quick Info
                        SC\Section::make($t('Organizator', 'Organizer'))
                            ->icon('heroicon-o-building-office-2')
                            ->compact()
                            ->schema([
                                Forms\Components\Select::make('marketplace_organizer_id')
                                    ->options(function () use ($marketplace) {
                                        return MarketplaceOrganizer::query()
                                            ->where('marketplace_client_id', $marketplace?->id)
                                            // organizatorul demo de abonamente rămâne neactivat (nu apare pe site)
                                            ->where(fn ($q) => $q->where('status', 'active')
                                                ->orWhere('slug', \App\Console\Commands\PassesDemoCommand::ORGANIZER_SLUG))
                                            ->orderBy('name')
                                            ->pluck('name', 'id');
                                    })
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->live(onBlur: true)
                                    ->partiallyRenderAfterStateUpdated()
                                    ->placeholder($t('Selectează organizator...', 'Select organizer...'))
                                    ->afterStateUpdated(function ($state, SSet $set) use ($marketplace, $marketplaceLanguage) {
                                        // When organizer changes, update commission info and ticket terms
                                        if ($state) {
                                            $organizer = MarketplaceOrganizer::find($state);
                                            if ($organizer) {
                                                // Pre-fill commission rate with organizer's rate if set
                                                $rate = $organizer->commission_rate ?? $marketplace?->commission_rate;
                                                $set('commission_rate', $rate);

                                                // Pre-fill commission mode with organizer's default if set
                                                if ($organizer->default_commission_mode) {
                                                    $set('commission_mode', $organizer->default_commission_mode);
                                                }

                                                // Pre-fill ticket terms from organizer if available
                                                if ($organizer->ticket_terms) {
                                                    $set("ticket_terms.{$marketplaceLanguage}", $organizer->ticket_terms);
                                                }
                                            }
                                        }
                                    })
                                    ->hintIcon('heroicon-o-information-circle', tooltip: $t('Organizatorul selectat va primi plățile pentru acest eveniment', 'The selected organizer will receive payouts for this event'))
                                    ->prefixIcon('heroicon-m-building-office-2'),

                                // Mod comision pe eveniment (îl alege și organizatorul la creare). Gol = ca la organizator.
                                // Biletele cu comision propriu își păstrează modul lor.
                                Forms\Components\Select::make('commission_mode')
                                    ->label($t('Mod comision eveniment', 'Event commission mode'))
                                    ->options([
                                        'included' => $t('Inclus în preț', 'Included in price'),
                                        'added_on_top' => $t('Adăugat peste preț', 'Added on top'),
                                    ])
                                    ->placeholder($t('Ca la organizator', 'Organizer default'))
                                    ->visible(fn (SGet $get) => (bool) $get('marketplace_organizer_id'))
                                    ->helperText(fn (?Event $record) => $record?->exists && $record->commissionModeLocked()
                                        ? $t('Evenimentul are vânzări: schimbarea modului se reflectă în rapoarte și în deconturile noi.', 'The event has sales: changing the mode affects reports and new payouts.')
                                        : $t('Se aplică biletelor fără comision personalizat.', 'Applies to ticket types without a custom commission.'))
                                    ->prefixIcon('heroicon-m-receipt-percent'),

                                Forms\Components\Placeholder::make('organizer_quick_info')
                                    ->hiddenLabel()
                                    ->visible(fn (SGet $get) => (bool) $get('marketplace_organizer_id'))
                                    ->content(function (SGet $get) use ($marketplace, $t) {
                                        $organizerId = $get('marketplace_organizer_id');
                                        if (!$organizerId) return '';
                                        
                                        $organizer = MarketplaceOrganizer::find($organizerId);
                                        if (!$organizer) return '';
                                        
                                        $commissionRate = $organizer->commission_rate ?? $marketplace?->commission_rate ?? 5;

                                        $organizerId = $get('marketplace_organizer_id');
                                        if (!$organizerId) return '';

                                        $status = match($organizer->status) {
                                            'active' => '<span class="text-green-600">' . $t('Activ', 'Active') . '</span>',
                                            'pending' => '<span class="text-yellow-600">' . $t('În așteptare', 'Pending') . '</span>',
                                            'suspended' => '<span class="text-red-600">' . $t('Suspendat', 'Suspended') . '</span>',
                                            default => $organizer->status,
                                        };

                                        $verified = $organizer->verified_at
                                            ? '<span class="text-green-600">✓ ' . $t('Verificat', 'Verified') . '</span>'
                                            : '<span class="text-gray-500">' . $t('Neverificat', 'Unverified') . '</span>';

                                        $commissionRate = $organizer->commission_rate ?? $marketplace?->commission_rate ?? 5;
                                        $commissionMode = $organizer->default_commission_mode ?? $marketplace->commission_mode ?? 'included';
                                        $commissionModeLabel = $commissionMode === 'included' ? $t('inclus', 'included') : $t('peste', 'on top');

                                        $statusLabel = 'Status';
                                        $commissionLabel = $t('Comision', 'Commission');
                                        $eventsLabel = $t('Evenimente', 'Events');
                                        $revenueLabel = $t('Venit', 'Revenue');

                                        $organizerUrl = e(\App\Filament\Marketplace\Resources\OrganizerResource::getUrl('view', ['record' => $organizer->id]));
                                        $organizerName = e($organizer->name);

                                        return new HtmlString("
                                            <div class='text-sm'>
                                                <div class='flex items-center gap-2 pb-2'>
                                                    <div class='flex items-center justify-center w-8 h-8 text-xs font-bold text-white rounded-lg bg-gradient-to-br from-indigo-500 to-purple-600'>
                                                        " . e(mb_strtoupper(mb_substr((string) $organizer->name, 0, 2))) . "
                                                    </div>
                                                    <div>
                                                        <a href='{$organizerUrl}' class='font-semibold text-white hover:text-primary-400 hover:underline' target='_blank'>{$organizerName}</a>
                                                        <div class='text-xs text-gray-400'>" . e($organizer->email) . "</div>
                                                    </div>
                                                </div>
                                                <div class='flex justify-between py-1 border-t border-gray-700'>
                                                    <span class='text-gray-400'>{$statusLabel}</span>
                                                    <span class='font-medium text-white'>{$status} | {$verified}</span>
                                                </div>
                                                <div class='flex justify-between py-1 border-t border-gray-700'>
                                                    <span class='text-gray-400'>{$commissionLabel} ({$commissionModeLabel})</span>
                                                    <span class='font-medium text-white'>{$commissionRate}%</span>
                                                </div>
                                                <div class='flex justify-between py-1 border-t border-gray-700'>
                                                    <span class='text-gray-400'>{$eventsLabel}</span>
                                                    <span class='font-medium text-white'>{$organizer->total_events}</span>
                                                </div>
                                                <div class='flex justify-between py-1 border-t border-gray-700'>
                                                    <span class='text-gray-400'>{$revenueLabel}</span>
                                                    <span class='font-medium text-white'>" . number_format($organizer->total_revenue, 2) . " RON</span>
                                                </div>
                                            </div>
                                        ");
                                    }),

                                Forms\Components\Toggle::make('organizer_notify_enabled')
                                    ->label($t('Trimite notificări automate organizator', 'Send automatic notifications to organizer'))
                                    ->live()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(function ($component, $record) {
                                        $notifications = $record?->organizer_notifications ?? [];
                                        $component->state(!empty($notifications) && count(array_filter($notifications)) > 0);
                                    }),

                                Forms\Components\CheckboxList::make('organizer_notifications')
                                    ->label($t('Tipuri de notificări', 'Notification types'))
                                    ->visible(fn (SGet $get) => (bool) $get('organizer_notify_enabled'))
                                    ->options(function () use ($marketplace) {
                                        return \App\Models\MarketplaceEmailTemplate::where('marketplace_client_id', $marketplace?->id)
                                            ->where('notify_organizer', true)
                                            ->where('is_active', true)
                                            ->pluck('name', 'slug')
                                            ->toArray();
                                    })
                                    ->columns(1)
                                    ->helperText($t('Selectează ce notificări primește organizatorul pentru acest eveniment.', 'Select which notifications the organizer receives for this event.')),
                            ]),

                        // Alte platforme de ticketing pe care se vinde evenimentul (date din tics.ro,
                        // sincronizate din oră în oră de tics:sync-listings; butonul reface acum).
                        SC\Section::make($t('Alte platforme', 'Other platforms'))
                            ->icon('heroicon-o-globe-alt')
                            ->compact()
                            ->collapsible()
                            ->visible(fn (?Event $record) => $record && $record->exists
                                && app(\App\Services\Tics\TicsListingsService::class)->appliesTo($record))
                            ->headerActions([
                                \Filament\Actions\Action::make('refreshTicsListing')
                                    ->label($t('Reîmprospătează din tics.ro', 'Refresh from tics.ro'))
                                    ->icon('heroicon-o-arrow-path')
                                    ->iconButton()
                                    ->tooltip($t('Reîmprospătează din tics.ro', 'Refresh from tics.ro'))
                                    ->action(function (?Event $record, $livewire) use ($t) {
                                        $tics = app(\App\Services\Tics\TicsListingsService::class);
                                        if (! $record || ! $tics->enabled()) {
                                            \Filament\Notifications\Notification::make()
                                                ->title($t('Integrarea tics.ro nu e configurată', 'tics.ro integration is not configured'))
                                                ->warning()->send();

                                            return;
                                        }
                                        $ok = $tics->sync(collect([$record])) > 0;
                                        $record->unsetRelation('ticsListing');
                                        $notice = \Filament\Notifications\Notification::make()
                                            ->title($ok ? $t('Date actualizate din tics.ro', 'Updated from tics.ro') : $t('tics.ro nu a răspuns', 'tics.ro did not respond'));
                                        $ok ? $notice->success() : $notice->danger();
                                        $notice->send();
                                    }),
                            ])
                            ->schema([
                                Forms\Components\Placeholder::make('tics_listing_info')
                                    ->hiddenLabel()
                                    ->content(fn (?Event $record) => $record
                                        ? new HtmlString(static::renderTicsListing($record, $t))
                                        : ''),
                            ]),


                        // 6. Activity Log (doar pentru edit)
                        SC\Section::make($t('Activitate recentă', 'Recent activity'))
                            ->icon('heroicon-o-clock')
                            ->compact()
                            ->collapsed()
                            ->visible(fn (?Event $record) => $record && $record->exists)
                            ->schema([
                                Forms\Components\Placeholder::make('recent_activity')
                                    ->hiddenLabel()
                                    ->content(function (?Event $record) use ($t) {
                                        if (!$record) return '';

                                        $html = "<div class='space-y-3 text-sm'>";

                                        // Try to get activity log from spatie/laravel-activitylog
                                        try {
                                            $activities = \Spatie\Activitylog\Models\Activity::query()
                                                ->where('subject_type', Event::class)
                                                ->where('subject_id', $record->id)
                                                ->orderByDesc('created_at')
                                                ->limit(3)
                                                ->get();

                                            if ($activities->isNotEmpty()) {
                                                foreach ($activities as $activity) {
                                                    $eventName = match ($activity->event ?? $activity->description) {
                                                        'created' => $t('Creat', 'Created'),
                                                        'updated' => $t('Modificat', 'Modified'),
                                                        'deleted' => $t('Șters', 'Deleted'),
                                                        'published' => $t('Publicat', 'Published'),
                                                        'unpublished' => $t('Nepublicat', 'Unpublished'),
                                                        default => ucfirst($activity->event ?? $activity->description ?? $t('Acțiune', 'Action')),
                                                    };

                                                    $iconBg = match ($activity->event ?? $activity->description) {
                                                        'created' => 'bg-emerald-900',
                                                        'updated' => 'bg-blue-900',
                                                        'deleted' => 'bg-red-900',
                                                        'published' => 'bg-green-900',
                                                        default => 'bg-gray-700',
                                                    };

                                                    $iconColor = match ($activity->event ?? $activity->description) {
                                                        'created' => 'text-emerald-400',
                                                        'updated' => 'text-blue-400',
                                                        'deleted' => 'text-red-400',
                                                        'published' => 'text-green-400',
                                                        default => 'text-gray-400',
                                                    };

                                                    $causer = $activity->causer?->name ?? 'Sistem';
                                                    $time = $activity->created_at->diffForHumans();

                                                    $html .= "
                                                        <div class='flex gap-2'>
                                                            <div class='w-6 h-6 {$iconBg} rounded-full flex items-center justify-center flex-shrink-0'>
                                                                <svg class='w-3 h-3 {$iconColor}' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'/></svg>
                                                            </div>
                                                            <div class='flex-1 min-w-0'>
                                                                <div class='text-gray-300'>{$eventName}</div>
                                                                <div class='text-xs text-gray-500'>{$causer} · {$time}</div>
                                                            </div>
                                                        </div>
                                                    ";
                                                }
                                            } else {
                                                throw new \Exception('No activities found');
                                            }
                                        } catch (\Exception $e) {
                                            // Fallback to basic info from timestamps
                                            $lastModLabel = $t('Ultima modificare', 'Last modified');
                                            $createdLabel = $t('Creat', 'Created');
                                            $html .= "
                                                <div class='flex gap-2'>
                                                    <div class='flex items-center justify-center flex-shrink-0 w-6 h-6 bg-gray-700 rounded-full'>
                                                        <svg class='w-3 h-3 text-gray-400' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'/></svg>
                                                    </div>
                                                    <div>
                                                        <div class='text-gray-300'>{$lastModLabel}</div>
                                                        <div class='text-xs text-gray-500'>" . $record->updated_at->diffForHumans() . "</div>
                                                    </div>
                                                </div>
                                                <div class='flex gap-2'>
                                                    <div class='flex items-center justify-center flex-shrink-0 w-6 h-6 rounded-full bg-emerald-900'>
                                                        <svg class='w-3 h-3 text-emerald-400' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 6v6m0 0v6m0-6h6m-6 0H6'/></svg>
                                                    </div>
                                                    <div>
                                                        <div class='text-gray-300'>{$createdLabel}</div>
                                                        <div class='text-xs text-gray-500'>" . \App\Support\MarketplaceTz::fmt($record->created_at, 'd M Y, H:i', fallback: '') . "</div>
                                                    </div>
                                                </div>
                                            ";
                                        }

                                        $html .= "</div>";

                                        // Link to full activity log page
                                        $viewHistoryLabel = $t('Vezi tot istoricul →', 'View full history →');
                                        $html .= "<a href='" . static::getUrl('activity-log', ['record' => $record]) . "' class='block mt-3 text-xs transition-colors text-primary-400 hover:text-primary-300'>{$viewHistoryLabel}</a>";

                                        return new HtmlString($html);
                                    }),
                            ]),

                        // 6. Publish Checklist (sticky)
                        SC\Section::make($t('Checklist publicare', 'Publish Checklist'))
                            ->icon('heroicon-o-clipboard-document-check')
                            ->compact()
                            ->collapsible()
                            ->extraAttributes(['class' => 'sticky top-8 z-10'])
                            ->schema([
                                Forms\Components\Placeholder::make('publish_checklist')
                                    ->hiddenLabel()
                                    ->live(onBlur: true)
                                    ->content(function (SGet $get, ?Event $record) use ($marketplaceLanguage, $t) {
                                        // Check ticket types from form state or database
                                        $ticketTypesData = $get('ticketTypes') ?? [];
                                        $hasTicketTypes = false;

                                        if (!empty($ticketTypesData)) {
                                            // Check if any ticket type has a name set
                                            foreach ($ticketTypesData as $tt) {
                                                if (!empty($tt['name'])) {
                                                    $hasTicketTypes = true;
                                                    break;
                                                }
                                            }
                                        } elseif ($record && $record->exists) {
                                            // Fallback to database
                                            $hasTicketTypes = $record->ticketTypes()->count() > 0;
                                        }

                                        // For images, check record directly to avoid triggering re-renders during upload
                                        $hasImages = ($record && (!empty($record->poster_url) || !empty($record->hero_image_url)));

                                        $checks = [
                                            ['done' => !empty($get("title.{$marketplaceLanguage}")), 'label' => $t('Titlu eveniment', 'Event title'), 'icon' => 'text'],
                                            ['done' => $hasImages, 'label' => $t('Imagini încărcate', 'Images uploaded'), 'icon' => 'image'],
                                            ['done' => !empty($get('venue_id')) || !empty($get('venue_name')), 'label' => $t('Locație setată', 'Location set'), 'icon' => 'location'],
                                            ['done' => !empty($get('event_date')) || !empty($get('range_start_date')), 'label' => $t('Date setate', 'Dates set'), 'icon' => 'calendar'],
                                            ['done' => !empty($get('marketplace_organizer_id')), 'label' => $t('Organizator selectat', 'Organizer selected'), 'icon' => 'user'],
                                            ['done' => $hasTicketTypes, 'label' => $t('Tipuri de bilete', 'Ticket types'), 'icon' => 'ticket'],
                                        ];

                                        $completed = collect($checks)->where('done', true)->count();
                                        $total = count($checks);
                                        $isReady = $completed === $total;

                                        $html = "<div class='space-y-1.5'>";
                                        foreach ($checks as $check) {
                                            $icon = $check['done']
                                                ? '<svg class="w-4 h-4 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>'
                                                : '<svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/></svg>';
                                            $textClass = $check['done'] ? 'text-gray-400 line-through' : 'text-white';
                                            $html .= "<div class='flex items-center gap-2'>{$icon}<span class='text-sm {$textClass}'>{$check['label']}</span></div>";
                                        }
                                        $html .= "</div>";

                                        // Status badge
                                        $statusColor = $isReady ? 'bg-emerald-500/20 text-emerald-400' : 'bg-amber-500/20 text-amber-400';
                                        $statusText = $isReady ? $t('Gata pentru publicare', 'Ready to publish') : $t('Incomplet', 'Incomplete');
                                        $completedLabel = $t('completate', 'completed');
                                        $html .= "<div class='flex items-center justify-between mt-3'>";
                                        $html .= "<span class='text-xs text-gray-400'>{$completed}/{$total} {$completedLabel}</span>";
                                        $html .= "<span class='px-2 py-0.5 text-[10px] font-bold rounded {$statusColor}'>{$statusText}</span>";
                                        $html .= "</div>";

                                        return new HtmlString($html);
                                    }),
                            ]),
                    ]),
            ]),
        ])->columns(1);
    }

    /**
     * Check if an event has already ended (date is in the past).
     * Used to disable minDate constraints on past events so they can still be edited.
     */
    /**
     * Send approval / rejection notifications to the organizer who submitted
     * the event: an in-app MarketplaceNotification row + a marketplace-routed
     * email. Called from the Approve / Reject Filament actions.
     */
    /**
     * Whether the event was created from the organizer account (vs. by staff in
     * this panel). Events carry no creator column, so this reads the causer of
     * the "created" activity. Only called for unpublished, unsubmitted rows.
     */
    protected static function wasCreatedByOrganizer(Event $event): bool
    {
        if (!$event->marketplace_organizer_id) {
            return false;
        }

        $organizerTypes = array_unique([
            \App\Models\MarketplaceOrganizer::class,
            (new \App\Models\MarketplaceOrganizer)->getMorphClass(),
        ]);

        return \Spatie\Activitylog\Models\Activity::query()
            ->whereIn('subject_type', array_unique([Event::class, $event->getMorphClass()]))
            ->where('subject_id', $event->id)
            ->where('event', 'created')
            ->whereIn('causer_type', $organizerTypes)
            ->exists();
    }

    protected static function notifyOrganizerEventDecision(Event $event, string $decision, ?string $reason = null): void
    {
        $organizer = $event->marketplaceOrganizer;
        if (!$organizer) {
            return;
        }
        $client = $organizer->marketplaceClient ?? $event->marketplaceClient;

        $eventTitle = $event->getTranslation('title') ?? 'Eveniment';

        try {
            if ($decision === 'approved') {
                $title = 'Evenimentul "' . $eventTitle . '" a fost aprobat';
                $message = 'Evenimentul tău a fost aprobat și este acum publicat pe ' . ($client?->name ?? 'marketplace') . '.';
                $type = \App\Models\MarketplaceNotification::TYPE_EVENT_APPROVED;
                $emailSubject = 'Eveniment aprobat: ' . $eventTitle;
                $emailHtml = '<p>Salut,</p>'
                    . '<p>Evenimentul tău <strong>' . e($eventTitle) . '</strong> a fost <strong style="color:#16a34a">aprobat</strong> și este acum publicat pe site.</p>'
                    . '<p>Îl poți gestiona din contul tău de organizator.</p>';
            } else {
                $title = 'Evenimentul "' . $eventTitle . '" a fost respins';
                $message = 'Motiv: ' . ($reason ?: '—') . ' — poți edita și retrimite spre aprobare.';
                $type = \App\Models\MarketplaceNotification::TYPE_EVENT_REJECTED;
                $emailSubject = 'Eveniment respins: ' . $eventTitle;
                $emailHtml = '<p>Salut,</p>'
                    . '<p>Evenimentul tău <strong>' . e($eventTitle) . '</strong> a fost <strong style="color:#dc2626">respins</strong>. Motivul indicat de echipa marketplace este:</p>'
                    . '<blockquote style="border-left:4px solid #dc2626;padding:8px 12px;margin:12px 0;background:#fef2f2;color:#7f1d1d">' . nl2br(e((string) $reason)) . '</blockquote>'
                    . '<p>Poți edita evenimentul în contul tău și retrimite spre aprobare după ce ai făcut modificările.</p>';
            }

            $notificationData = [
                'event_id' => $event->id,
                'event_title' => $eventTitle,
                'decision' => $decision,
            ];
            if ($decision === 'rejected' && $reason) {
                $notificationData['rejection_reason'] = $reason;
            }

            \App\Models\MarketplaceNotification::create([
                'marketplace_client_id' => $client?->id ?? $event->marketplace_client_id,
                'marketplace_organizer_id' => $organizer->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $notificationData,
                'actionable_type' => Event::class,
                'actionable_id' => $event->id,
                'action_url' => '/organizator/event/' . $event->id . '?action=edit',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('marketplace')->error('Failed to create event decision notification', [
                'event_id' => $event->id,
                'decision' => $decision,
                'error' => $e->getMessage(),
            ]);
        }

        if ($organizer->email && $client) {
            try {
                \App\Http\Controllers\Api\MarketplaceClient\BaseController::sendViaMarketplace(
                    $client,
                    $organizer->email,
                    $organizer->name ?? '',
                    $emailSubject,
                    $emailHtml,
                    [
                        'organizer_id' => $organizer->id,
                        'related_id' => $event->id,
                        'template_slug' => 'event_' . $decision,
                    ]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::channel('marketplace')->error('Failed to email organizer about event decision', [
                    'event_id' => $event->id,
                    'decision' => $decision,
                    'organizer_id' => $organizer->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected static function isEventEnded(?Event $record): bool
    {
        if (!$record || !$record->exists) {
            return false;
        }

        $eventEndDateTime = null;
        if ($record->duration_mode === 'single_day' && $record->event_date) {
            $endTime = $record->end_time ?? '23:59';
            $eventEndDateTime = Carbon::parse($record->event_date->format('Y-m-d') . ' ' . $endTime);
        } elseif ($record->duration_mode === 'range' && $record->range_end_date) {
            $endTime = $record->range_end_time ?? '23:59';
            $eventEndDateTime = Carbon::parse($record->range_end_date->format('Y-m-d') . ' ' . $endTime);
        } elseif ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
            $lastSlot = collect($record->multi_slots)->sortByDesc('date')->first();
            if ($lastSlot) {
                $endTime = $lastSlot['end_time'] ?? '23:59';
                $eventEndDateTime = Carbon::parse($lastSlot['date'] . ' ' . $endTime);
            }
        }

        return $eventEndDateTime && $eventEndDateTime->isPast();
    }

    /**
     * Whether the event's start date is in the past. Used alongside
     * isEventEnded() to relax minDate on date pickers — an event that has
     * already begun (but isn't yet finished) shouldn't block edits because
     * its stored start date is older than today.
     */
    protected static function isEventStarted(?Event $record): bool
    {
        if (!$record || !$record->exists) {
            return false;
        }

        $startDate = null;
        if ($record->duration_mode === 'single_day' && $record->event_date) {
            $startDate = Carbon::parse($record->event_date->format('Y-m-d'));
        } elseif ($record->duration_mode === 'range' && $record->range_start_date) {
            $startDate = Carbon::parse($record->range_start_date->format('Y-m-d'));
        } elseif ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
            $firstSlot = collect($record->multi_slots)->sortBy('date')->first();
            if ($firstSlot && !empty($firstSlot['date'])) {
                $startDate = Carbon::parse($firstSlot['date']);
            }
        }

        return $startDate && $startDate->startOfDay()->isPast();
    }

    /**
     * Codul de stare al evenimentului (folosit de coloanele "Stare" si "Status").
     */
    private static function eventStatusCode($record): string
    {
        // Determine event end date based on duration mode
        $endDate = null;

        if ($record->duration_mode === 'range') {
            $endDate = $record->range_end_date ?? $record->range_start_date;
        } elseif ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
            $lastSlot = collect($record->multi_slots)->pluck('date')->filter()->sort()->last();
            $endDate = $lastSlot ? Carbon::parse($lastSlot) : null;
        } else {
            // Single day
            $endDate = $record->event_date;
        }

        if ($endDate && $endDate->endOfDay()->isPast()) {
            return 'ended';
        }

        // Not live yet: say where it stands in the approval
        // flow, so a draft the organizer is still working on
        // isn't mistaken for something staff has to handle.
        if (!$record->is_published) {
            if ($record->rejected_at) {
                return 'rejected';
            }
            if ($record->submitted_at) {
                return 'pending_approval';
            }

            return self::wasCreatedByOrganizer($record) ? 'organizer_draft' : 'draft';
        }

        return $endDate ? 'active' : 'unknown';
    }

    /**
     * Prima si ultima zi a evenimentului, pentru ziua saptamanii din coloana "Data".
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private static function eventDateBounds($record): array
    {
        if ($record->duration_mode === 'range' && $record->range_start_date) {
            return [$record->range_start_date, $record->range_end_date];
        }

        if ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
            $slots = collect($record->multi_slots)->pluck('date')->filter()->sort();
            if ($slots->isNotEmpty()) {
                return [Carbon::parse($slots->first()), Carbon::parse($slots->last())];
            }
        }

        $single = $record->event_date ?? $record->range_start_date;

        return [$single, null];
    }

    /**
     * Loc ramas / cota si procentul vandut, pentru coloana "Disponibil" (memorat per cerere).
     * Doar biletele valid/used ocupa capacitate; tipurile cu stoc independent nu intra aici.
     *
     * @return array{remaining: int, quota: int, sold: int, pct: float}|null
     */
    private static function capacityStats($record): ?array
    {
        static $memo = [];

        if ($record->general_quota === null) {
            return null;
        }

        $key = $record->getKey();
        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $nonIndepIds = $record->ticketTypes
            ->where('is_independent_stock', false)
            ->pluck('id');
        // Only valid/used tickets occupy capacity. The old
        // "everything except cancelled/refunded" filter also
        // counted `pending` tickets from unpaid/in-progress
        // orders, inflating the sold figure.
        $activeCount = $nonIndepIds->isEmpty() ? 0 : \App\Models\Ticket::whereIn('ticket_type_id', $nonIndepIds)
            ->whereIn('status', ['valid', 'used'])
            ->count();
        $quota = (int) $record->general_quota;

        return $memo[$key] = [
            'remaining' => max(0, $quota - $activeCount),
            'quota' => $quota,
            'sold' => $activeCount,
            'pct' => $quota > 0 ? ($activeCount / $quota) * 100 : 0,
        ];
    }

    public static function table(Table $table): Table
    {
        $marketplace = static::getMarketplaceClient();
        $lang = $marketplace?->settings['default_language'] ?? null;
        $marketplaceLanguage = (!empty($lang)) ? $lang : 'ro';

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->getStateUsing(fn (Event $record) => $record->getTranslation('title', 'ro') ?: $record->getTranslation('title', 'en'))
                    ->searchable(query: function ($query, string $search): void {
                        $term = '%' . mb_strtolower($search) . '%';
                        $isPgsql = \DB::getDriverName() === 'pgsql';
                        $query->where(function ($q) use ($term, $isPgsql) {
                            if ($isPgsql) {
                                $q->whereRaw("unaccent(LOWER(title::jsonb->>'ro')) LIKE unaccent(?)", [$term])
                                  ->orWhereRaw("unaccent(LOWER(title::jsonb->>'en')) LIKE unaccent(?)", [$term]);
                            } else {
                                $q->whereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(title, '$.ro'))) LIKE ?", [$term])
                                  ->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(title, '$.en'))) LIKE ?", [$term]);
                            }
                        });
                    })
                    ->sortable()
                    ->toggleable()
                    ->extraAttributes(['class' => 'ep-title-cell'])
                    ->formatStateUsing(function ($state, Event $record) {
                        $expiringIcon = '';
                        if ($record->hasExpiringTicketsWithoutReplacement()) {
                            $expiringIcon = '<span title="Tip de bilet expiră în următoarele 24h fără înlocuitor" style="display:inline-flex;vertical-align:middle;margin-right:6px;color:#d97706;">'
                                . '<svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                                . '</span>';
                        }

                        // Alertele operationale (aceleasi ca in coloana "!") stau langa titlu.
                        $alertsCount = app(\App\Services\EventAlertsService::class)->getAlertsCount($record);
                        $alertBadge = $alertsCount > 0
                            ? '<span class="ep-alert" title="' . $alertsCount . ' alerte operaționale — deschide evenimentul pentru detalii">' . $alertsCount . '</span>'
                            : '';

                        // Seating map: an icon next to the title instead of a text note.
                        $seatIcon = ! empty($record->seating_layout_id)
                            ? '<span class="ep-seat" title="' . e(__('Hartă de locuri')) . '" aria-label="' . e(__('Hartă de locuri')) . '">'
                                . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2z"/><path d="M9 4v14M15 6v14"/></svg>'
                                . '</span>'
                            : '';

                        $html = $expiringIcon . '<a href="' . static::getUrl('edit', ['record' => $record]) . '" class="ep-title-link">' . e($state) . '</a>' .
                            $seatIcon .
                            $alertBadge .
                            '<button type="button" wire:click="mountTableAction(\'editTitle\', \'' . $record->getKey() . '\')" class="ep-title-edit" title="Quick Edit">' .
                                '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>' .
                            '</button>';

                        // Locatie + oras + nota de harta de locuri sub titlu (coloanele separate raman in "Coloane").
                        $placeParts = array_values(array_filter([
                            $record->venue?->getTranslation('name', app()->getLocale()),
                            $record->marketplaceCity?->getTranslation('name', app()->getLocale()),
                        ]));
                        if ($placeParts) {
                            $html .= '<div class="ep-sub">' . e(implode(' | ', $placeParts)) . '</div>';
                        }

                        // Show child events (representations) for multi_day/recurring parents
                        if ($record->is_template && $record->children()->exists()) {
                            $children = $record->children()->orderBy('occurrence_number')->limit(10)->get();
                            $html .= '<div class="mt-1 space-y-0.5">';
                            foreach ($children as $child) {
                                $childDate = $child->event_date?->format('d M Y') ?? '-';
                                $childTime = $child->start_time ?? '';
                                $childStatus = $child->isPast() ? '<span class="text-gray-400">încheiat</span>' : '<span class="text-green-600">activ</span>';
                                $childUrl = static::getUrl('edit', ['record' => $child]);
                                $html .= '<div class="flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400 pl-3 border-l-2 border-gray-200 dark:border-gray-700">'
                                    . '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>'
                                    . '<a href="' . $childUrl . '" class="hover:text-primary-600 hover:underline">' . $childDate . ($childTime ? " · {$childTime}" : '') . '</a>'
                                    . ' ' . $childStatus
                                    . '</div>';
                            }
                            if ($record->children()->count() > 10) {
                                $html .= '<div class="text-[10px] text-gray-400 pl-3">+' . ($record->children()->count() - 10) . ' mai multe...</div>';
                            }
                            $html .= '</div>';
                        }

                        // Poster thumbnail in front, like the venue avatar in the venues list.
                        $poster = $record->poster_url;
                        $src = filled($poster)
                            ? (preg_match('#^(https?:)?//#i', $poster) ? $poster : \Illuminate\Support\Facades\Storage::disk('public')->url($poster))
                            : null;
                        $thumb = $src
                            ? '<span class="ep-poster"><img src="' . e($src) . '" alt="" loading="lazy"></span>'
                            : '<span class="ep-poster" aria-hidden="true"></span>';

                        return new HtmlString('<div class="ep-ev">' . $thumb . '<div class="ep-ev-body">' . $html . '</div></div>');
                    }),

                // Alerts badge — red circle with count of "missing/redo"
                // documents (cerere avizare, decont, factură, impozit,
                // PV distrugere). Hidden when count = 0 so clean events
                // don't add visual noise. Count comes from
                // EventAlertsService which is cache-backed (5min TTL +
                // explicit invalidation on state changes), so this column
                // adds ~zero query cost per row.
                Tables\Columns\TextColumn::make('alerts_count')
                    ->label('!')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->getStateUsing(fn (Event $record): int =>
                        app(\App\Services\EventAlertsService::class)->getAlertsCount($record))
                    ->formatStateUsing(function (int $state): HtmlString {
                        if ($state <= 0) {
                            return new HtmlString('');
                        }
                        return new HtmlString(
                            '<span title="' . $state . ' alerte operaționale — deschide evenimentul pentru detalii" '
                            . 'style="display:inline-flex;align-items:center;justify-content:center;'
                            . 'min-width:24px;height:24px;padding:0 6px;border-radius:12px;'
                            . 'background:#ef4444;color:#ffffff;font-weight:700;font-size:12px;'
                            . 'line-height:1;">' . $state . '</span>'
                        );
                    }),

                Tables\Columns\IconColumn::make('seating_layout_id')
                    ->label(__('Seating'))
                    ->boolean()
                    ->trueIcon('heroicon-o-map')
                    ->falseIcon('heroicon-o-minus')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->getStateUsing(fn ($record) => !empty($record->seating_layout_id))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('event_date')
                    ->label(__('Event Date'))
                    ->getStateUsing(function ($record) {
                        // Range: show interval
                        if ($record->duration_mode === 'range') {
                            $start = $record->range_start_date;
                            $end = $record->range_end_date;

                            if ($start && $end) {
                                // Same month and year: "15-20 Ian 2025"
                                if ($start->format('m Y') === $end->format('m Y')) {
                                    return $start->format('d') . '-' . $end->format('d M Y');
                                }
                                // Same year, different months: "15 Ian - 20 Feb 2025"
                                if ($start->format('Y') === $end->format('Y')) {
                                    return $start->format('d M') . ' - ' . $end->format('d M Y');
                                }
                                // Different years: "15 Dec 2024 - 5 Ian 2025"
                                return $start->format('d M Y') . ' - ' . $end->format('d M Y');
                            }

                            if ($start) {
                                return 'din ' . $start->format('d M Y');
                            }
                        }

                        // Multi-day: show first and last slot dates
                        if ($record->duration_mode === 'multi_day' && !empty($record->multi_slots)) {
                            $slots = collect($record->multi_slots)->pluck('date')->filter()->sort();
                            if ($slots->count() > 1) {
                                $first = Carbon::parse($slots->first());
                                $last = Carbon::parse($slots->last());
                                if ($first->format('m Y') === $last->format('m Y')) {
                                    return $first->format('d') . '-' . $last->format('d M Y');
                                }
                                return $first->format('d M') . ' - ' . $last->format('d M Y');
                            } elseif ($slots->count() === 1) {
                                return Carbon::parse($slots->first())->format('d M Y');
                            }
                        }

                        // Single day: event_date or range_start_date fallback
                        return $record->event_date?->format('d M Y')
                            ?? $record->range_start_date?->format('d M Y')
                            ?? '-';
                    })
                    ->description(function ($record) {
                        [$start, $end] = self::eventDateBounds($record);
                        if (! $start) {
                            return null;
                        }
                        $start = $start->copy()->locale(app()->getLocale());
                        if (! $end || $end->isSameDay($start)) {
                            return mb_strtoupper($start->isoFormat('dddd'));
                        }

                        return mb_strtoupper($start->isoFormat('ddd') . '–' . $end->copy()->locale(app()->getLocale())->isoFormat('ddd'));
                    })
                    ->extraAttributes(['class' => 'ep-nowrap ep-date'])
                    ->sortable(query: function ($query, string $direction) {
                        $query->orderByRaw('COALESCE(event_date, range_start_date) ' . $direction);
                    })
                    ->toggleable(),
                Tables\Columns\TextColumn::make('marketplaceOrganizer.name')
                    ->label(__('Organizer'))
                    ->searchable(query: function ($query, string $search): void {
                        $term = '%' . mb_strtolower($search) . '%';
                        if (\DB::getDriverName() === 'pgsql') {
                            $query->whereHas('marketplaceOrganizer', fn ($q) =>
                                $q->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', [$term])
                                  ->orWhereRaw('unaccent(LOWER(company_name)) LIKE unaccent(?)', [$term])
                            );
                        } else {
                            $query->whereHas('marketplaceOrganizer', fn ($q) =>
                                $q->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', [$term])
                                  ->orWhereRaw('unaccent(LOWER(company_name)) LIKE unaccent(?)', [$term])
                            );
                        }
                    })
                    ->sortable()
                    ->toggleable()
                    ->limit(20)
                    ->tooltip(fn ($record) => $record->marketplaceOrganizer?->name)
                    ->extraAttributes(['style' => 'max-width:140px; overflow:hidden; text-overflow:ellipsis; font-size:0.75rem;'])
                    ->url(fn (Event $record) => $record->marketplace_organizer_id
                        ? \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('edit', ['record' => $record->marketplace_organizer_id])
                        : null),
                Tables\Columns\TextColumn::make('general_quota')
                    ->label(__('Disponibil'))
                    ->getStateUsing(function ($record) {
                        $stats = self::capacityStats($record);
                        return $stats ? $stats['remaining'] . '/' . $stats['quota'] : '—';
                    })
                    // Bara arata cota vanduta; pragurile de culoare sunt cele de pana acum
                    // (>= 80% verde, >= 50% galben, sub 50% rosu).
                    ->formatStateUsing(function ($state, $record) {
                        $stats = self::capacityStats($record);
                        if (! $stats) {
                            return new HtmlString('<span class="ep-sub">—</span>');
                        }
                        $color = match (true) {
                            $stats['pct'] >= 80 => '#10b981',
                            $stats['pct'] >= 50 => '#f59e0b',
                            default => '#ef4444',
                        };
                        $width = min(100, max((int) round($stats['pct']), $stats['sold'] > 0 ? 2 : 0));

                        return new HtmlString(
                            '<div class="ep-cap" title="' . (int) round($stats['pct']) . '% vândut">'
                            . '<div class="ep-bar"><div class="ep-bar-fill" style="width:' . $width . '%;background:' . $color . ';"></div></div>'
                            . '<span class="ep-cap-n">' . $stats['remaining'] . '/' . $stats['quota'] . '</span>'
                            . '</div>'
                        );
                    })
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('venue_id')
                    ->label(__('Venue'))
                    ->formatStateUsing(fn ($state, $record) => $record->venue?->getTranslation('name', app()->getLocale()) ?? '-')
                    ->limit(20)
                    ->tooltip(fn ($state, $record) => $record->venue?->getTranslation('name', app()->getLocale()))
                    ->extraAttributes(['style' => 'max-width:140px; overflow:hidden; text-overflow:ellipsis; font-size:0.75rem;'])
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('marketplace_city_id')
                    ->label(__('Oraș'))
                    ->formatStateUsing(fn ($state, $record) => $record->marketplaceCity?->getTranslation('name', app()->getLocale()) ?? '-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('eventTypes_display')
                    ->label(__('Categorie'))
                    ->badge()
                    ->getStateUsing(fn (Event $record) => $record->eventTypes->map(fn($t) => $t->getTranslation('name', app()->getLocale()))->implode(', '))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('eventGenres_display')
                    ->label(__('Gen'))
                    ->badge()
                    ->color('info')
                    ->getStateUsing(fn (Event $record) => $record->eventGenres->map(fn($g) => $g->getTranslation('name', app()->getLocale()))->implode(', '))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\BadgeColumn::make('manifestation_type')
                    ->label(__('Tip manifestare'))
                    ->formatStateUsing(fn ($state) => match($state) {
                        'muzicala' => 'Muzicală',
                        'artistica' => 'Artistică',
                        'sportiva' => 'Sportivă',
                        'altele' => 'Altele',
                        default => '-',
                    })
                    ->colors([
                        'primary' => 'muzicala',
                        'success' => 'artistica',
                        'warning' => 'sportiva',
                        'gray' => 'altele',
                    ])
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('artists_display')
                    ->label(__('Artiști'))
                    ->getStateUsing(fn (Event $record) => $record->artists->pluck('name')->implode(', ') ?: '-')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('stare')
                    ->label(__('Stare'))
                    ->getStateUsing(fn ($record) => self::eventStatusCode($record))
                    ->formatStateUsing(function ($state, $record) {
                        $base = match ($state) {
                            'active' => __('Activ'),
                            'ended' => __('Încheiat'),
                            'organizer_draft' => __('Ciornă la organizator'),
                            'draft' => __('Ciornă'),
                            'pending_approval' => __('De aprobat'),
                            'rejected' => __('Respins'),
                            default => $record->is_published ? __('Publicat') : '—',
                        };
                        $tone = match (true) {
                            $state === 'pending_approval' => 'warn',
                            $state === 'rejected' => 'bad',
                            $state === 'active' || ($state === 'unknown' && $record->is_published) => 'ok',
                            default => 'mute',
                        };
                        // Publicat / nepublicat ramane vizibil (coloana "Publicat" e in "Coloane").
                        $label = match (true) {
                            $state === 'active' => $base . ' | ' . __('publicat'),
                            $state === 'ended' => $base . ' | ' . ($record->is_published ? __('publicat') : __('nepublicat')),
                            default => $base,
                        };
                        $tip = match ($state) {
                            'organizer_draft' => 'Organizatorul încă lucrează la eveniment și nu l-a trimis spre aprobare. Nu necesită nicio acțiune.',
                            'draft' => 'Eveniment nepublicat, netrimis spre aprobare.',
                            'pending_approval' => 'Organizatorul a trimis evenimentul spre aprobare. Deschide-l pentru a-l aproba sau respinge.',
                            'rejected' => 'Respins; organizatorul îl poate edita și retrimite.',
                            default => '',
                        };

                        $html = '<span class="ep-pill ep-pill--' . $tone . '"' . ($tip !== '' ? ' title="' . e($tip) . '"' : '') . '><span class="ep-dot"></span>' . e($label) . '</span>';
                        if ($record->is_cancelled) {
                            $html .= ' <span class="ep-pill ep-pill--bad">' . e(__('Anulat')) . '</span>';
                        }
                        if ($record->is_sold_out) {
                            $html .= ' <span class="ep-pill ep-pill--warn">' . e(__('Sold out')) . '</span>';
                        }
                        // Organizer changes waiting for review; Aprobă / Respinge sit at the end of the row.
                        if ($record->pending_changes_status === 'pending' && ! $record->isPast()) {
                            $html .= ' <span class="ep-pill ep-pill--warn" title="' . e(__('Organizatorul a trimis modificări care așteaptă aprobarea.')) . '"><span class="ep-dot"></span>' . e(__('Modificări de aprobat')) . '</span>';
                        }

                        return new HtmlString('<div class="ep-stare">' . $html . '</div>');
                    })
                    ->toggleable(),
                Tables\Columns\BadgeColumn::make('status_display')
                    ->label(__('Status'))
                    ->getStateUsing(fn ($record) => self::eventStatusCode($record))
                    ->formatStateUsing(fn ($state) => match($state) {
                        'active' => 'Activ',
                        'ended' => 'Încheiat',
                        'organizer_draft' => 'Ciornă la organizator',
                        'draft' => 'Ciornă',
                        'pending_approval' => 'De aprobat',
                        'rejected' => 'Respins',
                        default => '-',
                    })
                    ->color(fn ($state) => match($state) {
                        'active' => 'success',
                        'pending_approval' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(fn ($state) => match($state) {
                        'organizer_draft' => 'Organizatorul încă lucrează la eveniment și nu l-a trimis spre aprobare. Nu necesită nicio acțiune.',
                        'draft' => 'Eveniment nepublicat, netrimis spre aprobare.',
                        'pending_approval' => 'Organizatorul a trimis evenimentul spre aprobare. Deschide-l pentru a-l aproba sau respinge.',
                        'rejected' => 'Respins; organizatorul îl poate edita și retrimite.',
                        default => null,
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_published')
                    ->boolean()
                    ->label(__('Publicat'))
                    ->trueIcon('heroicon-o-eye')
                    ->falseIcon('heroicon-o-eye-slash')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_cancelled')
                    ->boolean()
                    ->label(__('Cancelled'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_sold_out')
                    ->boolean()
                    ->label(__('Sold Out'))
                    ->toggleable(isToggledHiddenByDefault: true),
                // tics.ro: pe câte alte platforme se mai vinde (snapshot local, sincronizat din oră în oră).
                Tables\Columns\TextColumn::make('ticsListing.other_active_count')
                    ->label('tics.ro')
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? (string) (int) $state : '0')
                    ->color(fn ($state) => (int) $state > 0 ? 'warning' : 'gray')
                    ->tooltip(fn (Event $record) => collect($record->ticsListing?->activePlatforms() ?? [])
                        ->pluck('platform_name')->filter()->implode(', ') ?: null)
                    ->visible(fn () => app(\App\Services\Tics\TicsListingsService::class)->platformFor($marketplace?->id) !== null)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_published')
                    ->label(__('Publicat')),
                Tables\Filters\TernaryFilter::make('is_cancelled')
                    ->label(__('Anulat')),
                Tables\Filters\TernaryFilter::make('is_sold_out')
                    ->label(__('Sold out')),
                Tables\Filters\SelectFilter::make('marketplace_organizer_id')
                    ->label(__('Organizator'))
                    ->relationship('marketplaceOrganizer', 'name'),
                Tables\Filters\SelectFilter::make('venue_id')
                    ->label(__('Locație'))
                    ->searchable()
                    ->options(function () use ($marketplace) {
                        $ids = Event::query()
                            ->where('marketplace_client_id', $marketplace?->id)
                            ->whereNotNull('venue_id')
                            ->distinct()
                            ->pluck('venue_id');

                        return Venue::whereIn('id', $ids)->get()
                            ->mapWithKeys(fn (Venue $v) => [$v->id => (string) ($v->getTranslation('name', 'ro') ?: $v->getTranslation('name', 'en') ?: ('#' . $v->id))])
                            ->sort()
                            ->all();
                    }),
                Tables\Filters\SelectFilter::make('artist')
                    ->label(__('Artist'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Artist::query()
                        ->where('name', 'ilike', '%' . $search . '%')
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Artist::whereKey($value)->value('name'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('artists', fn ($q) => $q->where('artists.id', $data['value']))
                        : $query),
                Tables\Filters\Filter::make('has_pending_changes')
                    ->label(__('Modificări în așteptare'))
                    // Ended events no longer need a decision (same rule as the attention bar).
                    ->query(fn ($query) => $query->where('pending_changes_status', 'pending')
                        ->where(fn ($q) => $q->whereRaw('COALESCE(range_end_date, event_date) IS NULL')
                            ->orWhereRaw('COALESCE(range_end_date, event_date) >= CURRENT_DATE')))
                    ->toggle(),
                Tables\Filters\Filter::make('tics_other_platforms')
                    ->label(__('Se vinde și pe alte platforme (tics.ro)'))
                    ->query(fn ($query) => $query->whereHas('ticsListing', fn ($q) => $q->where('other_active_count', '>', 0)))
                    ->visible(fn () => app(\App\Services\Tics\TicsListingsService::class)->platformFor($marketplace?->id) !== null)
                    ->toggle(),
                Tables\Filters\Filter::make('tics_exclusive_conflict')
                    ->label(__('Contract exclusiv, dar vândut și în altă parte'))
                    ->query(fn ($query) => $query
                        ->whereHas('ticsListing', fn ($q) => $q->where('other_active_count', '>', 0))
                        ->whereHas('marketplaceOrganizer', fn ($q) => $q->where('work_mode', 'exclusive')))
                    ->visible(fn () => app(\App\Services\Tics\TicsListingsService::class)->platformFor($marketplace?->id) !== null)
                    ->toggle(),
            ], layout: \Filament\Tables\Enums\FiltersLayout::Dropdown)
            ->filtersTriggerAction(fn (\Filament\Actions\Action $action) => $action->label(__('Filtre'))->icon('heroicon-o-funnel')->button())
            ->columnManagerTriggerAction(fn (\Filament\Actions\Action $action) => $action->label(__('Coloane'))->icon('heroicon-o-view-columns')->button())
            ->searchPlaceholder(__('Caută titlu, organizator…'))
            ->modifyQueryUsing(fn ($query) => $query->with(['venue', 'marketplaceCity', 'marketplaceOrganizer']))
            ->actions([
                // Organizer live edits that landed as pending (organizer without
                // allow_live_edits). Approving applies them to the live event;
                // rejecting discards them. Only shown when something is pending.
                Action::make('approvePendingChanges')
                    ->label(__('Aprobă modificări'))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    // Compact: icon + tooltip, so the actions column stays narrow when a row has pending changes.
                    ->iconButton()
                    ->tooltip(__('Aprobă modificări'))
                    ->visible(fn (Event $record) => $record->pending_changes_status === 'pending' && ! $record->isPast())
                    ->modalHeading(__('Modificări trimise de organizator'))
                    ->modalDescription(__('Doar câmpurile schimbate de organizator. La aprobare se aplică pe evenimentul live numai acestea.'))
                    ->modalWidth(\Filament\Support\Enums\Width::SixExtraLarge)
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->modalContent(fn (Event $record) => view('filament.marketplace.events.pending-changes-diff', [
                        'event' => $record,
                        'diff' => app(\App\Services\Marketplace\EventLiveEditService::class)->diffPending($record),
                    ]))
                    ->modalSubmitActionLabel(__('Aprobă și publică'))
                    ->modalCancelActionLabel(__('Anulează'))
                    ->extraModalFooterActions(fn (Action $action) => [
                        $action->makeModalSubmitAction('rejectFromDiff', arguments: ['reject' => true])
                            ->label(__('Respinge'))
                            ->color('danger'),
                    ])
                    ->action(function (Event $record, array $arguments) {
                        $svc = app(\App\Services\Marketplace\EventLiveEditService::class);
                        if ($arguments['reject'] ?? false) {
                            $svc->rejectPending($record);
                            \Filament\Notifications\Notification::make()->title(__('Modificările au fost respinse.'))->send();
                            return;
                        }
                        $svc->approvePending($record);
                        \Filament\Notifications\Notification::make()->success()->title(__('Modificările au fost publicate.'))->send();
                    }),
                Action::make('rejectPendingChanges')
                    ->label(__('Respinge modificări'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip(__('Respinge modificări'))
                    ->visible(fn (Event $record) => $record->pending_changes_status === 'pending' && ! $record->isPast())
                    ->modalHeading(__('Respinge modificările organizatorului'))
                    ->modalDescription(__('Evenimentul live rămâne neschimbat. Acestea sunt modificările care se renunță.'))
                    ->modalWidth(\Filament\Support\Enums\Width::SixExtraLarge)
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->modalContent(fn (Event $record) => view('filament.marketplace.events.pending-changes-diff', [
                        'event' => $record,
                        'diff' => app(\App\Services\Marketplace\EventLiveEditService::class)->diffPending($record),
                    ]))
                    ->modalSubmitActionLabel(__('Respinge'))
                    ->modalCancelActionLabel(__('Anulează'))
                    ->action(function (Event $record) {
                        app(\App\Services\Marketplace\EventLiveEditService::class)->rejectPending($record);
                        \Filament\Notifications\Notification::make()->title(__('Modificările au fost respinse.'))->send();
                    }),
                Action::make('view_on_site')
                    ->label('')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(function (Event $record) {
                        $marketplace = $record->marketplaceClient;
                        if (!$marketplace) {
                            return null;
                        }
                        // MarketplaceClient has a single 'domain' field, not a 'domains' relationship
                        $domain = $marketplace->domain;
                        if (!$domain) {
                            return null;
                        }
                        // Strip any existing protocol from domain
                        $domain = preg_replace('#^(https?:?/?/?|//)#i', '', $domain);
                        $domain = ltrim($domain, '/');
                        $protocol = str_contains($domain, 'localhost') ? 'http' : 'https';
                        $url = $protocol . '://' . $domain . '/bilete/' . $record->slug;
                        // Add preview param if not published
                        if (!$record->is_published) {
                            $url .= '?preview=1';
                        }
                        return $url;
                    })
                    ->openUrlInNewTab(),
                Action::make('editTitle')
                    ->label('')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading(__('Editează titlul'))
                    ->modalWidth('md')
                    ->modalSubmitActionLabel(__('Salvează'))
                    ->extraAttributes(['class' => '!hidden'])
                    ->fillForm(fn (Event $record) => [
                        'title_ro' => $record->getTranslation('title', 'ro'),
                        'title_en' => $record->getTranslation('title', 'en'),
                    ])
                    ->form([
                        Forms\Components\TextInput::make('title_ro')
                            ->label(__('Titlu (RO)'))
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('title_en')
                            ->label(__('Title (EN)'))
                            ->maxLength(255),
                    ])
                    ->action(function (Event $record, array $data): void {
                        if (!empty($data['title_ro'])) {
                            $record->setTranslation('title', 'ro', $data['title_ro']);
                        }
                        if (!empty($data['title_en'])) {
                            $record->setTranslation('title', 'en', $data['title_en']);
                        }
                        $record->save();

                        \Filament\Notifications\Notification::make()
                            ->success()
                            ->title(__('Titlu actualizat'))
                            ->send();
                    }),
            ])
            ->bulkActions([
                // Publica / Depublica / Schimba status sunt la vedere; restul in "Mai multe".
                BulkAction::make('bulk_publish')
                    ->label(__('Publică'))
                    ->icon('heroicon-o-eye')
                    ->color('success')
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $records->each(fn ($record) => $record->update(['is_published' => true]));
                    })
                    ->deselectRecordsAfterCompletion(),

                BulkAction::make('bulk_unpublish')
                    ->label(__('Depublică'))
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $records->each(fn ($record) => $record->update(['is_published' => false]));
                    })
                    ->deselectRecordsAfterCompletion(),

                BulkAction::make('change_status')
                    ->label(__('Schimbă status'))
                    ->icon('heroicon-o-arrow-path')
                    ->form([
                        Forms\Components\Select::make('status')
                            ->label(__('Status'))
                            ->options([
                                'active' => __('Activ'),
                                'cancelled' => __('Anulat'),
                                'ended' => __('Încheiat'),
                            ])
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data) {
                        foreach ($records as $record) {
                            match ($data['status']) {
                                'cancelled' => $record->update(['is_cancelled' => true, 'cancelled_at' => now()]),
                                'ended' => $record->update(['is_cancelled' => false, 'cancelled_at' => null, 'status' => 'archived']),
                                'active' => $record->update(['is_cancelled' => false, 'cancelled_at' => null, 'status' => 'active']),
                            };
                        }
                    })
                    ->deselectRecordsAfterCompletion(),

                BulkActionGroup::make([
                    BulkAction::make('assign_venue')
                        ->label(__('Alocă venue'))
                        ->icon('heroicon-o-map-pin')
                        ->form([
                            Forms\Components\Select::make('venue_id')
                                ->label(__('Venue'))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->options(function () use ($marketplace) {
                                    $venueCountries = self::expandCountryVariants($marketplace?->settings['venue_countries'] ?? []);
                                    return Venue::query()
                                        ->when(!empty($venueCountries), fn ($q) => $q->whereIn('country', $venueCountries))
                                        ->get()
                                        ->mapWithKeys(fn ($venue) => [
                                            $venue->id => $venue->getTranslation('name', app()->getLocale())
                                                . ($venue->city ? ' (' . $venue->city . ')' : '')
                                        ])
                                        ->sort();
                                }),
                        ])
                        ->action(function (Collection $records, array $data) use ($marketplace) {
                            $venue = Venue::find($data['venue_id']);
                            if (!$venue) return;

                            $updateData = [
                                'venue_id' => $venue->id,
                                'address' => $venue->address ?? $venue->full_address ?? '',
                            ];

                            // Auto-match marketplace city
                            if ($venue->city) {
                                $cityName = strtolower(trim(Str::ascii($venue->city)));
                                $matchedCity = MarketplaceCity::where('marketplace_client_id', $marketplace?->id)
                                    ->where('is_visible', true)
                                    ->get()
                                    ->first(function ($city) use ($cityName) {
                                        $nameVariants = is_array($city->name) ? $city->name : [];
                                        foreach ($nameVariants as $lang => $name) {
                                            if (strtolower(trim(Str::ascii($name))) === $cityName) {
                                                return true;
                                            }
                                        }
                                        return false;
                                    });

                                if ($matchedCity) {
                                    $updateData['marketplace_city_id'] = $matchedCity->id;
                                }
                            }

                            $count = 0;
                            foreach ($records as $record) {
                                $record->venue_id = $updateData['venue_id'];
                                $record->address = $updateData['address'] ?? $record->address;
                                if (isset($updateData['marketplace_city_id'])) {
                                    $record->marketplace_city_id = $updateData['marketplace_city_id'];
                                }
                                $record->save();
                                $count++;
                            }

                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title("Venue alocat pentru {$count} evenimente")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('change_organizer')
                        ->label(__('Schimbă organizator'))
                        ->icon('heroicon-o-user-group')
                        ->form([
                            Forms\Components\Select::make('marketplace_organizer_id')
                                ->label(__('Organizator'))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->options(function () use ($marketplace) {
                                    return MarketplaceOrganizer::where('marketplace_client_id', $marketplace?->id)
                                        ->whereNotNull('verified_at')
                                        ->orderBy('name')
                                        ->pluck('name', 'id');
                                }),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $records->each(fn ($record) => $record->update([
                                'marketplace_organizer_id' => $data['marketplace_organizer_id'],
                            ]));
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('assign_category')
                        ->label(__('Setează categorie'))
                        ->icon('heroicon-o-tag')
                        ->form([
                            Forms\Components\Select::make('marketplace_event_category_id')
                                ->label(__('Categorie eveniment'))
                                ->options(function () use ($marketplace, $marketplaceLanguage) {
                                    return MarketplaceEventCategory::query()
                                        ->where('marketplace_client_id', $marketplace?->id)
                                        ->where('is_visible', true)
                                        ->with('parent')
                                        ->orderBy('sort_order')
                                        ->get()
                                        ->mapWithKeys(fn ($cat) => [
                                            $cat->id => ($cat->icon_emoji ? $cat->icon_emoji . ' ' : '')
                                                . ($cat->parent ? ($cat->parent->name[$marketplaceLanguage] ?? $cat->parent->name['ro'] ?? '') . ' > ' : '')
                                                . ($cat->name[$marketplaceLanguage] ?? $cat->name['ro'] ?? 'Unnamed')
                                        ]);
                                })
                                ->searchable()
                                ->preload()
                                ->required(),

                            Forms\Components\Select::make('event_types')
                                ->label(__('Tipuri eveniment (opțional, override)'))
                                ->options(function () {
                                    return EventType::whereNotNull('parent_id')
                                        ->get()
                                        ->mapWithKeys(fn ($t) => [$t->id => $t->getTranslation('name', app()->getLocale())])
                                        ->sort();
                                })
                                ->multiple()
                                ->preload()
                                ->searchable()
                                ->helperText(__('Lasă gol pentru a folosi tipurile din categorie')),

                            Forms\Components\Select::make('event_genres')
                                ->label(__('Genuri eveniment (opțional)'))
                                ->options(function () {
                                    return EventGenre::all()
                                        ->mapWithKeys(fn ($g) => [$g->id => $g->getTranslation('name', app()->getLocale())])
                                        ->sort();
                                })
                                ->multiple()
                                ->preload()
                                ->searchable(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $categoryId = $data['marketplace_event_category_id'];
                            $category = MarketplaceEventCategory::find($categoryId);

                            // Determine event types: from form override or from category
                            $eventTypeIds = !empty($data['event_types'])
                                ? $data['event_types']
                                : ($category?->event_type_ids ?? []);

                            $genreIds = $data['event_genres'] ?? [];

                            foreach ($records as $record) {
                                $record->update(['marketplace_event_category_id' => $categoryId]);

                                if (!empty($eventTypeIds)) {
                                    $record->eventTypes()->sync($eventTypeIds);
                                }

                                if (!empty($genreIds)) {
                                    $record->eventGenres()->sync($genreIds);
                                }
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('assign_manifestation_type')
                        ->label(__('Setează tip manifestare'))
                        ->icon('heroicon-o-sparkles')
                        ->form([
                            Forms\Components\Select::make('manifestation_type')
                                ->label(__('Tip manifestare'))
                                ->options([
                                    'muzicala' => __('Muzicală'),
                                    'artistica' => __('Artistică'),
                                    'teatrala' => __('Teatrală'),
                                    'standup' => __('Stand-up'),
                                    'sportiva' => __('Sportivă'),
                                    'altele' => __('Altele'),
                                ])
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            foreach ($records as $record) {
                                $record->update(['manifestation_type' => $data['manifestation_type']]);
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('assign_genres')
                        ->label(__('Setează genuri eveniment'))
                        ->icon('heroicon-o-puzzle-piece')
                        ->form([
                            Forms\Components\Select::make('genre_ids')
                                ->label(__('Genuri eveniment'))
                                ->options(function () {
                                    return EventGenre::all()
                                        ->mapWithKeys(fn ($g) => [$g->id => $g->getTranslation('name', app()->getLocale())])
                                        ->sort();
                                })
                                ->multiple()
                                ->preload()
                                ->searchable()
                                ->required(),

                        ])
                        ->action(function (Collection $records, array $data) {
                            $genreIds = $data['genre_ids'];
                            foreach ($records as $record) {
                                $record->eventGenres()->syncWithoutDetaching($genreIds);
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('assign_artists')
                        ->label(__('Setează artiști'))
                        ->icon('heroicon-o-musical-note')
                        ->form([
                            Forms\Components\Select::make('artist_ids')
                                ->label(__('Artiști'))
                                ->options(function () use ($marketplace) {
                                    $artistCountries = self::expandCountryVariants($marketplace?->settings['artist_countries'] ?? []);
                                    return Artist::withoutGlobalScopes()
                                        ->where('is_active', true)
                                        ->when(!empty($artistCountries), fn ($q) => $q->whereIn('country', $artistCountries))
                                        ->orderBy('name')
                                        ->pluck('name', 'id');
                                })
                                ->multiple()
                                ->preload()
                                ->searchable()
                                ->required(),

                        ])
                        ->action(function (Collection $records, array $data) {
                            $artistIds = $data['artist_ids'];

                            // Collect genre IDs from all selected artists
                            $artistGenreIds = \App\Models\ArtistGenre::withoutGlobalScopes()
                                ->whereHas('artists', fn ($q) => $q->whereIn('artists.id', $artistIds))
                                ->pluck('id')
                                ->toArray();

                            // Map artist genres to event genres by slug/name matching
                            $eventGenreIds = [];
                            if (!empty($artistGenreIds)) {
                                $artistGenres = \App\Models\ArtistGenre::withoutGlobalScopes()
                                    ->whereIn('id', $artistGenreIds)
                                    ->get();
                                foreach ($artistGenres as $ag) {
                                    $agName = $ag->getTranslation('name', 'en') ?: $ag->getTranslation('name', 'ro');
                                    $agSlug = $ag->slug;
                                    // Find matching event genre by slug or name
                                    $isPgsql = \DB::getDriverName() === 'pgsql';
                                    $nameTerm = '%' . mb_strtolower($agName) . '%';
                                    $match = EventGenre::where('slug', $agSlug)
                                        ->orWhereRaw($isPgsql ? "unaccent(LOWER((name::jsonb)->>'ro')) LIKE unaccent(?)" : "LOWER(JSON_UNQUOTE(JSON_EXTRACT(name, '$.ro'))) LIKE ?", [$nameTerm])
                                        ->orWhereRaw($isPgsql ? "unaccent(LOWER((name::jsonb)->>'en')) LIKE unaccent(?)" : "LOWER(JSON_UNQUOTE(JSON_EXTRACT(name, '$.en'))) LIKE ?", [$nameTerm])
                                        ->first();
                                    if ($match) {
                                        $eventGenreIds[] = $match->id;
                                    }
                                }
                                $eventGenreIds = array_unique($eventGenreIds);
                            }

                            foreach ($records as $record) {
                                // Attach artists
                                $existing = $record->artists()->pluck('artist_id')->toArray();
                                $newIds = array_diff($artistIds, $existing);
                                if (!empty($newIds)) {
                                    $maxSort = DB::table('event_artist')
                                        ->where('event_id', $record->id)
                                        ->max('sort_order') ?? 0;

                                    $pivotData = [];
                                    foreach ($newIds as $id) {
                                        $maxSort++;
                                        $pivotData[$id] = ['sort_order' => $maxSort];
                                    }
                                    $record->artists()->attach($pivotData);
                                }

                                // Copy artist genres to event genres
                                if (!empty($eventGenreIds)) {
                                    $record->eventGenres()->syncWithoutDetaching($eventGenreIds);
                                }
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make()
                        ->modalDescription(__('Se șterg doar evenimentele nepublicate, fără comenzi, bilete, deconturi sau sub-evenimente. Celelalte rămân.'))
                        ->action(fn (Collection $records) => \App\Support\Marketplace\SafeBulkDelete::run(
                            $records,
                            fn (Event $event) => $event->getTranslation('title') ?: "#{$event->id}"
                        )),
                ])
                    ->label(__('Mai multe'))
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('gray')
                    ->button(),
            ])
            ->recordUrl(null)
            ->recordClasses(function (Event $record) {
                if ($record->is_cancelled) {
                    return 'event-row-cancelled';
                }

                if (!$record->is_published) {
                    return 'event-row-unpublished';
                }

                $endDate = match ($record->duration_mode) {
                    'range' => $record->range_end_date ?? $record->range_start_date,
                    'multi_day' => !empty($record->multi_slots)
                        ? Carbon::parse(collect($record->multi_slots)->pluck('date')->filter()->sort()->last())
                        : null,
                    default => $record->event_date,
                };

                if ($endDate && $endDate->endOfDay()->isPast()) {
                    return 'event-row-ended';
                }

                return 'event-row-active';
            })
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEvents::route('/'),
            'create' => Pages\CreateEvent::route('/create'),
            'edit' => Pages\EditEvent::route('/{record}/edit'),
            'statistics' => Pages\EventStatistics::route('/{record}/statistics'),
            'analytics' => Pages\EventAnalytics::route('/{record}/analytics'),
            'activity-log' => Pages\EventActivityLog::route('/{record}/activity-log'),
            'view-guest' => Pages\ViewGuestEvent::route('/{record}/view'),
            'import-external-tickets' => Pages\ImportExternalTickets::route('/{record}/external-tickets'),
            'import' => Pages\ImportEvents::route('/import'),
            'daily-capacities' => Pages\DailyCapacities::route('/{record}/daily-capacities'),
            // Registered LAST so the static routes above win; a bare
            // /events/{record} now redirects to /edit instead of 404-ing.
            // Keyed 'redirect' (not 'view') so Filament doesn't treat it as the
            // canonical view page and change table row-click behaviour.
            'redirect' => Pages\RedirectEventToEdit::route('/{record}'),
        ];
    }

    /**
     * Per-request memoized sales breakdown for an event.
     *
     * Organizer-facing formulas (valid tickets only for deductions):
     *
     *   valid_gross        = sum over valid tickets of ticket.price
     *   on_top_commission  = commission for valid tickets whose tt mode is on_top
     *   included_commission = commission for valid tickets whose tt mode is included
     *   discount_valid     = per-order discount attributable to valid tickets:
     *                         percentage → valid_gross × (discount / subtotal)   [exact]
     *                         fixed      → (valid_count / total_order_tickets) × discount
     *   extras_valid       = (insurance + cultural_surcharge) × valid_gross / subtotal
     *
     *   Venituri (card)    = valid_gross + on_top_commission + extras_valid
     *   Net (card)         = valid_gross - discount_valid - included_commission
     *   Commission (card)  = on_top_commission + included_commission
     *   Discount (card)    = discount_valid — the share allocated to THIS event's
     *                        valid tickets, not the raw Order.discount_amount sum
     *                        (which charged a multi-event order's whole discount
     *                        to every event in it)
     *   Extras (card)      = sum (insurance + surcharge) — informational ONLY.
     *                        They are charged on top of the ticket price and were
     *                        never part of the organizer's slice, so they do not
     *                        reduce Net.
     *
     *   Per-type Net in the breakdown table = tt's gross minus its share of
     *   discount/included_commission, allocated with the same rules used for the
     *   order-level totals. Sum of per-type Net = Net card.
     */
    protected static array $salesBreakdownCache = [];

    public static function getSalesBreakdown(Event $event): array
    {
        if (isset(self::$salesBreakdownCache[$event->id])) {
            return self::$salesBreakdownCache[$event->id];
        }

        // Source of truth lives in SalesBreakdownService now. Strip the
        // payout-only fields from per_type so callers that expect the legacy
        // shape ({tt, valid_count, net, commission}) keep working.
        $service = app(\App\Services\Marketplace\SalesBreakdownService::class);
        $breakdown = $service->build($event);

        // Online-only build (excludes pos_app + test_order) lets us split
        // revenue/commission into "what flowed through the marketplace" vs
        // "what the organizer collected at the door". POS commission is
        // still real commission — it just gets invoiced separately and
        // never lands in a payout decont. Two cheap reads of the same
        // tables; cached on the resource for the request's lifetime.
        $onlineBreakdown = $service->build($event, null, null, excludePos: true);

        $totalRevenuePos = max(0.0, (float) $breakdown['total_revenue'] - (float) $onlineBreakdown['total_revenue']);
        $totalCommissionPos = max(0.0, (float) $breakdown['total_commission'] - (float) $onlineBreakdown['total_commission']);
        $totalNetPos = max(0.0, (float) $breakdown['total_net'] - (float) $onlineBreakdown['total_net']);

        $legacyPerType = [];
        foreach ($breakdown['per_type'] as $ttId => $row) {
            $legacyPerType[$ttId] = [
                'tt' => $row['tt'],
                'valid_count' => $row['qty'],
                'net' => $row['net'],
                'commission' => $row['commission_amount'],
            ];
        }

        return self::$salesBreakdownCache[$event->id] = [
            'total_revenue' => $breakdown['total_revenue'],
            'total_net' => $breakdown['total_net'],
            'total_commission' => $breakdown['total_commission'],
            // Commission the platform kept when refunds were issued
            // WITHOUT the ticketing fee (commission_refunded=false on
            // marketplace_refund_items). Bubbled up so the Vanzari
            // header can fold it into its Comisioane total without
            // touching the payout-side numbers.
            'total_commission_kept_from_refunds' => $breakdown['total_commission_kept_from_refunds'] ?? 0,
            'total_refunded_principal' => $breakdown['total_refunded_principal'] ?? 0,
            'total_extras' => $breakdown['total_extras'],
            'extras_by_order' => $breakdown['extras_by_order'] ?? [],
            'discount_by_order' => $breakdown['discount_by_order'] ?? [],
            'total_discount' => $breakdown['total_discount'],
            'total_revenue_online' => $onlineBreakdown['total_revenue'],
            'total_commission_online' => $onlineBreakdown['total_commission'],
            'total_net_online' => $onlineBreakdown['total_net'],
            'total_revenue_pos' => round($totalRevenuePos, 2),
            'total_commission_pos' => round($totalCommissionPos, 2),
            'total_net_pos' => round($totalNetPos, 2),
            'per_type' => $legacyPerType,
        ];
    }

}
