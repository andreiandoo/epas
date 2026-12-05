<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceOrganizerTeamMember;
use App\Support\EmailRouting;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

abstract class BaseController extends Controller
{
    /**
     * Get marketplace client from request
     */
    protected function getClient(Request $request): ?MarketplaceClient
    {
        return $request->attributes->get('marketplace_client');
    }

    /**
     * Require authenticated marketplace client
     */
    protected function requireClient(Request $request): MarketplaceClient
    {
        $client = $this->getClient($request);

        if (!$client) {
            abort(401, 'Marketplace client authentication required');
        }

        if (!$client->isActive()) {
            abort(403, 'Marketplace client account is not active');
        }

        return $client;
    }

    /**
     * Standard success response
     */
    protected function success(mixed $data = null, ?string $message = null, int $code = 200): JsonResponse
    {
        $response = ['success' => true];

        if ($message) {
            $response['message'] = $message;
        }

        if (!is_null($data)) {
            $response['data'] = $data;
        }

        return response()->json($response, $code)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Standard error response
     */
    protected function error(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $code);
    }

    /**
     * Send email via marketplace mail transport with fallback to Laravel default mailer.
     * This ensures emails are sent from the marketplace's configured SMTP/provider,
     * matching the behavior of order confirmation emails.
     */
    protected function sendMarketplaceEmail(MarketplaceClient $client, string $toEmail, string $toName, string $subject, string $html, array $logExtra = []): void
    {
        static::sendViaMarketplace($client, $toEmail, $toName, $subject, $html, $logExtra);
    }

