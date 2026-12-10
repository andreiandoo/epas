<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Organizer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Jobs\SendMarketplaceOrganizerEmailJob;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplaceOrganizerTeamMember;
use App\Models\MarketplaceOrganizerBankAccount;
use App\Models\OrganizerDocument;
use App\Services\Marketplace\AccountPasswordSync;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRules;

class AuthController extends BaseController
{
    /**
     * Register a new organizer
     */
    public function register(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            // Account info
            'email' => 'required|email|max:255',
            'password' => ['required', 'confirmed', PasswordRules::min(8)],
            'name' => 'required|string|max:255',
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'contact_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'phone_country' => 'nullable|string|max:5',
            'description' => 'nullable|string|max:2000',
            'website' => 'nullable|url|max:255',

            // Organizer type
            'person_type' => 'nullable|in:pj,pf',
            'work_mode' => 'nullable|in:exclusive,non_exclusive',
            'organizer_type' => 'nullable|in:agency,promoter,venue,artist,ngo,leisure,other',
            'leisure_template_variant' => 'nullable|in:reserve,aquapark,castle,adventure,camping',

            // Company info (for PJ)
            'company_name' => 'nullable|string|max:255',
            'cui' => 'nullable|string|max:20',
            'company_tax_id' => 'nullable|string|max:50',
            'reg_com' => 'nullable|string|max:100',
            'company_address' => 'nullable|string|max:500',
            'company_city' => 'nullable|string|max:100',
            'company_county' => 'nullable|string|max:100',
            'company_zip' => 'nullable|string|max:20',
            'vat_payer' => 'nullable|boolean',
            'representative_first_name' => 'nullable|string|max:100',
            'representative_last_name' => 'nullable|string|max:100',

            // Guarantor / Personal details
            'guarantor_first_name' => 'nullable|string|max:100',
            'guarantor_last_name' => 'nullable|string|max:100',
            'guarantor_cnp' => 'nullable|string|max:13',
            'guarantor_address' => 'nullable|string|max:255',
            'guarantor_city' => 'nullable|string|max:100',
            'guarantor_id_type' => 'nullable|in:ci,bi',
            'guarantor_id_series' => 'nullable|string|max:2',
            'guarantor_id_number' => 'nullable|string|max:7',
            'guarantor_id_issued_by' => 'nullable|string|max:100',
            'guarantor_id_issued_date' => 'nullable|date',

            // Bank info
            'iban' => 'nullable|string|max:34',
            'bank_name' => 'nullable|string|max:100',
            'account_holder' => 'nullable|string|max:255',
        ]);

        // Check if email already exists for this marketplace
        if (MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->where('email', $validated['email'])
            ->exists()) {
            return $this->error('An account with this email already exists', 422);
        }

        $conflicts = rescue(fn () => app(AccountPasswordSync::class)
            ->conflictingAccounts($client->id, $validated['email'], $validated['password'], 'organizer'), []);
        if ($conflicts) {
            return $this->error(AccountPasswordSync::conflictMessage($conflicts), 422);
        }

        // Build contact name from first_name + last_name if not provided
        $contactName = $validated['contact_name']
            ?? (isset($validated['first_name']) && isset($validated['last_name'])
                ? trim($validated['first_name'] . ' ' . $validated['last_name'])
                : null);

        // Use CUI from either 'cui' or 'company_tax_id' field
        $companyTaxId = $validated['cui'] ?? $validated['company_tax_id'] ?? null;

        // Generate unique slug for this marketplace
        $slug = $this->generateUniqueSlug($validated['name'], $client->id);

        $organizer = MarketplaceOrganizer::create([
            'marketplace_client_id' => $client->id,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'name' => $validated['name'],
            'slug' => $slug,
            'contact_name' => $contactName,
            'phone' => $validated['phone'] ?? null,
            'description' => $validated['description'] ?? null,
            'website' => $validated['website'] ?? null,

            // Organizer type
            'person_type' => $validated['person_type'] ?? null,
            'work_mode' => $validated['work_mode'] ?? null,
            'organizer_type' => $validated['organizer_type'] ?? null,

            // Company info
            'company_name' => $validated['company_name'] ?? null,
            'company_tax_id' => $companyTaxId,
            'company_registration' => $validated['reg_com'] ?? null,
            'company_address' => $validated['company_address'] ?? null,
            'company_city' => $validated['company_city'] ?? null,
            'company_county' => $validated['company_county'] ?? null,
            'company_zip' => $validated['company_zip'] ?? null,
            'vat_payer' => $validated['vat_payer'] ?? false,
            'representative_first_name' => $validated['representative_first_name'] ?? null,
            'representative_last_name' => $validated['representative_last_name'] ?? null,

            // Guarantor info
            'guarantor_first_name' => $validated['guarantor_first_name'] ?? null,
            'guarantor_last_name' => $validated['guarantor_last_name'] ?? null,
            'guarantor_cnp' => $validated['guarantor_cnp'] ?? null,
            'guarantor_address' => $validated['guarantor_address'] ?? null,
            'guarantor_city' => $validated['guarantor_city'] ?? null,
            'guarantor_id_type' => $validated['guarantor_id_type'] ?? null,
            'guarantor_id_series' => isset($validated['guarantor_id_series']) ? strtoupper($validated['guarantor_id_series']) : null,
            'guarantor_id_number' => $validated['guarantor_id_number'] ?? null,
            'guarantor_id_issued_by' => $validated['guarantor_id_issued_by'] ?? null,
            'guarantor_id_issued_date' => $validated['guarantor_id_issued_date'] ?? null,

            'status' => 'pending', // Requires approval

            // Commercial terms decided by a trusted caller (the bilete.online venue signup sets them from the
            // "other sales channels" answer); never read from the request body, so a sign-up form can't pick them.
            ...array_intersect_key((array) $request->attributes->get('operator_terms', []), array_flip([
                'commission_rate', 'default_commission_mode', 'fixed_commission_default', 'commission_use_floor',
                'test_pos_enabled', 'invoice_due_days', 'settings', 'service_settings',
            ])),
        ]);

        // Generate API key for the organizer
        $organizer->generateApiKey();

        // Create bank account if IBAN provided
        if (!empty($validated['iban'])) {
            MarketplaceOrganizerBankAccount::create([
                'marketplace_organizer_id' => $organizer->id,
                'bank_name' => $validated['bank_name'] ?? 'Unknown',
                'iban' => strtoupper($validated['iban']),
                'account_holder' => $validated['account_holder'] ?? $validated['name'],
                'is_primary' => true,
            ]);
        }

        // Generate the organizer contract from the marketplace's
        // organizer_contract tax template so it's immediately available under
        // /organizator/setari#contract. Self-contained (own try/catch) — a
        // failure here never breaks registration; the admin-verify path
        // (MarketplaceOrganizerObserver) regenerates it later if needed.
        app(\App\Services\OrganizerContractService::class)->generate($organizer);

        // Send verification email via marketplace transport
        $verificationToken = $organizer->generateEmailVerificationToken();
        try {
            $this->sendOrganizerVerificationEmail($client, $organizer, $verificationToken);
        } catch (\Throwable $e) {
            \Log::channel('marketplace')->warning('Failed to send organizer verification email', [
                'organizer_id' => $organizer->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Send welcome/confirmation email immediately
        SendMarketplaceOrganizerEmailJob::dispatch(
            $client->id,
            $organizer->id,
            'Bine ai venit la {{marketplace_name}}!',
            $this->getWelcomeEmailBody()
        );

        // Send document upload reminder email with 1 minute delay
        SendMarketplaceOrganizerEmailJob::dispatch(
            $client->id,
            $organizer->id,
            'Important: Incarca documentele necesare pentru activarea contului',
            $this->getDocumentReminderEmailBody()
        )->delay(now()->addMinute());

        // Generate token
        $token = $organizer->createToken('organizer-api')->plainTextToken;

        return $this->success([
            'organizer' => $this->formatOrganizer($organizer),
            'token' => $token,
            'requires_verification' => true,
            'message' => 'Registration successful. Please verify your email. Your account will then be pending approval.',
        ], 'Registration successful', 201);
    }

    /**
     * Login an organizer or team member
     */
    public function login(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // Normalize email: trim whitespace and lowercase. Mobile keyboards
        // (iOS Safari in particular) auto-capitalize the first letter and
        // sometimes add a trailing space, which otherwise makes a valid
        // login fail with "Invalid credentials".
        $email = mb_strtolower(trim($validated['email']));

        // First try organizer login
        $organizer = MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($organizer && Hash::check($validated['password'], $organizer->password)) {
            if ($organizer->isSuspended()) {
                return $this->error('Your account has been suspended', 403);
            }

            $token = $organizer->createToken('organizer-api')->plainTextToken;

            return $this->success([
                'organizer' => $this->formatOrganizer($organizer),
                'token' => $token,
            ], 'Login successful');
        }

        // Try team member login — find ALL active team memberships for this email
        // (user may be on multiple organizers' teams with the same email+password)
        $teamMembers = MarketplaceOrganizerTeamMember::with('organizer')
            ->whereHas('organizer', function ($q) use ($client) {
                $q->where('marketplace_client_id', $client->id);
            })
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('status', 'active')
            ->whereNotNull('password')
            ->get();

        // Find the first one whose password matches
        $authenticatedMember = $teamMembers->first(function ($tm) use ($validated) {
            return Hash::check($validated['password'], $tm->password);
        });

        if ($authenticatedMember) {
            $organizer = $authenticatedMember->organizer;

            if ($organizer->isSuspended()) {
                return $this->error('Your account has been suspended', 403);
            }

            // Create token on parent organizer with team member identifier
            $token = $organizer->createToken('team-member-' . $authenticatedMember->id)->plainTextToken;

            $organizerData = $this->formatOrganizer($organizer);
            $organizerData['team_member'] = [
                'id' => (string) $authenticatedMember->id,
                'name' => $authenticatedMember->name,
                'email' => $authenticatedMember->email,
                'role' => $authenticatedMember->role,
                'leisure_role' => $authenticatedMember->leisure_role,
                'permissions' => $authenticatedMember->getEffectivePermissions(),
            ];

            // Build list of all organizers this user has access to (team memberships
            // where the password matches — typically all, since we sync passwords).
            $availableOrganizers = $teamMembers
                ->filter(fn ($tm) => Hash::check($validated['password'], $tm->password))
                ->map(fn ($tm) => [
                    'organizer_id' => (string) $tm->organizer->id,
                    'team_member_id' => (string) $tm->id,
                    'name' => $tm->organizer->name,
                    'logo' => $tm->organizer->logo_url,
                    'role' => $tm->role,
                    'is_current' => $tm->id === $authenticatedMember->id,
                ])
                ->values()
                ->toArray();

            return $this->success([
                'organizer' => $organizerData,
                'token' => $token,
                'available_organizers' => $availableOrganizers,
            ], 'Login successful');
        }

        // Log failed login for forensic auditing. Single-line entry on the
        // existing 'security' channel (daily rotation, 90-day retention).
        // Captures user-agent so mobile-app failures can be told apart from
        // ambilet.ro/web failures going forward.
        try {
            \Illuminate\Support\Facades\Log::channel('security')->info('organizer login failed', [
                'client_id' => $client->id,
                'email' => $email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'reason' => $organizer
                    ? 'organizer_pw_mismatch'
                    : ($teamMembers->isNotEmpty() ? 'team_member_pw_mismatch' : 'email_not_found'),
                'team_member_candidates' => $teamMembers->count(),
            ]);
        } catch (\Throwable $e) {
            // Logging must never block the auth response.
        }

        return $this->error('Invalid credentials', 401);
    }

    /**
     * Switch to another organizer the team member has access to.
     * Requires an existing valid token. Issues a new token for the target organizer
     * and revokes the current one.
     */
    public function switchOrganizer(Request $request): JsonResponse
    {
        $currentOrganizer = $request->user();

        if (!$currentOrganizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'organizer_id' => 'required|integer',
        ]);

        // Only team member tokens can switch — owners are tied to their org
        $tokenName = $request->user()->currentAccessToken()->name ?? '';
        if (!str_starts_with($tokenName, 'team-member-')) {
            return $this->error('Only team members can switch organizers', 403);
        }

        $currentMemberId = (int) str_replace('team-member-', '', $tokenName);
        $currentMember = MarketplaceOrganizerTeamMember::find($currentMemberId);

        if (!$currentMember) {
            return $this->error('Team member not found', 404);
        }

        // Find the target team membership: same email, requested organizer, active
        $targetMember = MarketplaceOrganizerTeamMember::with('organizer')
            ->whereHas('organizer', fn ($q) => $q->where('marketplace_client_id', $currentOrganizer->marketplace_client_id))
            ->where('email', $currentMember->email)
            ->where('marketplace_organizer_id', $validated['organizer_id'])
            ->where('status', 'active')
            ->first();

        if (!$targetMember) {
            return $this->error('You do not have access to this organizer', 403);
        }

        $targetOrganizer = $targetMember->organizer;

        if ($targetOrganizer->isSuspended()) {
            return $this->error('The target organizer account has been suspended', 403);
        }

        // Revoke current token and issue a new one for the target organizer
        $request->user()->currentAccessToken()->delete();
        $token = $targetOrganizer->createToken('team-member-' . $targetMember->id)->plainTextToken;

        $organizerData = $this->formatOrganizer($targetOrganizer);
        $organizerData['team_member'] = [
            'id' => (string) $targetMember->id,
            'name' => $targetMember->name,
            'email' => $targetMember->email,
            'role' => $targetMember->role,
            'leisure_role' => $targetMember->leisure_role,
            'permissions' => $targetMember->getEffectivePermissions(),
        ];

        return $this->success([
            'organizer' => $organizerData,
            'token' => $token,
        ], 'Organizer switched');
    }

    /**
     * Logout (revoke token)
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success(null, 'Logged out successfully');
    }

    /**
     * Get current organizer
     */
    public function me(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $organizerData = $this->formatOrganizer($organizer);
        $availableOrganizers = [];

        // Check if this is a team member token
        $tokenName = $request->user()->currentAccessToken()->name ?? '';
        if (str_starts_with($tokenName, 'team-member-')) {
            $memberId = (int) str_replace('team-member-', '', $tokenName);
            $teamMember = MarketplaceOrganizerTeamMember::find($memberId);
            if ($teamMember && $teamMember->marketplace_organizer_id === $organizer->id) {
                $organizerData['team_member'] = [
                    'id' => (string) $teamMember->id,
                    'name' => $teamMember->name,
                    'email' => $teamMember->email,
                    'role' => $teamMember->role,
                    'leisure_role' => $teamMember->leisure_role,
                    'permissions' => $teamMember->getEffectivePermissions(),
                ];

                // Load all other active team memberships for this email
                $availableOrganizers = MarketplaceOrganizerTeamMember::with('organizer')
                    ->whereHas('organizer', fn ($q) => $q->where('marketplace_client_id', $organizer->marketplace_client_id))
                    ->where('email', $teamMember->email)
                    ->where('status', 'active')
                    ->whereNotNull('password')
                    ->get()
                    ->map(fn ($tm) => [
                        'organizer_id' => (string) $tm->organizer->id,
                        'team_member_id' => (string) $tm->id,
                        'name' => $tm->organizer->name,
                        'logo' => $tm->organizer->logo_url,
                        'role' => $tm->role,
                        'is_current' => $tm->id === $teamMember->id,
                    ])
                    ->values()
                    ->toArray();
            }
        }

        return $this->success([
            'organizer' => $organizerData,
            'available_organizers' => $availableOrganizers,
        ]);
    }

    /**
     * Update profile
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'company_name' => 'nullable|string|max:255',
            'company_tax_id' => 'nullable|string|max:50',
            'company_registration' => 'nullable|string|max:100',
            'company_address' => 'nullable|string|max:500',
            'company_city' => 'nullable|string|max:100',
            'company_county' => 'nullable|string|max:100',
            'company_zip' => 'nullable|string|max:20',
            // A doua societate emitenta (leisure_venue)
            'has_secondary_issuer' => 'nullable|boolean',
            'secondary_company_name' => 'nullable|string|max:255',
            'secondary_company_tax_id' => 'nullable|string|max:50',
            'secondary_company_registration' => 'nullable|string|max:100',
            'secondary_company_address' => 'nullable|string|max:500',
            'secondary_company_city' => 'nullable|string|max:100',
            'secondary_company_county' => 'nullable|string|max:100',
            'secondary_company_zip' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:2000',
            'website' => 'nullable|url|max:255',
            'social_links' => 'nullable|array',
            // Activities module: the currency the operator sells in
            'currency' => ['sometimes', 'nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Activities\ActivityCurrency::CHOICES))],
        ]);

        if (array_key_exists('currency', $validated)) {
            if (! \App\Services\Activities\ActivityCurrency::ready()) {
                unset($validated['currency']);
            } elseif (strtoupper((string) $validated['currency']) !== strtoupper((string) $organizer->currency)) {
                // Prices are not converted when the currency changes, so the operator can choose it himself only
                // before he has prices on sale; afterwards the marketplace changes it for him.
                $hasPrices = \Illuminate\Support\Facades\DB::table('activity_variants')
                    ->join('activities', 'activities.id', '=', 'activity_variants.activity_id')
                    ->where('activities.marketplace_organizer_id', $organizer->id)
                    ->whereNull('activity_variants.deleted_at')
                    ->where('activity_variants.price_cents', '>', 0)
                    ->exists();
                if ($hasPrices) {
                    return $this->error('The selling currency cannot be changed once prices are set. Please contact support.', 422);
                }
                $validated['currency'] = $validated['currency'] ? strtoupper($validated['currency']) : null;
            }
        }

        $organizer->update($validated);

        return $this->success([
            'organizer' => $this->formatOrganizer($organizer->fresh()),
        ], 'Profile updated');
    }

    /**
     * Update organizer settings (merge into existing settings JSON)
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'settings' => 'required|array',
        ]);

        // embed_domains is a list of sites (one organizer can sell on several);
        // keep it a clean list of strings, without duplicates
        if (array_key_exists('embed_domains', $validated['settings'])) {
            $domains = [];
            foreach ((array) $validated['settings']['embed_domains'] as $d) {
                $d = is_string($d) ? rtrim(trim($d), '/') : '';
                if ($d !== '' && strlen($d) <= 255 && !in_array(strtolower($d), array_map('strtolower', $domains), true)) {
                    $domains[] = $d;
                }
            }
            $validated['settings']['embed_domains'] = array_slice($domains, 0, 20);
        }

        // Organizatorii asociați se setează doar din admin: altfel oricine ar
        // putea vinde pe site-ul lui evenimentele altui organizator
        unset($validated['settings']['linked_organizer_ids']);
        // Adresa la care pleacă notificările despre abonamentele vândute: tot doar din admin
        unset($validated['settings']['site_sync_passes_url']);

        // Merge new settings into existing (don't replace)
        $existingSettings = $organizer->settings ?? [];
        $newSettings = array_merge($existingSettings, $validated['settings']);
        $organizer->update(['settings' => $newSettings]);

        return $this->success([
            'organizer' => $this->formatOrganizer($organizer->fresh()),
        ], 'Settings updated');
    }

    /**
     * Toggle mobile-only feature flags (POS Card prin NFC etc.) from the
     * mobile app's Settings screen. Writes to service_settings — separate
     * column from `settings` (widget) so the toggles don't bleed into the
     * embeddable widget config.
     */
    public function updateMobileSettings(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'card_nfc_enabled' => 'nullable|boolean',
        ]);

        $existing = $organizer->service_settings ?? [];
        if (array_key_exists('card_nfc_enabled', $validated)) {
            $existing['mobile_card_nfc_enabled'] = (bool) $validated['card_nfc_enabled'];
        }
        $organizer->update(['service_settings' => $existing]);

        return $this->success([
            'organizer' => $this->formatOrganizer($organizer->fresh()),
        ], 'Mobile settings updated');
    }

    /**
     * Upload a widget image (logo, hero, background)
     */
    public function uploadWidgetImage(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp,svg|max:5120',
            'type' => 'required|string|in:logo,hero,background',
        ]);

        $clientId = $organizer->marketplace_client_id;
        $type = $request->input('type');

        // Delete old image if exists in widget_config
        $settings = $organizer->settings ?? [];
        $widgetConfig = $settings['widget_config'] ?? [];
        $fieldMap = ['logo' => 'logo', 'hero' => 'hero_image', 'background' => 'bg_image'];
        $field = $fieldMap[$type] ?? $type;

        $oldPath = $widgetConfig[$field] ?? '';
        if ($oldPath && !\Illuminate\Support\Str::startsWith($oldPath, 'http') && \Illuminate\Support\Facades\Storage::disk('public')->exists($oldPath)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPath);
        }

        // Store new image
        $path = $request->file('image')->store(
            "marketplace/{$clientId}/organizers/{$organizer->id}/widget",
            'public'
        );

        // Update widget_config
        $widgetConfig[$field] = \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        $settings['widget_config'] = $widgetConfig;
        $organizer->update(['settings' => $settings]);

        return $this->success([
            'url' => \Illuminate\Support\Facades\Storage::disk('public')->url($path),
            'field' => $field,
        ], 'Image uploaded');
    }

    /**
     * Update password
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', PasswordRules::min(8)],
        ]);

        if (!Hash::check($validated['current_password'], $organizer->password)) {
            return $this->error('Current password is incorrect', 422);
        }

        $organizer->update([
            'password' => Hash::make($validated['password']),
        ]);

        $linked = rescue(fn () => app(AccountPasswordSync::class)->applyToMatching(
            $organizer->marketplace_client_id,
            $organizer->email,
            $validated['current_password'],
            $validated['password'],
            $organizer
        ), ['updated' => [], 'different' => []]);

        return $this->success([
            'linked_accounts' => $linked,
            'notice' => AccountPasswordSync::changeNotice($linked),
        ], 'Password updated');
    }

    /**
     * Update payout details
     */
    public function updatePayoutDetails(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'bank_name' => 'required|string|max:255',
            'iban' => 'required|string|max:50',
            'swift' => 'nullable|string|max:20',
            'account_holder' => 'required|string|max:255',
        ]);

        $organizer->update([
            'payout_details' => $validated,
        ]);

        return $this->success(null, 'Payout details updated');
    }

    /**
     * Send password reset link
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $organizer = MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->where('email', $validated['email'])
            ->first();

        // Always return success to prevent email enumeration
        if (!$organizer) {
            return $this->success(null, 'If an account exists with this email, you will receive a password reset link.');
        }

        // Delete any existing tokens
        DB::table('marketplace_password_resets')
            ->where('email', $organizer->email)
            ->where('type', 'organizer')
            ->where('marketplace_client_id', $client->id)
            ->delete();

        // Create new token
        $token = Str::random(64);
        DB::table('marketplace_password_resets')->insert([
            'email' => $organizer->email,
            'type' => 'organizer',
            'marketplace_client_id' => $client->id,
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        // Send password reset email via marketplace transport
        $this->sendOrganizerPasswordResetEmail($client, $organizer, $token);

        return $this->success(null, 'If an account exists with this email, you will receive a password reset link.');
    }

    /**
     * Reset password with token
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => ['required', 'confirmed', PasswordRules::min(8)],
        ]);

        // Find all reset records for this email (an organizer can have both
        // a normal 'organizer' token and a 'bulk_organizer' token at the same
        // time). Match the submitted token's hash against each one — picking
        // the first row would otherwise reject valid bulk-reset links.
        $records = DB::table('marketplace_password_resets')
            ->where('email', $validated['email'])
            ->whereIn('type', ['organizer', 'bulk_organizer'])
            ->where('marketplace_client_id', $client->id)
            ->orderByDesc('created_at')
            ->get();

        if ($records->isEmpty()) {
            return $this->error('Invalid or expired reset token', 400);
        }

        $record = null;
        foreach ($records as $candidate) {
            if (Hash::check($validated['token'], $candidate->token)) {
                $record = $candidate;
                break;
            }
        }

        if (!$record) {
            return $this->error('Invalid or expired reset token', 400);
        }

        // Check if token is expired — bulk tokens get 7 days, normal tokens 60 minutes
        $isBulkToken = str_starts_with($record->type, 'bulk_');
        $maxMinutes = $isBulkToken ? 10080 : 60;
        // Carbon 3 returns signed minutes; use abs() so an "in the past" token
        // doesn't read as a huge negative number that bypasses the check.
        if (abs(now()->diffInMinutes($record->created_at)) > $maxMinutes) {
            DB::table('marketplace_password_resets')->where('id', $record->id)->delete();
            return $this->error('Reset token has expired', 400);
        }

        // Find and update organizer
        $organizer = MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->where('email', $validated['email'])
            ->first();

        if (!$organizer) {
            return $this->error('Account not found', 404);
        }

        $organizer->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Delete the reset record
        DB::table('marketplace_password_resets')->where('id', $record->id)->delete();

        // Revoke all tokens
        $organizer->tokens()->delete();

        // The reset link proves the email, so client / venue accounts with it get the same password
        $linkedUpdated = rescue(fn () => app(AccountPasswordSync::class)
            ->applyToAll($client->id, $organizer->email, $validated['password'], $organizer, true), []);

        return $this->success(['linked_accounts_updated' => $linkedUpdated], 'Password has been reset successfully. Please login with your new password.');
    }

    /**
     * Verify email with token
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
        ]);

        $organizer = MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->where('email', $validated['email'])
            ->first();

        if (!$organizer) {
            return $this->error('Account not found', 404);
        }

        if ($organizer->isEmailVerified()) {
            return $this->success(null, 'Email is already verified');
        }

        if (!$organizer->verifyEmailWithToken($validated['token'])) {
            if ($organizer->isVerificationTokenExpired()) {
                return $this->error('Verification link has expired. Please request a new one.', 400);
            }
            return $this->error('Invalid verification token', 400);
        }

        return $this->success([
            'organizer' => $this->formatOrganizer($organizer->fresh()),
        ], 'Email verified successfully');
    }

    /**
     * Resend verification email
     */
    public function resendVerification(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $organizer = MarketplaceOrganizer::where('marketplace_client_id', $client->id)
            ->where('email', $validated['email'])
            ->first();

        // Always return success to prevent email enumeration
        if (!$organizer) {
            return $this->success(null, 'If an account exists with this email, a verification link will be sent.');
        }

        if ($organizer->isEmailVerified()) {
            return $this->success(null, 'Email is already verified');
        }

        if (!$organizer->canResendVerification()) {
            return $this->error('Please wait before requesting another verification email', 429);
        }

        $verificationToken = $organizer->generateEmailVerificationToken();
        try {
            $this->sendOrganizerVerificationEmail($client, $organizer, $verificationToken);
        } catch (\Throwable $e) {
            \Log::channel('marketplace')->warning('Failed to resend organizer verification email', [
                'organizer_id' => $organizer->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $this->success(null, 'Verification email sent');
    }

    /**
     * Verify CUI via ANAF
     */
    public function verifyCui(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cui' => 'required|string|max:20',
        ]);

        $anafService = app(\App\Services\AnafService::class);
        $result = $anafService->lookupByCui($validated['cui']);

        if (!$result) {
            return $this->error('CUI invalid sau nu a putut fi verificat', 422);
        }

        return $this->success([
            'company_name' => $result['company_name'] ?? null,
            'reg_com' => $result['reg_com'] ?? null,
            'address' => $result['address'] ?? null,
            'city' => $result['city'] ?? null,
            'county' => $result['state'] ?? null,
            'vat_payer' => $result['vat_payer'] ?? false,
            'is_active' => $result['is_active'] ?? false,
        ], 'Date verificate cu succes');
    }

    /**
     * Get contract/commission info
     */
    public function contract(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        // Check if an organizer contract exists
        $contract = OrganizerDocument::where('marketplace_organizer_id', $organizer->id)
            ->where('document_type', 'organizer_contract')
            ->latest('issued_at')
            ->first();

        $payload = [
            'commission_rate' => $organizer->getEffectiveCommissionRate(),
            'commission_mode' => $organizer->getEffectiveCommissionMode(),
            // Minimul per bilet se aplică doar când e activ „calcul cu floor” pe organizator.
            'commission_floor' => $organizer->commission_use_floor && (float) $organizer->fixed_commission_default > 0
                ? (float) $organizer->fixed_commission_default
                : null,
            'work_mode' => $organizer->work_mode,
            'terms' => [
                'Comisionul se aplica doar biletelor vandute',
                'Plata comisionului se face automat la procesarea platilor',
                'Nu exista costuri fixe sau abonamente lunare',
                'Decontarea se face in maxim 7 zile lucratoare dupa eveniment',
            ],
            'has_contract' => $contract !== null,
            'contract' => $contract ? [
                'id' => $contract->id,
                'title' => $contract->title,
                'issued_at' => $contract->issued_at?->toIso8601String(),
                'download_url' => url('storage/' . $contract->file_path),
            ] : null,
            'signature_required' => $organizer->isContractSignatureRequired(),
            'documents' => [
                'id_card' => $organizer->id_card_document ? url('storage/' . $organizer->id_card_document) : null,
                'cui' => $organizer->cui_document ? url('storage/' . $organizer->cui_document) : null,
            ],
            // Signing state — drives the onboarding signature step + the gate.
            'is_signed' => $organizer->hasSignedContract(),
            'signed_at' => $organizer->contract_signed_at?->toIso8601String(),
        ];

        // bilete.online (activities module) only: that marketplace does not do
        // payouts — the commission on POS takings is invoiced once a month, so
        // the operator's account page shows the due date of that invoice. Added
        // behind the microservice so every other marketplace (Ambilet) keeps a
        // byte-for-byte identical response.
        $marketplace = $organizer->marketplaceClient;
        if ($marketplace && $marketplace->hasMicroservice('activities-module')) {
            $payload['invoice_due_days'] = (int) ($organizer->invoice_due_days
                ?? ($marketplace->settings['invoice_due_days'] ?? 5));
            // the least the commission can be, per ticket sold — the account pages state it, so it must be the real one
            $payload['commission_floor'] = \App\Services\Activities\ActivityCommission::floor($organizer, \App\Services\Activities\ActivityCurrency::chosen($organizer));
        }

        return $this->success($payload);
    }

    /**
     * Apply the organizer's drawn e-signature (SES) to their contract and get
     * back the final signed PDF. Same token auth as the rest of this controller.
     */
    public function signContract(Request $request): JsonResponse
    {
        $organizer = $request->user();
        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'signature' => 'required|string',
            'agreement' => 'required|accepted',
        ]);

        // Already signed — idempotent, don't re-render or overwrite.
        if ($organizer->hasSignedContract()) {
            return $this->success([
                'already_signed' => true,
                'signed_at' => $organizer->contract_signed_at?->toIso8601String(),
            ]);
        }

        $document = app(\App\Services\OrganizerContractService::class)->signContract(
            $organizer,
            $validated['signature'],
            [
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'agreement' => 'Am citit și sunt de acord cu termenii contractului.',
            ],
        );

        if (!$document) {
            return $this->error('Nu am putut procesa semnătura. Încearcă din nou.', 422);
        }

        return $this->success([
            'signed' => true,
            'signed_at' => $organizer->fresh()->contract_signed_at?->toIso8601String(),
            'contract' => [
                'id' => $document->id,
                'title' => $document->title,
                'download_url' => $document->download_url,
            ],
        ]);
    }

    /**
     * Download organizer contract
     */
    public function downloadContract(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $contract = OrganizerDocument::where('marketplace_organizer_id', $organizer->id)
            ->where('document_type', 'organizer_contract')
            ->latest('issued_at')
            ->first();

        if (!$contract || !$contract->file_path) {
            return $this->error('Contract not found', 404);
        }

        return $this->success([
            'url' => $contract->download_url,
            'filename' => $contract->file_name,
        ]);
    }

    /**
     * Upload organizer document (ID card or CUI)
     */
    public function uploadDocument(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'type' => 'required|in:id_card,cui_document',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120', // 5MB max
        ]);

        $file = $request->file('file');
        $type = $validated['type'];

        // Store the file
        $path = $file->store(
            "organizer-documents/{$organizer->id}",
            'public'
        );

        // Update organizer with document path
        $fieldName = $type === 'id_card' ? 'id_card_document' : 'cui_document';

        // Delete old file if exists
        $oldPath = $organizer->{$fieldName};
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $organizer->update([$fieldName => $path]);

        // Refresh the organizer to get updated document paths
        $organizer->refresh();

        // Check if both documents are now uploaded - if so, set verified_at to trigger contract generation
        if ($organizer->id_card_document && $organizer->cui_document && !$organizer->verified_at) {
            $organizer->update(['verified_at' => now()]);

            // The MarketplaceOrganizerObserver will automatically generate the contract
            // when verified_at changes from null to a value
        }

        return $this->success([
            'path' => $path,
            'url' => url('storage/' . $path),
            'type' => $type,
            'both_documents_uploaded' => $organizer->id_card_document && $organizer->cui_document,
            'contract_generation_triggered' => $organizer->id_card_document && $organizer->cui_document && $organizer->verified_at,
        ], 'Document uploaded successfully');
    }

    /**
     * Get organizer's API key
     */
    public function getApiKey(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        // Generate if not exists
        if (!$organizer->hasApiKey()) {
            $organizer->generateApiKey();
            $organizer->refresh();
        }

        return $this->success([
            'api_key' => $organizer->api_key,
            'masked_key' => $organizer->getMaskedApiKey(),
            'created_at' => $organizer->updated_at->toIso8601String(),
        ], 'API key retrieved');
    }

    /**
     * Regenerate organizer's API key
     */
    public function regenerateApiKey(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $newKey = $organizer->regenerateApiKey();

        return $this->success([
            'api_key' => $newKey,
            'masked_key' => $organizer->getMaskedApiKey(),
            'regenerated_at' => now()->toIso8601String(),
        ], 'API key regenerated successfully. Please update your integrations with the new key.');
    }

    // =========================================
    // Bank Accounts
    // =========================================

    /**
     * Get organizer's bank accounts
     */
    public function getBankAccounts(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $accounts = $organizer->bankAccounts()->orderByDesc('is_primary')->orderBy('created_at')->get();

        return $this->success([
            'accounts' => $accounts->map(fn ($a) => [
                'id' => $a->id,
                'bank' => $a->bank_name,
                'iban' => $a->iban,
                'holder' => $a->account_holder,
                'issuing_company' => $a->issuing_company ?? 'primary',
                'is_primary' => $a->is_primary,
                'created_at' => $a->created_at->toIso8601String(),
            ])->toArray(),
        ]);
    }

    /**
     * Add a new bank account
     */
    public function addBankAccount(Request $request): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $validated = $request->validate([
            'bank' => 'required|string|max:100',
            'iban' => 'required|string|max:34|regex:/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/',
            'holder' => 'required|string|max:255',
            'issuing_company' => 'nullable|in:primary,secondary',
        ]);

        // Check if IBAN already exists for this organizer
        if ($organizer->bankAccounts()->where('iban', $validated['iban'])->exists()) {
            return $this->error('Acest IBAN este deja adaugat', 422);
        }

        // Check limit (max 5 accounts per organizer)
        if ($organizer->bankAccounts()->count() >= 5) {
            return $this->error('Numarul maxim de conturi bancare este 5', 422);
        }

        $isFirst = $organizer->bankAccounts()->count() === 0;

        $account = MarketplaceOrganizerBankAccount::create([
            'marketplace_organizer_id' => $organizer->id,
            'bank_name' => $validated['bank'],
            'iban' => strtoupper($validated['iban']),
            'account_holder' => $validated['holder'],
            'issuing_company' => $validated['issuing_company'] ?? 'primary',
            'is_primary' => $isFirst, // First account is automatically primary
        ]);

        return $this->success([
            'account' => [
                'id' => $account->id,
                'bank' => $account->bank_name,
                'iban' => $account->iban,
                'holder' => $account->account_holder,
                'issuing_company' => $account->issuing_company,
                'is_primary' => $account->is_primary,
                'created_at' => $account->created_at->toIso8601String(),
            ],
        ], 'Contul bancar a fost adaugat');
    }

    /**
     * Update existing bank account (issuing_company change, primarily)
     */
    public function updateBankAccount(Request $request, int $accountId): JsonResponse
    {
        $organizer = $request->user();
        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }
        $account = $organizer->bankAccounts()->find($accountId);
        if (!$account) return $this->error('Contul bancar nu a fost gasit', 404);

        $validated = $request->validate([
            'bank' => 'nullable|string|max:100',
            'holder' => 'nullable|string|max:255',
            'issuing_company' => 'nullable|in:primary,secondary',
        ]);

        if (isset($validated['bank'])) $account->bank_name = $validated['bank'];
        if (isset($validated['holder'])) $account->account_holder = $validated['holder'];
        if (isset($validated['issuing_company'])) $account->issuing_company = $validated['issuing_company'];
        $account->save();

        return $this->success([
            'account' => [
                'id' => $account->id,
                'bank' => $account->bank_name,
                'iban' => $account->iban,
                'holder' => $account->account_holder,
                'issuing_company' => $account->issuing_company,
                'is_primary' => $account->is_primary,
            ],
        ], 'Cont bancar actualizat');
    }

    /**
     * Delete a bank account
     */
    public function deleteBankAccount(Request $request, int $accountId): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $account = $organizer->bankAccounts()->find($accountId);

        if (!$account) {
            return $this->error('Contul bancar nu a fost gasit', 404);
        }

        $wasPrimary = $account->is_primary;
        $account->delete();

        // If deleted account was primary, set the first remaining as primary
        if ($wasPrimary) {
            $newPrimary = $organizer->bankAccounts()->first();
            if ($newPrimary) {
                $newPrimary->update(['is_primary' => true]);
            }
        }

        return $this->success(null, 'Contul bancar a fost sters');
    }

    /**
     * Set a bank account as primary
     */
    public function setPrimaryBankAccount(Request $request, int $accountId): JsonResponse
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            return $this->error('Unauthorized', 401);
        }

        $account = $organizer->bankAccounts()->find($accountId);

        if (!$account) {
            return $this->error('Contul bancar nu a fost gasit', 404);
        }

        $account->setAsPrimary();

        return $this->success(null, 'Contul bancar a fost setat ca principal');
    }

    /**
     * Format organizer for response
     */
    protected function formatOrganizer(MarketplaceOrganizer $organizer): array
    {
        return [
            'id' => $organizer->id,
            'email' => $organizer->email,
            'name' => $organizer->name,
            'slug' => $organizer->slug,
            'contact_name' => $organizer->contact_name,
            'phone' => $organizer->phone,
            'logo' => $organizer->logo_url,
            'description' => $organizer->description,
            'website' => $organizer->website,
            'social_links' => $organizer->social_links,

            // Organizer type
            'person_type' => $organizer->person_type,
            'work_mode' => $organizer->work_mode,
            'organizer_type' => $organizer->organizer_type,
            'leisure_template_variant' => $organizer->leisure_template_variant,

            // Company info
            'company_name' => $organizer->company_name,
            'company_tax_id' => $organizer->company_tax_id,
            'company_registration' => $organizer->company_registration,
            'company_address' => $organizer->company_address,
            'company_city' => $organizer->company_city,
            'company_county' => $organizer->company_county,
            'company_zip' => $organizer->company_zip,
            'vat_payer' => (bool) $organizer->vat_payer,
            'representative_first_name' => $organizer->representative_first_name,
            'representative_last_name' => $organizer->representative_last_name,

            // A doua societate emitenta (leisure_venue split)
            'has_secondary_issuer' => (bool) $organizer->has_secondary_issuer,
            'secondary_company_name' => $organizer->secondary_company_name,
            'secondary_company_tax_id' => $organizer->secondary_company_tax_id,
            'secondary_company_registration' => $organizer->secondary_company_registration,
            'secondary_company_address' => $organizer->secondary_company_address,
            'secondary_company_city' => $organizer->secondary_company_city,
            'secondary_company_county' => $organizer->secondary_company_county,
            'secondary_company_zip' => $organizer->secondary_company_zip,

            // Guarantor info
            'guarantor_first_name' => $organizer->guarantor_first_name,
            'guarantor_last_name' => $organizer->guarantor_last_name,
            'guarantor_cnp' => $organizer->guarantor_cnp,
            'guarantor_address' => $organizer->guarantor_address,
            'guarantor_city' => $organizer->guarantor_city,
            'guarantor_id_type' => $organizer->guarantor_id_type,
            'guarantor_id_series' => $organizer->guarantor_id_series,
            'guarantor_id_number' => $organizer->guarantor_id_number,
            'guarantor_id_issued_by' => $organizer->guarantor_id_issued_by,
            'guarantor_id_issued_date' => $organizer->guarantor_id_issued_date?->format('Y-m-d'),

            'status' => $organizer->status,
            'is_verified' => $organizer->isVerified(),
            'commission_rate' => $organizer->getEffectiveCommissionRate(),
            'commission_mode' => $organizer->getEffectiveCommissionMode(),
            // the currency the operator sells in (his own choice, else the marketplace's)
            'currency' => \App\Services\Activities\ActivityCurrency::forOrganizer($organizer),
            'stats' => [
                'total_events' => $organizer->total_events,
                'total_tickets_sold' => $organizer->total_tickets_sold,
                'total_revenue' => $organizer->total_revenue,
            ],
            'balance' => [
                'available' => (float) $organizer->available_balance,
                'pending' => (float) $organizer->pending_balance,
                'total_paid_out' => (float) $organizer->total_paid_out,
            ],
            'has_payout_details' => !empty($organizer->payout_details),
            'can_request_payout' => $organizer->hasMinimumPayoutBalance()
                && !$organizer->hasPendingPayout()
                && !empty($organizer->payout_details),
            'has_api_key' => $organizer->hasApiKey(),
            'api_key_masked' => $organizer->getMaskedApiKey(),
            'created_at' => $organizer->created_at->toIso8601String(),

            // Widget settings
            'settings' => [
                'widget_enabled' => (bool) ($organizer->settings['widget_enabled'] ?? false),
                'embed_domains' => $organizer->settings['embed_domains'] ?? [],
                'widget_config' => $organizer->settings['widget_config'] ?? [],
                'widget_terms' => $organizer->settings['widget_terms'] ?? '',
                'widget_privacy' => $organizer->settings['widget_privacy'] ?? '',
                'widget_tracking_ga_id' => $organizer->settings['widget_tracking_ga_id'] ?? '',
                'widget_tracking_gtm_id' => $organizer->settings['widget_tracking_gtm_id'] ?? '',
                'widget_tracking_fb_pixel_id' => $organizer->settings['widget_tracking_fb_pixel_id'] ?? '',
            ],

            // Mobile POS feature flags — surfaced to the app so it can
            // show / hide optional buttons (Card prin NFC, etc.) without
            // a separate /me endpoint round-trip.
            'mobile_settings' => [
                'card_nfc_enabled' => (bool) ($organizer->service_settings['mobile_card_nfc_enabled'] ?? false),
            ],

            // Real-time push config — the mobile EventContext opens a
            // raw WebSocket against this and refreshes stats on
            // 'order.confirmed' instead of polling every 30 s. Empty
            // host / null driver means the app silently falls back to
            // the existing polling cadence.
            'realtime' => [
                'enabled' => config('broadcasting.default') === 'reverb' && !empty(config('reverb-client.host')),
                'app_key' => config('reverb-client.app_key'),
                'host' => config('reverb-client.host'),
                'port' => (int) config('reverb-client.port'),
                'scheme' => config('reverb-client.scheme'),
                'path' => config('reverb-client.path'),
            ],
        ];
    }

    /**
     * Generate a unique slug for the organizer within a marketplace
     * If slug already exists (including soft-deleted), appends a number suffix
     */
    protected function generateUniqueSlug(string $name, int $marketplaceClientId): string
    {
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 1;

        // Check for existing slugs (including soft-deleted records)
        while (MarketplaceOrganizer::withTrashed()
            ->where('marketplace_client_id', $marketplaceClientId)
            ->where('slug', $slug)
            ->exists()
        ) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Get the welcome email body for new organizer registration
     */
    protected function getWelcomeEmailBody(): string
    {
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #2563eb; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #f9fafb; padding: 30px; border: 1px solid #e5e7eb; }
        .footer { background: #f3f4f6; padding: 20px; text-align: center; font-size: 12px; color: #6b7280; border-radius: 0 0 8px 8px; }
        .btn { display: inline-block; background: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin: 10px 0; }
        .highlight { background: #fef3c7; padding: 15px; border-radius: 6px; border-left: 4px solid #f59e0b; margin: 20px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Bine ai venit la {{marketplace_name}}!</h1>
        </div>
        <div class="content">
            <p>Salut {{organizer_name}},</p>

            <p>Iti multumim pentru inregistrarea pe platforma noastra! Contul tau de organizator a fost creat cu succes.</p>

            <div class="highlight">
                <strong>Pasii urmatori:</strong>
                <ol>
                    <li>Verifica adresa de email (vei primi un email separat)</li>
                    <li>Completeaza profilul organizatorului</li>
                    <li>Incarca documentele necesare (CI si CUI)</li>
                    <li>Asteapta aprobarea contului</li>
                </ol>
            </div>

            <p>Dupa aprobarea contului, vei putea sa:</p>
            <ul>
                <li>Creezi si gestionezi evenimente</li>
                <li>Vinzi bilete online</li>
                <li>Urmaresti vanzarile in timp real</li>
                <li>Generezi rapoarte detaliate</li>
            </ul>

            <p style="text-align: center;">
                <a href="{{dashboard_url}}" class="btn">Acceseaza Dashboard-ul</a>
            </p>

            <p>Daca ai intrebari, nu ezita sa ne contactezi la <a href="mailto:{{support_email}}">{{support_email}}</a>.</p>

            <p>Cu drag,<br>Echipa {{marketplace_name}}</p>
        </div>
        <div class="footer">
            <p>&copy; {{current_year}} {{marketplace_name}}. Toate drepturile rezervate.</p>
        </div>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Get the document upload reminder email body
     */
    protected function getDocumentReminderEmailBody(): string
    {
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #f59e0b; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #f9fafb; padding: 30px; border: 1px solid #e5e7eb; }
        .footer { background: #f3f4f6; padding: 20px; text-align: center; font-size: 12px; color: #6b7280; border-radius: 0 0 8px 8px; }
        .btn { display: inline-block; background: #f59e0b; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin: 10px 0; }
        .important { background: #fef2f2; padding: 15px; border-radius: 6px; border-left: 4px solid #ef4444; margin: 20px 0; }
        .doc-list { background: white; padding: 20px; border-radius: 6px; margin: 20px 0; }
        .doc-item { display: flex; align-items: center; padding: 10px; border-bottom: 1px solid #e5e7eb; }
        .doc-item:last-child { border-bottom: none; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Documente necesare pentru activarea contului</h1>
        </div>
        <div class="content">
            <p>Salut {{organizer_name}},</p>

            <div class="important">
                <strong>Actiune necesara:</strong> Pentru a-ti activa contul de organizator, trebuie sa incarci urmatoarele documente:
            </div>

            <div class="doc-list">
                <h3>Documente obligatorii:</h3>
                <div class="doc-item">
                    <span>📄</span>
                    <div style="margin-left: 10px;">
                        <strong>Carte de Identitate (CI)</strong>
                        <p style="margin: 5px 0; font-size: 14px; color: #6b7280;">Copia CI a reprezentantului legal sau garantului</p>
                    </div>
                </div>
                <div class="doc-item">
                    <span>📄</span>
                    <div style="margin-left: 10px;">
                        <strong>Certificat de Inregistrare Fiscala (CUI)</strong>
                        <p style="margin: 5px 0; font-size: 14px; color: #6b7280;">Documentul care atesta inregistrarea la ANAF</p>
                    </div>
                </div>
            </div>

            <p>Dupa incarcarea documentelor si verificarea acestora de catre echipa noastra, contul tau va fi activat si vei putea incepe sa creezi evenimente.</p>

            <p style="text-align: center;">
                <a href="{{contract_url}}" class="btn">Incarca Documentele Acum</a>
            </p>

            <p><small>Link direct: {{contract_url}}</small></p>

            <p>Daca ai intrebari despre documentele necesare, contacteaza-ne la <a href="mailto:{{support_email}}">{{support_email}}</a>.</p>

            <p>Cu drag,<br>Echipa {{marketplace_name}}</p>
        </div>
        <div class="footer">
            <p>&copy; {{current_year}} {{marketplace_name}}. Toate drepturile rezervate.</p>
        </div>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Send organizer verification email via marketplace transport.
     */
    protected function sendOrganizerVerificationEmail($client, MarketplaceOrganizer $organizer, string $token): void
    {
        $domain = rtrim($client->domain, '/');
        if ($domain && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }

        $verifyUrl = sprintf('%s/verify-email?token=%s&email=%s&type=organizer', $domain, $token, urlencode($organizer->email));
        $organizerName = $organizer->name ?: 'Organizator';
        $siteName = $client->name ?? 'bilete.online';

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;background:#f8fafc">'
            . '<div style="max-width:600px;margin:0 auto;padding:40px 20px">'
            . '<div style="background:white;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">'
            . '<div style="background:linear-gradient(135deg,#A51C30 0%,#8B1728 100%);padding:32px;text-align:center">'
            . '<h1 style="color:white;margin:0;font-size:24px">Verifică adresa de email</h1>'
            . '</div>'
            . '<div style="padding:32px">'
            . '<p style="font-size:16px;color:#1e293b;margin:0 0 16px">Salut, ' . htmlspecialchars($organizerName) . '!</p>'
            . '<p style="font-size:15px;color:#475569;margin:0 0 20px">Mulțumim pentru înregistrare! Te rugăm să-ți verifici adresa de email pentru a finaliza configurarea contului de organizator.</p>'
            . '<div style="text-align:center;margin:24px 0">'
            . '<a href="' . htmlspecialchars($verifyUrl) . '" style="display:inline-block;background:#A51C30;color:white;text-decoration:none;padding:14px 32px;border-radius:8px;font-weight:600;font-size:16px">Verifică adresa de email</a>'
            . '</div>'
            . '<p style="font-size:13px;color:#94a3b8;margin:16px 0 0;text-align:center">Linkul de verificare expiră în 24 de ore.</p>'
            . '<p style="font-size:13px;color:#94a3b8;margin:8px 0 0;text-align:center">Dacă nu ai creat un cont, poți ignora acest email.</p>'
            . '</div>'
            . '<div style="padding:16px 32px;background:#f8fafc;text-align:center;border-top:1px solid #e2e8f0">'
            . '<p style="font-size:13px;color:#94a3b8;margin:0">Echipa ' . htmlspecialchars($siteName) . '</p>'
            . '</div>'
            . '</div></div></body></html>';

        $this->sendMarketplaceEmail($client, $organizer->email, $organizerName, 'Verifică adresa de email', $html, [
            'template_slug' => 'organizer_email_verification',
        ]);
    }

    /**
     * Send organizer password reset email via marketplace transport.
     */
    protected function sendOrganizerPasswordResetEmail($client, MarketplaceOrganizer $organizer, string $token): void
    {
        $domain = $client->domain ? rtrim($client->domain, '/') : config('app.url');
        if ($domain && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }

        $linkedNotice = rescue(fn () => app(AccountPasswordSync::class)
            ->resetEmailNotice($client->id, $organizer->email, $organizer), null);
        $resetUrl = $domain . '/organizator/resetare-parola?' . http_build_query([
            'token' => $token,
            'email' => $organizer->email,
        ]);
        $organizerName = $organizer->name ?: 'Organizator';
        $siteName = $client->name ?? 'bilete.online';
        $expireMinutes = config('auth.passwords.marketplace.expire', 60);

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;background:#f8fafc">'
            . '<div style="max-width:600px;margin:0 auto;padding:40px 20px">'
            . '<div style="background:white;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">'
            . '<div style="background:linear-gradient(135deg,#A51C30 0%,#8B1728 100%);padding:32px;text-align:center">'
            . '<h1 style="color:white;margin:0;font-size:24px">Resetare parolă</h1>'
            . '</div>'
            . '<div style="padding:32px">'
            . '<p style="font-size:16px;color:#1e293b;margin:0 0 16px">Salut ' . htmlspecialchars($organizerName) . ',</p>'
            . '<p style="font-size:15px;color:#475569;margin:0 0 16px">Ai primit acest email deoarece am primit o cerere de resetare a parolei pentru contul tău de organizator.</p>'
            . '<div style="text-align:center;margin:24px 0">'
            . '<a href="' . htmlspecialchars($resetUrl) . '" style="display:inline-block;background:#A51C30;color:white;text-decoration:none;padding:14px 32px;border-radius:8px;font-weight:600;font-size:16px">Resetează parola</a>'
            . '</div>'
            . ($linkedNotice ? '<p style="font-size:14px;color:#475569;margin:0 0 16px;text-align:center">' . htmlspecialchars($linkedNotice) . '</p>' : '')
            . '<p style="font-size:13px;color:#94a3b8;margin:16px 0 0;text-align:center">Linkul expiră în ' . $expireMinutes . ' de minute.</p>'
            . '<p style="font-size:13px;color:#94a3b8;margin:8px 0 0;text-align:center">Dacă nu ai solicitat resetarea parolei, nu este necesară nicio acțiune.</p>'
            . '</div>'
            . '<div style="padding:16px 32px;background:#f8fafc;text-align:center;border-top:1px solid #e2e8f0">'
            . '<p style="font-size:13px;color:#94a3b8;margin:0">Echipa ' . htmlspecialchars($siteName) . '</p>'
            . '</div>'
            . '</div></div></body></html>';

        $this->sendMarketplaceEmail($client, $organizer->email, $organizerName, 'Resetare parolă', $html, [
            'template_slug' => 'organizer_password_reset',
        ]);
    }
}
