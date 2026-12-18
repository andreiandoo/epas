<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class MarketplaceOrganizer extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** Primariile unde implicit nu putem depune in numele organizatorului. */
    public const DEFAULT_FILING_EXCEPTION_REGISTRY_IDS = [1, 7, 6];

    protected $fillable = [
        'marketplace_client_id',
        'email',
        'password',
        'name',
        'slug',
        'contact_name',
        'phone',

        // Organizer Type Fields
        'person_type',
        'work_mode',
        'organizer_type',
        // Contract e-signature (SES) + audit trail
        'signature_image',
        'contract_signed_at',
        'contract_signed_ip',
        'contract_signed_user_agent',
        // Manually-uploaded contract (admin, for organizers without a generated one)
        'contract_document',
        'leisure_template_variant',

        // Company details
        'company_name',
        'company_tax_id',
        'company_registration',
        'vat_payer',
        'company_address',
        'company_city',
        'company_county',
        'company_zip',
        'past_contract',
        'representative_first_name',
        'representative_last_name',

        // Individual details (persoana fizica) — used for document generation
        // when person_type === 'pf' in place of the company_* fields.
        'individual_full_name',
        'individual_cnp',
        'individual_id_series_number',
        'individual_address',
        'individual_city',
        'individual_county',
        'individual_country',

        // Guarantor / Personal Details
        'guarantor_first_name',
        'guarantor_last_name',
        'guarantor_cnp',
        'guarantor_address',
        'guarantor_city',
        'guarantor_id_type',
        'guarantor_id_series',
        'guarantor_id_number',
        'guarantor_id_issued_by',
        'guarantor_id_issued_date',

        'city',
        'state',
        'logo',
        'id_card_document',
        'cui_document',
        'description',
        'ticket_terms',
        'website',
        'social_links',
        'status',
        'verified_at',
        'has_proxy_authorization',
        'proxy_authorization_file',
        'proxy_admin_id',
        'marketplace_manages_documents',
        'document_filing_exceptions',
        'email_verified_at',
        'email_verification_token',
        'email_verification_expires_at',
        'commission_rate',
        'fixed_commission_default',
        'currency',   // the currency the operator sells in; null = the marketplace's (App\Services\Activities\ActivityCurrency)
        'default_commission_mode',
        'commission_use_floor',
        'test_pos_enabled',
        'allow_live_edits',
        // Override for marketplace.payment_fees.pass_to_customer flag.
        // NULL = inherit. Values: 'pass_to_customer' | 'absorbed_by_commission'.
        'payment_fee_mode',
        'settings',
        'gamification_enabled',
        'invitations_enabled',
        'service_settings',
        'tax_settings',
        'api_key',
        'payout_details',
        'bank_name',
        'iban',
        // A doua societate emitenta (cazul Lacul Sf. Ana)
        'has_secondary_issuer',
        'secondary_company_name',
        'secondary_company_tax_id',
        'secondary_company_registration',
        'secondary_company_address',
        'secondary_company_city',
        'secondary_company_county',
        'secondary_company_zip',
        'secondary_bank_name',
        'secondary_iban',
        // Numerotare facturi separata per societate
        'primary_invoice_series',
        'primary_last_invoice_number',
        'secondary_invoice_series',
        'secondary_last_invoice_number',
        // Per-issuer VAT (vat_payer = legacy/global; primary_/secondary_* per societate)
        'primary_vat_payer',
        'primary_vat_rate',
        'secondary_vat_payer',
        'secondary_vat_rate',
        'secondary_contract_number_series',
        'secondary_contract_date',
        'contract_number_series',
        'contract_date',
        'invoice_due_days',
        'total_events',
        'total_tickets_sold',
        'total_revenue',
        'available_balance',
        'pending_balance',
        'total_paid_out',
        'is_public',
        'is_featured',
        'cover_image',
    ];

    /**
     * Resolve the public profile URL on the marketplace front-end.
     * Prefers an active vanity URL pointing to this organizer; falls back
     * to /organizator/{slug}. Returns null if the organizer has no slug.
     */
    public function getPublicProfileUrl(): ?string
    {
        if (empty($this->slug)) return null;

        $marketplace = $this->marketplaceClient ?? MarketplaceClient::find($this->marketplace_client_id);
        $domain = $marketplace?->domain ?? null;
        if (!$domain) return null;

        $base = (str_starts_with($domain, 'http') ? $domain : 'https://' . $domain);

        $vanity = MarketplaceVanityUrl::where('marketplace_client_id', $this->marketplace_client_id)
            ->where('target_type', MarketplaceVanityUrl::TYPE_ORGANIZER)
            ->where('target_id', $this->id)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if ($vanity) {
            return rtrim($base, '/') . '/' . ltrim($vanity->slug, '/');
        }

        return rtrim($base, '/') . '/organizator/' . $this->slug;
    }

    protected $hidden = [
        'password',
        'remember_token',
        'payout_details',
    ];

    // Defaults applied to newly created organizers (self-service registration,
    // onboarding, admin). Existing rows are untouched — these only fill values
    // that aren't explicitly set on a new model instance.
    protected $attributes = [
        'test_pos_enabled' => true,
        'commission_use_floor' => true,
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_verification_expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'contract_signed_at' => 'datetime',
        'has_proxy_authorization' => 'boolean',
        'marketplace_manages_documents' => 'boolean',
        'document_filing_exceptions' => 'array',
        'password' => 'hashed',
        'social_links' => 'array',
        'settings' => 'array',
        'is_public' => 'boolean',
        'is_featured' => 'boolean',
        'gamification_enabled' => 'boolean',
        'invitations_enabled' => 'boolean',
        'service_settings' => 'array',
        'vat_payer' => 'boolean',
        'tax_settings' => 'array',
        'payout_details' => 'encrypted:array',
        'commission_rate' => 'decimal:2',
        'fixed_commission_default' => 'decimal:2',
        'commission_use_floor' => 'boolean',
        'test_pos_enabled' => 'boolean',
        'allow_live_edits' => 'boolean',
        'total_revenue' => 'decimal:2',
        'available_balance' => 'decimal:2',
        'pending_balance' => 'decimal:2',
        'total_paid_out' => 'decimal:2',
        'guarantor_id_issued_date' => 'date',
        'contract_date' => 'date',
        'has_secondary_issuer' => 'boolean',
        'primary_last_invoice_number' => 'integer',
        'secondary_last_invoice_number' => 'integer',
        'primary_vat_payer' => 'boolean',
        'secondary_vat_payer' => 'boolean',
        'primary_vat_rate' => 'decimal:2',
        'secondary_vat_rate' => 'decimal:2',
        'secondary_contract_date' => 'date',
    ];

    /** @return int[] registrele fiscale unde marketplace-ul nu poate depune pentru organizator */
    public function filingExceptionRegistryIds(): array
    {
        return array_values(array_map('intval', array_filter((array) ($this->document_filing_exceptions ?? []))));
    }

    /**
     * Evenimentul e la o primărie din excepții: documentele le putem genera,
     * dar depunerea rămâne la organizator.
     */
    public function isFilingException(?Event $event): bool
    {
        return $this->marketplace_manages_documents
            && $event?->marketplace_tax_registry_id
            && in_array((int) $event->marketplace_tax_registry_id, $this->filingExceptionRegistryIds(), true);
    }

    /** Marketplace-ul depune documentele acestui eveniment în numele organizatorului. */
    public function marketplaceFilesFor(?Event $event): bool
    {
        return $this->marketplace_manages_documents && ! $this->isFilingException($event);
    }

    /**
     * Returneaza datele juridice ale societatii emitente cerute (primary | secondary).
     * Cand 'secondary' e cerut dar has_secondary_issuer=false, cade la primary.
     */
    public function getIssuerData(?string $company = 'primary'): array
    {
        $useSecondary = ($company === 'secondary') && $this->has_secondary_issuer;

        if ($useSecondary) {
            return [
                'company' => 'secondary',
                'name' => $this->secondary_company_name,
                'tax_id' => $this->secondary_company_tax_id,
                'registration' => $this->secondary_company_registration,
                'address' => $this->secondary_company_address,
                'city' => $this->secondary_company_city,
                'county' => $this->secondary_company_county,
                'zip' => $this->secondary_company_zip,
                'bank_name' => $this->secondary_bank_name,
                'iban' => $this->secondary_iban,
                'invoice_series' => $this->secondary_invoice_series,
                'last_invoice_number' => (int) ($this->secondary_last_invoice_number ?? 0),
                'vat_payer' => (bool) $this->secondary_vat_payer,
                'vat_rate' => $this->secondary_vat_rate !== null ? (float) $this->secondary_vat_rate : null,
                'contract_number_series' => $this->secondary_contract_number_series,
                'contract_date' => $this->secondary_contract_date,
                // Email de contact al organizatorului — folosit pe factura POS in
                // linia "Emis de {name} - {email}" sub seria facturii.
                'contact_email' => $this->email,
            ];
        }

        // Persoana Fizica organizers pay through the individual_* columns —
        // NEVER through company_*. The primary bank + invoice series + contract
        // number stay on the same row (they're not identity fields), and
        // vat_payer is hard-forced to false because a PF is never a VAT payer
        // under RO law. This mirrors the PF branch in
        // MarketplaceTaxTemplate::getVariablesForContext so document generation
        // (docs 1/3/4/5) and invoice snapshotting (doc 2) stay consistent.
        if (($this->person_type ?? null) === 'pf') {
            return [
                'company' => 'primary',
                'name' => $this->individual_full_name,
                'tax_id' => $this->individual_cnp,
                'registration' => $this->individual_id_series_number,
                'address' => $this->individual_address,
                'city' => $this->individual_city,
                'county' => $this->individual_county,
                'zip' => null,
                'bank_name' => $this->bank_name,
                'iban' => $this->iban,
                'invoice_series' => $this->primary_invoice_series,
                'last_invoice_number' => (int) ($this->primary_last_invoice_number ?? 0),
                'vat_payer' => false,
                'vat_rate' => null,
                'contract_number_series' => $this->contract_number_series,
                'contract_date' => $this->contract_date,
                'contact_email' => $this->email,
            ];
        }

        return [
            'company' => 'primary',
            'name' => $this->company_name,
            'tax_id' => $this->company_tax_id,
            'registration' => $this->company_registration,
            'address' => $this->company_address,
            'city' => $this->company_city,
            'county' => $this->company_county,
            'zip' => $this->company_zip,
            'bank_name' => $this->bank_name,
            'iban' => $this->iban,
            'invoice_series' => $this->primary_invoice_series,
            'last_invoice_number' => (int) ($this->primary_last_invoice_number ?? 0),
            // Fallback la legacy vat_payer / tax_settings.vat_rate cand primary_* nu sunt setate
            'vat_payer' => $this->primary_vat_payer !== null
                ? (bool) $this->primary_vat_payer
                : (bool) ($this->vat_payer ?? false),
            'vat_rate' => $this->primary_vat_rate !== null
                ? (float) $this->primary_vat_rate
                : (isset($this->tax_settings['vat_rate']) ? (float) $this->tax_settings['vat_rate'] : null),
            'contract_number_series' => $this->contract_number_series,
            'contract_date' => $this->contract_date,
            // Email de contact al organizatorului — folosit pe factura POS in
            // linia "Emis de {name} - {email}" sub seria facturii.
            'contact_email' => $this->email,
        ];
    }

    /**
     * Reserve atomic next invoice number for the requested company (primary|secondary).
     * Returns formatted "SERIES-000123" when series is set, plain number string otherwise.
     */
    public function reserveNextInvoiceNumber(string $company = 'primary', int $padding = 6): string
    {
        $field = $company === 'secondary' ? 'secondary_last_invoice_number' : 'primary_last_invoice_number';
        $seriesField = $company === 'secondary' ? 'secondary_invoice_series' : 'primary_invoice_series';

        return \Illuminate\Support\Facades\DB::transaction(function () use ($field, $seriesField, $padding) {
            $fresh = static::where('id', $this->id)->lockForUpdate()->first();
            $next = (int) ($fresh->{$field} ?? 0) + 1;
            $fresh->{$field} = $next;
            $fresh->save();

            $this->{$field} = $next;

            $padded = str_pad((string) $next, $padding, '0', STR_PAD_LEFT);
            $series = $fresh->{$seriesField};
            return $series ? $series . '-' . $padded : $padded;
        });
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($organizer) {
            if (!$organizer->name) {
                return;
            }
            $base = !empty($organizer->slug) ? $organizer->slug : Str::slug($organizer->name);
            $slug = $base;
            $i = 2;
            while (static::withTrashed()->where('marketplace_client_id', $organizer->marketplace_client_id)->where('slug', $slug)->exists()) {
                $slug = $base . '-' . $i++;
            }
            $organizer->slug = $slug;
        });
    }

    // =========================================
    // Relationships
    // =========================================

    public function contactMessages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MarketplaceContactMessage::class, 'marketplace_organizer_id');
    }

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(MarketplaceEvent::class);
    }

    /**
     * The organizer's events in the panel (events.marketplace_organizer_id).
     * events() above points at the legacy marketplace_events table, which is
     * empty for current organizers.
     */
    public function panelEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'marketplace_organizer_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'marketplace_organizer_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(MarketplacePayout::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MarketplaceTransaction::class);
    }

    public function promoCodes(): HasMany
    {
        return $this->hasMany(MarketplaceOrganizerPromoCode::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'marketplace_organizer_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(MarketplaceOrganizerBankAccount::class);
    }

    public function primaryBankAccount()
    {
        return $this->hasOne(MarketplaceOrganizerBankAccount::class)->where('is_primary', true);
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(MarketplaceOrganizerTeamMember::class);
    }

    public function activeTeamMembers(): HasMany
    {
        return $this->hasMany(MarketplaceOrganizerTeamMember::class)->where('status', 'active');
    }

    // =========================================
    // Status Checks
    // =========================================

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    // =========================================
    // Commission
    // =========================================

    /**
     * Organizers created from this date onward must e-sign their contract
     * before they can publish events or request payouts. Earlier organizers are
     * grandfathered — they onboarded before e-signing shipped and must not be
     * locked out (live-site safety). Adjust the date to change the cutoff.
     */
    public const CONTRACT_SIGNATURE_REQUIRED_FROM = '2026-07-24';

    /**
     * Whether the organizer has signed their onboarding contract. The source of truth
     * is the "signed" marker on the latest generated contract document (same rule as
     * the admin panel); without any contract document, contract_signed_at decides.
     */
    public function hasSignedContract(): bool
    {
        $doc = \App\Models\OrganizerDocument::where('marketplace_organizer_id', $this->id)
            ->where('document_type', 'organizer_contract')
            ->orderByRaw('issued_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->first();

        if ($doc) {
            return ! empty($doc->document_data['signed'] ?? null);
        }

        return $this->contract_signed_at !== null;
    }

    /**
     * Whether this organizer is in scope for the mandatory contract signature
     * (i.e. onboarded on/after the feature launch). Combine with
     * hasSignedContract() to gate publishing / payouts.
     */
    public function isContractSignatureRequired(): bool
    {
        $from = \Illuminate\Support\Carbon::parse(self::CONTRACT_SIGNATURE_REQUIRED_FROM)->startOfDay();

        return $this->created_at !== null && $this->created_at->gte($from);
    }

    /**
     * Get the effective commission rate for this organizer
     */
    public function getEffectiveCommissionRate(): float
    {
        // Organizer-specific rate takes priority
        if ($this->commission_rate !== null) {
            return (float) $this->commission_rate;
        }

        // Fall back to marketplace client's rate. Null-safe: an organizer whose
        // marketplaceClient relation is missing/unloaded (or a client row with
        // no rate) resolves to 0 instead of throwing "commission_rate on null".
        return (float) ($this->marketplaceClient?->commission_rate ?? 0);
    }

    /**
     * Organizatorii ale căror evenimente le arată și le vinde site-ul
     * whitelabel al acestui organizator: el însuși + cei asociați din admin
     * (settings.linked_organizer_ids). Ex.: aceeași afacere pe două firme.
     * Doar organizatori activi din același marketplace.
     *
     * @return array<int, int>
     */
    public function whitelabelOrganizerIds(): array
    {
        $linked = array_values(array_diff(
            array_unique(array_filter(array_map('intval', (array) ($this->settings['linked_organizer_ids'] ?? [])))),
            [(int) $this->id]
        ));

        if (empty($linked)) {
            return [(int) $this->id];
        }

        $active = static::where('marketplace_client_id', $this->marketplace_client_id)
            ->where('status', 'active')
            ->whereIn('id', $linked)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge([(int) $this->id], $active)));
    }

    /**
     * Organizatorii care au asociat organizatorul dat pe site-ul lor whitelabel
     * (trebuie anunțați și ei când se schimbă un eveniment al lui).
     *
     * @return array<int, int>
     */
    public static function whitelabelHostIds(self $organizer): array
    {
        // Filament poate salva id-urile ca text, așa că le căutăm în ambele forme
        return static::where('marketplace_client_id', $organizer->marketplace_client_id)
            ->where('id', '!=', $organizer->id)
            ->where(fn ($q) => $q
                ->whereJsonContains('settings->linked_organizer_ids', (int) $organizer->id)
                ->orWhereJsonContains('settings->linked_organizer_ids', (string) $organizer->id))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Get the effective commission mode for this organizer
     * Returns 'included' or 'added_on_top'
     */
    public function getEffectiveCommissionMode(): string
    {
        // Organizer-specific mode takes priority
        if ($this->default_commission_mode !== null) {
            return $this->default_commission_mode;
        }

        // Fall back to marketplace client's mode (null-safe on the relation)
        return $this->marketplaceClient?->commission_mode ?? 'included';
    }

    // =========================================
    // Stats
    // =========================================

    /**
     * Update cached stats
     */
    public function updateStats(): void
    {
        $this->update([
            'total_events' => $this->panelEvents()->count(),
            // Test POS nu intra in statistici
            'total_tickets_sold' => $this->orders()
                ->where('status', 'completed')
                ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
                ->withCount(['tickets' => fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id')])
                ->get()
                ->sum('tickets_count'),
            'total_revenue' => $this->orders()
                ->where('status', 'completed')
                ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
                ->sum('total'),
        ]);
    }

    // =========================================
    // Helpers
    // =========================================

    public function getFullNameAttribute(): string
    {
        return $this->contact_name ?? $this->name;
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (!$this->logo) {
            return null;
        }

        return str_starts_with($this->logo, 'http')
            ? $this->logo
            : asset('storage/' . $this->logo);
    }

    // =========================================
    // Balance Management
    // =========================================

    /**
     * Get total balance (available + pending)
     */
    public function getTotalBalanceAttribute(): float
    {
        return (float) $this->available_balance + (float) $this->pending_balance;
    }

    /**
     * Check if organizer can request a payout for the given amount
     */
    public function canRequestPayout(float $amount): bool
    {
        return $amount > 0 && $amount <= (float) $this->available_balance;
    }

    /**
     * Get minimum payout amount (from client settings or default)
     */
    public function getMinimumPayoutAmount(): float
    {
        return (float) ($this->marketplaceClient->settings['min_payout_amount'] ?? 100);
    }

    /**
     * Check if organizer has sufficient balance for minimum payout
     */
    public function hasMinimumPayoutBalance(): bool
    {
        return (float) $this->available_balance >= $this->getMinimumPayoutAmount();
    }

    /**
     * Reserve balance for a payout request (move from available to pending)
     */
    public function reserveBalanceForPayout(float $amount): void
    {
        $this->decrement('available_balance', $amount);
        $this->increment('pending_balance', $amount);
        \App\Jobs\RecomputeOrganizerBalanceJob::schedule($this->id);
    }

    /**
     * Return pending balance to available (when payout is rejected/cancelled)
     */
    public function returnPendingBalance(float $amount): void
    {
        $this->decrement('pending_balance', $amount);
        $this->increment('available_balance', $amount);
        \App\Jobs\RecomputeOrganizerBalanceJob::schedule($this->id);
    }

    /**
     * Record completed payout
     */
    public function recordPayoutCompleted(float $amount): void
    {
        $this->decrement('pending_balance', $amount);
        $this->increment('total_paid_out', $amount);
        // Totalurile incrementale deviază ușor (606: în procesare −4.560 după
        // finalizare); recalcularea le aduce la cifrele din pagina de sold.
        \App\Jobs\RecomputeOrganizerBalanceJob::schedule($this->id);
    }

    /**
     * Derive this organizer's TRUE balance from source data, ignoring the
     * incrementally-maintained columns entirely.
     *
     * Those columns are kept in sync by reserveBalanceForPayout /
     * recordPayoutCompleted / returnPendingBalance above, and a single missed
     * or double-applied call corrupts them permanently — 323 of 326 organizers
     * had drifted (organizer 586 sat at available 94k / pending -39k against a
     * real 30.8k / 33.7k). This method recomputes from the facts instead:
     *
     *   net       Σ SalesBreakdownService(event).total_net over the org's events.
     *             `legacy_import` revenue is excluded unless the event had a
     *             decont before MarketplacePayout::LEGACY_SETTLEMENT_FREEZE —
     *             imported sales were settled in the OLD system, so counting
     *             them showed organizers millions they had already been paid.
     *   paid      Σ completed payouts, org-wide (multi-event deconturi have a
     *             NULL event_id, so per-event sums would miss them).
     *             Advances (source = 'advance') are completed payouts, so they
     *             count here; the part of later deconturi covered by an advance
     *             is subtracted so it isn't counted twice.
     *   pending   Σ approved + processing. NOT 'pending', which is the
     *             abandoned GenerateAutoDeconts auto-draft batch (2679 rows,
     *             ~15M, never paid and never reserved against the ledger).
     *
     * `available` may be NEGATIVE — that means the organizer was over-paid and
     * owes the difference back. Callers must surface it rather than clamp it.
     *
     * @return array{net: float, paid: float, pending: float, available: float}
     */
    public function deriveBalances(?\App\Services\Marketplace\SalesBreakdownService $service = null, bool $includePos = false): array
    {
        $service ??= app(\App\Services\Marketplace\SalesBreakdownService::class);

        $events = \App\Models\Event::where('marketplace_organizer_id', $this->id)
            ->where('marketplace_client_id', $this->marketplace_client_id)
            ->get();

        // POS sales are excluded by default: the organizer collected that
        // money at the door and it never goes through a decont, so it is not
        // something AmBilet owes. $includePos is only for "total sales" figures.
        $net = 0.0;
        foreach ($events as $event) {
            $breakdown = \App\Models\MarketplacePayout::balanceBreakdown($event, $service, excludePos: ! $includePos);
            $net += (float) ($breakdown['total_net'] ?? 0);
        }

        // Abonamente: intrările folosite la spectacolele trecute și resturile la expirare
        $net += \App\Models\MarketplacePassSettlement::netForOrganizer($this->id);

        $paid = (float) \App\Models\MarketplacePayout::where('marketplace_organizer_id', $this->id)
            ->where('status', 'completed')
            ->sum('amount');

        $pending = (float) \App\Models\MarketplacePayout::where('marketplace_organizer_id', $this->id)
            ->whereIn('status', ['approved', 'processing'])
            ->sum('amount');

        // Avansurile sunt deja în `paid` (plăți finalizate). Partea din
        // deconturi acoperită din avans nu se mai numără încă o dată.
        $paid -= \App\Models\MarketplacePayout::advanceOffsetForOrganizer($this->id, ['completed']);
        $pending -= \App\Models\MarketplacePayout::advanceOffsetForOrganizer($this->id, ['approved', 'processing']);

        return [
            'net' => round($net, 2),
            'paid' => round($paid, 2),
            'pending' => round($pending, 2),
            'available' => round($net - $paid - $pending, 2),
        ];
    }

    /**
     * Persist the derived balance into the ledger columns, turning them from a
     * fragile running total into a cache of the truth. Returns the derivation
     * so callers can log what changed.
     *
     * @return array{net: float, paid: float, pending: float, available: float}
     */
    public function recomputeBalances(?\App\Services\Marketplace\SalesBreakdownService $service = null): array
    {
        $derived = $this->deriveBalances($service);

        // total_paid_out era ținut doar incremental și devia (Caravana +180,
        // Promusic +14.875); acum e și el refăcut din deconturile finalizate.
        $this->forceFill([
            'available_balance' => $derived['available'],
            'pending_balance' => $derived['pending'],
            'total_paid_out' => $derived['paid'],
        ])->save();

        return $derived;
    }

    /**
     * Get payout history
     */
    public function getPayoutHistory(int $limit = 10)
    {
        return $this->payouts()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Get transaction history
     */
    public function getTransactionHistory(int $limit = 50)
    {
        return $this->transactions()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Check if there's a pending payout request
     */
    public function hasPendingPayout(): bool
    {
        return $this->payouts()
            ->whereIn('status', ['pending', 'approved', 'processing'])
            ->exists();
    }

    /**
     * Get the current pending payout request
     */
    public function getPendingPayout(): ?MarketplacePayout
    {
        return $this->payouts()
            ->whereIn('status', ['pending', 'approved', 'processing'])
            ->first();
    }

    // =========================================
    // Email Verification
    // =========================================

    /**
     * Check if email is verified
     */
    public function isEmailVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /**
     * Generate email verification token
     */
    public function generateEmailVerificationToken(): string
    {
        $token = Str::random(64);

        $this->update([
            'email_verification_token' => hash('sha256', $token),
            'email_verification_expires_at' => now()->addHours(24),
        ]);

        return $token;
    }

    /**
     * Verify email with token
     */
    public function verifyEmailWithToken(string $token): bool
    {
        if (!$this->email_verification_token) {
            return false;
        }

        if ($this->email_verification_expires_at && $this->email_verification_expires_at->isPast()) {
            return false;
        }

        if (!hash_equals($this->email_verification_token, hash('sha256', $token))) {
            return false;
        }

        $this->update([
            'email_verified_at' => now(),
            'email_verification_token' => null,
            'email_verification_expires_at' => null,
        ]);

        return true;
    }

    /**
     * Check if verification token is expired
     */
    public function isVerificationTokenExpired(): bool
    {
        return $this->email_verification_expires_at && $this->email_verification_expires_at->isPast();
    }

    /**
     * Check if organizer can resend verification email
     * (rate limiting: at least 1 minute between requests)
     */
    public function canResendVerification(): bool
    {
        if ($this->isEmailVerified()) {
            return false;
        }

        if (!$this->email_verification_expires_at) {
            return true;
        }

        // Allow resend if token was created more than 1 minute ago
        $tokenCreatedAt = $this->email_verification_expires_at->subHours(24);
        return $tokenCreatedAt->diffInMinutes(now()) >= 1;
    }

    // =========================================
    // API Key Management
    // =========================================

    /**
     * Generate a new API key for this organizer
     * Format: mpo_{random_string} (marketplace organizer)
     */
    public function generateApiKey(): string
    {
        $key = 'mpo_' . Str::random(48);

        $this->update([
            'api_key' => $key,
        ]);

        return $key;
    }

    /**
     * Regenerate API key (invalidates the old one)
     */
    public function regenerateApiKey(): string
    {
        return $this->generateApiKey();
    }

    /**
     * Check if organizer has an API key
     */
    public function hasApiKey(): bool
    {
        return !empty($this->api_key);
    }

    /**
     * Get masked API key (shows only first and last 4 chars)
     */
    public function getMaskedApiKey(): ?string
    {
        if (!$this->api_key) {
            return null;
        }

        $key = $this->api_key;
        $length = strlen($key);

        if ($length <= 12) {
            return str_repeat('*', $length);
        }

        return substr($key, 0, 8) . str_repeat('*', $length - 12) . substr($key, -4);
    }
}
