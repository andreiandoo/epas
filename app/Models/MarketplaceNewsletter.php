<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MarketplaceNewsletter extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'marketplace_client_id',
        'name',
        'subject',
        'preview_text',
        'from_name',
        'from_email',
        'reply_to',
        'body_html',
        'body_sections',
        'body_text',
        'target_lists',
        'target_tags',
        'target_event_ids',
        'target_organizer_ids',
        'target_city_ids',
        'target_resident_cities',
        'target_category_ids',
        'target_artist_ids',
        'exclude_recent_recipients',
        'recent_recipient_window_hours',
        'exclude_stale_no_opens',
        'stale_no_opens_window_hours',
        'exclude_stale_no_clicks',
        'stale_no_clicks_window_hours',
        'source_email_template_id',
        'status',
        'scheduled_at',
        'started_at',
        'completed_at',
        'total_recipients',
        'sent_count',
        'failed_count',
        'opened_count',
        'clicked_count',
        'unsubscribed_count',
        'purchase_count',
        'purchase_amount_cents',
        'created_by',
    ];

    protected $casts = [
        'body_sections' => 'array',
        'target_lists' => 'array',
        'target_tags' => 'array',
        'target_event_ids' => 'array',
        'target_organizer_ids' => 'array',
        'target_city_ids' => 'array',
        'target_resident_cities' => 'array',
        'target_category_ids' => 'array',
        'target_artist_ids' => 'array',
        'exclude_recent_recipients' => 'boolean',
        'recent_recipient_window_hours' => 'integer',
        'exclude_stale_no_opens' => 'boolean',
        'stale_no_opens_window_hours' => 'integer',
        'exclude_stale_no_clicks' => 'boolean',
        'stale_no_clicks_window_hours' => 'integer',
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MarketplaceNewsletterRecipient::class, 'newsletter_id');
    }

    /**
     * Get target lists
     */
    public function getTargetListsModels()
    {
        if (empty($this->target_lists)) {
            return collect();
        }

        return MarketplaceContactList::whereIn('id', $this->target_lists)->get();
    }

    /**
     * Get target tags
     */
    public function getTargetTagsModels()
    {
        if (empty($this->target_tags)) {
            return collect();
        }

        return MarketplaceContactTag::whereIn('id', $this->target_tags)->get();
    }

    /**
     * Build recipient list — union of:
     *   - customers in target "regular" contact lists (opt-in respected)
     *   - customers tagged with target tags (opt-in respected)
     *   - **organizer emails** when the targeted list has rule "is_organizer"
     *     (resolved directly from marketplace_organizers, opt-in ignored —
     *     these are operational, not marketing)
     *   - customers who bought a valid ticket for any of target_event_ids
     *     (opt-in ignored — transactional)
     *
     * For organizer-typed lists, missing customer rows are created on the
     * fly (firstOrCreate) so the recipient pivot stays FK-valid. Those
     * customers get accepts_marketing=false so they never leak into a
     * regular marketing blast.
     *
     * Result is dedup'd by customer id, so a single contact in both a list
     * and an event still receives only one email.
     */
    public function buildRecipientList(): \Illuminate\Support\Collection
    {
        $marketplace = $this->marketplaceClient;
        $clientId = $marketplace?->id;
        if (!$clientId) return collect();

        $resolved = $this->resolveRecipientCustomerIds($clientId, materializeOrganizers: true);

        if ($resolved->isEmpty()) return collect();

        return $this->fetchCustomersChunked($resolved);
    }

    /**
     * Hydrate MarketplaceCustomers from an id collection without ever
     * binding more than ~10k params at once — Postgres caps a single
     * prepared statement at 65535 bound parameters, and "Clienți" on
     * Ambilet is already 70k+ rows. We chunk + concat instead of doing
     * one giant whereIn.
     */
    protected function fetchCustomersChunked(\Illuminate\Support\Collection $ids): \Illuminate\Support\Collection
    {
        $all = collect();
        foreach ($ids->chunk(10000) as $chunk) {
            $all = $all->concat(MarketplaceCustomer::whereIn('id', $chunk->values()->all())->get());
        }
        return $all;
    }

    /**
     * Resolve the targeted customer-id set, applying the correct
     * combination semantics:
     *
     *   Lists / tags / organizer-typed lists  -> BASE audience (subscribers,
     *                                            curated cohorts)
     *   Events / organizers / cities          -> NARROWING FILTER over the
     *                                            base
     *
     *   - Only base set                       -> base
     *   - Only filter set                     -> filter members (transactional)
     *   - Both set                             -> base ∩ filter
     *
     * This was UNION before — picking "Clienți" (70k) + "Qfeel events in
     * Bucharest" returned 70k + Qfeel-Bucharest buyers, which is what
     * the admin was seeing as the inflated 70k+ count even though they
     * meant "Clienți who also bought at Qfeel in Bucharest".
     *
     * `$materializeOrganizers` is true for the actual recipient build
     * (we want a customer row for each organizer email), false for the
     * read-only count + email collection so we don't write rows just to
     * compute a number.
     */
    protected function resolveRecipientCustomerIds(int $clientId, bool $materializeOrganizers = false): \Illuminate\Support\Collection
    {
        // Intersection at CUSTOMER_ID level silently drops emails that
        // exist on multiple customer rows (very common on Ambilet — same
        // person has one customer row from list subscription + a second
        // from order with a determined_city_id). collectRecipientEmails
        // intersects in EMAIL space and matches the UI count; the send
        // path used to intersect in ID space and returned ~2% of the
        // real audience (newsletter 37: UI=6658, send=176). This branch
        // computes intersection in email-space per set, keeping the
        // audience honest, then maps each email to its canonical
        // customer id (lowest id per email for this marketplace). Emails
        // without any existing customer row (organizer/artist/venue
        // sources — only reachable when $materializeOrganizers=true) go
        // through materializeFromSource so the recipient FK stays valid.
        [$organizerListIds, $regularListIds] = $this->splitListsByType((array) $this->target_lists);

        // ---- Base audience: lists + tags + organizer-typed lists — in EMAIL space.
        $baseEmails = collect();
        $hasBase = false;

        if (!empty($regularListIds) || !empty($this->target_tags)) {
            $hasBase = true;
            $q = MarketplaceCustomer::where('marketplace_client_id', $clientId);
            if (!empty($regularListIds)) {
                $q->whereHas('contactLists', function ($qq) use ($regularListIds) {
                    $qq->whereIn('marketplace_contact_lists.id', $regularListIds)
                        ->where('marketplace_contact_list_members.status', 'subscribed');
                });
            }
            if (!empty($this->target_tags)) {
                $q->whereHas('tags', function ($qq) {
                    $qq->whereIn('marketplace_contact_tags.id', $this->target_tags);
                });
            }
            $baseEmails = $baseEmails->concat($q->pluck('email'));
        }

        if (!empty($organizerListIds)) {
            $hasBase = true;
            $baseEmails = $baseEmails->concat($this->collectOrganizerEmails($clientId));
        }

        $baseEmails = $this->normalizeEmailSet($baseEmails);

        // ---- Event / derived filter — collected as EMAILS to match
        // collectRecipientEmails semantics. getEventBuyerEmails already
        // covers guest / legacy orders.
        $filterEmails = null;
        $eventIds = (array) ($this->target_event_ids ?? []);
        $hasDerivedFilter = !empty($this->target_organizer_ids)
            || !empty($this->target_city_ids)
            || !empty($this->target_category_ids)
            || !empty($this->target_artist_ids);

        if (empty($eventIds) && $hasDerivedFilter) {
            $eventIds = $this->resolveFilteredEventIds(
                (array) ($this->target_organizer_ids ?? []),
                (array) ($this->target_city_ids ?? []),
                (array) ($this->target_category_ids ?? []),
                (array) ($this->target_artist_ids ?? []),
            );
        }

        if (!empty($eventIds)) {
            $filterEmails = $this->normalizeEmailSet($this->getEventBuyerEmails($eventIds));
        } elseif ($hasDerivedFilter) {
            // Filter requested but resolves to zero — AND semantics yield empty.
            $filterEmails = collect();
        }

        // ---- Resident-city narrowing filter (EMAIL space).
        $residentEmails = null;
        if (!empty($this->target_resident_cities)) {
            $residentIds = $this->getResidentCustomerIds($clientId, (array) $this->target_resident_cities);
            $residentEmails = $this->normalizeEmailSet(
                MarketplaceCustomer::whereIn('id', $residentIds->all())->pluck('email')
            );
        }

        // ---- N-way intersection in EMAIL space.
        $activeSets = [];
        if ($hasBase) $activeSets[] = $baseEmails;
        if ($filterEmails !== null) $activeSets[] = $filterEmails;
        if ($residentEmails !== null) $activeSets[] = $residentEmails;

        if (empty($activeSets)) {
            return collect(); // nothing selected
        }

        $intersectedEmails = array_shift($activeSets);
        foreach ($activeSets as $set) {
            $intersectedEmails = $intersectedEmails->intersect($set);
        }
        $intersectedEmails = $intersectedEmails->values();

        if ($intersectedEmails->isEmpty()) {
            return collect();
        }

        // ---- Map each intersected email → canonical customer id (lowest
        // id for the marketplace, so we always pick a stable "primary"
        // account when the same email exists on multiple rows).
        $resolved = $this->resolveCanonicalCustomerIdsForEmails(
            $clientId,
            $intersectedEmails,
            $materializeOrganizers
        )->unique()->values();

        // Always strip customers who have actively unsubscribed (clicked
        // the unsubscribe link in a previous campaign), UNLESS the admin
        // explicitly picked a list whose rules target that very cohort
        // — in which case the intent is the inverse (re-permission /
        // exit-survey campaigns) and we keep them in. This is a defense
        // layer beyond the recipient-side opt-out token: even if a list
        // membership pivot drifted out of sync, an actively-unsubscribed
        // customer never gets a fresh email.
        $resolved = $this->applyActivelyUnsubscribedFilter($resolved, $clientId);

        // Per-campaign opt-in: when the admin toggled "exclude stale"
        // (no opens for N hours) or "exclude no-click" (no clicks for M
        // hours), strip those cohorts. Defaults to OFF so existing
        // campaigns behave unchanged.
        if ($this->exclude_stale_no_opens) {
            $resolved = $this->applyEngagementStaleFilter(
                $resolved,
                $clientId,
                'opened_at',
                (int) ($this->stale_no_opens_window_hours ?: 48)
            );
        }
        if ($this->exclude_stale_no_clicks) {
            $resolved = $this->applyEngagementStaleFilter(
                $resolved,
                $clientId,
                'clicked_at',
                (int) ($this->stale_no_clicks_window_hours ?: 96)
            );
        }

        // Apply the optional "skip recipients who already received another
        // newsletter from this marketplace in the last N hours" filter at
        // the very end so it never widens the audience and works the same
        // for base-only / filter-only / intersected paths. Called by both
        // the read-only count and the send-time build, so the displayed
        // number always matches what'll go out.
        return $this->applyRecentRecipientFilter($resolved, $clientId);
    }

    /**
     * Resolve customers whose home city matches one of $cityIds, using
     * both the auto-detected determined_city_id (FK, robust) and the
     * manual address.city text column (case + accent insensitive).
     * Postgres unaccent extension is assumed available — already used
     * elsewhere by the event search.
     *
     * Returns an unordered Collection of customer ids.
     *
     * @param array<int> $cityIds  marketplace_cities ids
     */
    public function getResidentCustomerIds(int $clientId, array $cityIds): \Illuminate\Support\Collection
    {
        $cityIds = array_values(array_unique(array_filter(array_map('intval', $cityIds))));
        if (empty($cityIds)) return collect();

        // Localize the picked city names for the text-column match.
        // Prefer ro (Ambilet primary), fall back to en, then first.
        $cityNames = MarketplaceCity::query()
            ->whereIn('id', $cityIds)
            ->where('marketplace_client_id', $clientId)
            ->get(['name'])
            ->map(function ($c) {
                $name = is_array($c->name)
                    ? ($c->name['ro'] ?? $c->name['en'] ?? reset($c->name))
                    : $c->name;
                return is_string($name) ? trim($name) : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $cityIdsList = implode(',', $cityIds);

        return MarketplaceCustomer::query()
            ->where('marketplace_client_id', $clientId)
            ->where(function ($q) use ($cityIdsList, $cityNames) {
                // OR-1: auto-detected determined_city_id via JSON path.
                $q->whereRaw(
                    "(settings->'detected_location'->>'determined_city_id')::int IN ({$cityIdsList})"
                );
                // OR-2: manual address text — unaccent + lowercase both
                // sides so "Bucuresti" / "BUCUREȘTI" / "București" all
                // match the canonical city name. Uses immutable_unaccent
                // (deployed by the 2026_06_15_050000 migration) so the
                // planner can hit the partial expression index
                // mkt_cust_lower_unaccent_city_idx instead of seq scan.
                if (!empty($cityNames)) {
                    $placeholders = implode(',', array_fill(0, count($cityNames), '?'));
                    $q->orWhereRaw(
                        "LOWER(immutable_unaccent(COALESCE(city, ''))) IN (SELECT LOWER(immutable_unaccent(x)) FROM unnest(ARRAY[{$placeholders}]::text[]) AS x)",
                        $cityNames
                    );
                }
            })
            ->pluck('id');
    }

    /**
     * Drop customers whose engagement on this marketplace's newsletter
     * stream has gone stale — they received at least one campaign sent
     * more than $windowHours ago AND never opened OR clicked anything
     * across the marketplace's sends. Reused for both the "no opens"
     * (48h default) and "no clicks" (96h default) filters by switching
     * the engagement column.
     *
     * Uses the recipient.opened_at / clicked_at columns which the
     * tracking controllers now mirror from link_events, so the join
     * stays a single table.
     */
    protected function applyEngagementStaleFilter(
        \Illuminate\Support\Collection $ids,
        int $clientId,
        string $engagementColumn,
        int $windowHours
    ): \Illuminate\Support\Collection {
        if ($ids->isEmpty()) return $ids;
        if (!in_array($engagementColumn, ['opened_at', 'clicked_at'], true)) return $ids;
        if ($windowHours <= 0) return $ids;

        $cutoff = now()->subHours($windowHours);

        // Customers with at least one stale send (sent_at older than the
        // cooldown). Pulled separately from the engagement check so we
        // can apply DISTINCT cheaply.
        $sentStaleIds = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients as r')
            ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
            ->where('n.marketplace_client_id', $clientId)
            ->whereNotNull('r.sent_at')
            ->where('r.sent_at', '<=', $cutoff)
            ->whereNotNull('r.marketplace_customer_id')
            ->distinct()
            ->pluck('r.marketplace_customer_id');

        if ($sentStaleIds->isEmpty()) return $ids;

        // Customers who DID engage (opened or clicked anything in this
        // marketplace's newsletter stream). Those stay even if some of
        // their other receipts are stale.
        $engagedIds = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients as r')
            ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
            ->where('n.marketplace_client_id', $clientId)
            ->whereNotNull('r.' . $engagementColumn)
            ->whereNotNull('r.marketplace_customer_id')
            ->distinct()
            ->pluck('r.marketplace_customer_id')
            ->flip();

        $staleSet = $sentStaleIds->reject(fn ($id) => isset($engagedIds[$id]))->flip();
        if ($staleSet->isEmpty()) return $ids;

        return $ids->reject(fn ($id) => isset($staleSet[$id]))->values();
    }

    /**
     * Drop customers who have actively unsubscribed (recipient row with
     * status=unsubscribed for any campaign on this marketplace). Skipped
     * when the targeting explicitly includes a list whose rules ask for
     * the actively-unsubscribed cohort — e.g. a re-permission campaign
     * pointing at "Dezabonați activ" should reach exactly that cohort,
     * not be silently drained to zero.
     */
    protected function applyActivelyUnsubscribedFilter(\Illuminate\Support\Collection $ids, int $clientId): \Illuminate\Support\Collection
    {
        if ($ids->isEmpty()) return $ids;

        // Bail when any picked list is built around the
        // has_actively_unsubscribed rule — the admin's intent IS that
        // cohort, so suppressing it would zero the audience.
        $listIds = (array) ($this->target_lists ?? []);
        if (!empty($listIds)) {
            $lists = MarketplaceContactList::whereIn('id', $listIds)
                ->where('marketplace_client_id', $clientId)
                ->get(['id', 'rules']);
            foreach ($lists as $list) {
                foreach ((array) $list->getRules() as $rule) {
                    if (($rule['type'] ?? null) === 'has_actively_unsubscribed') {
                        return $ids;
                    }
                }
            }
        }

        // Match by customer_id (modern path) AND by lowercased email
        // (legacy / unlinked recipients). Pull both sets, union them,
        // diff from $ids.
        $unsubByCustomerId = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients as r')
            ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
            ->where('n.marketplace_client_id', $clientId)
            ->where(fn ($w) => $w->whereNotNull('r.unsubscribed_at')->orWhere('r.status', 'unsubscribed'))
            ->whereNotNull('r.marketplace_customer_id')
            ->pluck('r.marketplace_customer_id');

        $unsubEmails = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients as r')
            ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
            ->where('n.marketplace_client_id', $clientId)
            ->where(fn ($w) => $w->whereNotNull('r.unsubscribed_at')->orWhere('r.status', 'unsubscribed'))
            ->whereNotNull('r.email')
            ->pluck('r.email')
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter()
            ->unique();

        $unsubByEmail = collect();
        if ($unsubEmails->isNotEmpty()) {
            foreach ($unsubEmails->chunk(10000) as $chunk) {
                $unsubByEmail = $unsubByEmail->concat(
                    MarketplaceCustomer::where('marketplace_client_id', $clientId)
                        ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(email))'), $chunk->all())
                        ->pluck('id')
                );
            }
        }

        $toExclude = $unsubByCustomerId->concat($unsubByEmail)->unique()->flip();
        if ($toExclude->isEmpty()) return $ids;

        return $ids->reject(fn ($id) => isset($toExclude[$id]))->values();
    }

    /**
     * Strip customer ids whose email already received a newsletter from this
     * marketplace within `recent_recipient_window_hours`. Compares on the
     * recipients.email column (already lowercased at send time) — that's
     * authoritative even if a customer record was later renamed/merged.
     */
    protected function applyRecentRecipientFilter(\Illuminate\Support\Collection $ids, int $clientId): \Illuminate\Support\Collection
    {
        if (!$this->exclude_recent_recipients || $ids->isEmpty()) {
            return $ids;
        }
        $recentEmails = $this->getRecentRecipientEmails($clientId);
        if ($recentEmails->isEmpty()) {
            return $ids;
        }
        // Pull just the email column for the candidate ids and drop matches.
        $candidates = MarketplaceCustomer::whereIn('id', $ids->all())
            ->pluck('email', 'id')
            ->map(fn ($e) => mb_strtolower((string) $e));
        $skip = $recentEmails->flip(); // O(1) lookup
        return $candidates->reject(fn ($email) => isset($skip[$email]))->keys()->values();
    }

    /**
     * Lowercased emails that received a `sent` newsletter from this
     * marketplace within the dedup window. Excludes the current draft so
     * editing this newsletter doesn't filter itself.
     */
    public function getRecentRecipientEmails(?int $clientId = null): \Illuminate\Support\Collection
    {
        $clientId = $clientId ?? ($this->marketplace_client_id ?? $this->marketplaceClient?->id);
        if (!$clientId) return collect();

        $hours = max(1, (int) ($this->recent_recipient_window_hours ?: 48));
        $cutoff = now()->subHours($hours);

        return MarketplaceNewsletterRecipient::query()
            ->where('marketplace_newsletter_recipients.status', 'sent')
            ->where('marketplace_newsletter_recipients.sent_at', '>=', $cutoff)
            ->when($this->exists && $this->id, fn ($q) => $q->where('newsletter_id', '!=', $this->id))
            ->join('marketplace_newsletters', 'marketplace_newsletter_recipients.newsletter_id', '=', 'marketplace_newsletters.id')
            ->where('marketplace_newsletters.marketplace_client_id', $clientId)
            ->pluck('marketplace_newsletter_recipients.email')
            ->map(fn ($e) => mb_strtolower((string) $e))
            ->unique()
            ->values();
    }

    /**
     * How many of the current targeting's email-space recipients overlap the
     * "recently mailed" set. Used by the Filament placeholder to show "X of Y
     * will be skipped" before the admin saves the toggle.
     */
    public function getRecentRecipientOverlapCount(): int
    {
        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;
        if (!$clientId) return 0;

        $recent = $this->getRecentRecipientEmails($clientId);
        if ($recent->isEmpty()) return 0;

        // Cheaper than re-running collectRecipientEmails when caller already
        // has them; for the placeholder we compute fresh.
        $audience = $this->collectRecipientEmails();
        if ($audience->isEmpty()) return 0;

        $audience = $audience->map(fn ($e) => mb_strtolower((string) $e));
        $skip = $recent->flip();
        return $audience->filter(fn ($e) => isset($skip[$e]))->count();
    }

    /**
     * Split target_lists into [organizer_list_ids, regular_list_ids] based
     * on whether each list's rules include the "is_organizer" type. Used by
     * both the recipient build and the count breakdown.
     *
     * @return array{0:array<int>,1:array<int>}
     */
    protected function splitListsByType(array $listIds): array
    {
        if (empty($listIds)) return [[], []];

        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;
        $lists = MarketplaceContactList::whereIn('id', $listIds)
            ->when($clientId, fn ($q) => $q->where('marketplace_client_id', $clientId))
            ->get(['id', 'rules']);

        // "External-source" rules: the customer table isn't authoritative;
        // we need to materialize from organizers / artists / venues
        // tables. These lists get full materialization at send time so
        // we don't lose emails that don't yet have a customer row.
        $externalRuleTypes = ['is_organizer', 'is_artist', 'is_venue_contact'];

        $organizer = [];
        $regular = [];
        foreach ($lists as $list) {
            $isExternal = collect($list->rules ?? [])
                ->contains(fn ($r) => is_array($r) && in_array($r['type'] ?? null, $externalRuleTypes, true));
            if ($isExternal) {
                $organizer[] = $list->id;
            } else {
                $regular[] = $list->id;
            }
        }
        return [$organizer, $regular];
    }

    /**
     * For every organizer / artist / venue in this marketplace with a
     * valid email, find or create a MarketplaceCustomer with the same
     * email and return the union of customer IDs. Inspects which rule
     * types appear across the picked external-source lists and runs
     * exactly the materializers needed (so a campaign that only targets
     * "Locații" doesn't fan out organizer rows it'll never email).
     */
    /**
     * Lowercase-trim-filter-unique an email collection so intersections
     * between sets from different sources (customers, orders, organizers)
     * compare apples to apples. Rejects strings that fail
     * FILTER_VALIDATE_EMAIL so bad rows can't sneak into the send list.
     */
    protected function normalizeEmailSet(\Illuminate\Support\Collection $emails): \Illuminate\Support\Collection
    {
        return $emails
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();
    }

    /**
     * Map each intersected email to a canonical customer id for this
     * marketplace. Rules:
     *   1. If the email exists on ≥1 marketplace_customers row → pick the
     *      lowest id (stable "primary" account when the same email lives
     *      on multiple rows — the same person subscribed once, ordered
     *      once, etc.).
     *   2. If the email exists on ZERO customer rows AND $materialize
     *      is true → firstOrCreate a customer row (organizer/artist/
     *      venue emails only reach here on send-time; the read-only
     *      count path passes false and simply drops them).
     *
     * Batched by 500 emails per query so a 20k-email intersection never
     * exceeds Postgres' 65535 bound-parameter cap on a single statement.
     */
    protected function resolveCanonicalCustomerIdsForEmails(
        int $clientId,
        \Illuminate\Support\Collection $emails,
        bool $materialize
    ): \Illuminate\Support\Collection {
        if ($emails->isEmpty()) return collect();

        $emailToId = [];
        foreach ($emails->chunk(500) as $batch) {
            $rows = MarketplaceCustomer::where('marketplace_client_id', $clientId)
                ->whereIn(\DB::raw('LOWER(TRIM(email))'), $batch->all())
                ->orderBy('id')
                ->get(['id', 'email']);
            foreach ($rows as $r) {
                $key = strtolower(trim((string) $r->email));
                if (!isset($emailToId[$key])) {
                    $emailToId[$key] = $r->id;
                }
            }
        }

        $ids = collect();
        $orphans = collect();
        foreach ($emails as $email) {
            if (isset($emailToId[$email])) {
                $ids->push($emailToId[$email]);
            } else {
                $orphans->push(['email' => $email, 'name' => explode('@', $email)[0] ?: 'Client']);
            }
        }

        if ($materialize && $orphans->isNotEmpty()) {
            $ids = $ids->concat($this->materializeFromSource($clientId, $orphans));
        }

        return $ids;
    }

    protected function materializeOrganizerCustomers(int $clientId): \Illuminate\Support\Collection
    {
        [$organizerListIds] = $this->splitListsByType((array) $this->target_lists);
        if (empty($organizerListIds)) return collect();

        $rules = MarketplaceContactList::whereIn('id', $organizerListIds)
            ->where('marketplace_client_id', $clientId)
            ->get(['id', 'rules'])
            ->flatMap(fn ($l) => collect($l->rules ?? [])->pluck('type'))
            ->unique();

        $ids = collect();

        if ($rules->contains('is_organizer')) {
            $ids = $ids->concat($this->materializeFromSource(
                $clientId,
                MarketplaceOrganizer::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->get(['email', 'name', 'company_name'])
                    ->map(fn ($o) => ['email' => $o->email, 'name' => $o->name ?: ($o->company_name ?: 'Organizator')])
            ));
        }

        if ($rules->contains('is_artist')) {
            $ids = $ids->concat($this->materializeFromSource(
                $clientId,
                MarketplaceArtistAccount::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->get(['email', 'name'])
                    ->map(fn ($a) => ['email' => $a->email, 'name' => $a->name ?: 'Artist'])
            ));
        }

        if ($rules->contains('is_venue_contact')) {
            $venues = Venue::where('marketplace_client_id', $clientId)
                ->where(function ($w) { $w->whereNotNull('email')->orWhereNotNull('email2'); })
                ->get(['name', 'email', 'email2']);
            $rows = collect();
            foreach ($venues as $v) {
                $venueName = is_array($v->name) ? ($v->name['ro'] ?? $v->name['en'] ?? reset($v->name) ?? 'Locatie') : ($v->name ?? 'Locatie');
                if (!empty($v->email))  $rows->push(['email' => $v->email,  'name' => $venueName]);
                if (!empty($v->email2)) $rows->push(['email' => $v->email2, 'name' => $venueName]);
            }
            $ids = $ids->concat($this->materializeFromSource($clientId, $rows));
        }

        return $ids->unique()->values();
    }

    /**
     * Find-or-create customer rows for a collection of [email, name]
     * pairs, with accepts_marketing=false so they never accidentally
     * land in a future opt-in blast.
     */
    protected function materializeFromSource(int $clientId, \Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $ids = collect();
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

            $customer = MarketplaceCustomer::firstOrCreate(
                [
                    'marketplace_client_id' => $clientId,
                    'email' => $email,
                ],
                [
                    'first_name' => $row['name'] ?? '',
                    'last_name' => '',
                    'accepts_marketing' => false,
                    'status' => 'active',
                ]
            );
            $ids->push($customer->id);
        }
        return $ids;
    }

    /**
     * Event IDs matching ALL of the picked narrowing filters. Each
     * non-empty argument intersects the result set; an empty argument
     * is ignored. Used by the recipient resolver to translate
     * city/organizer/category/artist picks into the actual event set
     * whose buyers should receive the newsletter.
     *
     * Filters applied (all AND'd together when non-empty):
     *   $organizerIds  -> events.marketplace_organizer_id IN (...)
     *   $cityIds       -> events.marketplace_city_id IN (...)
     *   $categoryIds   -> events.marketplace_event_category_id IN (...)
     *   $artistIds     -> exists row in event_artist with artist_id IN (...)
     *
     * Backwards-compatible: callers that pass only the first two
     * arguments behave exactly like before.
     */
    public function getOrganizerEventIds(array $organizerIds, array $cityIds = [], array $categoryIds = [], array $artistIds = []): array
    {
        return $this->resolveFilteredEventIds($organizerIds, $cityIds, $categoryIds, $artistIds);
    }

    /**
     * Generalized event-filter resolver. Returns [] when nothing was
     * picked (so the caller can decide between "no filter" and "filter
     * set is empty"). Live cancellation status is not enforced here —
     * past blasts and refund follow-ups stay possible.
     */
    public function resolveFilteredEventIds(array $organizerIds, array $cityIds, array $categoryIds, array $artistIds): array
    {
        if (empty($organizerIds) && empty($cityIds) && empty($categoryIds) && empty($artistIds)) {
            return [];
        }
        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;
        if (!$clientId) return [];

        $q = \App\Models\Event::query()->where('marketplace_client_id', $clientId);

        if (!empty($organizerIds)) {
            $q->whereIn('marketplace_organizer_id', $organizerIds);
        }
        if (!empty($cityIds)) {
            $q->whereIn('marketplace_city_id', $cityIds);
        }
        if (!empty($categoryIds)) {
            $q->whereIn('marketplace_event_category_id', $categoryIds);
        }
        if (!empty($artistIds)) {
            $q->whereHas('artists', function ($w) use ($artistIds) {
                $w->whereIn('artists.id', $artistIds);
            });
        }

        return $q->pluck('id')->all();
    }

    /**
     * Customer IDs who own at least one valid ticket for any of $eventIds.
     *
     * The schema has THREE flavours of buyer for a marketplace event:
     *   1. Linked: orders.marketplace_customer_id is set (modern checkout
     *      flow always populates this).
     *   2. Guest order: only orders.customer_email is set. Guest checkouts
     *      never created a marketplace_customer row.
     *   3. External / legacy import: rows live in external_tickets with
     *      attendee_email per ticket. Old WP / iabilet imports for
     *      QFeel-style theater shows have NO matching orders row at all —
     *      each imported ticket is the only record of that buyer.
     *
     * Returning only flavour #1 makes legacy campaigns wildly undercount
     * — a 15-event QFeel blast (~200 tickets each) was reporting 1 unique
     * recipient because the only "modern" order was a POS catch-all sale.
     *
     * The fix unions all three sources, then:
     *   - matches orphan emails against existing customer rows (buyers who
     *     later registered an account use the same email)
     *   - optionally firstOrCreate a customer row for any still-unresolved
     *     email when `$materializeOrphans=true` (set by send-time callers
     *     so the recipient pivot stays FK-valid).
     *
     * Materialized buyers get `accepts_marketing=false` to keep them out
     * of future general blasts — they bought a ticket, never opted in.
     */
    public function getEventBuyerCustomerIds(array $eventIds, bool $materializeOrphans = false): \Illuminate\Support\Collection
    {
        if (empty($eventIds)) return collect();

        $clientId = $this->marketplace_client_id;

        $linkedIds = \DB::table('tickets')
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereNotNull('orders.marketplace_customer_id')
            ->where('orders.marketplace_client_id', $clientId)
            ->pluck('orders.marketplace_customer_id')
            ->unique();

        // All unique emails from orders + external_tickets — both legacy
        // sources that don't have customer FKs.
        $allEmails = $this->getEventBuyerEmails($eventIds);

        if ($allEmails->isEmpty()) {
            return $linkedIds->values();
        }

        $existingByEmail = MarketplaceCustomer::where('marketplace_client_id', $clientId)
            ->whereIn('email', $allEmails->all())
            ->pluck('id', 'email');

        $resolved = $linkedIds->concat($existingByEmail->values());
        $stillUnresolved = $allEmails->diff(
            $existingByEmail->keys()->map(fn ($e) => strtolower($e))
        )->values();

        if ($materializeOrphans && $stillUnresolved->isNotEmpty()) {
            $nameByEmail = $this->buildBuyerNameLookup($eventIds);

            foreach ($stillUnresolved as $email) {
                $names = $nameByEmail[$email] ?? ['first' => '', 'last' => ''];
                $customer = MarketplaceCustomer::firstOrCreate(
                    [
                        'marketplace_client_id' => $clientId,
                        'email' => $email,
                    ],
                    [
                        'first_name' => $names['first'],
                        'last_name' => $names['last'],
                        'accepts_marketing' => false,
                        'status' => 'active',
                    ]
                );
                $resolved = $resolved->push($customer->id);
            }
        }

        return $resolved->unique()->values();
    }

    /**
     * Unique lowercased buyer emails for any of $eventIds — UNION across
     * ALL three ticket sources:
     *   - tickets.attendee_email per-row (POS / QFeel-style flows where
     *     orders.customer_email is a catch-all like pos@ambilet.ro and
     *     the actual buyer's address lives on the ticket itself)
     *   - orders.customer_email (modern + guest checkout, single buyer
     *     per order)
     *   - external_tickets.attendee_email (legacy WP / iabilet imports
     *     with no orders rows at all)
     *
     * Used by the read-only count path so guest + import + POS buyers
     * without a marketplace_customers row still show up in the total.
     */
    public function getEventBuyerEmails(array $eventIds): \Illuminate\Support\Collection
    {
        if (empty($eventIds)) return collect();

        $clientId = $this->marketplace_client_id;

        $ticketEmails = \DB::table('tickets')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereNotNull('tickets.attendee_email')
            ->where('tickets.attendee_email', '!=', '')
            ->pluck('tickets.attendee_email');

        $orderEmails = \DB::table('tickets')
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->where('orders.marketplace_client_id', $clientId)
            ->whereNotNull('orders.customer_email')
            ->where('orders.customer_email', '!=', '')
            ->pluck('orders.customer_email');

        $externalEmails = collect();
        if (\Schema::hasTable('external_tickets')) {
            $externalEmails = \DB::table('external_tickets')
                ->whereIn('event_id', $eventIds)
                ->where('marketplace_client_id', $clientId)
                ->whereIn('status', ['valid', 'used'])
                ->whereNotNull('attendee_email')
                ->where('attendee_email', '!=', '')
                ->pluck('attendee_email');
        }

        return $ticketEmails
            ->concat($orderEmails)
            ->concat($externalEmails)
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();
    }

    /**
     * email → ['first' => …, 'last' => …] lookup pulled from BOTH sources
     * so firstOrCreate'd customer rows carry a sensible label rather than
     * an empty name. Modern orders only have a single `customer_name`
     * field, so it lands as `first` with `last` empty.
     */
    protected function buildBuyerNameLookup(array $eventIds): array
    {
        $clientId = $this->marketplace_client_id;
        $names = [];

        // tickets.attendee_name — most specific (per-ticket override).
        \DB::table('tickets')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereNotNull('tickets.attendee_email')
            ->where('tickets.attendee_email', '!=', '')
            ->select('tickets.attendee_email as email', 'tickets.attendee_name as name')
            ->distinct()
            ->get()
            ->each(function ($r) use (&$names) {
                $em = strtolower(trim((string) $r->email));
                if ($em !== '' && !isset($names[$em]) && !empty($r->name)) {
                    $names[$em] = ['first' => (string) $r->name, 'last' => ''];
                }
            });

        // orders.customer_name — broader fallback for guest checkouts.
        \DB::table('tickets')
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->whereIn('ticket_types.event_id', $eventIds)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereNull('orders.marketplace_customer_id')
            ->where('orders.marketplace_client_id', $clientId)
            ->whereNotNull('orders.customer_email')
            ->where('orders.customer_email', '!=', '')
            ->select('orders.customer_email as email', 'orders.customer_name as name')
            ->distinct()
            ->get()
            ->each(function ($r) use (&$names) {
                $em = strtolower(trim((string) $r->email));
                if ($em !== '' && !isset($names[$em]) && !empty($r->name)) {
                    $names[$em] = ['first' => (string) $r->name, 'last' => ''];
                }
            });

        if (\Schema::hasTable('external_tickets')) {
            \DB::table('external_tickets')
                ->whereIn('event_id', $eventIds)
                ->where('marketplace_client_id', $clientId)
                ->whereIn('status', ['valid', 'used'])
                ->whereNotNull('attendee_email')
                ->where('attendee_email', '!=', '')
                ->select('attendee_email as email', 'attendee_first_name as first_name', 'attendee_last_name as last_name')
                ->distinct()
                ->get()
                ->each(function ($r) use (&$names) {
                    $em = strtolower(trim((string) $r->email));
                    if ($em !== '' && !isset($names[$em]) && (!empty($r->first_name) || !empty($r->last_name))) {
                        $names[$em] = [
                            'first' => (string) ($r->first_name ?? ''),
                            'last' => (string) ($r->last_name ?? ''),
                        ];
                    }
                });
        }

        return $names;
    }

    /**
     * Unique recipient email count for the current targeting. Read-only —
     * does NOT firstOrCreate organizer customer rows (that only happens at
     * actual send time).
     */
    public function getRecipientCount(): int
    {
        return $this->collectRecipientEmails()->count();
    }

    /**
     * Per-source recipient counts so the UI can explain where the total
     * comes from. Counts are reported PER SOURCE before the
     * intersection — that way the admin sees the raw cohort size of
     * each picker and the `total` field reflects the actual deduped
     * resolved audience (base ∩ filter when both are set).
     *
     * @return array{lists:int, tags:int, organizers:int, events:int, total:int}
     */
    public function getRecipientBreakdown(): array
    {
        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;
        if (!$clientId) {
            return ['lists' => 0, 'tags' => 0, 'organizers' => 0, 'events' => 0, 'residents' => 0, 'total' => 0];
        }

        [$organizerListIds, $regularListIds] = $this->splitListsByType((array) $this->target_lists);

        $listsCount = 0;
        if (!empty($regularListIds)) {
            $listsCount = MarketplaceCustomer::where('marketplace_client_id', $clientId)
                ->whereHas('contactLists', function ($qq) use ($regularListIds) {
                    $qq->whereIn('marketplace_contact_lists.id', $regularListIds)
                        ->where('marketplace_contact_list_members.status', 'subscribed');
                })
                ->count('id');
        }

        $tagsCount = 0;
        if (!empty($this->target_tags)) {
            $tagsCount = MarketplaceCustomer::where('marketplace_client_id', $clientId)
                ->whereHas('tags', function ($qq) {
                    $qq->whereIn('marketplace_contact_tags.id', $this->target_tags);
                })
                ->count('id');
        }

        $organizersCount = 0;
        if (!empty($organizerListIds)) {
            $organizersCount = $this->collectOrganizerEmails($clientId)->count();
        }

        $eventsCount = 0;
        // Count in email-space — getEventBuyerCustomerIds() undercounts
        // because guest + legacy orders have NULL marketplace_customer_id.
        // getEventBuyerEmails() walks orders.customer_email directly and
        // matches what'll actually go out at send time (where orphan
        // customer rows get materialized).
        if (!empty($this->target_event_ids)) {
            $eventsCount = $this->getEventBuyerEmails($this->target_event_ids)->count();
        }
        $hasDerivedFilter = empty($this->target_event_ids) && (
            !empty($this->target_organizer_ids)
            || !empty($this->target_city_ids)
            || !empty($this->target_category_ids)
            || !empty($this->target_artist_ids)
        );
        if ($hasDerivedFilter) {
            $derivedEventIds = $this->resolveFilteredEventIds(
                (array) ($this->target_organizer_ids ?? []),
                (array) ($this->target_city_ids ?? []),
                (array) ($this->target_category_ids ?? []),
                (array) ($this->target_artist_ids ?? []),
            );
            if (!empty($derivedEventIds)) {
                $eventsCount += $this->getEventBuyerEmails($derivedEventIds)->count();
            }
        }

        $residentsCount = 0;
        if (!empty($this->target_resident_cities)) {
            $residentsCount = $this->getResidentCustomerIds(
                $clientId,
                (array) $this->target_resident_cities
            )->count();
        }

        return [
            'lists' => $listsCount,
            'tags' => $tagsCount,
            'organizers' => $organizersCount,
            'events' => $eventsCount,
            'residents' => $residentsCount,
            'total' => $this->getRecipientCount(),
        ];
    }

    /**
     * Classify the resolved audience by deliverability so the UI can show how
     * many of the matched addresses won't actually be mailed:
     *   - hard: email_suppressed (hard bounce / complaint / block / unsub)
     *   - soft: soft-bounced (temporary) and not hard-suppressed
     *   - sendable: total - hard - soft
     *
     * Emails with no customer row (guest/orphan buyers) count as sendable.
     *
     * @return array{total:int, hard:int, soft:int, sendable:int}
     */
    public function getBounceBreakdown(): array
    {
        $emails = $this->collectRecipientEmails();
        $total = $emails->count();
        if ($total === 0) {
            return ['total' => 0, 'hard' => 0, 'soft' => 0, 'sendable' => 0];
        }

        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;

        $hard = 0;
        $soft = 0;
        foreach ($emails->chunk(5000) as $chunk) {
            $row = MarketplaceCustomer::where('marketplace_client_id', $clientId)
                ->whereIn(\Illuminate\Support\Facades\DB::raw('lower(email)'), $chunk->all())
                ->selectRaw('SUM(CASE WHEN email_suppressed = true THEN 1 ELSE 0 END) as hard')
                ->selectRaw('SUM(CASE WHEN (email_suppressed = false OR email_suppressed IS NULL) AND email_soft_bounced_at IS NOT NULL THEN 1 ELSE 0 END) as soft')
                ->first();
            $hard += (int) ($row->hard ?? 0);
            $soft += (int) ($row->soft ?? 0);
        }

        return [
            'total' => $total,
            'hard' => $hard,
            'soft' => $soft,
            'sendable' => max(0, $total - $hard - $soft),
        ];
    }

    /**
     * Read-only emails for the resolved audience (lowercased, deduped).
     * Uses the same intersect-when-both semantics as buildRecipientList
     * via resolveRecipientCustomerIds(materializeOrganizers: false), so
     * the count surfaced to the admin stays in sync with what actually
     * gets sent.
     */
    protected function collectRecipientEmails(): \Illuminate\Support\Collection
    {
        $clientId = $this->marketplace_client_id ?? $this->marketplaceClient?->id;
        if (!$clientId) return collect();

        [$organizerListIds, $regularListIds] = $this->splitListsByType((array) $this->target_lists);

        // ---- Base audience emails (lists + tags + organizer-typed lists).
        $baseEmails = collect();
        $hasBase = false;

        if (!empty($regularListIds) || !empty($this->target_tags)) {
            $hasBase = true;
            $q = MarketplaceCustomer::where('marketplace_client_id', $clientId);
            if (!empty($regularListIds)) {
                $q->whereHas('contactLists', function ($qq) use ($regularListIds) {
                    $qq->whereIn('marketplace_contact_lists.id', $regularListIds)
                        ->where('marketplace_contact_list_members.status', 'subscribed');
                });
            }
            if (!empty($this->target_tags)) {
                $q->whereHas('tags', function ($qq) {
                    $qq->whereIn('marketplace_contact_tags.id', $this->target_tags);
                });
            }
            $baseEmails = $baseEmails->concat($q->pluck('email'));
        }

        if (!empty($organizerListIds)) {
            $hasBase = true;
            $baseEmails = $baseEmails->concat($this->collectOrganizerEmails($clientId));
        }

        $baseEmails = $baseEmails
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique();

        // ---- Filter audience emails (events / city / org / cat / artist).
        // Uses getEventBuyerEmails() so guest + legacy orders count too —
        // see the comment on that method for context.
        $eventIds = (array) ($this->target_event_ids ?? []);
        $hasDerivedFilter = !empty($this->target_organizer_ids)
            || !empty($this->target_city_ids)
            || !empty($this->target_category_ids)
            || !empty($this->target_artist_ids);

        if (empty($eventIds) && $hasDerivedFilter) {
            $eventIds = $this->resolveFilteredEventIds(
                (array) ($this->target_organizer_ids ?? []),
                (array) ($this->target_city_ids ?? []),
                (array) ($this->target_category_ids ?? []),
                (array) ($this->target_artist_ids ?? []),
            );
        }

        $filterEmails = null;
        if (!empty($eventIds)) {
            $filterEmails = $this->getEventBuyerEmails($eventIds);
        } elseif ($hasDerivedFilter) {
            // Filter requested but resolved to zero events — AND semantics
            // yield zero recipients.
            $filterEmails = collect();
        }

        // ---- Resident-city filter emails. Pluck after the id lookup so
        // the comparison set stays in email-space, same as the others.
        $residentEmails = null;
        if (!empty($this->target_resident_cities)) {
            $residentIds = $this->getResidentCustomerIds(
                $clientId,
                (array) $this->target_resident_cities
            );
            $residentEmails = MarketplaceCustomer::whereIn('id', $residentIds->all())
                ->pluck('email')
                ->map(fn ($e) => strtolower(trim((string) $e)))
                ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
                ->unique();
        }

        // ---- Combine using N-way intersection — same semantics as
        // resolveRecipientCustomerIds. Each set the admin populated is a
        // narrowing constraint; absent sets don't constrain.
        $activeSets = [];
        if ($hasBase) $activeSets[] = $baseEmails;
        if ($filterEmails !== null) $activeSets[] = $filterEmails;
        if ($residentEmails !== null) $activeSets[] = $residentEmails;

        if (empty($activeSets)) return collect();

        $combined = array_shift($activeSets);
        foreach ($activeSets as $set) {
            $combined = $combined->intersect($set);
        }
        $combined = $combined->values();

        // Recent-recipient dedup (parity with resolveRecipientCustomerIds)
        // so the surfaced count matches what'll actually be mailed.
        if ($this->exclude_recent_recipients) {
            $recent = $this->getRecentRecipientEmails($clientId);
            if ($recent->isNotEmpty()) {
                $skip = $recent->flip();
                $combined = $combined->reject(fn ($email) => isset($skip[$email]))->values();
            }
        }

        // Engagement stale filters — parity with resolveRecipientCustomerIds.
        // Without these, the UI count included cohorts the send path was
        // about to strip (opens/clicks stale), so the admin saw 6,658 but
        // only 175 went out. Applied in email-space here: pull the stale-
        // customer emails once and reject in one pass.
        if ($this->exclude_stale_no_opens) {
            $combined = $this->rejectStaleEngagementEmails(
                $combined,
                $clientId,
                'opened_at',
                (int) ($this->stale_no_opens_window_hours ?: 48)
            );
        }
        if ($this->exclude_stale_no_clicks) {
            $combined = $this->rejectStaleEngagementEmails(
                $combined,
                $clientId,
                'clicked_at',
                (int) ($this->stale_no_clicks_window_hours ?: 96)
            );
        }

        return $combined;
    }

    /**
     * Email-space version of applyEngagementStaleFilter: given a set of
     * emails, strip the ones belonging to customers who haven't engaged
     * (opened / clicked) in the given window. Keeps the UI count aligned
     * with what the send path actually mails.
     */
    protected function rejectStaleEngagementEmails(
        \Illuminate\Support\Collection $emails,
        int $clientId,
        string $column,
        int $windowHours
    ): \Illuminate\Support\Collection {
        if ($emails->isEmpty()) return $emails;

        // Fetch every customer id whose email is a candidate + the same
        // engagement snapshot the send-side filter uses. We compare in
        // email-space so duplicate customer rows for the same email don't
        // partially strip — if ANY row for that email has recent
        // engagement, the email survives.
        $cutoff = now()->subHours(max(1, $windowHours));

        $engagedEmails = collect();
        foreach ($emails->chunk(500) as $batch) {
            $rows = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients as r')
                ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
                ->where('n.marketplace_client_id', $clientId)
                ->whereNotNull('r.' . $column)
                ->where('r.' . $column, '>=', $cutoff)
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(r.email))'), $batch->all())
                ->pluck('r.email')
                ->map(fn ($e) => strtolower(trim((string) $e)));
            $engagedEmails = $engagedEmails->concat($rows);
        }
        $engagedEmails = $engagedEmails->unique()->flip();

        if ($engagedEmails->isEmpty()) {
            // Nobody engaged in the window → everyone is stale → return empty
            return collect();
        }

        return $emails->reject(fn ($e) => !isset($engagedEmails[$e]))->values();
    }

    /**
     * Lowercased, deduped, validated emails contributed by external-source
     * lists (organizers / artists / venue contacts). Inspects which rule
     * types appear on the picked target_lists and pulls from the right
     * tables. Drives the read-only count + breakdown (no firstOrCreate
     * here — that's reserved for materialize at send time).
     */
    protected function collectOrganizerEmails(int $clientId): \Illuminate\Support\Collection
    {
        [$organizerListIds] = $this->splitListsByType((array) $this->target_lists);
        if (empty($organizerListIds)) return collect();

        $rules = MarketplaceContactList::whereIn('id', $organizerListIds)
            ->where('marketplace_client_id', $clientId)
            ->get(['id', 'rules'])
            ->flatMap(fn ($l) => collect($l->rules ?? [])->pluck('type'))
            ->unique();

        $emails = collect();

        if ($rules->contains('is_organizer')) {
            $emails = $emails->concat(
                MarketplaceOrganizer::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->pluck('email')
            );
        }

        if ($rules->contains('is_artist')) {
            $emails = $emails->concat(
                MarketplaceArtistAccount::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->pluck('email')
            );
        }

        if ($rules->contains('is_venue_contact')) {
            $emails = $emails->concat(
                Venue::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->pluck('email')
            );
            $emails = $emails->concat(
                Venue::where('marketplace_client_id', $clientId)
                    ->whereNotNull('email2')->where('email2', '!=', '')
                    ->pluck('email2')
            );
        }

        return $emails
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();
    }

    /**
     * Create recipients from list.
     *
     * Bulk-upsert in chunks instead of one updateOrCreate per customer —
     * a 22k-recipient send was running ~45k queries (SELECT + INSERT per
     * row) and holding the Filament action open for ~30s. The unique
     * index on (newsletter_id, marketplace_customer_id) lets us emit a
     * single ON CONFLICT DO UPDATE per chunk; 22k → 5 queries,
     * single-digit seconds.
     */
    public function createRecipients(): int
    {
        $customers = $this->buildRecipientList();

        if ($customers->isEmpty()) {
            $this->update(['total_recipients' => 0]);
            return 0;
        }

        $now = now();
        $newsletterId = $this->id;

        foreach ($customers->chunk(5000) as $chunk) {
            $payload = $chunk->map(fn ($c) => [
                'newsletter_id' => $newsletterId,
                'marketplace_customer_id' => $c->id,
                'email' => $c->email,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all();

            \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')->upsert(
                $payload,
                ['newsletter_id', 'marketplace_customer_id'],
                ['email', 'status', 'updated_at']
            );
        }

        $count = $this->recipients()->count();
        $this->update(['total_recipients' => $count]);

        return $count;
    }

    /**
     * Schedule newsletter
     */
    public function schedule(\DateTime $dateTime): void
    {
        $this->update([
            'status' => 'scheduled',
            'scheduled_at' => $dateTime,
        ]);
    }

    /**
     * Start sending
     */
    public function startSending(): void
    {
        $this->update([
            'status' => 'sending',
            'started_at' => now(),
        ]);
    }

    /**
     * Complete sending
     */
    public function completeSending(): void
    {
        $this->update([
            'status' => 'sent',
            'completed_at' => now(),
        ]);
    }

    /**
     * Alias for completeSending
     */
    public function markCompleted(): void
    {
        $this->completeSending();
    }

    /**
     * Cancel newsletter
     */
    public function cancel(): void
    {
        $this->update(['status' => 'cancelled']);
    }

    /**
     * Increment sent count
     */
    public function incrementSent(): void
    {
        $this->increment('sent_count');
    }

    /**
     * Increment failed count
     */
    public function incrementFailed(): void
    {
        $this->increment('failed_count');
    }

    /**
     * Increment opened count
     */
    public function incrementOpened(): void
    {
        $this->increment('opened_count');
    }

    /**
     * Increment clicked count
     */
    public function incrementClicked(): void
    {
        $this->increment('clicked_count');
    }

    /**
     * Get open rate (raw hits / sent, capped at 100%).
     *
     * NOTE: this uses the raw aggregate `opened_count` which is incremented
     * on EVERY pixel hit (Gmail/Yahoo image proxies, scroll-back refetch,
     * multi-device opens), so it is structurally inflated against the
     * number of real openers. Capped at 100% so list-view tables don't
     * surface absurd "158%" numbers; for the detailed unique-actor metric
     * see {@see getUniqueOpensCountAttribute()} (used by EditNewsletter).
     */
    public function getOpenRateAttribute(): float
    {
        if ($this->sent_count === 0) {
            return 0;
        }

        return min(100.0, round(($this->opened_count / $this->sent_count) * 100, 2));
    }

    /**
     * Get click rate (clicks / sent, industry-standard).
     *
     * Previously this computed clicks / opens — that's CTOR, not click
     * rate, and it tracked the inflated `opened_count` denominator. Now
     * matches what email marketing platforms label as "click rate" and
     * what EditNewsletter shows as the rate badge.
     */
    public function getClickRateAttribute(): float
    {
        if ($this->sent_count === 0) {
            return 0;
        }

        return min(100.0, round(($this->clicked_count / $this->sent_count) * 100, 2));
    }

    /**
     * Distinct-recipient opens. Rows with recipient_id NULL (preview hits,
     * legacy tokens) are skipped so the count stays a true lower bound
     * instead of being inflated by an unbounded anonymous bucket.
     */
    public function getUniqueOpensCountAttribute(): int
    {
        return (int) MarketplaceNewsletterLinkEvent::where('newsletter_id', $this->id)
            ->where('event_type', MarketplaceNewsletterLinkEvent::TYPE_OPEN)
            ->whereNotNull('recipient_id')
            ->distinct('recipient_id')
            ->count('recipient_id');
    }

    public function getUniqueClicksCountAttribute(): int
    {
        return (int) MarketplaceNewsletterLinkEvent::where('newsletter_id', $this->id)
            ->where('event_type', MarketplaceNewsletterLinkEvent::TYPE_CLICK)
            ->whereNotNull('recipient_id')
            ->distinct('recipient_id')
            ->count('recipient_id');
    }

    /**
     * Opens and clicks counted once per recipient, as shown to admins and organizers.
     * Open rate is out of the emails sent, click rate out of the people who opened.
     * Campaigns without per-recipient tracking keep their raw counters.
     *
     * @return array{opened: int, clicked: int, open_rate: float, click_rate: float}
     */
    public function audienceStats(): array
    {
        $opened = (int) $this->unique_opens_count;
        $clicked = (int) $this->unique_clicks_count;
        if ($opened === 0 && $clicked === 0) {
            $opened = (int) $this->opened_count;
            $clicked = (int) $this->clicked_count;
        }

        $sent = (int) $this->sent_count;
        $rate = fn (int $part, int $whole): float => $whole > 0 ? min(100.0, round($part / $whole * 100, 1)) : 0.0;

        return [
            'opened' => $opened,
            'clicked' => $clicked,
            'open_rate' => $rate($opened, $sent),
            'click_rate' => $rate($clicked, $opened),
        ];
    }

    /**
     * Scope: By status
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope: Ready to send
     */
    public function scopeReadyToSend($query)
    {
        return $query->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now());
    }
}
