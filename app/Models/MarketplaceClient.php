<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;

class MarketplaceClient extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'api_key',
        'api_secret',
        'contact_email',
        'contact_phone',
        'operating_hours',
        'company_name',
        'cui',
        'reg_com',
        'vat_payer',
        'tax_display_mode',
        'address',
        'city',
        'state',
        'country',
        'postal_code',
        'bank_name',
        'bank_account',
        'currency',
        'timezone',
        'website',
        'ticket_terms',
        'status',
        'commission_rate',
        'fixed_commission',
        'commission_mode',
        'billing_starts_at',
        'billing_cycle_days',
        'next_billing_date',
        'last_billing_date',
        'allowed_tenants',
        'settings',
        'notes',
        'api_calls_count',
        'last_api_call_at',
        'locale',
        'language',
        'smtp_settings',
        'transactional_smtp_settings',
        // Routing switch for transactional emails: 'auto' (try tx, fall
        // back to primary), 'primary_only' (skip tx), 'transactional_only'
        // (no fallback). Default 'auto' keeps historical behaviour.
        'transactional_mode',
        'email_settings',
        'next_contract_number',
        'signature_image',
        // Payment processing fees config (NULL = feature disabled for this marketplace)
        'payment_fees',
        // Marketplace admin id to which all NEW TODOs are auto-routed.
        'default_todo_admin_id',
    ];

    protected $casts = [
        'commission_rate' => 'decimal:2',
        'fixed_commission' => 'decimal:2',
        'vat_payer' => 'boolean',
        'allowed_tenants' => 'array',
        'settings' => 'array',
        'smtp_settings' => 'array',
        'transactional_smtp_settings' => 'array',
        'email_settings' => 'array',
        'last_api_call_at' => 'datetime',
        'billing_starts_at' => 'date',
        'next_billing_date' => 'date',
        'last_billing_date' => 'date',
        'payment_fees' => 'array',
        'previous_api_key_expires_at' => 'datetime',
        'previous_api_key_last_used_at' => 'datetime',
        'api_key_rotated_at' => 'datetime',
    ];

    protected $hidden = [
        'api_secret',
        'previous_api_key',
    ];

    /**
     * Boot method to generate API keys
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($client) {
            if (empty($client->api_key)) {
                $client->api_key = 'mpc_' . Str::random(60);
            }
            if (empty($client->api_secret)) {
                $client->api_secret = hash('sha256', Str::random(64));
            }
            if (empty($client->slug)) {
                $client->slug = Str::slug($client->name);
            }
        });

        // MarketplaceClientAuth caches the client per API key for 10 minutes;
        // drop it on save so settings (e.g. VAT payer / rate) apply at once.
        // After a rotation the old and the retired keys are dropped as well.
        static::saved(function ($client) {
            $keys = array_filter(array_unique([
                $client->api_key,
                $client->getOriginal('api_key'),
                $client->previous_api_key,
                $client->getOriginal('previous_api_key'),
            ]));
            foreach ($keys as $key) {
                \Illuminate\Support\Facades\Cache::forget("marketplace_client_api_{$key}");
            }
        });
    }

    /**
     * Microservices enabled for this marketplace client
     */
    public function microservices(): BelongsToMany
    {
        return $this->belongsToMany(Microservice::class, 'marketplace_client_microservices')
            ->using(MarketplaceClientMicroservicePivot::class)
            ->withPivot(['status', 'is_active', 'activated_at', 'expires_at', 'settings', 'usage_stats', 'is_default', 'sort_order', 'billing_amount', 'billing_cycle'])
            ->withTimestamps();
    }

    /**
     * Get the pivot records directly
     */
    public function marketplaceClientMicroservices(): HasMany
    {
        return $this->hasMany(MarketplaceClientMicroservice::class);
    }

    /**
     * Check if marketplace client has a specific microservice enabled
     */
    public function hasMicroservice(string $slug): bool
    {
        return $this->microservices()
            ->where('slug', $slug)
            ->wherePivot('status', 'active')
            ->exists();
    }

    /**
     * Get microservice configuration
     */
    public function getMicroserviceConfig(string $slug): ?array
    {
        $microservice = $this->microservices()
            ->where('slug', $slug)
            ->wherePivot('status', 'active')
            ->first();

        $settings = $microservice?->pivot?->settings;
        if (is_string($settings)) {
            return json_decode($settings, true);
        }
        return $settings;
    }

    /**
     * Get all active payment methods for this marketplace
     */
    public function getActivePaymentMethods()
    {
        return $this->microservices()
            ->where('category', 'payment')
            ->wherePivot('status', 'active')
            ->orderByPivot('sort_order')
            ->get();
    }

    /**
     * Get the default payment method
     */
    public function getDefaultPaymentMethod(): ?Microservice
    {
        return $this->microservices()
            ->where('category', 'payment')
            ->wherePivot('status', 'active')
            ->wherePivot('is_default', true)
            ->first();
    }

    /**
     * Check if a payment method is enabled
     */
    public function hasPaymentMethod(string $slug): bool
    {
        return $this->microservices()
            ->where('slug', $slug)
            ->where('category', 'payment')
            ->wherePivot('status', 'active')
            ->exists();
    }

    /**
     * Get payment method settings
     */
    public function getPaymentMethodSettings(string $slug): ?array
    {
        return $this->getMicroserviceConfig($slug);
    }

    /**
     * Admins for this marketplace client
     */
    public function admins(): HasMany
    {
        return $this->hasMany(MarketplaceAdmin::class);
    }

    /**
     * Organizers for this marketplace client
     */
    public function organizers(): HasMany
    {
        return $this->hasMany(MarketplaceOrganizer::class);
    }

    /**
     * Invoices for this marketplace client
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Tenants this marketplace client can sell tickets for
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'marketplace_client_tenants')
            ->withPivot(['is_active', 'commission_override'])
            ->withTimestamps();
    }

    /**
     * Get active tenants
     */
    public function activeTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivot('is_active', true);
    }

    /**
     * Check if client can sell tickets for a tenant
     */
    public function canSellForTenant(int $tenantId): bool
    {
        // If allowed_tenants is null, all tenants are allowed
        if (is_null($this->allowed_tenants)) {
            return true;
        }

        // Check if tenant is in allowed list
        if (in_array($tenantId, $this->allowed_tenants)) {
            return true;
        }

        // Check pivot table
        return $this->activeTenants()->where('tenant_id', $tenantId)->exists();
    }

    /**
     * Get commission rate for a specific tenant
     */
    public function getCommissionForTenant(int $tenantId): float
    {
        $pivot = $this->tenants()->where('tenant_id', $tenantId)->first();

        if ($pivot && !is_null($pivot->pivot->commission_override)) {
            return (float) $pivot->pivot->commission_override;
        }

        return (float) $this->commission_rate;
    }

    /**
     * Check if client is active
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Update last API call timestamp
     */
    public function touchApiCall(): void
    {
        $this->update(['last_api_call_at' => now()]);
    }

    /**
     * Regenerate API secret
     */
    public function regenerateApiSecret(): string
    {
        $newSecret = hash('sha256', Str::random(64));
        $this->update(['api_secret' => $newSecret]);
        return $newSecret;
    }

    /**
     * Regenerate both API key and secret
     */
    public function regenerateApiCredentials(): void
    {
        // Immediate: the old key stops at once, and a key kept from a rotation goes too.
        $this->forceFill([
            'api_key' => 'mpc_' . Str::random(60),
            'api_secret' => hash('sha256', Str::random(64)),
            'previous_api_key' => null,
            'previous_api_key_expires_at' => null,
            'previous_api_key_last_used_at' => null,
            'api_key_rotated_at' => now(),
        ])->save();
    }

    /**
     * Rotation without downtime: a new key, while the current one keeps working as the previous key until
     * $graceDays pass (null = until retired by hand). Returns the new key.
     */
    public function rotateApiKey(?int $graceDays): string
    {
        $new = 'mpc_' . Str::random(60);
        $this->forceFill([
            'previous_api_key' => $this->api_key,
            'previous_api_key_expires_at' => $graceDays ? now()->addDays($graceDays) : null,
            'previous_api_key_last_used_at' => null,
            'api_key' => $new,
            'api_key_rotated_at' => now(),
        ])->save();

        return $new;
    }

    /** The previous key stops working now. */
    public function retirePreviousApiKey(): void
    {
        $this->forceFill([
            'previous_api_key' => null,
            'previous_api_key_expires_at' => null,
        ])->save();
    }

    public function hasActivePreviousApiKey(): bool
    {
        return !empty($this->previous_api_key)
            && ($this->previous_api_key_expires_at === null || $this->previous_api_key_expires_at->isFuture());
    }

    /**
     * Increment API calls count
     */
    public function incrementApiCalls(): void
    {
        $this->increment('api_calls_count');
    }

    /**
     * Get webhook URL if configured
     */
    public function getWebhookUrl(): ?string
    {
        return $this->settings['webhook_url'] ?? null;
    }

    /**
     * Get webhook secret if configured
     */
    public function getWebhookSecret(): ?string
    {
        return $this->settings['webhook_secret'] ?? null;
    }

    /**
     * Scope for active clients
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Get the website folder path
     */
    public function getWebsitePath(): string
    {
        return base_path("marketplace-clients/{$this->slug}");
    }

    /**
     * Email templates for this marketplace
     */
    public function emailTemplates(): HasMany
    {
        return $this->hasMany(MarketplaceEmailTemplate::class);
    }

    /**
     * Email logs for this marketplace
     */
    public function emailLogs(): HasMany
    {
        return $this->hasMany(MarketplaceEmailLog::class);
    }

    /**
     * Contact lists for this marketplace
     */
    public function contactLists(): HasMany
    {
        return $this->hasMany(MarketplaceContactList::class);
    }

    /**
     * Contact tags for this marketplace
     */
    public function contactTags(): HasMany
    {
        return $this->hasMany(MarketplaceContactTag::class);
    }

    /**
     * Newsletters for this marketplace
     */
    public function newsletters(): HasMany
    {
        return $this->hasMany(MarketplaceNewsletter::class);
    }

    /**
     * Refund requests for this marketplace
     */
    public function refundRequests(): HasMany
    {
        return $this->hasMany(MarketplaceRefundRequest::class);
    }

    /**
     * Customers for this marketplace
     */
    public function customers(): HasMany
    {
        return $this->hasMany(MarketplaceCustomer::class);
    }

    /**
     * Get mail settings from settings JSON or legacy columns
     */
    public function getMailSettings(): array
    {
        // Primary: smtp_settings column (dedicated, survives settings JSON rebuilds)
        $smtp = $this->smtp_settings ?? [];
        if (!empty($smtp['driver'])) {
            return $smtp;
        }
        // Legacy: smtp_settings without driver key (old SMTP format)
        if (!empty($smtp['host'])) {
            return array_merge(['driver' => 'smtp'], $smtp);
        }

        // Fallback: settings['mail'] (deprecated, may be lost on save)
        $mailSettings = $this->settings['mail'] ?? [];
        if (!empty($mailSettings['driver'])) {
            return $mailSettings;
        }

        return [];
    }

    /**
     * Check if mail is configured
     */
    public function hasMailConfigured(): bool
    {
        $mail = $this->getMailSettings();
        $driver = $mail['driver'] ?? '';

        return match ($driver) {
            'smtp' => !empty($mail['host']) && !empty($mail['username']) && !empty($mail['password']),
            'brevo' => !empty($mail['api_key']),
            'postmark' => !empty($mail['api_key']),
            'mailgun' => !empty($mail['api_key']) && !empty($mail['domain']),
            'sendgrid' => !empty($mail['api_key']),
            'ses' => !empty($mail['api_key']) && !empty($mail['api_secret']) && !empty($mail['region']),
            default => false,
        };
    }

    /**
     * Check if SMTP is configured (legacy method for backwards compatibility)
     */
    public function hasSmtpConfigured(): bool
    {
        return $this->hasMailConfigured();
    }

    /**
     * Get mail transport for sending emails
     */
    public function getMailTransport(): ?\Symfony\Component\Mailer\Transport\TransportInterface
    {
        if (!$this->hasMailConfigured()) {
            return null;
        }

        $mail = $this->getMailSettings();
        $driver = $mail['driver'] ?? 'smtp';

        try {
            // Decrypt encrypted values if needed
            $apiKey = isset($mail['api_key']) ? $this->decryptIfNeeded($mail['api_key']) : null;
            $apiSecret = isset($mail['api_secret']) ? $this->decryptIfNeeded($mail['api_secret']) : null;
            $password = isset($mail['password']) ? $this->decryptIfNeeded($mail['password']) : null;

            $factory = new EsmtpTransportFactory();

            return match ($driver) {
                'brevo' => $this->createBrevoTransport($mail, $apiKey),
                'smtp' => $this->createSmtpTransport($mail, $password),
                'postmark' => $this->createPostmarkTransport($apiKey),
                'sendgrid' => $this->createSendgridTransport($apiKey),
                default => $this->createSmtpTransport($mail, $password),
            };
        } catch (\Exception $e) {
            \Log::error('Failed to create mail transport for marketplace ' . $this->id, [
                'driver' => $driver,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Get SMTP transport (legacy method for backwards compatibility)
     */
    public function getSmtpTransport(): ?\Symfony\Component\Mailer\Transport\TransportInterface
    {
        return $this->getMailTransport();
    }

    /**
     * Create Brevo SMTP transport
     */
    protected function createBrevoTransport(array $mail, string $apiKey): \Symfony\Component\Mailer\Transport\TransportInterface
    {
        $username = $mail['username'] ?? $mail['from_address'] ?? $this->contact_email;

        $factory = new EsmtpTransportFactory();
        $dsn = new Dsn(
            'smtp',
            'smtp-relay.brevo.com',
            $username,
            $apiKey,
            587
        );

        return $factory->create($dsn);
    }

    /**
     * Create SMTP transport
     */
    protected function createSmtpTransport(array $mail, ?string $password): \Symfony\Component\Mailer\Transport\TransportInterface
    {
        $factory = new EsmtpTransportFactory();
        $encryption = $mail['encryption'] ?? 'tls';
        $dsn = new Dsn(
            $encryption === 'ssl' ? 'smtps' : 'smtp',
            $mail['host'],
            $mail['username'],
            $password ?? $mail['password'] ?? '',
            $mail['port'] ?? 587
        );

        return $factory->create($dsn);
    }

    /**
     * Create Postmark transport
     */
    protected function createPostmarkTransport(string $apiKey): \Symfony\Component\Mailer\Transport\TransportInterface
    {
        // Postmark uses SMTP with specific settings
        $factory = new EsmtpTransportFactory();
        $dsn = new Dsn(
            'smtp',
            'smtp.postmarkapp.com',
            $apiKey,
            $apiKey,
            587
        );

        return $factory->create($dsn);
    }

    /**
     * Create SendGrid transport
     */
    protected function createSendgridTransport(string $apiKey): \Symfony\Component\Mailer\Transport\TransportInterface
    {
        // SendGrid uses SMTP with apikey as username and API key as password
        $factory = new EsmtpTransportFactory();
        $dsn = new Dsn(
            'smtp',
            'smtp.sendgrid.net',
            'apikey',
            $apiKey,
            587
        );

        return $factory->create($dsn);
    }

    /**
     * Decrypt a value if it appears to be encrypted
     */
    protected function decryptIfNeeded(?string $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            // Check if it looks like an encrypted value (Laravel encryption has a specific format)
            if (str_starts_with($value, 'eyJ') || strlen($value) > 100) {
                return decrypt($value);
            }
        } catch (\Exception $e) {
            // Not encrypted or decryption failed, return as-is
        }

        return $value;
    }

    /**
     * Get email from address
     */
    public function getEmailFromAddress(): string
    {
        // Check new settings first
        $mail = $this->getMailSettings();
        if (!empty($mail['from_address'])) {
            return $mail['from_address'];
        }

        // Fallback to legacy email_settings
        return $this->email_settings['from_email'] ?? $this->contact_email;
    }

    /**
     * Get email from name
     */
    public function getEmailFromName(): string
    {
        // Check new settings first
        $mail = $this->getMailSettings();
        if (!empty($mail['from_name'])) {
            return $mail['from_name'];
        }

        // Fallback to legacy email_settings
        return $this->email_settings['from_name'] ?? $this->name;
    }

    /**
     * Send a test email to verify mail configuration
     */
    public function sendTestEmail(string $toEmail): array
    {
        if (!$this->hasMailConfigured()) {
            return ['success' => false, 'error' => 'Mail is not configured'];
        }

        try {
            $transport = $this->getMailTransport();

            if (!$transport) {
                return ['success' => false, 'error' => 'Could not create mail transport'];
            }

            $email = (new \Symfony\Component\Mime\Email())
                ->from(new \Symfony\Component\Mime\Address($this->getEmailFromAddress(), $this->getEmailFromName()))
                ->to($toEmail)
                ->subject('Test Email from ' . $this->name)
                ->html('<h1>Test Email</h1><p>This is a test email from your marketplace <strong>' . $this->name . '</strong>.</p><p>If you received this email, your mail configuration is working correctly!</p><p>Sent at: ' . now()->format('Y-m-d H:i:s') . '</p>');

            $transport->send($email);

            return ['success' => true, 'message' => 'Test email sent successfully to ' . $toEmail];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ------------------------------------------------------------------
    // Transactional mail provider (secondary) — used for the 14 transactional
    // template slugs (see App\Support\EmailRouting). Falls back to the primary
    // mail provider when not configured, so existing flows keep working.
    // ------------------------------------------------------------------

    public function getTransactionalMailSettings(): array
    {
        $smtp = $this->transactional_smtp_settings ?? [];
        if (!empty($smtp['driver'])) {
            return $smtp;
        }
        if (!empty($smtp['host'])) {
            return array_merge(['driver' => 'smtp'], $smtp);
        }
        return [];
    }

    /**
     * Routing switch consumed by sendTransactionalEmail:
     *   'auto'                (default) — historical behaviour: try tx, fall back to primary
     *   'primary_only'                  — skip tx entirely, send via primary (Brevo, testing)
     *   'transactional_only'            — try tx only, no fallback (surface silent tx failures)
     * Any unknown value collapses to 'auto' so a bad DB write can't
     * silently break the send pipeline.
     */
    public function getTransactionalMode(): string
    {
        $mode = (string) ($this->transactional_mode ?? 'auto');
        return in_array($mode, ['auto', 'primary_only', 'transactional_only'], true)
            ? $mode
            : 'auto';
    }

    public function hasTransactionalMailConfigured(): bool
    {
        $mail = $this->getTransactionalMailSettings();
        $driver = $mail['driver'] ?? '';

        return match ($driver) {
            'smtp' => !empty($mail['host']) && !empty($mail['username']) && !empty($mail['password']),
            'brevo' => !empty($mail['api_key']),
            'postmark' => !empty($mail['api_key']),
            'mailgun' => !empty($mail['api_key']) && !empty($mail['domain']),
            'sendgrid' => !empty($mail['api_key']),
            'ses' => !empty($mail['api_key']) && !empty($mail['api_secret']) && !empty($mail['region']),
            default => false,
        };
    }

    /**
     * Returns the transactional transport when configured, otherwise the primary one.
     */
    public function getTransactionalMailTransport(): ?\Symfony\Component\Mailer\Transport\TransportInterface
    {
        if (!$this->hasTransactionalMailConfigured()) {
            return $this->getMailTransport();
        }

        $mail = $this->getTransactionalMailSettings();
        $driver = $mail['driver'] ?? 'smtp';

        try {
            $apiKey = isset($mail['api_key']) ? $this->decryptIfNeeded($mail['api_key']) : null;
            $apiSecret = isset($mail['api_secret']) ? $this->decryptIfNeeded($mail['api_secret']) : null;
            $password = isset($mail['password']) ? $this->decryptIfNeeded($mail['password']) : null;

            return match ($driver) {
                'brevo' => $this->createBrevoTransport($mail, $apiKey),
                'smtp' => $this->createSmtpTransport($mail, $password),
                'postmark' => $this->createPostmarkTransport($apiKey),
                'sendgrid' => $this->createSendgridTransport($apiKey),
                default => $this->createSmtpTransport($mail, $password),
            };
        } catch (\Exception $e) {
            \Log::error('Failed to create transactional mail transport for marketplace ' . $this->id, [
                'driver' => $driver,
                'error' => $e->getMessage(),
            ]);
            return $this->getMailTransport();
        }
    }

    public function getTransactionalEmailFromAddress(): string
    {
        $mail = $this->getTransactionalMailSettings();
        if (!empty($mail['from_address'])) {
            return $mail['from_address'];
        }
        return $this->getEmailFromAddress();
    }

    public function getTransactionalEmailFromName(): string
    {
        $mail = $this->getTransactionalMailSettings();
        if (!empty($mail['from_name'])) {
            return $mail['from_name'];
        }
        return $this->getEmailFromName();
    }

    /**
     * Send a Symfony Email using the transactional transport, with automatic
     * fallback to the primary transport when the transactional one throws
     * (e.g. SMTP timeout, connection refused, auth failure...).
     *
     * Behaviour:
     * - If a transactional provider is configured, try it first.
     * - On any \Throwable, log a warning and retry through the primary provider.
     * - The Email object is reused as-is — caller controls the from-address
     *   (typically the transactional one, which is what we want clients to see).
     *
     * Returns:
     *   [
     *     'success'        => bool,
     *     'message_id'     => string|null,
     *     'transport_used' => 'transactional' | 'primary' | 'primary_fallback' | 'none',
     *     'error'          => string|null,
     *   ]
     *
     * Use this for any TRANSACTIONAL send (ticket delivery, invoices, deconturi,
     * password resets, refunds...). Don't use it for newsletter campaigns —
     * those should go through the primary provider directly.
     */
    public function sendTransactionalEmail(\Symfony\Component\Mime\Email $email): array
    {
        $errors = [];
        $mode = $this->getTransactionalMode();
        $hasTransactional = $this->hasTransactionalMailConfigured();
        $hasPrimary = $this->hasMailConfigured();

        if (!$hasTransactional && !$hasPrimary) {
            return [
                'success' => false,
                'message_id' => null,
                'transport_used' => 'none',
                'error' => 'No mail provider configured (neither transactional nor primary)',
            ];
        }

        // Mode override: 'primary_only' → skip the transactional path and
        // send directly via primary. Useful when the operator wants to
        // confirm the Brevo (or any other primary) side still delivers
        // without relying on the auto-fallback to hide upstream failures.
        if ($mode === 'primary_only') {
            if (!$hasPrimary) {
                return [
                    'success' => false,
                    'message_id' => null,
                    'transport_used' => 'none',
                    'error' => "transactional_mode=primary_only but no primary provider configured",
                ];
            }
            try {
                $transport = $this->getMailTransport();
                if (!$transport) {
                    return [
                        'success' => false,
                        'message_id' => null,
                        'transport_used' => 'none',
                        'error' => 'primary_only: transport could not be created',
                    ];
                }
                $sent = $transport->send($email);
                return [
                    'success' => true,
                    'message_id' => $sent?->getMessageId(),
                    'transport_used' => 'primary',
                    'error' => null,
                ];
            } catch (\Throwable $e) {
                try {
                    \Log::channel('marketplace')->error('primary_only mail send failed', [
                        'marketplace_client_id' => $this->id,
                        'to' => $this->extractAddressForLog($email),
                        'subject' => $email->getSubject(),
                        'error' => $e->getMessage(),
                    ]);
                } catch (\Throwable $logEx) {
                    // swallow
                }
                return [
                    'success' => false,
                    'message_id' => null,
                    'transport_used' => 'none',
                    'error' => 'primary_only: ' . $e->getMessage(),
                ];
            }
        }

        // Try transactional first when available (modes: 'auto', 'transactional_only')
        if ($hasTransactional) {
            try {
                $transport = $this->getTransactionalMailTransport();
                if ($transport) {
                    $sent = $transport->send($email);
                    return [
                        'success' => true,
                        'message_id' => $sent?->getMessageId(),
                        'transport_used' => 'transactional',
                        'error' => null,
                    ];
                }
                $errors[] = 'transactional: transport could not be created';
            } catch (\Throwable $e) {
                $errors[] = 'transactional: ' . $e->getMessage();
                try {
                    \Log::channel('marketplace')->warning('Transactional mail failed', [
                        'marketplace_client_id' => $this->id,
                        'to' => $this->extractAddressForLog($email),
                        'subject' => $email->getSubject(),
                        'error' => $e->getMessage(),
                        'mode' => $mode,
                    ]);
                } catch (\Throwable $logEx) {
                    // never let logging break the email pipeline
                }
            }
        }

        // Mode 'transactional_only' — never fall back, even if primary is
        // configured. Surfaces silent transactional failures the operator
        // would otherwise miss because auto-fallback covered for them.
        if ($mode === 'transactional_only') {
            return [
                'success' => false,
                'message_id' => null,
                'transport_used' => 'none',
                'error' => 'transactional_only: ' . (implode(' | ', $errors) ?: 'transactional not configured'),
            ];
        }

        // Fallback to primary (mode 'auto' only reaches here)
        if ($hasPrimary) {
            try {
                $transport = $this->getMailTransport();
                if ($transport) {
                    $sent = $transport->send($email);
                    return [
                        'success' => true,
                        'message_id' => $sent?->getMessageId(),
                        'transport_used' => $hasTransactional ? 'primary_fallback' : 'primary',
                        'error' => null,
                    ];
                }
                $errors[] = 'primary: transport could not be created';
            } catch (\Throwable $e) {
                $errors[] = 'primary: ' . $e->getMessage();
                try {
                    \Log::channel('marketplace')->error('Primary mail also failed', [
                        'marketplace_client_id' => $this->id,
                        'to' => $this->extractAddressForLog($email),
                        'subject' => $email->getSubject(),
                        'error' => $e->getMessage(),
                    ]);
                } catch (\Throwable $logEx) {
                    // swallow
                }
            }
        }

        return [
            'success' => false,
            'message_id' => null,
            'transport_used' => 'none',
            'error' => implode(' | ', $errors),
        ];
    }

    /**
     * Best-effort string representation of the email's first To: address for logs.
     */
    private function extractAddressForLog(\Symfony\Component\Mime\Email $email): string
    {
        try {
            $to = $email->getTo();
            if (empty($to)) return '(no recipient)';
            $first = $to[0];
            return method_exists($first, 'getAddress') ? $first->getAddress() : (string) $first;
        } catch (\Throwable $e) {
            return '(unknown)';
        }
    }

    /**
     * Send a test email via the transactional transport.
     */
    public function sendTransactionalTestEmail(string $toEmail): array
    {
        $transport = $this->getTransactionalMailTransport();
        if (!$transport) {
            return ['success' => false, 'error' => 'Mail is not configured (neither transactional nor primary)'];
        }

        $usingFallback = !$this->hasTransactionalMailConfigured();

        try {
            $email = (new \Symfony\Component\Mime\Email())
                ->from(new \Symfony\Component\Mime\Address(
                    $this->getTransactionalEmailFromAddress(),
                    $this->getTransactionalEmailFromName()
                ))
                ->to($toEmail)
                ->subject('Test Email (transactional) from ' . $this->name)
                ->html(
                    '<h1>Test Transactional Email</h1>'
                    . '<p>This message was sent via the <strong>'
                    . ($usingFallback ? 'primary (fallback)' : 'transactional')
                    . '</strong> provider for marketplace <strong>' . e($this->name) . '</strong>.</p>'
                    . '<p>Sent at: ' . now()->format('Y-m-d H:i:s') . '</p>'
                );

            $transport->send($email);

            return [
                'success' => true,
                'message' => 'Test email sent successfully to ' . $toEmail
                    . ($usingFallback ? ' (using primary provider as fallback)' : ''),
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * The marketplace's OWN VAT (charged on its commission, insurance fee and
     * services). Not the organizer's ticket VAT, which lives on MarketplaceOrganizer.
     *
     * Stored as `vat_payer` (column) + `settings.tax.vat_rate` and
     * `settings.tax.vat_payer_since` (Y-m-d, in the marketplace timezone).
     * A sale made before `vat_payer_since` carries no VAT.
     */
    public function vatPayerSince(): ?\Carbon\CarbonImmutable
    {
        $since = data_get($this->settings, 'tax.vat_payer_since');
        if (!$since) {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($since, \App\Support\MarketplaceTz::tz($this))->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Whether a sale made at $at (default: now) is subject to the marketplace's VAT. */
    public function isVatPayerAt(\DateTimeInterface|string|null $at = null): bool
    {
        if (!$this->vat_payer) {
            return false;
        }

        $since = $this->vatPayerSince();
        if (!$since) {
            return true;
        }

        $at = $at === null ? \Carbon\CarbonImmutable::now() : \Carbon\CarbonImmutable::parse($at);

        return $at->greaterThanOrEqualTo($since);
    }

    /** VAT rate in percent for a sale made at $at (0 when not a VAT payer then). */
    public function vatRate(\DateTimeInterface|string|null $at = null): float
    {
        if (!$this->isVatPayerAt($at)) {
            return 0.0;
        }

        return (float) data_get($this->settings, 'tax.vat_rate', 21);
    }

    /**
     * VAT added on top of a net amount: ['net', 'vat', 'gross', 'rate'].
     * Rounded once on the total, never per unit.
     */
    public function vatOnNet(float $net, \DateTimeInterface|string|null $at = null): array
    {
        $rate = $this->vatRate($at);
        $net = round($net, 2);
        $vat = $rate > 0 ? round($net * $rate / 100, 2) : 0.0;

        return ['net' => $net, 'vat' => $vat, 'gross' => round($net + $vat, 2), 'rate' => $rate];
    }

    /**
     * Get ticket insurance settings for checkout
     *
     * @return array{
     *     is_enabled: bool,
     *     label: string,
     *     description: string,
     *     price: float,
     *     price_type: string,
     *     price_percentage: float,
     *     apply_to: string,
     *     terms_url: string|null,
     *     show_in_checkout: bool,
     *     pre_checked: bool,
     *     currency: string
     * }|null
     */
    public function getTicketInsuranceSettings(): ?array
    {
        if (!$this->hasMicroservice('ticket-insurance')) {
            return null;
        }

        $settings = $this->getMicroserviceConfig('ticket-insurance');

        if (!$settings || !($settings['is_enabled'] ?? false)) {
            return null;
        }

        return [
            'is_enabled' => true,
            'label' => $settings['label'] ?? 'Taxa de retur',
            'description' => $settings['description'] ?? '',
            'price' => (float) ($settings['price'] ?? 5.00),
            'price_type' => $settings['price_type'] ?? 'fixed',
            'price_percentage' => (float) ($settings['price_percentage'] ?? 5),
            'apply_to' => $settings['apply_to'] ?? 'all',
            'terms_url' => $settings['terms_url'] ?? null,
            'show_in_checkout' => $settings['show_in_checkout'] ?? true,
            'pre_checked' => $settings['pre_checked'] ?? false,
            'currency' => $this->currency ?? 'RON',
        ];
    }

    /**
     * Calculate ticket insurance amount for checkout
     *
     * @param float $orderTotal Total order amount
     * @param bool $hasRefundableTickets Whether order contains refundable tickets
     * @return float|null Insurance amount or null if not applicable
     */
    public function calculateTicketInsuranceAmount(float $orderTotal, bool $hasRefundableTickets = true): ?float
    {
        $settings = $this->getTicketInsuranceSettings();

        if (!$settings) {
            return null;
        }

        // Check if should apply based on refundable tickets setting
        if ($settings['apply_to'] === 'refundable_only' && !$hasRefundableTickets) {
            return null;
        }

        if ($settings['price_type'] === 'percentage') {
            return round($orderTotal * ($settings['price_percentage'] / 100), 2);
        }

        return $settings['price'];
    }

    /**
     * Get the next contract number and increment it
     *
     * @return int The next contract number
     */
    public function getNextContractNumber(): int
    {
        $current = $this->next_contract_number ?? 1;
        $this->update(['next_contract_number' => $current + 1]);
        return $current;
    }

    /**
     * Get the current contract number without incrementing
     *
     * @return int The current contract number
     */
    public function getCurrentContractNumber(): int
    {
        return $this->next_contract_number ?? 1;
    }

    /**
     * Calculate next billing date based on last billing or billing start
     */
    public function calculateNextBillingDate(): ?\Carbon\Carbon
    {
        $cycleDays = $this->billing_cycle_days ?? 30;

        if ($this->last_billing_date) {
            return $this->last_billing_date->copy()->addDays($cycleDays);
        }

        if ($this->billing_starts_at) {
            return $this->billing_starts_at->copy()->addDays($cycleDays);
        }

        return null;
    }

    /**
     * Advance billing cycle after invoicing
     */
    public function advanceBillingCycle(): void
    {
        $this->last_billing_date = $this->next_billing_date ?? now();
        $this->next_billing_date = $this->calculateNextBillingDate();
        $this->save();
    }

    /**
     * Get current billing period start date
     */
    public function getCurrentPeriodStart(): ?\Carbon\Carbon
    {
        if ($this->last_billing_date) {
            return $this->last_billing_date->copy();
        }

        if ($this->billing_starts_at) {
            return $this->billing_starts_at->copy();
        }

        return null;
    }

    /**
     * Get current billing period end date
     */
    public function getCurrentPeriodEnd(): ?\Carbon\Carbon
    {
        return $this->next_billing_date?->copy();
    }

    /**
     * Check if billing is overdue
     */
    public function isBillingOverdue(): bool
    {
        if (!$this->next_billing_date) {
            return false;
        }

        return $this->next_billing_date->isPast();
    }
}
