<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * API key of a marketplace's mobile apps (scan / POS). It ships inside the APK, so anyone can read it: it only
 * opens the endpoints that need an organizer or venue-owner login anyway, plus the POS order routes, where the
 * organizer token must own the order (EnsurePosOrderOwner, always enforced for these keys).
 * Only the hash is stored; the key is shown once, when it is created.
 */
class MarketplaceAppKey extends Model
{
    public const PREFIX = 'mak_';

    protected $fillable = ['marketplace_client_id', 'label', 'key_hash', 'key_suffix', 'last_used_at', 'revoked_at'];

    protected $casts = [
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = ['key_hash'];

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public static function isAppKey(?string $apiKey): bool
    {
        return is_string($apiKey) && str_starts_with($apiKey, self::PREFIX);
    }

    /** Active key row for a key received on a request. */
    public static function resolve(string $plainKey): ?self
    {
        return static::where('key_hash', hash('sha256', $plainKey))->whereNull('revoked_at')->first();
    }

    /** New key for the client; returns [row, plain key]. */
    public static function issue(MarketplaceClient $client, string $label): array
    {
        $plain = self::PREFIX . Str::random(56);
        $row = static::create([
            'marketplace_client_id' => $client->id,
            'label' => mb_substr(trim($label) ?: 'App', 0, 120),
            'key_hash' => hash('sha256', $plain),
            'key_suffix' => substr($plain, -6),
        ]);

        return [$row, $plain];
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }

    /**
     * Path inside api/marketplace-client/ the apps may call, or null when outside.
     * organizer/* and venue-owner/* have their own login; the POS routes check the organizer token.
     */
    public static function allows(Request $request): bool
    {
        $path = preg_replace('#^api/marketplace-client/#', '', ltrim($request->path(), '/'));

        if (str_starts_with($path, 'organizer/') || $path === 'organizer'
            || str_starts_with($path, 'venue-owner/') || $path === 'venue-owner') {
            return true;
        }

        $method = $request->method();
        if ($method === 'POST' && ($path === 'orders' || preg_match('#^orders/\d+/(send-tickets|pos-complete|generate-claim-url)$#', $path))) {
            return true;
        }

        return $method === 'GET' && (bool) preg_match('#^events/\d+/sales-breakdown$#', $path);
    }
}
