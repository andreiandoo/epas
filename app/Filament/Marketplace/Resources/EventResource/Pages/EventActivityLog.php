<?php

namespace App\Filament\Marketplace\Resources\EventResource\Pages;

use App\Filament\Marketplace\Resources\EventResource;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\TicketType;
use App\Models\MarketplaceOrganizer;
use App\Models\Venue;
use App\Support\AutomatedActivity;
use App\Support\ChangeRequestActivity;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class EventActivityLog extends Page
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    use InteractsWithRecord;
    use HasMarketplaceContext;

    protected static string $resource = EventResource::class;
    protected static ?string $title = 'Istoric activitate';

    protected string $view = 'filament.marketplace.resources.event-resource.pages.event-activity-log';

    /** In-request memo for related-model name lookups (organizer, venue). */
    protected array $nameCache = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        // Verify this event belongs to the current marketplace
        $marketplace = static::getMarketplaceClient();

        if ($this->record->marketplace_client_id !== $marketplace?->id) {
            abort(403, 'Unauthorized access to this event');
        }
    }

    public function getBreadcrumb(): string
    {
        return 'Istoric activitate';
    }

    /**
     * Romanian, human-readable labels for the event / ticket-type fields.
     * Anything not listed falls back to a prettified snake_case string.
     */
    protected function fieldLabels(): array
    {
        return [
            // Event — content
            'title' => 'Titlu',
            'subtitle' => 'Subtitlu',
            'slug' => 'Slug (URL)',
            'short_description' => 'Descriere scurtă',
            'description' => 'Descriere',
            'ticket_terms' => 'Termeni bilete',
            'thank_you_message' => 'Mesaj de mulțumire',
            'seo' => 'Setări SEO',
            'admin_notes' => 'Note interne',

            // Event — media
            'poster_url' => 'Imagine afiș',
            'poster_original_filename' => 'Fișier afiș',
            'hero_image_url' => 'Imagine hero',
            'hero_image_original_filename' => 'Fișier hero',
            'featured_image' => 'Imagine reprezentativă',
            'homepage_featured_image' => 'Imagine homepage',
            'video_url' => 'Video',

            // Event — location & links
            'address' => 'Adresă',
            'suggested_venue_name' => 'Locație sugerată',
            'venue_id' => 'Locație',
            'marketplace_city_id' => 'Oraș',
            'marketplace_event_category_id' => 'Categorie',
            'website_url' => 'Site web',
            'facebook_url' => 'Facebook',
            'event_website_url' => 'Site eveniment',
            'redirect_url' => 'URL redirect',

            // Event — scheduling
            'duration_mode' => 'Mod durată',
            'event_date' => 'Data evenimentului',
            'start_time' => 'Ora de început',
            'door_time' => 'Ora deschidere uși',
            'end_time' => 'Ora de sfârșit',
            'range_start_date' => 'Data început (interval)',
            'range_end_date' => 'Data sfârșit (interval)',
            'range_start_time' => 'Ora început (interval)',
            'range_end_time' => 'Ora sfârșit (interval)',
            'multi_slots' => 'Sloturi multi-zi',

            // Event — status / flags
            'is_published' => 'Publicat',
            'is_featured' => 'Recomandat',
            'is_promoted' => 'Promovat',
            'is_homepage_featured' => 'Recomandat pe homepage',
            'is_general_featured' => 'Recomandat general',
            'is_category_featured' => 'Recomandat în categorie',
            'is_city_featured' => 'Recomandat în oraș',
            'is_sold_out' => 'Sold out',
            'is_cancelled' => 'Anulat',
            'cancel_reason' => 'Motiv anulare',
            'is_postponed' => 'Amânat',
            'postponed_reason' => 'Motiv amânare',
            'is_template' => 'Șablon',
            'is_online' => 'Eveniment online',
            'door_sales_only' => 'Doar vânzări la ușă',
            'submitted_at' => 'Trimis spre aprobare',
            'rejected_at' => 'Respins',
            'rejection_reason' => 'Motiv respingere',
            'access_password' => 'Parolă acces',
            'pending_changes_status' => 'Status modificări în așteptare',

            // Event — commission / marketplace
            'commission_rate' => 'Rată comision',
            'commission_mode' => 'Mod comision',
            'use_fixed_commission' => 'Comision fix',
            'marketplace_organizer_id' => 'Organizator',
            'marketplace_client_id' => 'Marketplace',
            'display_template' => 'Șablon afișare',
            'target_price' => 'Preț țintă',
            'general_stock' => 'Stoc general',
            'general_quota' => 'Cotă generală',

            // Event — online
            'online_provider' => 'Furnizor online',
            'online_meeting_url' => 'Link întâlnire online',
            'online_passcode' => 'Cod acces online',
            'online_lobby_opens_minutes_before' => 'Lobby deschis (min. înainte)',

            // Event — options
            'enable_ticket_groups' => 'Grupuri de bilete',
            'enable_ticket_perks' => 'Beneficii bilete',
            'generate_fomo' => 'FOMO activ',
            'has_custom_related' => 'Evenimente similare personalizate',

            // TicketType
            'name' => 'Denumire bilet',
            'price_cents' => 'Preț',
            'sale_price_cents' => 'Preț redus',
            'quota_total' => 'Stoc',
            'status' => 'Status',
        ];
    }

    /**
     * Fields that are internal / auto-maintained and only add noise. Skipped
     * entirely from the human timeline.
     */
    protected function hiddenFields(): array
    {
        return [
            'updated_at', 'created_at', 'deleted_at', 'id', 'uuid',
            'views_count', 'interested_count', 'quota_sold',
            'has_session_today', 'has_session_tomorrow', 'has_session_this_weekend',
            'next_session_at', 'cheapest_price_cents',
            'fomo_displayed_remaining', 'fomo_displayed_remaining_updated_at',
            'pending_changes', 'pending_changes_status', 'pending_changes_submitted_at',
            'occurrence_number', 'sort_order', 'position',
        ];
    }

    /** Fields rendered as Da / Nu. */
    protected function booleanFields(): array
    {
        return [
            'is_published', 'is_featured', 'is_promoted', 'is_homepage_featured',
            'is_general_featured', 'is_category_featured', 'is_city_featured',
            'is_sold_out', 'is_cancelled', 'is_postponed', 'is_template', 'is_online',
            'door_sales_only', 'use_fixed_commission', 'enable_ticket_groups',
            'enable_ticket_perks', 'generate_fomo', 'has_custom_related',
            'is_indoor', 'is_outdoor', 'is_kid_friendly', 'is_accessible',
            'is_weather_sensitive',
        ];
    }

    /** Fields that hold the JSON translatable {en, ro, ...} structure. */
    protected function translatableFields(): array
    {
        return ['title', 'subtitle', 'short_description', 'description', 'ticket_terms', 'thank_you_message', 'name'];
    }

    /** Image columns and the original-filename column that goes with each. */
    protected const IMAGE_COLUMNS = [
        'poster_url' => 'poster_original_filename',
        'hero_image_url' => 'hero_image_original_filename',
    ];

    /** Consecutive image edits by the same person closer than this are one entry. */
    protected const BURST_SECONDS = 120;

    /** Legacy approvals: writes by the approver this close before the status cleared belong to it. */
    protected const DECISION_WINDOW_SECONDS = 5;

    /** Activities recognised as automated after the fact (old logs), id => AutomatedActivity key. */
    protected array $legacyAutomation = [];

    /**
     * Get activity logs for this event PLUS its ticket types, merged into one
     * chronological, human-readable timeline.
     *
     * Before rendering, the raw activities are regrouped:
     *  - an organizer's change request shows what was asked for, not the status flag;
     *  - everything written while an operator approved / rejected a request is
     *    one "approved" / "rejected" entry, not edits made by the operator;
     *  - repeated image uploads seconds apart are one entry;
     *  - the WebP path swap after an upload is a system action.
     */
    public function getActivityLogs(): \Illuminate\Support\Collection
    {
        $eventClass = get_class($this->record);
        $ticketTypeIds = $this->record->ticketTypes()->pluck('id')->all();

        $activities = Activity::query()
            ->where(function ($q) use ($eventClass, $ticketTypeIds) {
                $q->where(function ($q2) use ($eventClass) {
                    $q2->where('subject_type', $eventClass)
                        ->where('subject_id', $this->record->id);
                });
                if (!empty($ticketTypeIds)) {
                    $q->orWhere(function ($q2) use ($ticketTypeIds) {
                        $q2->whereIn('subject_type', [TicketType::class, 'ticket_type'])
                            ->whereIn('subject_id', $ticketTypeIds);
                    });
                }
            })
            // NB: causer is loaded lazily per-activity via safeCauser() rather
            // than eager ->with('causer'), because a stale/removed morph class
            // makes eager morphTo loading throw during ->get() (before we can
            // catch it). Lazy access keeps each failure isolated.
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($activities as $activity) {
            if ($this->isLegacyImageOptimization($activity)) {
                $this->legacyAutomation[$activity->id] = AutomatedActivity::EVENT_IMAGES_OPTIMIZED;
            }
        }

        $items = $this->groupDecisions(
            $this->dropSupersededRequests(
                $this->mergeImageBursts($activities->all())
            )
        );

        return collect($items)
            ->map(function (array $item) {
                // Never let a single malformed activity (e.g. a causer whose model
                // class no longer resolves, or odd properties) 500 the whole page.
                try {
                    return $item['kind'] === 'decision'
                        ? $this->buildDecisionEntry($item)
                        : $this->buildEntry($item['activity']);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('EventActivityLog: skipped a malformed activity', [
                        'activity_id' => ($item['activity'] ?? null)?->id,
                        'error' => $e->getMessage(),
                    ]);
                    return null;
                }
            })
            ->filter()
            // Drop entries that ended up with nothing meaningful to show
            // (e.g. an "updated" event where every changed column was noise).
            ->filter(fn ($log) => $log['is_automated'] || $log['workflow'] || $log['event'] === 'created' || $log['event'] === 'deleted' || !empty($log['changes']))
            ->sortByDesc(fn ($log) => [$log['created_at']?->getTimestamp() ?? 0, $log['id']])
            ->values();
    }

    /** One timeline entry for a single activity. */
    protected function buildEntry(Activity $activity): array
    {
        $isTicketType = $this->isTicketTypeActivity($activity);
        $subjectLabel = $isTicketType ? $this->ticketTypeName($activity) : null;
        $automation = $activity->properties->get('automation') ?: ($this->legacyAutomation[$activity->id] ?? null);
        $isAutomated = is_string($automation) && $automation !== '';
        $note = null;

        if (!$isTicketType && !$isAutomated && $this->isChangeRequest($activity)) {
            [$changes, $note] = $this->requestedChanges($activity);
            $workflow = 'change_requested';
            $summary = 'A trimis modificări spre aprobare';
        } else {
            $changes = $this->formatChanges($activity, $isTicketType);
            $workflow = ($isTicketType || $isAutomated) ? null : $this->workflowStep($activity);
            $summary = $isAutomated
                ? $this->buildAutomatedSummary($activity, $automation, $subjectLabel)
                : ($workflow
                    ? $this->workflowSummary($workflow)
                    : $this->buildSummary($activity, $isTicketType, $changes, $subjectLabel));
        }

        return $this->entry($activity, [
            'subject_kind' => $isTicketType ? 'ticket_type' : 'event',
            'subject_label' => $subjectLabel,
            'is_automated' => $isAutomated,
            'workflow' => $workflow,
            'summary' => $summary,
            'note' => $note,
            'badge' => null,
            'changes' => $changes,
        ]);
    }

    /**
     * One entry for an operator's decision on an organizer request: what was
     * applied comes from the organizer, the operator only approved it.
     */
    protected function buildDecisionEntry(array $item): array
    {
        /** @var Activity $anchor */
        $anchor = end($item['members']);
        $approved = $item['decision'] === ChangeRequestActivity::APPROVED;

        // Logged at decision time: exactly what was approved / refused.
        $stored = collect($item['members'])
            ->map(fn (Activity $m) => $m->properties->get('decision_rows'))
            ->first(fn ($rows) => is_array($rows));
        $changes = is_array($stored) ? $this->withImageUrls($stored) : [];
        foreach (is_array($stored) ? [] : $item['members'] as $member) {
            if ($this->isTicketTypeActivity($member)) {
                if ($member->event === 'created') {
                    $changes[] = ['field' => 'Tip de bilet nou', 'old' => '(empty)', 'new' => $this->ticketTypeLine($member)];
                } else {
                    foreach ($this->formatChanges($member, true) as $c) {
                        $changes[] = ['field' => $c['field'] . ' («' . $this->ticketTypeName($member) . '»)'] + $c;
                    }
                }
                continue;
            }
            array_push($changes, ...$this->formatChanges($member, false));
        }

        $organizerId = $item['organizer_id'] ?: $this->record->marketplace_organizer_id;
        $organizer = $organizerId ? $this->resolveName('organizer', $organizerId) : 'organizator';
        $sentAt = $this->formatMoment($item['submitted_at']);
        $sent = $sentAt ? "Cererea a fost trimisă pe {$sentAt}. " : '';

        if ($approved) {
            $summary = "A aprobat modificările cerute de {$organizer}";
            $note = $sent . ($changes
                ? 'Modificările de mai jos sunt ale organizatorului; operatorul doar le-a aprobat.'
                : 'Nu mai era nimic de aplicat față de varianta live.');
        } else {
            $summary = "A respins modificările cerute de {$organizer}";
            $note = $sent . ($changes
                ? 'Evenimentul a rămas neschimbat. Modificările respinse sunt cele de mai jos.'
                : 'Evenimentul a rămas neschimbat.');
        }

        return $this->entry($anchor, [
            'subject_kind' => 'event',
            'subject_label' => null,
            'is_automated' => false,
            'workflow' => $approved ? 'change_approved' : 'change_rejected',
            'summary' => $summary,
            'note' => $note,
            'badge' => $approved ? 'Doar aprobare' : null,
            'changes' => ($approved || is_array($stored)) ? $changes : [],
        ]);
    }

    /** Common fields (author, dates) + the entry specifics. */
    protected function entry(Activity $activity, array $fields): array
    {
        $isAutomated = $fields['is_automated'];
        $at = $activity->created_at?->copy()->timezone('Europe/Bucharest');

        return [
            'id' => $activity->id,
            'event' => $activity->event,
            // Automated actions have no author, whoever's request happened to trigger them.
            'causer_name' => $isAutomated ? 'Acțiune automată' : $this->getCauserName($activity),
            'causer_type' => $isAutomated ? 'system' : $this->getCauserType($activity),
            'causer_type_label' => $isAutomated ? 'Sistem' : $this->getCauserTypeLabel($activity),
            'causer_email' => $isAutomated ? null : $this->getCauserEmail($activity),
            'causer_url' => $isAutomated ? null : $this->getCauserUrl($activity),
            'created_at' => $activity->created_at,
            'formatted_date' => $at?->format('d M Y') ?? '',
            'formatted_time' => $at?->format('H:i') ?? '',
            'relative_time' => $at?->diffForHumans() ?? '',
        ] + $fields;
    }

    /* ---------------------------------------------------------------- */
    /* Change requests (organizer → approval)                            */
    /* ---------------------------------------------------------------- */

    /**
     * Organizer request: tagged at write time, or (older logs) an update that
     * parked a pending_changes set.
     */
    protected function isChangeRequest(Activity $activity): bool
    {
        $tag = $activity->properties->get('change_request');
        if ($tag !== null) {
            return $tag === ChangeRequestActivity::REQUESTED;
        }
        if ($this->isTicketTypeActivity($activity) || $activity->event !== 'updated') {
            return false;
        }
        $new = $activity->properties->get('attributes');

        return is_array($new) && is_array($new['pending_changes'] ?? null) && !empty($new['pending_changes']);
    }

    /** @return array{0: array, 1: ?string} rows asked for + an optional note */
    protected function requestedChanges(Activity $activity): array
    {
        $stored = $activity->properties->get('requested_rows');
        if (is_array($stored)) {
            $rows = $this->withImageUrls($stored);

            return [$rows, $rows ? null : 'Nicio diferență față de varianta live.'];
        }

        $pending = $activity->properties->get('attributes')['pending_changes'] ?? [];
        $described = app(\App\Services\Marketplace\EventLiveEditService::class)->describeRequest((array) $pending, $this->record);
        $rows = $this->withImageUrls(
            app(\App\Services\Marketplace\EventLiveEditService::class)->toLogRows($described['rows'])
        );

        if (!$described['has_base']) {
            return [$rows, 'Cerere mai veche, din perioada în care nu se reținea starea evenimentului la trimitere: se văd doar biletele și imaginile noi, nu și câmpurile modificate.'];
        }

        return [$rows, $rows ? null : 'Nicio diferență față de varianta de la momentul trimiterii.'];
    }

    /** Thumbnails for image rows coming from the service. */
    protected function withImageUrls(array $rows): array
    {
        return array_map(function ($row) {
            if (array_key_exists('old_path', $row) || array_key_exists('new_path', $row)) {
                $row['old_image'] = \App\Services\Marketplace\EventLiveEditService::imageUrl($row['old_path'] ?? null);
                $row['new_image'] = \App\Services\Marketplace\EventLiveEditService::imageUrl($row['new_path'] ?? null);
            }

            return $row;
        }, $rows);
    }

    /**
     * Folds everything written during an operator's approval / rejection into
     * one decision item. Input and output are chronological.
     *
     * @param  Activity[] $activities
     * @return array<int, array> items: ['kind' => 'single', 'activity'] | ['kind' => 'decision', ...]
     */
    protected function groupDecisions(array $activities): array
    {
        $items = [];
        $tagged = []; // change_request_id => index in $items

        foreach ($activities as $activity) {
            $tag = $activity->properties->get('change_request');

            if (in_array($tag, [ChangeRequestActivity::APPROVED, ChangeRequestActivity::REJECTED], true)) {
                $key = (string) $activity->properties->get('change_request_id', 'a' . $activity->id);
                if (isset($tagged[$key])) {
                    $items[$tagged[$key]]['members'][] = $activity;
                } else {
                    $tagged[$key] = count($items);
                    $items[] = [
                        'kind' => 'decision',
                        'decision' => $tag,
                        'members' => [$activity],
                        'organizer_id' => $activity->properties->get('requested_by_organizer_id'),
                        'submitted_at' => $activity->properties->get('request_submitted_at'),
                    ];
                }
                continue;
            }

            $decision = $tag === null ? $this->legacyDecision($activity) : null;
            if ($decision === null) {
                $items[] = ['kind' => 'single', 'activity' => $activity];
                continue;
            }

            // Older logs: the writes of the same approval came from the same
            // person a moment before the request status was cleared.
            $members = [];
            $limit = $activity->created_at?->copy()->subSeconds(self::DECISION_WINDOW_SECONDS);
            while ($items) {
                $last = end($items);
                $prev = $last['activity'] ?? null;
                if ($last['kind'] !== 'single' || !$limit || !$prev->created_at || $prev->created_at->lt($limit)
                    || !$this->sameCauser($prev, $activity)
                    || $prev->properties->get('automation') || $prev->properties->get('change_request')
                    || $this->isChangeRequest($prev)) {
                    break;
                }
                array_unshift($members, array_pop($items)['activity']);
            }
            $members[] = $activity;

            $items[] = [
                'kind' => 'decision',
                'decision' => $decision,
                'members' => $members,
                'organizer_id' => null,
                'submitted_at' => $activity->properties->get('old')['pending_changes_submitted_at'] ?? null,
            ];
        }

        return $items;
    }

    /** Older logs: request status pending → cleared (approved) / rejected, by someone other than the organizer. */
    protected function legacyDecision(Activity $activity): ?string
    {
        if ($this->isTicketTypeActivity($activity) || $activity->event !== 'updated') {
            return null;
        }
        $old = $activity->properties->get('old');
        $new = $activity->properties->get('attributes');
        if (!is_array($old) || !is_array($new) || !array_key_exists('pending_changes_status', $new)
            || ($old['pending_changes_status'] ?? null) !== 'pending'
            || $this->getCauserType($activity) === 'organizer') {
            return null;
        }

        return match ($new['pending_changes_status']) {
            null, '' => ChangeRequestActivity::APPROVED,
            'rejected' => ChangeRequestActivity::REJECTED,
            default => null,
        };
    }

    /**
     * A request saved twice in a row (form save, then the image upload of the
     * same save) — the later one holds the whole request, the earlier one goes.
     *
     * @param  Activity[] $activities chronological
     * @return Activity[]
     */
    protected function dropSupersededRequests(array $activities): array
    {
        $out = [];
        $lastRequest = null; // index in $out

        foreach ($activities as $activity) {
            if (!$this->isChangeRequest($activity)) {
                $out[] = $activity;
                continue;
            }
            if ($lastRequest !== null && $this->closeTogether($out[$lastRequest], $activity)) {
                unset($out[$lastRequest]);
            }
            $out[] = $activity;
            $lastRequest = array_key_last($out);
        }

        return array_values($out);
    }

    /* ---------------------------------------------------------------- */
    /* Images                                                            */
    /* ---------------------------------------------------------------- */

    /** Changed columns of an event update, without the bookkeeping ones. */
    protected function changedKeys(Activity $activity): array
    {
        $new = $activity->properties->get('attributes');
        if (!is_array($new)) {
            return [];
        }

        return array_values(array_diff(array_keys($new), $this->hiddenFields()));
    }

    /** Update that only touched poster / hero (and their filenames). */
    protected function isImageOnlyUpdate(Activity $activity): bool
    {
        if ($activity->event !== 'updated' || $this->isTicketTypeActivity($activity)) {
            return false;
        }
        $keys = $this->changedKeys($activity);
        $imageKeys = array_merge(array_keys(self::IMAGE_COLUMNS), array_values(self::IMAGE_COLUMNS));

        return $keys !== [] && array_diff($keys, $imageKeys) === [];
    }

    /** Older logs: the same image re-saved as .webp right after an upload. */
    protected function isLegacyImageOptimization(Activity $activity): bool
    {
        if ($activity->properties->get('automation') || !$this->isImageOnlyUpdate($activity)) {
            return false;
        }
        $old = (array) $activity->properties->get('old', []);
        $new = (array) $activity->properties->get('attributes', []);
        $urls = 0;

        foreach ($this->changedKeys($activity) as $key) {
            if (!array_key_exists($key, self::IMAGE_COLUMNS)) {
                return false; // a filename changed too = a real upload
            }
            $from = (string) ($old[$key] ?? '');
            $to = (string) ($new[$key] ?? '');
            $stem = fn ($p) => preg_replace('/\.\w+$/', '', $p);
            if ($from === '' || !str_ends_with(strtolower($to), '.webp') || $stem($from) !== $stem($to)) {
                return false;
            }
            $urls++;
        }

        return $urls > 0;
    }

    /**
     * Image uploads repeated by the same person within seconds become one
     * entry: first old value → last new value.
     *
     * @param  Activity[] $activities chronological
     * @return Activity[]
     */
    protected function mergeImageBursts(array $activities): array
    {
        $out = [];

        foreach ($activities as $activity) {
            $mergeable = $this->isImageOnlyUpdate($activity)
                && !$activity->properties->get('automation')
                && !$activity->properties->get('change_request')
                && !isset($this->legacyAutomation[$activity->id]);

            $prev = $out ? end($out) : null;
            if ($mergeable && $prev && ($prev->ep_burst ?? false)
                && $this->sameCauser($prev, $activity) && $this->closeTogether($prev, $activity)) {
                $merged = clone $prev;
                $merged->ep_burst = true;
                $merged->created_at = $activity->created_at;
                $merged->properties = $prev->properties->merge([
                    'old' => (array) $prev->properties->get('old', []) + (array) $activity->properties->get('old', []),
                    'attributes' => array_merge((array) $prev->properties->get('attributes', []), (array) $activity->properties->get('attributes', [])),
                ]);
                $out[array_key_last($out)] = $merged;
                continue;
            }

            if ($mergeable) {
                $activity = clone $activity;
                $activity->ep_burst = true;
            }
            $out[] = $activity;
        }

        return array_values($out);
    }

    /** Row for an image column: file names instead of storage paths, plus thumbnails. */
    protected function imageChange(string $key, array $old, array $new, string $label): ?array
    {
        $nameKey = self::IMAGE_COLUMNS[$key];
        $from = (string) ($old[$key] ?? '');
        $to = (string) ($new[$key] ?? '');
        if ($from === $to) {
            return null;
        }

        $name = fn (string $path, $original) => $path === '' ? '(empty)' : (is_string($original) && $original !== '' ? $original : basename($path));

        return [
            'field' => $label,
            'old' => $name($from, $old[$nameKey] ?? null),
            'new' => $name($to, $new[$nameKey] ?? null),
            'old_image' => \App\Services\Marketplace\EventLiveEditService::imageUrl($from),
            'new_image' => \App\Services\Marketplace\EventLiveEditService::imageUrl($to),
        ];
    }

    /* ---------------------------------------------------------------- */
    /* Helpers                                                           */
    /* ---------------------------------------------------------------- */

    protected function sameCauser(Activity $a, Activity $b): bool
    {
        return (string) $a->causer_type === (string) $b->causer_type
            && (string) $a->causer_id === (string) $b->causer_id;
    }

    protected function closeTogether(Activity $earlier, Activity $later): bool
    {
        return $earlier->created_at && $later->created_at
            && $earlier->created_at->diffInSeconds($later->created_at, true) <= self::BURST_SECONDS;
    }

    /** "Abonament presale 1 · 130 lei · stoc 50" for a created ticket type. */
    protected function ticketTypeLine(Activity $activity): string
    {
        $attrs = (array) $activity->properties->get('attributes', []);
        $parts = [$this->ticketTypeName($activity)];
        if (isset($attrs['price_cents'])) {
            $parts[] = $this->formatValue($attrs['price_cents'], 'price_cents');
        }
        if (array_key_exists('quota_total', $attrs)) {
            $q = $attrs['quota_total'];
            $parts[] = ($q === null || (int) $q < 0) ? 'stoc nelimitat' : 'stoc ' . (int) $q;
        }

        return implode(' · ', $parts);
    }

    /** UTC timestamp string → "02 Dec 2026, 23:48" (Bucharest), '' when unknown. */
    protected function formatMoment(mixed $value): string
    {
        if (!$value) {
            return '';
        }
        try {
            return Carbon::parse($value, 'UTC')->timezone('Europe/Bucharest')->format('d M Y, H:i');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Approval-flow step this update represents, if any: submitted /
     * resubmitted (organizer), approved / published_directly / unpublished /
     * rejected (admin). Activities only carry dirty attributes, so a key being
     * present in `attributes` means that column changed.
     */
    protected function workflowStep(Activity $activity): ?string
    {
        if ($activity->event !== 'updated') {
            return null;
        }

        $old = $activity->properties->get('old');
        $new = $activity->properties->get('attributes');
        if (!is_array($old) || !is_array($new)) {
            return null;
        }

        $truthy = fn ($v) => $v === true || $v === 1 || $v === '1' || $v === 'true';

        if (array_key_exists('is_published', $new) && $truthy($new['is_published']) !== $truthy($old['is_published'] ?? null)) {
            if (!$truthy($new['is_published'])) {
                return 'unpublished';
            }

            // Published after the organizer asked for it = an approval;
            // otherwise staff published it without a submission.
            $submittedAt = $this->record->submitted_at;

            return ($submittedAt && $activity->created_at && $submittedAt->lte($activity->created_at))
                ? 'approved'
                : 'published_directly';
        }

        if (!empty($new['rejected_at'])) {
            return 'rejected';
        }

        if (!empty($new['submitted_at'])) {
            return empty($old['submitted_at']) ? 'submitted' : 'resubmitted';
        }

        return null;
    }

    protected function workflowSummary(string $step): string
    {
        return match ($step) {
            'submitted' => 'A trimis evenimentul spre aprobare',
            'resubmitted' => 'A retrimis evenimentul spre aprobare',
            'approved' => 'A aprobat și a publicat evenimentul',
            'published_directly' => 'A publicat evenimentul fără cerere de aprobare de la organizator',
            'unpublished' => 'A retras evenimentul de pe site (nepublicat)',
            'rejected' => 'A respins evenimentul',
            default => 'A actualizat evenimentul',
        };
    }

    /**
     * Where the event currently stands in the approval flow, for the banner
     * above the timeline. Keys: label, detail, tone (success|warning|danger|gray).
     */
    public function getApprovalStatus(): array
    {
        $record = $this->record;
        $moment = fn ($date) => $date?->timezone('Europe/Bucharest')->format('d M Y, H:i');

        if ($record->is_published) {
            return ['label' => 'Publicat', 'detail' => 'Evenimentul este vizibil pe site.', 'tone' => 'success'];
        }

        if ($record->rejected_at) {
            return [
                'label' => 'Respins',
                'detail' => 'Respins la ' . $moment($record->rejected_at) . ($record->rejection_reason ? ' — ' . $record->rejection_reason : ''),
                'tone' => 'danger',
            ];
        }

        if ($record->submitted_at) {
            return [
                'label' => 'În așteptarea aprobării',
                'detail' => 'Trimis spre aprobare la ' . $moment($record->submitted_at) . '. Nu este încă vizibil pe site.',
                'tone' => 'warning',
            ];
        }

        return [
            'label' => 'Ciornă',
            'detail' => $record->marketplace_organizer_id
                ? 'Organizatorul nu a trimis încă evenimentul spre aprobare. Nu este vizibil pe site.'
                : 'Evenimentul nu este publicat și nu este vizibil pe site.',
            'tone' => 'gray',
        ];
    }

    protected function isTicketTypeActivity(Activity $activity): bool
    {
        return in_array($activity->subject_type, [TicketType::class, 'ticket_type'], true);
    }

    protected function ticketTypeName(Activity $activity): string
    {
        $props = $activity->properties;
        $attrs = $props->get('attributes', []);
        $name = $attrs['name'] ?? null;
        if (is_array($name)) {
            $name = $this->extractTranslatableText($name);
        }
        if (!$name && $activity->subject) {
            $subjName = $activity->subject->name ?? null;
            $name = is_array($subjName) ? $this->extractTranslatableText($subjName) : $subjName;
        }
        return $name ? (string) $name : 'bilet';
    }

    /**
     * Build the one-line human summary of what happened.
     */
    protected function buildSummary(Activity $activity, bool $isTicketType, array $changes, ?string $subjectLabel): string
    {
        $event = $activity->event;

        if ($isTicketType) {
            $label = $subjectLabel ? "«{$subjectLabel}»" : '';
            return match ($event) {
                'created' => trim("A adăugat tipul de bilet {$label}"),
                'deleted' => trim("A șters tipul de bilet {$label}"),
                default => $this->summariseTicketUpdate($label, $changes),
            };
        }

        return match ($event) {
            'created' => ($activity->properties->get('attributes')['is_published'] ?? null) === false
                ? 'A creat evenimentul ca ciornă'
                : 'A creat evenimentul',
            'deleted' => 'A șters evenimentul',
            default => $this->summariseEventUpdate($changes),
        };
    }

    /**
     * One-line summary for an action the system took on its own (cron, cascade):
     * what happened and why. Keys are the AutomatedActivity constants.
     */
    protected function buildAutomatedSummary(Activity $activity, string $automation, ?string $subjectLabel): string
    {
        $props = $activity->properties;
        $label = $subjectLabel ? "«{$subjectLabel}»" : '';
        $ticket = trim("Tipul de bilet {$label}");
        $discount = trim("Reducerea la tipul de bilet {$label}");

        $salePrice = ($props->get('attributes')['sale_price_cents'] ?? null) ?: ($props->get('old')['sale_price_cents'] ?? null);
        $prices = $salePrice ? 'preț redus ' . $this->formatValue($salePrice, 'price_cents') : '';
        if ($prices !== '' && $props->get('price_cents')) {
            $prices .= ', preț întreg ' . $this->formatValue($props->get('price_cents'), 'price_cents');
        }
        $prices = $prices !== '' ? " ({$prices})" : '';

        $previous = $props->get('previous_ticket_type_name');
        $previous = is_string($previous) && $previous !== '' ? " «{$previous}»" : '';

        return match ($automation) {
            AutomatedActivity::TICKET_SCHEDULED_ACTIVATION => "{$ticket} a fost activat automat: a sosit data programată" . $this->automationMoment($props->get('scheduled_at')),
            AutomatedActivity::TICKET_AUTOSTART_PREVIOUS_SOLD_OUT => "{$ticket} a fost activat automat: tipul de bilet precedent{$previous} este sold out",
            AutomatedActivity::TICKET_AVAILABILITY_ENDED => "{$ticket} a fost dezactivat automat: s-a încheiat perioada de disponibilitate" . $this->automationMoment($props->get('active_until')),
            AutomatedActivity::TICKET_DISCOUNT_STARTED => "{$discount} a început automat{$prices}",
            AutomatedActivity::TICKET_DISCOUNT_ENDED => "{$discount} a fost dezactivată automat: s-a încheiat perioada de reducere{$prices}",
            AutomatedActivity::TICKET_DISCOUNT_STOCK_DEPLETED => "{$discount} a fost dezactivată automat: s-a epuizat stocul la preț redus{$prices}",
            AutomatedActivity::EVENT_ENDED => 'Evenimentul s-a încheiat și a fost arhivat automat',
            AutomatedActivity::EVENT_FEATURING_EXPIRED => 'Promovarea evenimentului a expirat și a fost dezactivată automat',
            AutomatedActivity::EVENT_IMAGES_OPTIMIZED => 'Imaginile au fost optimizate automat (convertite în WebP, aceeași imagine)',
            default => $subjectLabel !== null ? "Modificare automată la tipul de bilet {$label}" : 'Modificare automată a evenimentului',
        };
    }

    /**
     * " (12 Oct 2026 10:00)" for the stored moment that triggered an automation.
     * These columns hold Europe/Bucharest wall-clock time, so no conversion.
     */
    protected function automationMoment(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        try {
            return ' (' . Carbon::parse($value)->format('d M Y H:i') . ')';
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected function summariseTicketUpdate(string $label, array $changes): string
    {
        if (empty($changes)) {
            return trim("A modificat tipul de bilet {$label}");
        }
        $parts = [];
        foreach ($changes as $c) {
            if ($c['new'] !== '(empty)' && $c['old'] !== '(empty)') {
                $parts[] = mb_strtolower($c['field']) . ' ' . $c['old'] . ' → ' . $c['new'];
            } elseif ($c['new'] !== '(empty)') {
                $parts[] = mb_strtolower($c['field']) . ' → ' . $c['new'];
            }
        }
        $suffix = $parts ? ': ' . implode(', ', $parts) : '';
        return trim("A modificat tipul de bilet {$label}") . $suffix;
    }

    protected function summariseEventUpdate(array $changes): string
    {
        if (empty($changes)) {
            return 'A actualizat evenimentul';
        }
        $labels = array_values(array_unique(array_map(fn ($c) => $c['field'], $changes)));
        // Keep the sentence short: list up to 4 fields, then "și încă N".
        $shown = array_slice($labels, 0, 4);
        $more = count($labels) - count($shown);
        $list = implode(', ', $shown);
        if ($more > 0) {
            $list .= " și încă {$more}";
        }
        return 'A modificat: ' . $list;
    }

    /**
     * Get the causer's display name — robust against morph-map aliases.
     * Any resolvable causer yields name / first+last / email; only a truly
     * missing causer is "Sistem".
     */
    /**
     * Resolve the causer without letting a stale/removed morph class throw.
     */
    protected function safeCauser(Activity $activity)
    {
        try {
            return $activity->causer;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getCauserName(Activity $activity): string
    {
        $causer = $this->safeCauser($activity);
        if (!$causer) {
            return 'Sistem';
        }

        $name = $causer->name ?? null;
        if (!$name) {
            $first = $causer->first_name ?? '';
            $last = $causer->last_name ?? '';
            $name = trim($first . ' ' . $last) ?: null;
        }

        return $name ?: ($causer->email ?? 'Utilizator');
    }

    /**
     * Machine key for colour/icon selection in the view. instanceof-based so
     * it works whether causer_type is a full class name or a morph alias.
     */
    protected function getCauserType(Activity $activity): string
    {
        $causer = $this->safeCauser($activity);
        if (!$causer) {
            return 'system';
        }

        return match (true) {
            $causer instanceof \App\Models\User => 'admin',
            $causer instanceof \App\Models\MarketplaceAdmin => 'staff',
            $causer instanceof \App\Models\MarketplaceOrganizer => 'organizer',
            $causer instanceof \App\Models\MarketplaceCustomer => 'customer',
            default => 'user',
        };
    }

    /** Romanian label for the causer type badge. */
    protected function getCauserTypeLabel(Activity $activity): string
    {
        return match ($this->getCauserType($activity)) {
            'admin' => 'Administrator',
            'staff' => 'Staff marketplace',
            'organizer' => 'Organizator',
            'customer' => 'Client',
            'system' => 'Sistem',
            default => 'Utilizator',
        };
    }

    protected function getCauserEmail(Activity $activity): ?string
    {
        $causer = $this->safeCauser($activity);
        if (!$causer) {
            return null;
        }

        return $causer->email ?? null;
    }

    /**
     * Deep-link to the causer's profile in the marketplace panel, when one
     * exists (organizer / staff / admin). Null for system or missing causer.
     */
    protected function getCauserUrl(Activity $activity): ?string
    {
        $causer = $this->safeCauser($activity);
        if (!$causer || !isset($causer->id)) {
            return null;
        }

        try {
            return match ($this->getCauserType($activity)) {
                'organizer' => \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('edit', ['record' => $causer->id]),
                'staff' => \App\Filament\Marketplace\Resources\MarketplaceAdminResource::getUrl('edit', ['record' => $causer->id]),
                // platform admins (core users) have no page in the marketplace panel
                default => null,
            };
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Format the changes for display, with human labels and clean values.
     */
    protected function formatChanges(Activity $activity, bool $isTicketType): array
    {
        $changes = [];
        $properties = $activity->properties;
        $hidden = $this->hiddenFields();
        $labels = $this->fieldLabels();

        // Updates: diff old vs new.
        if ($properties->has('old') && $properties->has('attributes')) {
            $old = $properties->get('old') ?? [];
            $new = $properties->get('attributes') ?? [];

            foreach ($new as $key => $newValue) {
                if (in_array($key, $hidden, true)) {
                    continue;
                }
                // Original filenames go next to their image, never on their own.
                if (in_array($key, self::IMAGE_COLUMNS, true)) {
                    continue;
                }
                if (array_key_exists($key, self::IMAGE_COLUMNS)) {
                    $row = $this->imageChange($key, $old, $new, $labels[$key] ?? $this->formatFieldName($key));
                    if ($row) {
                        $changes[] = $row;
                    }
                    continue;
                }
                $oldValue = $old[$key] ?? null;

                $oldFmt = $this->formatValue($oldValue, $key);
                $newFmt = $this->formatValue($newValue, $key);

                // Skip if the human-visible values are identical (e.g. only the
                // untouched EN locale of a translatable field changed).
                if ($oldFmt === $newFmt) {
                    continue;
                }

                $changes[] = [
                    'field' => $labels[$key] ?? $this->formatFieldName($key),
                    'old' => $oldFmt,
                    'new' => $newFmt,
                ];
            }

            return $changes;
        }

        // Creates: show a curated subset only (avoid dumping every default flag).
        if ($activity->event === 'created' && $properties->has('attributes')) {
            $attributes = $properties->get('attributes') ?? [];

            $createdWhitelist = $isTicketType
                ? ['name', 'price_cents', 'quota_total', 'status']
                : ['title', 'event_date', 'range_start_date', 'suggested_venue_name', 'venue_id', 'address', 'marketplace_organizer_id', 'duration_mode'];

            foreach ($createdWhitelist as $key) {
                if (!array_key_exists($key, $attributes)) {
                    continue;
                }
                $value = $attributes[$key];
                if ($value === null || $value === '') {
                    continue;
                }
                $newFmt = $this->formatValue($value, $key);
                if ($newFmt === '(empty)') {
                    continue;
                }
                $changes[] = [
                    'field' => $labels[$key] ?? $this->formatFieldName($key),
                    'old' => '(empty)',
                    'new' => $newFmt,
                ];
            }
        }

        return $changes;
    }

    /**
     * Fallback prettifier for fields without an explicit label.
     */
    protected function formatFieldName(string $field): string
    {
        return ucwords(str_replace('_', ' ', $field));
    }

    /**
     * Format a single value for display, aware of its field so translatable
     * JSON, prices, booleans and dates all read naturally.
     */
    protected function formatValue(mixed $value, string $field = ''): string
    {
        if ($value === null || $value === '') {
            return '(empty)';
        }

        // Booleans (explicit set + native bools)
        if (in_array($field, $this->booleanFields(), true) || is_bool($value)) {
            $truthy = $value === true || $value === 1 || $value === '1' || $value === 'true';
            return $truthy ? 'Da' : 'Nu';
        }

        // Price stored in cents
        if ($field === 'price_cents' || $field === 'sale_price_cents' || $field === 'cheapest_price_cents' || $field === 'target_price') {
            $lei = is_numeric($value) ? ((float) $value) / 100 : null;
            if ($lei !== null) {
                return rtrim(rtrim(number_format($lei, 2, '.', ''), '0'), '.') . ' lei';
            }
        }

        // Translatable JSON {en, ro, ...} → Romanian text, HTML stripped
        if (in_array($field, $this->translatableFields(), true)) {
            return $this->limit($this->extractTranslatableText($value));
        }

        // SEO / other big arrays → don't dump JSON
        if ($field === 'seo') {
            return 'actualizat';
        }

        // Any other array value (malformed data, or a JSON field without a
        // dedicated handler) — resolve to text/note HERE so the scalar `(string)`
        // casts below (status/duration_mode/commission_mode matches) can never
        // hit "Array to string conversion".
        if (is_array($value)) {
            $text = $this->extractTranslatableText($value);
            return $text !== '' ? $this->limit($text) : 'actualizat';
        }

        // Foreign keys we can name
        if ($field === 'marketplace_organizer_id') {
            return $this->resolveName('organizer', $value);
        }
        if ($field === 'venue_id') {
            return $this->resolveName('venue', $value);
        }

        // Commission mode / duration mode / status → friendly labels
        if ($field === 'commission_mode') {
            return match ((string) $value) {
                'included' => 'Inclus în preț',
                'added_on_top' => 'Adăugat la preț',
                default => (string) $value,
            };
        }
        if ($field === 'duration_mode') {
            return match ((string) $value) {
                'single_day' => 'O singură zi',
                'date_range' => 'Interval de date',
                'multi_day' => 'Multi-zi cu sloturi',
                default => (string) $value,
            };
        }
        if ($field === 'status') {
            return match ((string) $value) {
                'active' => 'Activ',
                'hidden' => 'Ascuns',
                'draft' => 'Ciornă',
                'archived' => 'Arhivat',
                default => (string) $value,
            };
        }

        if (is_array($value)) {
            // Unknown array — extract locale text if present, else compact note
            $text = $this->extractTranslatableText($value);
            return $text !== '' ? $this->limit($text) : 'actualizat';
        }

        if ($value instanceof Carbon) {
            return $value->format('d M Y H:i');
        }

        // Real timestamps are stored in UTC; show them on the same clock as
        // the timeline entries.
        if (in_array($field, ['submitted_at', 'rejected_at'], true) && is_string($value)) {
            try {
                return Carbon::parse($value, 'UTC')->timezone('Europe/Bucharest')->format('d M Y H:i');
            } catch (\Exception $e) {
                // fall through
            }
        }

        // Date strings
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            try {
                return Carbon::parse($value)->format('d M Y H:i');
            } catch (\Exception $e) {
                // not a date, fall through
            }
        }

        return $this->limit((string) $value);
    }

    /**
     * Pull the Romanian (or first available) plain-text value out of a
     * translatable field, whether it arrives as an array or a JSON string.
     */
    protected function extractTranslatableText(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }

        if (is_array($value)) {
            $text = $value['ro'] ?? $value['en'] ?? reset($value);
            // Nested JSON (venue_config, slots…) can go several levels deep.
            while (is_array($text)) {
                $text = reset($text);
            }
            $text = is_scalar($text) ? $text : '';
        } else {
            $text = (string) $value;
        }

        return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5));
    }

    protected function limit(string $value, int $length = 120): string
    {
        $value = trim($value);
        if ($value === '') {
            return '(empty)';
        }
        return Str::limit($value, $length);
    }

    /**
     * Resolve organizer / venue id → name, memoised per request.
     */
    protected function resolveName(string $kind, mixed $id): string
    {
        if (!is_numeric($id)) {
            return (string) $id;
        }
        $id = (int) $id;
        $cacheKey = "{$kind}:{$id}";
        if (array_key_exists($cacheKey, $this->nameCache)) {
            return $this->nameCache[$cacheKey];
        }

        $name = match ($kind) {
            'organizer' => MarketplaceOrganizer::find($id)?->name,
            'venue' => Venue::find($id)?->name,
            default => null,
        };

        // Venue names are translatable ({ro, en}); casting the array to string
        // throws and used to drop the whole timeline entry (incl. "created").
        if (is_array($name)) {
            $name = $this->extractTranslatableText($name);
        }

        return $this->nameCache[$cacheKey] = ($name ? (string) $name : "#{$id}");
    }

    /**
     * Get header actions
     */
    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('back_to_edit')
                ->label(__('Înapoi la editare'))
                ->icon('heroicon-o-arrow-left')
                ->url(EventResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
