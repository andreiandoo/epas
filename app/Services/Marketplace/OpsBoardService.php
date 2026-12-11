<?php

namespace App\Services\Marketplace;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\EventDocumentFiling;
use App\Models\MarketplaceAdmin;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceClientMicroservice;
use App\Models\MarketplacePayout;
use App\Models\MarketplaceTaxRegistry;
use App\Support\MarketplaceTz;
use App\Support\TestPos;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the operations board ("Tablă operațiuni", microservice `ops-board`):
 * one row per event, one cell per task (cerere vizare, decont, factură,
 * impozit, PV distrugere).
 *
 * Read-only. Every state is derived from existing records — nobody moves a
 * card by hand, so nothing can be marked done before it actually is.
 *
 * Deadlines:
 *   - cerere vizare: event start minus CERERE_DAYS_BEFORE calendar days
 *   - decont + factură: next working day after the event ends (operators
 *     don't work weekends)
 *   - impozit + PV distrugere: the first 10th after the event (same month
 *     when the event is on the 1st–9th, next month otherwise)
 *
 * The three fiscal documents are on the board only for organizers whose
 * documents the marketplace handles (marketplace_manages_documents).
 *
 * A fiscal document is closed only once it is filed with the city hall
 * (see EventDocumentFilingService); regenerating it afterwards reopens it.
 */
class OpsBoardService
{
    public const SLUG = 'ops-board';

    public const CERERE_DAYS_BEFORE = 5;

    public const TAX_DUE_DAY = 10;

    /** Days overdue after which an item is escalated to super admins. */
    public const DEFAULT_ESCALATE_DAYS = 3;

    /** The three pills above the board; each is also a filter. */
    public const STATUSES = ['overdue', 'todo', 'awaiting_payment'];

    /** Column order of the board. */
    public const TASKS = [
        'cerere' => 'Cerere vizare',
        'decont' => 'Decont',
        'factura' => 'Factură',
        'impozit' => 'Impozit',
        'pv' => 'PV distrugere',
    ];

    protected const DOC_TYPES = [
        'cerere' => 'cerere_avizare',
        'impozit' => 'declaratie_impozite',
        'pv' => 'pv_distrugere',
    ];

    /** Payout statuses that count as "a decont exists" (same list as buildRemainingTicketsItems). */
    protected const ACTIVE_PAYOUT_STATUSES = ['pending', 'approved', 'processing', 'completed'];

    /** How far back a multi-day event may have started and still reach the window. */
    protected const MULTI_DAY_LOOKBACK_DAYS = 60;

    protected string $tz;

    protected Carbon $today;

    /** Rândul curent e la o primărie unde depune organizatorul (excepție). */
    protected bool $orgFiles = false;

    /**
     * @param  Carbon  $from  first day of the period
     * @param  Carbon  $to  last day of the period
     * @param  Carbon  $trackFrom  events that ended before this day are never shown as backlog
     * @param  array{organizer_id?: ?int, registry_id?: ?int, only_open?: bool, statuses?: string[], skip_upcoming?: bool}  $filters
     * @return array{backlog: array, period: array, upcoming: array, counts: array, options: array}
     */
    public function build(MarketplaceClient $client, Carbon $from, Carbon $to, Carbon $trackFrom, array $filters = []): array
    {
        $this->tz = MarketplaceTz::tz($client);
        $this->today = Carbon::now($this->tz)->startOfDay();

        $from = Carbon::parse($from->format('Y-m-d'), $this->tz);
        $to = Carbon::parse($to->format('Y-m-d'), $this->tz);
        $trackFrom = Carbon::parse($trackFrom->format('Y-m-d'), $this->tz);

        $zones = ['backlog' => [], 'period' => [], 'upcoming' => []];
        $options = ['organizers' => [], 'registries' => []];
        $candidates = [];

        foreach ($this->fetchEvents($client, $from, $to, $trackFrom) as $event) {
            $event->setRelation('marketplaceClient', $client);

            $start = $this->startDate($event);
            if (! $start) {
                continue;
            }
            $end = $this->endDate($event, $start);

            if ($start->lte($to) && $end->gte($from)) {
                $zone = 'period';
            } elseif ($end->lt($from) && $end->gte($trackFrom)) {
                $zone = 'backlog';
            } elseif (empty($filters['skip_upcoming']) && $start->gt($to) && $start->copy()->subDays(self::CERERE_DAYS_BEFORE)->lte($to)) {
                $zone = 'upcoming';
            } else {
                continue;
            }

            $candidates[] = compact('event', 'start', 'end', 'zone');
        }

        $facts = $this->loadFacts(collect($candidates)->map(fn ($c) => $c['event']->id)->all());
        $facts['registries'] = MarketplaceTaxRegistry::query()
            ->whereIn('id', collect($candidates)->map(fn ($c) => $c['event']->marketplace_tax_registry_id)->filter()->unique()->values())
            ->get()
            ->keyBy('id')
            ->all();

        foreach ($candidates as $c) {
            $row = $this->buildRow($c['event'], $c['start'], $c['end'], $facts);

            // Earlier events stay on the board only while something is open;
            // later ones only for the cerere whose deadline falls in the period.
            if ($c['zone'] === 'backlog' && $row['open_count'] === 0) {
                continue;
            }
            if ($c['zone'] === 'upcoming' && ! $row['cells']['cerere']['open']) {
                continue;
            }

            // The filter dropdowns list everything on the board, not just
            // what survives the current filter.
            if ($row['organizer_id']) {
                $options['organizers'][$row['organizer_id']] = $row['organizer'];
            }
            if ($row['registry_id']) {
                $options['registries'][$row['registry_id']] = $row['registry'];
            }

            if (! empty($filters['organizer_id']) && $row['organizer_id'] !== (int) $filters['organizer_id']) {
                continue;
            }
            if (! empty($filters['registry_id']) && $row['registry_id'] !== (int) $filters['registry_id']) {
                continue;
            }
            if (! empty($filters['only_open']) && $row['open_count'] === 0) {
                continue;
            }

            $zones[$c['zone']][] = $row;
        }
        asort($options['organizers']);
        asort($options['registries']);

        foreach ($zones as $zone => $rows) {
            // Events with nothing left to do sink to the bottom.
            usort($rows, fn ($a, $b) => [$a['open_count'] === 0, $a['sort'], $a['id']] <=> [$b['open_count'] === 0, $b['sort'], $b['id']]);
            $zones[$zone] = $rows;
        }

        // Counted before the status filter, so the pills keep their totals
        // while one of them is switched on.
        $counts = $this->counts($zones);

        $statuses = array_values(array_intersect($filters['statuses'] ?? [], self::STATUSES));
        if ($statuses) {
            foreach ($zones as $zone => $rows) {
                $zones[$zone] = array_values(array_filter($rows, function ($row) use ($statuses) {
                    foreach ($row['cells'] as $cell) {
                        if (in_array($this->statusOf($cell), $statuses, true)) {
                            return true;
                        }
                    }

                    return false;
                }));
            }
        }

        return $zones + ['counts' => $counts, 'options' => $options];
    }

    /**
     * Published or already-ended events of the marketplace whose dates can
     * reach the window. The SQL filter is deliberately loose; build() does
     * the precise placement on effective (postponement-aware) dates.
     */
    protected function fetchEvents(MarketplaceClient $client, Carbon $from, Carbon $to, Carbon $trackFrom): Collection
    {
        $a = ($trackFrom->lt($from) ? $trackFrom : $from)->toDateString();
        $b = $to->copy()->addDays(self::CERERE_DAYS_BEFORE)->toDateString();
        $multiFrom = Carbon::parse($a)->subDays(self::MULTI_DAY_LOOKBACK_DAYS)->toDateString();
        $firstSlot = DB::getDriverName() === 'pgsql'
            ? "multi_slots->0->>'date'"
            : "JSON_UNQUOTE(JSON_EXTRACT(multi_slots, '$[0].date'))";

        return Event::query()
            ->where('marketplace_client_id', $client->id)
            ->whereNull('parent_id')
            ->where(function ($q) {
                $q->where('is_published', true)->orWhere('status', 'archived');
            })
            ->where(function ($q) use ($a, $b, $multiFrom, $firstSlot) {
                $q->where(function ($q2) use ($a, $b) {
                    $q2->where('duration_mode', 'single_day')->whereBetween('event_date', [$a, $b]);
                })
                    ->orWhere(function ($q2) use ($a, $b) {
                        $q2->where('duration_mode', 'range')
                            ->where('range_start_date', '<=', $b)
                            ->where('range_end_date', '>=', $a);
                    })
                    ->orWhere(function ($q2) use ($b, $multiFrom, $firstSlot) {
                        $q2->where('duration_mode', 'multi_day')
                            ->whereRaw("{$firstSlot} <= ?", [$b])
                            ->whereRaw("{$firstSlot} >= ?", [$multiFrom]);
                    })
                    ->orWhere(function ($q2) use ($a, $b) {
                        $q2->where('duration_mode', 'recurring')->whereBetween('recurring_start_date', [$a, $b]);
                    })
                    ->orWhere(function ($q2) use ($a, $b) {
                        $q2->where('is_postponed', true)->whereBetween('postponed_date', [$a, $b]);
                    });
            })
            ->with(['marketplaceOrganizer', 'venue:id,name,city'])
            ->get();
    }

    /**
     * Everything the cells need, loaded once for the whole set of events.
     */
    protected function loadFacts(array $eventIds): array
    {
        $facts = ['payouts' => [], 'invoiced' => [], 'invoice_actors' => [], 'admins' => [], 'docs' => [], 'filings' => [], 'cerere_fingerprint' => [], 'sold' => [], 'priced' => []];
        if (empty($eventIds)) {
            return $facts;
        }

        $facts['filings'] = app(EventDocumentFilingService::class)->currentFilings($eventIds);

        $payouts = MarketplacePayout::query()
            ->whereIn('event_id', $eventIds)
            ->whereIn('status', self::ACTIVE_PAYOUT_STATUSES)
            ->get(['id', 'event_id', 'status', 'commission_amount', 'ticket_breakdown', 'created_at', 'completed_at', 'completed_by']);
        $facts['payouts'] = $payouts->groupBy('event_id')->all();

        if ($payouts->isNotEmpty()) {
            // Ordered by id, so a payout with several invoices keeps the latest.
            $invoices = Invoice::query()
                ->whereIn('marketplace_payout_id', $payouts->pluck('id'))
                ->orderBy('id')
                ->get(['id', 'marketplace_payout_id', 'issued_by_admin_id', 'created_at']);
            $facts['invoiced'] = $invoices->pluck('id', 'marketplace_payout_id')->all();
            foreach ($invoices as $invoice) {
                $facts['invoice_actors'][$invoice->id] = [
                    'admin_id' => $invoice->issued_by_admin_id,
                    'at' => $invoice->getRawOriginal('created_at'),
                ];
            }

            // Who closed a decont / issued an invoice: one lookup for the whole board.
            $adminIds = $payouts->pluck('completed_by')
                ->merge($invoices->pluck('issued_by_admin_id'))
                ->filter()
                ->unique()
                ->values();
            if ($adminIds->isNotEmpty()) {
                $facts['admins'] = MarketplaceAdmin::withTrashed()->whereIn('id', $adminIds)->pluck('name', 'id')->all();
            }
        }

        // A document generated by an admin lives in event_generated_documents
        // (and is mirrored in organizer_documents); one generated by the
        // organizer only in organizer_documents. Read both, keep the latest.
        $types = array_values(self::DOC_TYPES);
        $docRows = DB::table('event_generated_documents as d')
            ->join('marketplace_tax_templates as t', 't.id', '=', 'd.marketplace_tax_template_id')
            ->whereIn('d.event_id', $eventIds)
            ->whereIn('t.type', $types)
            ->groupBy('d.event_id', 't.type')
            ->selectRaw('d.event_id as event_id, t.type as type, MAX(d.created_at) as last_at')
            ->get()
            ->concat(
                DB::table('organizer_documents')
                    ->whereIn('event_id', $eventIds)
                    ->whereIn('document_type', $types)
                    ->groupBy('event_id', 'document_type')
                    ->selectRaw('event_id, document_type as type, MAX(created_at) as last_at')
                    ->get()
            );
        foreach ($docRows as $r) {
            $current = $facts['docs'][$r->event_id][$r->type] ?? null;
            if (! $current || (string) $r->last_at > $current) {
                $facts['docs'][$r->event_id][$r->type] = (string) $r->last_at;
            }
        }

        // Fingerprint stored on the latest cerere (what it declared about the
        // tickets). Compared later with the current one; sales don't change it.
        $cerereRows = DB::table('event_generated_documents as d')
            ->join('marketplace_tax_templates as t', 't.id', '=', 'd.marketplace_tax_template_id')
            ->whereIn('d.event_id', $eventIds)
            ->where('t.type', self::DOC_TYPES['cerere'])
            ->get(['d.event_id', 'd.created_at', 'd.meta as data'])
            ->concat(
                DB::table('organizer_documents')
                    ->whereIn('event_id', $eventIds)
                    ->where('document_type', self::DOC_TYPES['cerere'])
                    ->get(['event_id', 'created_at', 'document_data as data'])
            );
        $latestCerere = [];
        foreach ($cerereRows as $r) {
            if (isset($latestCerere[$r->event_id]) && (string) $r->created_at <= $latestCerere[$r->event_id]) {
                continue;
            }
            $latestCerere[$r->event_id] = (string) $r->created_at;
            $data = is_string($r->data) ? json_decode($r->data, true) : null;
            $facts['cerere_fingerprint'][$r->event_id] = is_array($data) ? ($data['fingerprint'] ?? null) : null;
        }

        // Sold tickets per type, only where every decont is already paid —
        // the one case where "is anything left out of the deconts?" matters.
        $paidOff = $payouts->groupBy('event_id')
            ->filter(fn ($group) => $group->every(fn ($p) => $p->status === 'completed'))
            ->keys()
            ->all();
        if (! empty($paidOff)) {
            // Same ticket set as MarketplacePayout::buildRemainingTicketsItems().
            $soldRows = $this->decontableTickets($paidOff)
                ->groupBy('ticket_types.event_id', 'tickets.ticket_type_id')
                ->selectRaw('ticket_types.event_id as event_id, tickets.ticket_type_id as ticket_type_id, COUNT(*) as qty')
                ->get();
            foreach ($soldRows as $r) {
                $facts['sold'][$r->event_id][$r->ticket_type_id] = (int) $r->qty;
            }
        }

        // Evenimentele cu cel puțin un bilet plătit care intră în decont. Fără
        // niciunul, decontul iese 0 și nu mai e nevoie de calculul complet.
        $facts['priced'] = $this->decontableTickets($eventIds)
            ->where('tickets.price', '>', 0)
            ->distinct()
            ->pluck('ticket_types.event_id')
            ->flip()
            ->all();

        return $facts;
    }

    /** Biletele care intră în decont, același set ca buildRemainingTicketsItems(). */
    protected function decontableTickets(array $eventIds): \Illuminate\Database\Query\Builder
    {
        return DB::table('tickets')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->leftJoin('orders', 'orders.id', '=', 'tickets.order_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereRaw(TestPos::notTypeSql('ticket_types'))
            ->whereIn('tickets.status', ['valid', 'used'])
            ->where(function ($q) {
                $q->whereNull('tickets.order_id')
                    ->orWhere(function ($q2) {
                        $q2->whereIn('orders.status', SalesBreakdownService::PAID_ORDER_STATUSES)
                            ->where('orders.source', '!=', 'external_import')
                            ->whereNotIn('orders.source', SalesBreakdownService::POS_SOURCES)
                            ->whereNotIn('orders.source', TestPos::ORDER_SOURCES);
                    });
            });
    }

    /**
     * Suma pe care ar avea-o decontul generat acum: soldul din pagina
     * Deconturi („Sold disponibil”), deci fără POS, test și ce e deja decontat.
     */
    protected function decontValue(Event $event, array $facts): float
    {
        if (! isset($facts['priced'][$event->id])) {
            return 0.0;
        }

        return (float) Cache::remember('ops-board:decont-value:' . $event->id, 600, function () use ($event) {
            try {
                return \App\Filament\Marketplace\Resources\PayoutResource\Pages\ListPayouts::calculateEventBalance($event);
            } catch (\Throwable $e) {
                // Dacă nu se poate calcula, rămâne restanță ca până acum.
                return 1.0;
            }
        });
    }

    protected function buildRow(Event $event, Carbon $start, Carbon $end, array $facts): array
    {
        $cancelled = (bool) $event->is_cancelled;
        $ended = $this->today->gt($end);
        $payouts = $facts['payouts'][$event->id] ?? collect();
        $docs = $facts['docs'][$event->id] ?? [];
        $filings = $facts['filings'][$event->id] ?? [];
        $docsUrl = "/marketplace/events/{$event->id}/edit?tab=documente";
        $decontDue = $this->nextWorkingDay($end);
        $taxDue = $this->taxDue($end);
        // Strictly false: an event without an organizer, or a database not
        // migrated yet, keeps the documents on the board.
        $ownDocuments = $event->marketplaceOrganizer?->marketplace_manages_documents === false;
        $theirs = $this->cell('na', 'La organizator');
        $registry = ($facts['registries'] ?? [])[$event->marketplace_tax_registry_id] ?? null;
        // Primărie din excepțiile organizatorului: generăm noi, depune el.
        $this->orgFiles = (bool) $event->marketplaceOrganizer?->isFilingException($event);

        $cells = [
            'cerere' => $ownDocuments ? $theirs : $this->cerereCell($event, $start, $ended, $cancelled, $docs, $facts, $docsUrl),
            'decont' => $this->decontCell($event, $ended, $cancelled, $payouts, $facts, $decontDue),
            'factura' => $this->facturaCell($ended, $cancelled, $payouts, $facts, $decontDue),
            'impozit' => match (true) {
                $ownDocuments => $theirs,
                $cancelled => $this->cell('na', 'Nu se aplică', __('eveniment anulat')),
                default => $this->documentCell($docs[self::DOC_TYPES['impozit']] ?? null, $filings[self::DOC_TYPES['impozit']] ?? null, $ended, $taxDue, $docsUrl),
            },
            // A cancelled event still needs its tickets destroyed, right away.
            'pv' => $ownDocuments
                ? $theirs
                : $this->documentCell($docs[self::DOC_TYPES['pv']] ?? null, $filings[self::DOC_TYPES['pv']] ?? null, $ended || $cancelled, $taxDue, $docsUrl),
        ];

        // Open document cells can be closed from the board with "Am depus".
        // Not a cerere to redo: that one needs regenerating first.
        if (EventDocumentFilingService::available()) {
            foreach (self::DOC_TYPES as $task => $type) {
                if ($cells[$task]['open'] && in_array($cells[$task]['state'], ['todo', 'overdue', 'tofile'], true)) {
                    $cells[$task]['file'] = $type;
                }
            }
        }

        return [
            'id' => $event->id,
            'title' => $this->text($event->title) ?: __('Eveniment #:id', ['id' => $event->id]),
            'date_label' => $this->dateLabel($start, $end),
            'sort' => $start->toDateString(),
            'organizer' => $event->marketplaceOrganizer?->name,
            'organizer_id' => $event->marketplaceOrganizer?->id,
            'organizer_url' => $event->marketplaceOrganizer ? "/marketplace/organizers/{$event->marketplaceOrganizer->id}/edit" : null,
            'registry' => $registry?->name,
            'registry_id' => $registry?->id,
            'place' => $event->venue?->city ?: $this->text($event->venue?->name),
            'cancelled' => $cancelled,
            'postponed' => (bool) $event->is_postponed,
            'url' => "/marketplace/events/{$event->id}/edit",
            'filing' => $ownDocuments ? null : $this->filing($event, $facts['registries'] ?? [], $this->orgFiles),
            'cells' => $cells,
            'open_count' => count(array_filter($cells, fn ($c) => $c['open'])),
            'overdue_count' => count(array_filter($cells, fn ($c) => $c['overdue'])),
        ];
    }

    /**
     * Every cell that still needs attention, flattened: what the email
     * digest lists.
     *
     * @return array<int, array{event: string, date: string, task: string, label: string, detail: ?string, overdue: bool, late: int, url: string}>
     */
    public function openItems(array $board): array
    {
        $items = [];
        foreach (['backlog', 'period', 'upcoming'] as $zone) {
            foreach ($board[$zone] as $row) {
                foreach ($row['cells'] as $task => $cell) {
                    if (! $cell['open'] || ! $cell['alert']) {
                        continue;
                    }
                    $items[] = [
                        'event' => $row['title'],
                        'date' => $row['date_label'],
                        'task' => self::TASKS[$task],
                        'label' => $cell['label'],
                        'detail' => $cell['detail'],
                        'overdue' => $cell['overdue'],
                        'late' => $cell['due'] ? max(0, (int) Carbon::parse($cell['due'], $this->tz)->diffInDays($this->today, false)) : 0,
                        'url' => $cell['url'] ?: $row['url'],
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * What happened on an event so far, newest first: documents generated,
     * filings, deconts and invoices, read from the records themselves.
     *
     * @return array<int, array{at: string, text: string, by: ?string, url: ?string}>
     */
    public function history(Event $event): array
    {
        $entries = [];
        $add = function ($at, string $text, ?string $by = null, ?string $url = null) use (&$entries) {
            if ($at) {
                $entries[] = ['at' => Carbon::parse((string) $at, 'UTC'), 'text' => $text, 'by' => $by ?: null, 'url' => $url];
            }
        };
        $file = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;
        $docsUrl = "/marketplace/events/{$event->id}/edit?tab=documente";

        $generated = DB::table('event_generated_documents as d')
            ->leftJoin('marketplace_tax_templates as t', 't.id', '=', 'd.marketplace_tax_template_id')
            ->where('d.event_id', $event->id)
            ->get(['d.created_at', 'd.file_path', 'd.generated_by_name', 't.name as template_name']);
        foreach ($generated as $doc) {
            $add($doc->created_at, __('Document generat: :name', ['name' => $doc->template_name ?: __('document')]), $doc->generated_by_name, $file($doc->file_path));
        }
        // Organizer-side documents; the mirrored copies of the ones above are skipped.
        $mirrored = $generated->pluck('file_path')->filter()->all();
        $organizerDocs = DB::table('organizer_documents')
            ->where('event_id', $event->id)
            ->whereIn('document_type', array_values(self::DOC_TYPES))
            ->get(['created_at', 'file_path', 'title', 'document_type']);
        foreach ($organizerDocs as $doc) {
            if (! in_array($doc->file_path, $mirrored, true)) {
                $add($doc->created_at, __('Document generat de organizator: :name', ['name' => $doc->title ?: $doc->document_type]), __('organizator'), $file($doc->file_path));
            }
        }

        if (EventDocumentFilingService::available()) {
            foreach (EventDocumentFiling::where('event_id', $event->id)->get() as $filing) {
                $label = __(EventDocumentFilingService::TYPE_LABELS[$filing->document_type] ?? $filing->document_type);
                // Marked on another day than it was filed: listed when it was
                // marked, with the real filing day in the text.
                $tzName = MarketplaceTz::tz($event->marketplaceClient);
                $filedDay = $filing->filed_at->copy()->setTimezone($tzName)->format('d.m.Y');
                $backdated = $filing->created_at
                    && $filing->created_at->copy()->setTimezone($tzName)->format('d.m.Y') !== $filedDay;
                $add(
                    $backdated ? $filing->created_at : $filing->filed_at,
                    ($backdated
                        ? __('Depus pe :date: :doc prin :method', ['date' => $filedDay, 'doc' => $label, 'method' => __($filing->methodLabel())])
                        : __('Depus: :doc prin :method', ['doc' => $label, 'method' => __($filing->methodLabel())]))
                        . ($filing->sent_to ? ' ' . __('la :to', ['to' => $filing->sent_to]) : '')
                        . ($filing->registration_number ? ' · ' . __('nr. :nr', ['nr' => $filing->registration_number]) : ''),
                    $filing->filed_by_name,
                    $docsUrl,
                );
                $add($filing->voided_at, __('Depunere anulată: :doc', ['doc' => $label]), $filing->voided_by_name, $docsUrl);
                if ($filing->registered_at && $filing->registered_file_path) {
                    $add(
                        $filing->registered_at,
                        ($filing->registered_source === EventDocumentFiling::REGISTERED_UPLOADED ? __('Exemplar înregistrat încărcat: :doc', ['doc' => $label]) : __('Exemplar înregistrat completat: :doc', ['doc' => $label])),
                        $filing->registered_by_name,
                        $file($filing->registered_file_path),
                    );
                }
            }
        }

        $payouts = MarketplacePayout::where('event_id', $event->id)->get();
        $invoices = $payouts->isNotEmpty()
            ? Invoice::whereIn('marketplace_payout_id', $payouts->pluck('id'))->get()
            : collect();
        $admins = MarketplaceAdmin::whereIn(
            'id',
            $payouts->flatMap(fn ($p) => [$p->created_by, $p->approved_by, $p->processed_by, $p->completed_by, $p->rejected_by])
                ->merge($invoices->pluck('issued_by_admin_id'))
                ->filter()
                ->unique()
        )->pluck('name', 'id');
        $requester = ['organizer' => __('organizator'), 'automated' => __('sistem')];
        foreach ($payouts as $payout) {
            $name = __('Decont :ref', ['ref' => $payout->decont_series ?: $payout->reference]);
            $url = "/marketplace/payouts/{$payout->id}";
            // created_by / completed_by are filled only since they exist;
            // for older rows the source still tells an organizer request apart.
            $add($payout->created_at, $name . ' ' . __('creat'), $admins[$payout->created_by] ?? $requester[$payout->source] ?? null, $url);
            $add($payout->approved_at, $name . ' ' . __('aprobat'), $admins[$payout->approved_by] ?? null, $url);
            $add($payout->completed_at, $name . ' ' . __('achitat') . ($payout->payment_reference ? ' (' . $payout->payment_reference . ')' : ''), $admins[$payout->completed_by] ?? null, $url);
            $add($payout->rejected_at, $name . ' ' . __('respins'), $admins[$payout->rejected_by] ?? null, $url);
        }
        foreach ($invoices as $invoice) {
            $add($invoice->created_at, __('Factură emisă') . ($invoice->number ? ': ' . $invoice->number : ''), $admins[$invoice->issued_by_admin_id] ?? null, "/marketplace/organizer-invoices/{$invoice->id}/edit");
        }

        usort($entries, fn ($a, $b) => $b['at'] <=> $a['at']);
        $tz = MarketplaceTz::tz($event->marketplaceClient);

        return array_map(fn ($e) => [
            'at' => $e['at']->copy()->setTimezone($tz)->format('d.m.Y H:i'),
            'text' => $e['text'],
            'by' => $e['by'],
            'url' => $e['url'],
        ], $entries);
    }

    /**
     * Earliest event end that can still show up as backlog: the saved
     * setting, else the day the microservice was switched on.
     */
    public static function trackFrom(?MarketplaceClientMicroservice $pivot, string $tz): Carbon
    {
        $saved = $pivot?->getSetting('track_from');
        if ($saved) {
            try {
                return Carbon::createFromFormat('Y-m-d', $saved, $tz)->startOfDay();
            } catch (\Throwable $e) {
                // fall through to the activation date
            }
        }

        return $pivot?->activated_at
            ? $pivot->activated_at->copy()->setTimezone($tz)->startOfDay()
            : Carbon::now($tz)->startOfDay();
    }

    /**
     * Where and how the event's documents get filed, or what is missing to
     * know that.
     *
     * @return array{label: string, missing: bool, url: string}
     */
    protected function filing(Event $event, array $registries, bool $orgFiles = false): array
    {
        $registry = $registries[$event->marketplace_tax_registry_id] ?? null;
        if (! $registry) {
            return ['label' => __('Fără registru fiscal'), 'missing' => true, 'url' => "/marketplace/events/{$event->id}/edit"];
        }

        $url = "/marketplace/tax-registry/{$registry->id}/edit";
        if ($orgFiles) {
            return ['label' => $registry->name . ' · ' . __('excepție, depune organizatorul'), 'missing' => false, 'url' => "/marketplace/organizers/{$event->marketplaceOrganizer->id}/edit?tab=date-legale"];
        }
        $method = $registry->submissionLabel();

        return $method
            ? ['label' => $registry->name . ' · ' . __($method), 'missing' => false, 'url' => $url]
            : ['label' => $registry->name . ' · ' . __('metodă de depunere nesetată'), 'missing' => true, 'url' => $url];
    }

    protected function cerereCell(Event $event, Carbon $start, bool $ended, bool $cancelled, array $docs, array $facts, string $url): array
    {
        if ($cancelled) {
            return $this->cell('na', 'Nu se aplică', __('eveniment anulat'));
        }

        $due = $start->copy()->subDays(self::CERERE_DAYS_BEFORE);
        $generatedAt = $docs[self::DOC_TYPES['cerere']] ?? null;
        $filing = $facts['filings'][$event->id][self::DOC_TYPES['cerere']] ?? null;

        if (! $generatedAt) {
            // Filed outside the platform, nothing generated here.
            return $filing ? $this->filedCell($filing, null, $due, $url) : $this->todoCell($due, $url);
        }

        // The request no longer matches the tickets: names, prices, stock,
        // series, ticket types added/removed or discount codes changed. Sales
        // don't count. A request saved before fingerprints existed can't be
        // judged and counts as fine. Irrelevant once the event is over.
        if (! $ended && $this->cerereOutdated($event, $facts['cerere_fingerprint'][$event->id] ?? null)) {
            $cell = $this->cell(
                'redo',
                'De refăcut',
                __('bilete modificate după generare'),
                $due,
                $this->today->gt($due),
                true,
                $url,
            );
            // Cererea veche a fost totuși depusă: se vede ce și când.
            if ($filing && ! empty($filing['filed_at'])) {
                $cell['prior'] = __('Depusă anterior: :date', ['date' => Carbon::parse((string) $filing['filed_at'], 'UTC')->setTimezone($this->tz)->locale(app()->getLocale())->translatedFormat('j M')])
                    . (! empty($filing['registration_number']) ? ' · ' . __('nr. :nr', ['nr' => $filing['registration_number']]) : ' · ' . __('fără nr. înregistrare'))
                    . (! empty($filing['by']) ? ' · ' . $filing['by'] : '');
            }

            return $cell;
        }

        return $this->filedCell($filing, $generatedAt, $due, $url);
    }

    protected function cerereOutdated(Event $event, ?string $fingerprint): bool
    {
        if (! $fingerprint) {
            return false;
        }

        try {
            return $fingerprint !== app(SeriesAllocator::class)->fiscalFingerprint($event);
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function decontCell(Event $event, bool $ended, bool $cancelled, Collection $payouts, array $facts, Carbon $due): array
    {
        if ($payouts->isEmpty()) {
            if ($cancelled) {
                return $this->cell('na', 'Nu se aplică', __('eveniment anulat'));
            }
            if (! $ended) {
                return $this->cell('waiting', 'După eveniment', __('scadent :date', ['date' => $this->day($due)]));
            }

            // Decontul de 0 se generează și el, dar nu e restanță și nu intră în emailuri.
            if ($this->decontValue($event, $facts) <= 0.01) {
                $cell = $this->cell('todo', 'De generat', __('decont cu valoare 0'), $due, false, true, '/marketplace/payouts');
                $cell['alert'] = false;

                return $cell;
            }

            return $this->todoCell($due, '/marketplace/payouts');
        }

        $url = $payouts->count() === 1
            ? '/marketplace/payouts/' . $payouts->first()->id
            : '/marketplace/payouts';

        $unpaid = $payouts->filter(fn ($p) => $p->status !== 'completed');
        if ($unpaid->isNotEmpty()) {
            $days = (int) Carbon::parse($unpaid->min('created_at'))->setTimezone($this->tz)->startOfDay()->diffInDays($this->today);
            $detail = ($unpaid->count() > 1 ? __(':n deconturi', ['n' => $unpaid->count()]) . ' · ' : '')
                . ($days > 0 ? ($days === 1 ? __('de o zi') : __('de :n zile', ['n' => $days])) : __('de azi'));

            return $this->cell('progress', 'Așteaptă plata', $detail, null, false, true, $url);
        }

        if (! $ended) {
            return $this->cell('waiting', 'Parțial achitat', __('decontul final după eveniment'), null, false, false, $url);
        }

        // Bilete rămase în afara deconturilor, dar fără bani de decontat
        // (invitații, gratuite): nu se mai poate face un decont, deci e achitat.
        $left = $this->ticketsLeftOut($event, $payouts, $facts);
        if ($left > 0 && $this->decontValue($event, $facts) > 0.01) {
            return $this->cell(
                'warn',
                'Achitat parțial',
                $left === 1 ? __('1 bilet nedecontat') : __(':n bilete nedecontate', ['n' => $left]),
                null,
                false,
                true,
                $url,
            );
        }

        $last = $payouts->sortBy(fn ($p) => (string) $p->getRawOriginal('completed_at'))->last();

        return $this->withActor(
            $this->cell('done', 'Achitat', null, null, false, false, $url),
            $facts['admins'][$last?->completed_by] ?? null,
            $last?->getRawOriginal('completed_at'),
        );
    }

    protected function facturaCell(bool $ended, bool $cancelled, Collection $payouts, array $facts, Carbon $due): array
    {
        if ($payouts->isEmpty()) {
            return $cancelled
                ? $this->cell('na', 'Nu se aplică', __('eveniment anulat'))
                : $this->cell('waiting', 'După decont');
        }

        // No commission, nothing to invoice.
        if ((float) $payouts->sum(fn ($p) => (float) $p->commission_amount) <= 0.01) {
            return $this->cell('na', 'Nu se aplică', __('comision 0'));
        }

        $invoiceId = $payouts->map(fn ($p) => $facts['invoiced'][$p->id] ?? null)->filter()->max();
        if ($invoiceId) {
            $actor = $facts['invoice_actors'][$invoiceId] ?? [];

            return $this->withActor(
                $this->cell('done', 'Emisă', null, null, false, false, "/marketplace/organizer-invoices/{$invoiceId}/edit"),
                $facts['admins'][$actor['admin_id'] ?? null] ?? null,
                $actor['at'] ?? null,
            );
        }
        if (! $ended) {
            return $this->cell('waiting', 'După eveniment');
        }

        // The invoice is issued from the decont's own page.
        return $this->todoCell($due, '/marketplace/payouts/' . $payouts->sortByDesc('id')->first()->id);
    }

    protected function documentCell(?string $generatedAt, ?array $filing, bool $applies, Carbon $due, string $url): array
    {
        // A filing without a generated document: filed outside the platform.
        if ($generatedAt || $filing) {
            return $this->filedCell($filing, $generatedAt, $due, $url);
        }
        if (! $applies) {
            return $this->cell('waiting', 'După eveniment', __('scadent :date', ['date' => $this->day($due)]));
        }

        return $this->todoCell($due, $url);
    }

    /**
     * A generated document: closed once filed, and open again when it was
     * regenerated after its filing.
     */
    protected function filedCell(?array $filing, ?string $generatedAt, Carbon $due, string $url): array
    {
        // Filings are not recorded yet on a database that was not migrated.
        if (! EventDocumentFilingService::available()) {
            return $this->cell('generated', 'Generat', $this->stamp((string) $generatedAt), null, false, false, $url);
        }

        if (EventDocumentFilingService::covers($filing, $generatedAt)) {
            $detail = __((string) $filing['method_label']) . ($generatedAt ? '' : ', ' . __('fără document în platformă'))
                . (! empty($filing['registration_number']) ? ' · ' . __('nr. :nr', ['nr' => $filing['registration_number']]) : '');

            return $this->withActor(
                $this->cell('done', 'Depus', $detail, null, false, false, $url),
                $filing['by'] ?? null,
                $filing['filed_at'],
            );
        }

        // Nu putem depune noi la această primărie: nu e o sarcină a operatorilor.
        if ($this->orgFiles) {
            return $this->cell('generated', 'Generat', __('depune organizatorul'), $due, false, false, $url);
        }

        $label = $filing ? 'De redepus' : 'De depus';
        $late = (int) $due->diffInDays($this->today, false);

        return $late > 0
            ? $this->cell('overdue', $label, ($late === 1 ? __('restant de o zi') : __('restant de :n zile', ['n' => $late])), $due, true, true, $url)
            : $this->cell('tofile', $label, $late === 0 ? __('scadent azi') : __('scadent :date', ['date' => $this->day($due)]), $due, false, true, $url);
    }

    /**
     * Sold tickets not covered by any decont of the event.
     */
    protected function ticketsLeftOut(Event $event, Collection $payouts, array $facts): int
    {
        $covered = [];
        foreach ($payouts as $payout) {
            foreach ($payout->ticket_breakdown ?? [] as $line) {
                $typeId = $line['ticket_type_id'] ?? null;
                if ($typeId) {
                    $covered[$typeId] = ($covered[$typeId] ?? 0) + (int) ($line['qty'] ?? 0);
                }
            }
        }

        $left = 0;
        foreach ($facts['sold'][$event->id] ?? [] as $typeId => $sold) {
            $left += max(0, $sold - ($covered[$typeId] ?? 0));
        }

        return $left;
    }

    protected function todoCell(Carbon $due, ?string $url): array
    {
        $late = (int) $due->diffInDays($this->today, false);

        return $late > 0
            ? $this->cell('overdue', 'Restant', ($late === 1 ? __('de o zi') : __('de :n zile', ['n' => $late])) . ' · ' . __('scadent :date', ['date' => $this->day($due)]), $due, true, true, $url)
            : $this->cell('todo', 'De făcut', $late === 0 ? __('scadent azi') : __('scadent :date', ['date' => $this->day($due)]), $due, false, true, $url);
    }

    /**
     * @param  string  $state  na | waiting | todo | tofile | overdue | redo | progress | warn | generated | done
     * @param  bool  $open  still needs someone's attention (keeps earlier events on the board)
     */
    protected function cell(string $state, string $label, ?string $detail = null, ?Carbon $due = null, bool $overdue = false, bool $open = false, ?string $url = null): array
    {
        return [
            'state' => $state,
            'label' => __($label),
            'detail' => $detail,
            'due' => $due?->toDateString(),
            'overdue' => $overdue,
            'open' => $open,
            'url' => $url,
            'by' => null,
            'at' => null,
            // Document type the board's "Am depus" button files; null = none.
            'file' => null,
            // false = rămâne de făcut pe tablă, dar nu intră în emailuri.
            'alert' => true,
        ];
    }

    /**
     * A resolved cell: who closed it and when (day + hour, marketplace timezone).
     * Rows written before the actor columns existed have no name, only the time.
     */
    protected function withActor(array $cell, ?string $by, mixed $at): array
    {
        $cell['by'] = $by ?: null;
        $cell['at'] = $at
            ? Carbon::parse((string) $at, 'UTC')->setTimezone($this->tz)->locale(app()->getLocale())->translatedFormat('j M, H:i')
            : null;

        return $cell;
    }

    protected function counts(array $zones): array
    {
        $counts = ['overdue' => 0, 'todo' => 0, 'awaiting_payment' => 0, 'events' => 0];
        foreach ($zones as $rows) {
            $counts['events'] += count($rows);
            foreach ($rows as $row) {
                foreach ($row['cells'] as $cell) {
                    $status = $this->statusOf($cell);
                    if ($status) {
                        $counts[$status]++;
                    }
                }
            }
        }

        return $counts;
    }

    /**
     * Which of the three pills a cell counts under, if any.
     */
    protected function statusOf(array $cell): ?string
    {
        return match (true) {
            $cell['overdue'] => 'overdue',
            in_array($cell['state'], ['todo', 'tofile', 'redo', 'warn'], true) => 'todo',
            $cell['state'] === 'progress' => 'awaiting_payment',
            default => null,
        };
    }

    /**
     * First day of the event, on the postponed date when there is one.
     */
    protected function startDate(Event $event): ?Carbon
    {
        $date = ($event->is_postponed && $event->postponed_date) ? $event->postponed_date : $event->start_date;

        return $date ? Carbon::parse($date->format('Y-m-d'), $this->tz) : null;
    }

    /**
     * Last day of the event. A show that runs past midnight still belongs to
     * the day it started on, so the end never falls before the start.
     */
    protected function endDate(Event $event, Carbon $start): Carbon
    {
        $endAt = $event->getEffectiveEndDatetime();
        if (! $endAt) {
            return $start->copy();
        }
        $end = Carbon::parse($endAt->copy()->setTimezone($this->tz)->format('Y-m-d'), $this->tz);

        return $end->lt($start) ? $start->copy() : $end;
    }

    protected function nextWorkingDay(Carbon $date): Carbon
    {
        $day = $date->copy()->addDay();
        while ($day->isWeekend()) {
            $day->addDay();
        }

        return $day;
    }

    protected function taxDue(Carbon $date): Carbon
    {
        $due = $date->copy()->startOfMonth();
        if ($date->day >= self::TAX_DUE_DAY) {
            $due->addMonthNoOverflow();
        }

        return $due->day(self::TAX_DUE_DAY);
    }

    protected function dateLabel(Carbon $start, Carbon $end): string
    {
        if ($start->equalTo($end)) {
            return $start->locale(app()->getLocale())->translatedFormat('D, j M');
        }

        return $start->locale(app()->getLocale())->translatedFormat('j M') . ' – ' . $end->locale(app()->getLocale())->translatedFormat('j M');
    }

    protected function day(Carbon $date): string
    {
        return $date->locale(app()->getLocale())->translatedFormat('j M');
    }

    /** Timestamps are stored in UTC; show the day in the marketplace timezone. */
    protected function stamp(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return $this->day(Carbon::parse((string) $value, 'UTC')->setTimezone($this->tz));
    }

    /** Translatable attributes come back as arrays keyed by locale. */
    protected function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['ro'] ?? $value['en'] ?? (reset($value) ?: null);
        }

        return $value !== null && $value !== '' ? (string) $value : null;
    }
}
