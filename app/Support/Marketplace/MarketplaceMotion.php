<?php

namespace App\Support\Marketplace;

use App\Models\MarketplaceAdmin;
use App\Models\MarketplaceClient;

/**
 * Motion layer of the marketplace panel (public/css/marketplace-motion.css + public/js/marketplace-motion.js).
 * Stored per marketplace in settings.panel_motion: mode off | pilot | on, plus the admin ids of the pilot.
 * MARKETPLACE_MOTION=false in .env removes it everywhere.
 */
final class MarketplaceMotion
{
    public const SETTINGS_KEY = 'panel_motion';

    public const MODES = ['off', 'pilot', 'on'];

    public static function mode(?MarketplaceClient $client): string
    {
        $mode = data_get($client?->settings ?? [], self::SETTINGS_KEY . '.mode', 'off');

        return in_array($mode, self::MODES, true) ? $mode : 'off';
    }

    /** @return int[] */
    public static function pilot(?MarketplaceClient $client): array
    {
        return array_values(array_filter(array_map('intval', (array) data_get($client?->settings ?? [], self::SETTINGS_KEY . '.pilot', []))));
    }

    public static function enabledFor(?MarketplaceAdmin $admin): bool
    {
        if (! $admin || ! config('services.marketplace_motion.enabled', true)) {
            return false;
        }

        $client = $admin->marketplaceClient;

        return match (self::mode($client)) {
            'on' => true,
            'pilot' => in_array((int) $admin->id, self::pilot($client), true),
            default => false,
        };
    }

    public static function store(array $settings, ?string $mode, array $pilot): array
    {
        $settings[self::SETTINGS_KEY] = [
            'mode' => in_array($mode, self::MODES, true) ? $mode : 'off',
            'pilot' => array_values(array_unique(array_filter(array_map('intval', $pilot)))),
        ];

        return $settings;
    }
}
