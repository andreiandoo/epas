<?php

namespace App\Services\Passes;

use App\Models\MarketplaceClient;

/**
 * Comutatorul vânzării de abonamente pe un marketplace.
 * oprit: nimic nu se vede și nu se cumpără; test: doar cu linkul de test;
 * pornit: public. Abonamentele deja cumpărate nu sunt afectate.
 */
class PassMode
{
    public const OFF = 'off';
    public const TEST = 'test';
    public const ON = 'on';

    public const LABELS = [
        self::OFF  => 'Oprită',
        self::TEST => 'În test (doar cu linkul de test)',
        self::ON   => 'Pornită pentru public',
    ];

    public static function get(MarketplaceClient $client): string
    {
        $mode = $client->settings['passes_mode'] ?? self::OFF;

        return isset(self::LABELS[$mode]) ? $mode : self::OFF;
    }

    public static function set(MarketplaceClient $client, string $mode): void
    {
        if (!isset(self::LABELS[$mode])) {
            return;
        }

        $client->settings = array_merge($client->settings ?? [], ['passes_mode' => $mode]);
        $client->save();
    }

    public static function testKey(MarketplaceClient $client): string
    {
        return substr(hash_hmac('sha256', 'pass-test|' . $client->id, (string) config('app.key')), 0, 24);
    }

    public static function isTester(MarketplaceClient $client, ?string $key): bool
    {
        return self::get($client) === self::TEST && $key !== null && hash_equals(self::testKey($client), $key);
    }

    public static function isOpenFor(MarketplaceClient $client, ?string $key): bool
    {
        return self::get($client) === self::ON || self::isTester($client, $key);
    }
}
