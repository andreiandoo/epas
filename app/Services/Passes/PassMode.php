<?php

namespace App\Services\Passes;

use App\Models\MarketplaceClient;

/**
 * Comutatoarele abonamentelor pe un marketplace: vânzarea și rezervările.
 * oprit: nimic nu se vede și nu se cumpără; test: doar cu linkul de test;
 * pornit: public. Abonamentele deja cumpărate nu sunt afectate.
 */
class PassMode
{
    public const OFF = 'off';
    public const TEST = 'test';
    public const ON = 'on';

    public const SALES = 'passes_mode';
    public const RESERVATIONS = 'passes_reservations';

    public const LABELS = [
        self::OFF  => 'Oprită',
        self::TEST => 'În test (doar cu linkul de test)',
        self::ON   => 'Pornită pentru public',
    ];

    public static function get(MarketplaceClient $client, string $setting = self::SALES): string
    {
        $mode = $client->settings[$setting] ?? self::OFF;

        return isset(self::LABELS[$mode]) ? $mode : self::OFF;
    }

    public static function set(MarketplaceClient $client, string $mode, string $setting = self::SALES): void
    {
        if (!isset(self::LABELS[$mode])) {
            return;
        }

        $client->settings = array_merge($client->settings ?? [], [$setting => $mode]);
        $client->save();
    }

    /** Organizatorul poate vinde acum? Testerul vede și organizatorii neactivați (demo). */
    public static function organizerAllowed(?string $status, bool $tester): bool
    {
        return $status === 'active' || ($tester && $status === 'pending');
    }

    public static function testKey(MarketplaceClient $client): string
    {
        return substr(hash_hmac('sha256', 'pass-test|' . $client->id, (string) config('app.key')), 0, 24);
    }

    public static function isTester(MarketplaceClient $client, ?string $key, string $setting = self::SALES): bool
    {
        return self::get($client, $setting) === self::TEST && $key !== null && hash_equals(self::testKey($client), $key);
    }

    public static function isOpenFor(MarketplaceClient $client, ?string $key, string $setting = self::SALES): bool
    {
        return self::get($client, $setting) === self::ON || self::isTester($client, $key, $setting);
    }
}