    /**
     * Static helper to send email via marketplace transport.
     * Can be called from closures, jobs, and other contexts outside controller instances.
     */
    public static function sendViaMarketplace(MarketplaceClient $client, string $toEmail, string $toName, string $subject, string $html, array $logExtra = []): void
    {
        // Auto-route by template_slug: transactional templates use the platform-owned
        // (transactional) provider; everything else stays on the primary provider.
        // Both transactional accessors fall back to the primary when not configured,
        // so behavior for marketplaces that haven't set a second provider is unchanged.
        $slug = $logExtra['template_slug'] ?? null;
        $useTransactional = EmailRouting::isTransactional($slug);

        // Optional files: [['data' => string, 'name' => 'x.pdf', 'mime' => 'application/pdf']]
        $attachments = $logExtra['attachments'] ?? [];
        unset($logExtra['attachments']);

        $fromAddress = $useTransactional
            ? $client->getTransactionalEmailFromAddress()
            : $client->getEmailFromAddress();
        $fromName = $useTransactional
            ? $client->getTransactionalEmailFromName()
            : $client->getEmailFromName();

        $hasPrimaryConfig = $client->hasMailConfigured();
        $hasTransactionalConfig = $client->hasTransactionalMailConfigured();
        $marketplaceConfigured = $useTransactional
            ? ($hasTransactionalConfig || $hasPrimaryConfig)
            : $hasPrimaryConfig;

        // Log the email
        $log = \App\Models\MarketplaceEmailLog::create(array_merge([
            'marketplace_client_id' => $client->id,
            'to_email' => $toEmail,
            'to_name' => $toName,
            'from_email' => $fromAddress,
            'from_name' => $fromName,
            'subject' => $subject,
            'body_html' => $html,
            'status' => 'pending',
        ], $logExtra));

        try {
            if ($marketplaceConfigured) {
                $email = (new \Symfony\Component\Mime\Email())
                    ->from(new \Symfony\Component\Mime\Address($fromAddress, $fromName))
                    ->to(new \Symfony\Component\Mime\Address($toEmail, $toName))
                    ->subject($subject)
                    ->html($html);

                foreach ($attachments as $file) {
                    $email->attach($file['data'], $file['name'], $file['mime'] ?? null);
                }

                // Optional reply-to. Used by e.g. the venue contact form
                // so the venue owner can hit "Reply" and reach the
                // visitor that actually wrote the message.
                if (!empty($logExtra['reply_to_email'])) {
                    $email->replyTo(new \Symfony\Component\Mime\Address(
                        $logExtra['reply_to_email'],
                        $logExtra['reply_to_name'] ?? ''
                    ));
                }

                if ($useTransactional) {
                    // Transactional sends — try secondary first, fall back to primary on
                    // any exception (timeout, connection refused, auth failure). The
                    // from-address stays the transactional one so clients see the
                    // expected sender even when the email actually went through Brevo.
                    $result = $client->sendTransactionalEmail($email);
                    if ($result['success']) {
                        $log->markSent($result['message_id']);
                        try {
                            Log::channel('marketplace')->info('Email sent via marketplace transport', [
                                'marketplace_client_id' => $client->id,
                                'to' => $toEmail,
                                'subject' => $subject,
                                'message_id' => $result['message_id'],
                                'transport' => $result['transport_used'], // transactional|primary|primary_fallback
                                'template_slug' => $slug,
                            ]);
                        } catch (\Throwable $logEx) {
                            // swallow — DB row already marked sent with message_id
                        }
                        return;
                    }
                    // Both transports failed — record error and continue to default mailer
                    Log::channel('marketplace')->warning('Transactional + primary both failed, falling back to Laravel mailer', [
                        'marketplace_client_id' => $client->id,
                        'error' => $result['error'],
                    ]);
                } else {
                    // Non-transactional (newsletters etc.) — primary only, no fallback.
                    $transport = $client->getMailTransport();
                    if ($transport) {
                        $sentMessage = $transport->send($email);
                        $messageId = $sentMessage?->getMessageId();
                        $log->markSent($messageId);
                        try {
                            Log::channel('marketplace')->info('Email sent via marketplace transport', [
                                'marketplace_client_id' => $client->id,
                                'to' => $toEmail,
                                'subject' => $subject,
                                'message_id' => $messageId,
                                'driver' => $client->getMailSettings()['driver'] ?? 'unknown',
                                'transport' => 'primary',
                                'template_slug' => $slug,
                            ]);
                        } catch (\Throwable $logEx) {
                            // swallow — DB row already marked sent with message_id
                        }
                        return;
                    }
                    Log::channel('marketplace')->warning('Primary mail configured but transport creation failed, falling back to Laravel mailer', [
                        'marketplace_client_id' => $client->id,
                    ]);
                }
            }

            // The default mailer on prod is "log": it writes the message to a file and sends nothing. Record that as a
            // failure so the email can be found and resent, instead of marking it sent (lost order confirmations, 2026-12-05).
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                $log->markFailed('Not sent: marketplace transports failed and the default mailer is "' . config('mail.default') . '"');
                Log::channel('marketplace')->error('Marketplace email not sent: no working transport', [
                    'marketplace_client_id' => $client->id,
                    'order_id' => $logExtra['order_id'] ?? null,
                    'template_slug' => $slug,
                ]);

                return;
            }

            // Fallback to Laravel default mailer
            Mail::html($html, function ($message) use ($toEmail, $toName, $subject, $attachments) {
                $message->to($toEmail, $toName)->subject($subject);
                foreach ($attachments as $file) {
                    $message->attachData($file['data'], $file['name'], ['mime' => $file['mime'] ?? null]);
                }
            });
            $log->markSent();

            try {
                Log::channel('marketplace')->info('Email sent via Laravel default mailer (fallback)', [
                    'marketplace_client_id' => $client->id,
                    'to' => $toEmail,
                    'subject' => $subject,
                    'template_slug' => $slug,
                ]);
            } catch (\Throwable $logEx) {
                // swallow — DB row already marked sent
            }
        } catch (\Throwable $e) {
            try {
                Log::channel('marketplace')->error('Failed to send marketplace email', [
                    'marketplace_client_id' => $client->id,
                    'to' => $toEmail,
                    'subject' => $subject,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile() . ':' . $e->getLine(),
                ]);
            } catch (\Throwable $logEx) {
                // swallow — preserve original exception
            }
            $log->markFailed($e->getMessage());
            throw $e;
        }
    }

    /**
     * Generate a signed preview token for test orders on unpublished events.
     * Token is HMAC-signed, event-specific, and expires after 24 hours.
     */
    public static function generatePreviewToken(int $eventId, int $adminId, int $hoursValid = 24): string
    {
        $payload = json_encode([
            'event_id' => $eventId,
            'admin_id' => $adminId,
            'expires' => now()->addHours($hoursValid)->timestamp,
        ]);

        $encoded = base64_encode($payload);
        $signature = hash_hmac('sha256', $encoded, config('app.key'));

        return $encoded . '.' . $signature;
    }

    /**
     * Validate a preview token. Returns the decoded payload or null if invalid.
     */
    protected function validatePreviewToken(?string $token, int $eventId): ?array
    {
        if (!$token || !str_contains($token, '.')) {
            return null;
        }

        [$encoded, $signature] = explode('.', $token, 2);

        $expectedSignature = hash_hmac('sha256', $encoded, config('app.key'));
        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $payload = json_decode(base64_decode($encoded), true);
        if (!$payload) {
            return null;
        }

        if (($payload['expires'] ?? 0) < now()->timestamp) {
            return null;
        }

        if (($payload['event_id'] ?? null) !== $eventId) {
            return null;
        }

        return $payload;
    }

    /**
     * Resolve the team member behind the current Sanctum token, if any.
     * Token names are minted as `team-member-{id}` for team-member logins
     * and as `marketplace-organizer-...` for direct organizer logins.
     * Returns null when the caller is the organizer itself.
     */
    /** Numele celui care scanează: membrul echipei, dacă el e autentificat, altfel organizatorul. */
    protected function scannerName(Request $request, $organizer): ?string
    {
        $member = $this->currentTeamMember($request);
        $name = $member ? trim((string) ($member->name ?: $member->email)) : '';

        return $name !== '' ? $name : ($organizer->contact_name ?? $organizer->name);
    }

    protected function currentTeamMember(Request $request): ?MarketplaceOrganizerTeamMember
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        $tokenName = $token?->name ?? '';
        if (!str_starts_with($tokenName, 'team-member-')) {
            return null;
        }

        $memberId = (int) str_replace('team-member-', '', $tokenName);
        if ($memberId <= 0) {
            return null;
        }

        return MarketplaceOrganizerTeamMember::find($memberId);
    }

    /**
     * Paginated response
     *
     * @param mixed $paginator Laravel paginator instance
     * @param callable|array $callbackOrMeta Either a callback to transform items, or meta array
     * @param array $meta Additional meta data (only used when callback is provided)
     */
    protected function paginated($paginator, callable|array $callbackOrMeta = [], array $meta = []): JsonResponse
    {
        // Determine if second param is callback or meta array
        if (is_callable($callbackOrMeta)) {
            $items = array_map($callbackOrMeta, $paginator->items());
        } else {
            $items = $paginator->items();
            $meta = $callbackOrMeta;
        }

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => array_merge([
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ], $meta),
        ]);
    }
}
